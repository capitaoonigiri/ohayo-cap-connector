<?php
/**
 * REST router for `ohayo/v1`: read-only, public, cached, with CORS limited to the allowed origins.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Api;

use OhayoCap\Landing\Service as LandingService;
use OhayoCap\Poll\Service as PollService;
use OhayoCap\Settings\Repository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

class Router {

	public const NAMESPACE = 'ohayo/v1';

	/** Browsers and the landing may reuse a response for this long. WordPress rebuilds it from its own cache. */
	public const MAX_AGE = 60;

	public function __construct(
		private readonly LandingService $landing,
		private readonly Repository $repository,
		private readonly PollService $poll
	) {}

	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		// Priority 5: runs before core's rest_send_cors_headers (10), which would answer any Origin.
		add_filter( 'rest_pre_serve_request', array( $this, 'send_cors_headers' ), 5, 4 );
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/landing',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'landing' ),
				'permission_callback' => '__return_true',
			)
		);

		// Additive write endpoint: the landing's server posts the splash poll answer. Shared secret, never the browser.
		register_rest_route(
			self::NAMESPACE,
			'/poll',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'poll' ),
				'permission_callback' => array( $this, 'poll_permission' ),
			)
		);
	}

	/** @return true|WP_Error */
	public function poll_permission( WP_REST_Request $request ) {
		if ( '' === $this->poll->secret() ) {
			return new WP_Error( 'ohayo_poll_not_configured', 'poll is not configured', array( 'status' => 503 ) );
		}
		if ( ! $this->poll->secret_matches( (string) $request->get_header( 'x_ohayo_secret' ) ) ) {
			return new WP_Error( 'ohayo_poll_forbidden', 'invalid secret', array( 'status' => 401 ) );
		}
		return true;
	}

	/** @return WP_REST_Response|WP_Error */
	public function poll( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'ohayo_poll_invalid', 'body must be JSON', array( 'status' => 400 ) );
		}
		$result = $this->poll->record( $body );
		if ( $result['errors'] ) {
			return new WP_Error( 'ohayo_poll_invalid', 'invalid payload', array( 'status' => 400, 'fields' => $result['errors'] ) );
		}
		$status = PollService::STATUS_RECORDED === $result['status'] ? 201 : 200;
		return new WP_REST_Response( array( 'status' => $result['status'] ), $status, array( 'Cache-Control' => 'no-store' ) );
	}

	public function landing( WP_REST_Request $request ): WP_REST_Response {
		$entry   = $this->landing->get();
		$headers = array(
			'Cache-Control' => 'public, max-age=' . self::MAX_AGE,
			'ETag'          => $entry['etag'],
		);

		if ( $this->matches_etag( (string) $request->get_header( 'if_none_match' ), $entry['etag'] ) ) {
			return new WP_REST_Response( null, 304, $headers );
		}
		return new WP_REST_Response( $entry['payload'], 200, $headers );
	}

	/**
	 * Replaces core's CORS headers on our routes: only an allowed origin gets `Access-Control-Allow-Origin`, and
	 * never with credentials. The landing reads this on the server, so a browser origin is the exception.
	 *
	 * @param mixed                $served  Whether the request was already served.
	 * @param mixed                $result  Unused.
	 * @param WP_REST_Request|null $request The request being served.
	 * @param mixed                $server  Unused.
	 * @return mixed $served, unchanged.
	 */
	public function send_cors_headers( $served, $result = null, $request = null, $server = null ) {
		if ( ! $request instanceof WP_REST_Request || 0 !== strpos( $request->get_route(), '/' . self::NAMESPACE . '/' ) ) {
			return $served;
		}

		remove_filter( 'rest_pre_serve_request', 'rest_send_cors_headers' );
		header( 'Vary: Origin', false );

		$origin = get_http_origin();
		if ( $origin && $this->is_allowed( $origin ) ) {
			header( 'Access-Control-Allow-Origin: ' . $origin );
			header( 'Access-Control-Allow-Methods: GET, OPTIONS' );
			header( 'Access-Control-Allow-Headers: Accept, If-None-Match' );
			header( 'Access-Control-Expose-Headers: ETag' );
		}
		return $served;
	}

	private function is_allowed( string $origin ): bool {
		$allowed = (array) $this->repository->get( 'allowed_origin' );
		return in_array( strtolower( rtrim( $origin, '/' ) ), $allowed, true );
	}

	/** Handles `If-None-Match` lists and weak validators (`W/"…"`). */
	private function matches_etag( string $header, string $etag ): bool {
		if ( '' === $header ) {
			return false;
		}
		foreach ( explode( ',', $header ) as $candidate ) {
			if ( preg_replace( '#^W/#', '', trim( $candidate ) ) === $etag ) {
				return true;
			}
		}
		return false;
	}
}
