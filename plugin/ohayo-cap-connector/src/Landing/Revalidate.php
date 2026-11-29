<?php
/**
 * Optional ping to the landing after a save, so the edit shows on the next visit instead of after the revalidate
 * window. Off unless both constants are set in wp-config.php:
 *
 *   define( 'OHAYO_NEXT_URL', 'https://ohayo.com.br' );
 *   define( 'OHAYO_REVALIDATE_SECRET', '…32+ random characters, same value as the Next.js app…' );
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Landing;

use OhayoCap\Core\Logger;
use OhayoCap\Settings\Repository;

defined( 'ABSPATH' ) || exit;

class Revalidate {

	public function __construct( private readonly Logger $logger ) {}

	public function register_hooks(): void {
		// After Core\Cache (10) and Landing\Service::stamp (5), so the landing refetches fresh content.
		add_action( 'update_option_' . Repository::OPTION, array( $this, 'ping' ), 20 );
		add_action( 'add_option_' . Repository::OPTION, array( $this, 'ping' ), 20 );
	}

	public function enabled(): bool {
		return defined( 'OHAYO_NEXT_URL' ) && '' !== (string) OHAYO_NEXT_URL
			&& defined( 'OHAYO_REVALIDATE_SECRET' ) && '' !== (string) OHAYO_REVALIDATE_SECRET;
	}

	/** Fire and forget: a down landing must never slow down or fail a save. The secret is never logged. */
	public function ping(): void {
		if ( ! $this->enabled() ) {
			return;
		}
		$url      = untrailingslashit( (string) OHAYO_NEXT_URL ) . '/api/revalidate';
		$response = wp_remote_post(
			$url,
			array(
				'timeout'  => 3,
				'blocking' => false,
				'headers'  => array(
					'content-type'    => 'application/json',
					'x-ohayo-secret'  => (string) OHAYO_REVALIDATE_SECRET,
				),
				'body'     => (string) wp_json_encode( array( 'tags' => array( 'landing' ) ) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			$this->logger->warning( 'Revalidate ping failed', array( 'error' => $response->get_error_message() ) );
			return;
		}
		$this->logger->info( 'Revalidate ping sent', array( 'url' => $url ) );
	}
}
