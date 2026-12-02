<?php
/**
 * `POST /ohayo/v1/signups`: the one write endpoint of the API. Called by the Next.js server (never by a browser) with
 * the shared secret in `x-ohayo-secret`, the same pattern as the revalidate ping in the other direction.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Api;

use OhayoCap\Core\Logger;
use OhayoCap\Signups\Service;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

class SignupsRoute {

	public function __construct(
		private readonly Service $service,
		private readonly Logger $logger
	) {}

	/**
	 * The secret the landing server sends: `OHAYO_SIGNUP_SECRET`, or the revalidate secret when only that one is set
	 * (one shared secret between the two apps is enough). Empty means the endpoint is off.
	 */
	public static function secret(): string {
		if ( defined( 'OHAYO_SIGNUP_SECRET' ) && '' !== (string) OHAYO_SIGNUP_SECRET ) {
			return (string) OHAYO_SIGNUP_SECRET;
		}
		if ( defined( 'OHAYO_REVALIDATE_SECRET' ) && '' !== (string) OHAYO_REVALIDATE_SECRET ) {
			return (string) OHAYO_REVALIDATE_SECRET;
		}
		return '';
	}

	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			Router::NAMESPACE,
			'/signups',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create' ),
				'permission_callback' => array( $this, 'authorize' ),
				'args'                => array(
					'contact' => array(
						'type'     => 'string',
						'required' => true,
					),
					'type'    => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'phone', 'email' ),
					),
				),
			)
		);
	}

	/** @return true|WP_Error */
	public function authorize( WP_REST_Request $request ) {
		$secret = self::secret();
		if ( '' === $secret ) {
			return new WP_Error( 'ohayo_signups_off', 'Signups are not configured.', array( 'status' => 503 ) );
		}
		$given = (string) $request->get_header( 'x-ohayo-secret' );
		if ( ! hash_equals( hash( 'sha256', $secret ), hash( 'sha256', $given ) ) ) {
			return new WP_Error( 'ohayo_signups_forbidden', 'Invalid secret.', array( 'status' => 401 ) );
		}
		return true;
	}

	/** @return WP_REST_Response|WP_Error */
	public function create( WP_REST_Request $request ) {
		$outcome = $this->service->submit( (string) $request->get_param( 'contact' ), (string) $request->get_param( 'type' ) );

		// The contact is personal data: it is never written to a log, only the outcome.
		if ( 'invalid' === $outcome ) {
			return new WP_Error( 'ohayo_signups_invalid', 'Invalid contact.', array( 'status' => 400 ) );
		}
		if ( 'error' === $outcome ) {
			$this->logger->error( 'Signup could not be stored' );
			return new WP_Error( 'ohayo_signups_failed', 'Could not store the signup.', array( 'status' => 500 ) );
		}
		// A duplicate is a success for the visitor (and does not reveal who already signed up).
		return new WP_REST_Response(
			array( 'status' => $outcome ),
			'created' === $outcome ? 201 : 200,
			array( 'Cache-Control' => 'no-store' )
		);
	}
}
