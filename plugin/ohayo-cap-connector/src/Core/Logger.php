<?php
/**
 * Logging service: WooCommerce logger (WooCommerce > Status > Logs, source "ohayo-cap-connector"), error_log fallback.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Core;

defined( 'ABSPATH' ) || exit;

class Logger {

	public const SOURCE = 'ohayo-cap-connector';

	/**
	 * @param array<string, scalar> $context Extra key/values appended to the message.
	 */
	public function log( string $level, string $message, array $context = array() ): void {
		if ( $context ) {
			$message .= ' ' . wp_json_encode( $context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( $level, $message, array( 'source' => self::SOURCE ) );
			return;
		}

		error_log( sprintf( '[%s] %s: %s', self::SOURCE, $level, $message ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/** @param array<string, scalar> $context */
	public function info( string $message, array $context = array() ): void {
		$this->log( 'info', $message, $context );
	}

	/** @param array<string, scalar> $context */
	public function warning( string $message, array $context = array() ): void {
		$this->log( 'warning', $message, $context );
	}

	/** @param array<string, scalar> $context */
	public function error( string $message, array $context = array() ): void {
		$this->log( 'error', $message, $context );
	}
}
