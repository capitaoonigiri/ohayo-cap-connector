<?php
/**
 * Ingest of analytics events and frontend logs: batch limits, per-item validation, a global rate limit per minute,
 * and the daily retention clean-up (WP-Cron). Retention days are settings of the "Loja e ajustes" tab.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Analytics;

use OhayoCap\Core\Logger;
use OhayoCap\Settings\Repository as SettingsRepository;

defined( 'ABSPATH' ) || exit;

class Service {

	public const MAX_BODY_BYTES = 65536;
	public const MAX_BATCH      = 50;

	/**
	 * Requests per minute per endpoint, for all callers together (the landing's server is the only caller, so a
	 * per-IP limit would mean nothing). Filter `ohayo_cap_analytics_rate_limit` to change it.
	 */
	public const RATE_LIMIT = 600;

	public const CRON_HOOK = 'ohayo_cap_analytics_prune';

	/** Retention defaults in days: accesses are the largest, so they are kept the shortest. */
	public const RETENTION = array(
		'events' => array( 'setting' => 'retention_events_days', 'default' => 180 ),
		'error'  => array( 'setting' => 'retention_errors_days', 'default' => 90 ),
		'access' => array( 'setting' => 'retention_access_days', 'default' => 30 ),
		'metric' => array( 'setting' => 'retention_metrics_days', 'default' => 60 ),
	);

	public function __construct(
		private readonly EventsRepository $events,
		private readonly LogsRepository $logs,
		private readonly SettingsRepository $settings,
		private readonly Logger $logger
	) {}

	public function register_hooks(): void {
		add_action( self::CRON_HOOK, array( $this, 'prune' ) );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			self::schedule();
		}
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * The batch inside a body: `{"items": [...]}`, `{"events"|"logs": [...]}`, a JSON array, or one object.
	 *
	 * @param mixed $body Decoded JSON.
	 * @return list<mixed>|null null when the body is not a batch of up to MAX_BATCH items.
	 */
	public static function items( mixed $body, string $key ): ?array {
		if ( ! is_array( $body ) || array() === $body ) {
			return null;
		}
		if ( array_is_list( $body ) ) {
			$items = $body;
		} elseif ( isset( $body['items'] ) || isset( $body[ $key ] ) ) {
			$items = $body['items'] ?? $body[ $key ];
		} else {
			$items = array( $body );
		}
		if ( ! is_array( $items ) || ! array_is_list( $items ) || array() === $items || count( $items ) > self::MAX_BATCH ) {
			return null;
		}
		return $items;
	}

	/**
	 * @param list<mixed> $items
	 * @return array{accepted: int, rejected: int, errors: array<int, array<string, string>>}
	 */
	public function ingest_events( array $items ): array {
		$now    = time();
		$rows   = array();
		$errors = array();
		foreach ( $items as $i => $item ) {
			$result = Sanitizer::event( $item, $now );
			if ( $result['errors'] ) {
				$errors[ $i ] = $result['errors'];
				continue;
			}
			$rows[] = $result['values'];
		}
		$written = $this->events->insert_many( $rows );
		if ( $written !== count( $rows ) ) {
			$this->logger->error( 'Analytics events could not be stored', array( 'expected' => count( $rows ), 'written' => $written ) );
		}
		return array( 'accepted' => $written, 'rejected' => count( $errors ), 'errors' => $errors );
	}

	/**
	 * @param list<mixed> $items
	 * @return array{accepted: int, rejected: int, errors: array<int, array<string, string>>}
	 */
	public function ingest_logs( array $items ): array {
		$now      = time();
		$accepted = 0;
		$errors   = array();
		foreach ( $items as $i => $item ) {
			$result = Sanitizer::log( $item, $now );
			if ( $result['errors'] ) {
				$errors[ $i ] = $result['errors'];
				continue;
			}
			if ( $this->logs->insert( $result['values'] ) ) {
				++$accepted;
			} else {
				$errors[ $i ] = array( 'item' => 'could not be stored' );
			}
		}
		if ( count( $items ) - count( $errors ) !== $accepted ) {
			$this->logger->error( 'Frontend logs could not be stored' );
		}
		return array( 'accepted' => $accepted, 'rejected' => count( $errors ), 'errors' => $errors );
	}

	/**
	 * Counts this request against the per-minute budget of the endpoint.
	 *
	 * @return bool false when the budget of the current minute is used up.
	 */
	public function allow( string $endpoint ): bool {
		$limit = (int) apply_filters( 'ohayo_cap_analytics_rate_limit', self::RATE_LIMIT, $endpoint );
		if ( $limit <= 0 ) {
			return true;
		}
		$key   = 'ohayo_cap_rl_' . $endpoint . '_' . gmdate( 'YmdHi' );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}

	/** Retention in days for `events`, `error`, `access` or `metric` (setting, else the default; at least one day). */
	public function retention_days( string $what ): int {
		$def  = self::RETENTION[ $what ];
		$days = (int) $this->settings->get( $def['setting'] );
		return max( 1, $days > 0 ? $days : (int) $def['default'] );
	}

	/**
	 * The cron job: deletes what is older than its retention.
	 *
	 * @return array<string, int> rows deleted per table/kind.
	 */
	public function prune( ?int $now = null ): array {
		$now     = $now ?? time();
		$cutoff  = fn ( string $what ): string => gmdate( 'Y-m-d H:i:s', $now - $this->retention_days( $what ) * DAY_IN_SECONDS );
		$deleted = array( 'events' => $this->events->prune( $cutoff( 'events' ) ) );
		foreach ( Schema::KINDS as $kind ) {
			$deleted[ $kind ] = $this->logs->prune( $kind, $cutoff( $kind ) );
		}
		$this->logger->info( 'Analytics retention ran', $deleted );
		return $deleted;
	}
}
