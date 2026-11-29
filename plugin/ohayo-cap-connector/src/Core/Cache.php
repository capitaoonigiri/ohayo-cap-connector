<?php
/**
 * Cache service: transients under a version counter, so one bump invalidates everything the plugin cached.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Core;

defined( 'ABSPATH' ) || exit;

class Cache {

	public const VERSION_OPTION = 'ohayo_cap_cache_version';
	public const DEFAULT_TTL    = 5 * MINUTE_IN_SECONDS;

	public function __construct( private readonly Logger $logger ) {}

	/** Flushes the cache whenever the settings option changes (the admin save path flushes explicitly too). */
	public function register_hooks(): void {
		add_action( 'update_option_ohayo_cap_settings', array( $this, 'flush' ) );
		add_action( 'add_option_ohayo_cap_settings', array( $this, 'flush' ) );
	}

	/** @return mixed|null null on a miss. */
	public function get( string $key ): mixed {
		$value = get_transient( $this->key( $key ) );
		return false === $value ? null : $value;
	}

	public function set( string $key, mixed $value, int $ttl = self::DEFAULT_TTL ): void {
		set_transient( $this->key( $key ), $value, $ttl );
	}

	public function delete( string $key ): void {
		delete_transient( $this->key( $key ) );
	}

	public function flush(): void {
		$version = $this->version() + 1;
		update_option( self::VERSION_OPTION, $version, false );
		$this->logger->info( 'Cache flushed', array( 'version' => $version ) );
	}

	public function version(): int {
		return (int) get_option( self::VERSION_OPTION, 1 );
	}

	private function key( string $key ): string {
		return sprintf( 'ohayo_cap_v%d_%s', $this->version(), $key );
	}
}
