<?php
/**
 * Analytics endpoints (DVB-739).
 *
 * Writes, called by the landing's Next.js server only, with the shared secret in `x-ohayo-secret` (the same secret and
 * check as `POST /ohayo/v1/signups`):
 *   - `POST /ohayo/v1/events` batched events (page views, clicks, leads);
 *   - `POST /ohayo/v1/logs`   batched frontend logs, `kind` error (default) / access / metric.
 *
 * Reads, for the plugin's dashboard and Logs screen (logged-in users with the plugin capability, REST nonce):
 *   - `GET /ohayo/v1/stats/events?report=summary|per_day|targets|channels|funnel|recent&from&to&type&steps&limit`;
 *   - `GET /ohayo/v1/stats/logs?report=summary|per_day|top|errors|metrics|recent&kind&by&from&to&limit`.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Api;

use OhayoCap\Analytics\EventsRepository;
use OhayoCap\Analytics\LogsRepository;
use OhayoCap\Analytics\Range;
use OhayoCap\Analytics\Schema;
use OhayoCap\Analytics\Service;
use OhayoCap\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

class AnalyticsRoute {

	public function __construct(
		private readonly Service $service,
		private readonly EventsRepository $events,
		private readonly LogsRepository $logs
	) {}

	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		foreach ( array( 'events', 'logs' ) as $endpoint ) {
			register_rest_route(
				Router::NAMESPACE,
				'/' . $endpoint,
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'ingest' ),
					'permission_callback' => array( $this, 'authorize' ),
				)
			);
		}
		$read = array(
			'methods'             => 'GET',
			'permission_callback' => static fn (): bool => current_user_can( Plugin::CAPABILITY ),
			'args'                => array(
				'from'  => array( 'type' => 'string', 'default' => '' ),
				'to'    => array( 'type' => 'string', 'default' => '' ),
				'limit' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 500 ),
			),
		);
		register_rest_route(
			Router::NAMESPACE,
			'/stats/events',
			array_merge_recursive(
				$read,
				array(
					'callback' => array( $this, 'event_stats' ),
					'args'     => array(
						'report' => array( 'type' => 'string', 'default' => 'summary', 'enum' => array( 'summary', 'per_day', 'targets', 'channels', 'funnel', 'recent' ) ),
						'type'   => array( 'type' => 'string', 'default' => '' ),
						'steps'  => array( 'type' => 'string', 'default' => '' ),
						'offset' => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
					),
				)
			)
		);
		register_rest_route(
			Router::NAMESPACE,
			'/stats/logs',
			array_merge_recursive(
				$read,
				array(
					'callback' => array( $this, 'log_stats' ),
					'args'     => array(
						'report' => array( 'type' => 'string', 'default' => 'summary', 'enum' => array( 'summary', 'per_day', 'top', 'errors', 'metrics', 'recent' ) ),
						'kind'   => array( 'type' => 'string', 'default' => Schema::KIND_ERROR, 'enum' => Schema::KINDS ),
						'by'     => array( 'type' => 'string', 'default' => 'path' ),
						'offset' => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
					),
				)
			)
		);
	}

	/** Same secret and the same constant-time check as the sign-ups endpoint. @return true|WP_Error */
	public function authorize( WP_REST_Request $request ) {
		$secret = SignupsRoute::secret();
		if ( '' === $secret ) {
			return new WP_Error( 'ohayo_analytics_off', 'Analytics ingest is not configured.', array( 'status' => 503 ) );
		}
		$given = (string) $request->get_header( 'x-ohayo-secret' );
		if ( ! hash_equals( hash( 'sha256', $secret ), hash( 'sha256', $given ) ) ) {
			return new WP_Error( 'ohayo_analytics_forbidden', 'Invalid secret.', array( 'status' => 401 ) );
		}
		return true;
	}

	/** @return WP_REST_Response|WP_Error */
	public function ingest( WP_REST_Request $request ) {
		$endpoint = 'events' === basename( $request->get_route() ) ? 'events' : 'logs';
		if ( strlen( (string) $request->get_body() ) > Service::MAX_BODY_BYTES ) {
			return new WP_Error( 'ohayo_analytics_too_large', 'Body is larger than ' . Service::MAX_BODY_BYTES . ' bytes.', array( 'status' => 413 ) );
		}
		if ( ! $this->service->allow( $endpoint ) ) {
			return new WP_Error( 'ohayo_analytics_rate_limited', 'Too many requests.', array( 'status' => 429 ) );
		}
		$items = Service::items( $request->get_json_params(), $endpoint );
		if ( null === $items ) {
			return new WP_Error( 'ohayo_analytics_invalid', 'Body must be a JSON object or a list of 1 to ' . Service::MAX_BATCH . ' items.', array( 'status' => 400 ) );
		}
		$result = 'events' === $endpoint ? $this->service->ingest_events( $items ) : $this->service->ingest_logs( $items );
		if ( 0 === $result['accepted'] ) {
			$status = $result['rejected'] > 0 ? 400 : 500;
			return new WP_Error( 'ohayo_analytics_invalid', 'Nothing was stored.', array( 'status' => $status, 'items' => $result['errors'] ) );
		}
		return new WP_REST_Response(
			array(
				'accepted' => $result['accepted'],
				'rejected' => $result['rejected'],
				'errors'   => (object) $result['errors'],
			),
			201,
			array( 'Cache-Control' => 'no-store' )
		);
	}

	public function event_stats( WP_REST_Request $request ): WP_REST_Response {
		$range = Range::parse( (string) $request['from'], (string) $request['to'] );
		$type  = (string) $request['type'];
		$limit = (int) $request['limit'];
		switch ( (string) $request['report'] ) {
			case 'per_day':
				$data = $this->events->per_day( $range['from'], $range['to'], $type );
				break;
			case 'targets':
				$data = $this->events->by_target( $range['from'], $range['to'], $type, $limit );
				break;
			case 'channels':
				$data = $this->events->by_channel( $range['from'], $range['to'], $limit );
				break;
			case 'funnel':
				$steps = '' === (string) $request['steps'] ? EventsRepository::DEFAULT_FUNNEL : array_map( 'trim', explode( ',', (string) $request['steps'] ) );
				$data  = $this->events->funnel( $range['from'], $range['to'], $steps );
				break;
			case 'recent':
				$data = $this->events->recent( $limit, (int) $request['offset'], $type );
				break;
			default:
				$data = array(
					'total'   => $this->events->count( $range['from'], $range['to'] ),
					'by_type' => (object) $this->events->by_type( $range['from'], $range['to'] ),
				);
		}
		return $this->read_response( $range, $data );
	}

	public function log_stats( WP_REST_Request $request ): WP_REST_Response {
		$range = Range::parse( (string) $request['from'], (string) $request['to'] );
		$kind  = (string) $request['kind'];
		$limit = (int) $request['limit'];
		switch ( (string) $request['report'] ) {
			case 'per_day':
				$data = $this->logs->per_day( $kind, $range['from'], $range['to'] );
				break;
			case 'top':
				$data = $this->logs->top( $kind, (string) $request['by'], $range['from'], $range['to'], $limit );
				break;
			case 'errors':
				$data = $this->logs->errors( $range['from'], $range['to'], $limit );
				break;
			case 'metrics':
				$data = $this->logs->metrics( $range['from'], $range['to'] );
				break;
			case 'recent':
				$data = $this->logs->recent( $kind, $limit, (int) $request['offset'] );
				break;
			default:
				$data = $this->logs->totals( $range['from'], $range['to'] );
		}
		return $this->read_response( $range, $data );
	}

	/**
	 * @param array{from_day: string, to_day: string} $range
	 */
	private function read_response( array $range, mixed $data ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'from' => $range['from_day'],
				'to'   => $range['to_day'],
				'data' => $data,
			),
			200,
			array( 'Cache-Control' => 'no-store' )
		);
	}
}
