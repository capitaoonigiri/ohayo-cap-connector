<?php
/**
 * Persistence and aggregates of the frontend logs (errors, accesses, metrics) for the Logs screen (DVB-741) and the
 * monitoring feed (DVB-743). Date filters are UTC `Y-m-d H:i:s` strings (inclusive start, exclusive end).
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Analytics;

defined( 'ABSPATH' ) || exit;

class LogsRepository {

	/** Columns a "top" breakdown may group by, per kind. */
	public const GROUPABLE = array(
		Schema::KIND_ACCESS => array( 'path', 'referrer', 'utm_source', 'utm_medium', 'utm_campaign', 'device', 'browser', 'os', 'country', 'status', 'bot' ),
		Schema::KIND_ERROR  => array( 'path', 'level', 'message' ),
		Schema::KIND_METRIC => array( 'name', 'rating', 'status' ),
	);

	private const COLUMNS = array( 'kind', 'level', 'signature', 'dedupe_key', 'message', 'stack', 'url', 'path', 'ua', 'referrer', 'utm_source', 'utm_medium', 'utm_campaign', 'device', 'browser', 'os', 'country', 'status', 'duration_ms', 'bot', 'name', 'value', 'rating', 'session_hash', 'first_seen', 'created_at' );

	/**
	 * Writes one entry. An error already seen the same day (same signature) only raises its count and last-seen time.
	 *
	 * @param array<string, mixed> $row Values from Sanitizer::log().
	 */
	public function insert( array $row ): bool {
		global $wpdb;
		$columns = array();
		$holders = array();
		$args    = array();
		foreach ( self::COLUMNS as $column ) {
			if ( ! array_key_exists( $column, $row ) ) {
				continue;
			}
			$columns[] = $column;
			if ( null === $row[ $column ] ) {
				$holders[] = 'NULL';
				continue;
			}
			$holders[] = is_int( $row[ $column ] ) ? '%d' : ( is_float( $row[ $column ] ) ? '%f' : '%s' );
			$args[]    = $row[ $column ];
		}
		$sql = 'INSERT INTO ' . Schema::logs_table() . ' (' . implode( ', ', $columns ) . ') VALUES (' . implode( ', ', $holders ) . ')';
		if ( isset( $row['dedupe_key'] ) ) {
			$sql .= ' ON DUPLICATE KEY UPDATE count = count + 1, created_at = GREATEST(created_at, VALUES(created_at)), first_seen = LEAST(first_seen, VALUES(first_seen))';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table, placeholders built above.
		return false !== $wpdb->query( $args ? $wpdb->prepare( $sql, $args ) : $sql );
	}

	/** @return array{error: int, access: int, metric: int} rows per kind (errors count every occurrence). */
	public function totals( string $from = '', string $to = '' ): array {
		$out = array_fill_keys( Schema::KINDS, 0 );
		foreach ( $this->select( 'kind, SUM(count) AS n', $from, $to, '', 'GROUP BY kind' ) as $row ) {
			$out[ (string) $row['kind'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Occurrences per local day for one kind (errors: summed counts).
	 *
	 * @return list<array{day: string, count: int}>
	 */
	public function per_day( string $kind, string $from, string $to ): array {
		$day = Range::day_sql( 'created_at' );
		$out = array();
		foreach ( $this->select( "{$day} AS day, SUM(count) AS n", $from, $to, $kind, 'GROUP BY day ORDER BY day ASC' ) as $row ) {
			$out[] = array( 'day' => (string) $row['day'], 'count' => (int) $row['n'] );
		}
		return $out;
	}

	/**
	 * The most frequent values of one column (top pages, referrers, browsers, statuses…).
	 *
	 * @return list<array{value: string, count: int}>
	 */
	public function top( string $kind, string $column, string $from, string $to, int $limit = 20 ): array {
		if ( ! in_array( $column, self::GROUPABLE[ $kind ] ?? array(), true ) ) {
			return array();
		}
		$out = array();
		foreach ( $this->select( "{$column} AS v, SUM(count) AS n", $from, $to, $kind, "GROUP BY {$column} ORDER BY n DESC, v ASC LIMIT " . max( 1, min( 200, $limit ) ) ) as $row ) {
			$out[] = array( 'value' => (string) $row['v'], 'count' => (int) $row['n'] );
		}
		return $out;
	}

	/**
	 * Errors grouped by signature across days: the Logs screen table (newest first).
	 *
	 * @param array{level?: string, search?: string} $filters Optional level and text search on message/path.
	 * @return list<array{signature: string, level: string, message: string, path: string, count: int, days: int, first_seen: string, last_seen: string}>
	 */
	public function errors( string $from, string $to, int $limit = 50, int $offset = 0, array $filters = array() ): array {
		$rows = $this->select_errors(
			'signature, MAX(level) AS level, MAX(message) AS message, MAX(path) AS path, SUM(count) AS n, COUNT(*) AS days, MIN(first_seen) AS first_seen, MAX(created_at) AS last_seen',
			$from,
			$to,
			$filters,
			'GROUP BY signature ORDER BY last_seen DESC, signature ASC LIMIT ' . max( 1, min( 200, $limit ) ) . ' OFFSET ' . max( 0, $offset )
		);
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'signature'  => (string) $row['signature'],
				'level'      => (string) $row['level'],
				'message'    => (string) $row['message'],
				'path'       => (string) $row['path'],
				'count'      => (int) $row['n'],
				'days'       => (int) $row['days'],
				'first_seen' => (string) $row['first_seen'],
				'last_seen'  => (string) $row['last_seen'],
			);
		}
		return $out;
	}

	/**
	 * Distinct errors (signatures) matching the filters: the pagination of the Logs screen.
	 *
	 * @param array{level?: string, search?: string} $filters
	 */
	public function count_errors( string $from, string $to, array $filters = array() ): int {
		$rows = $this->select_errors( 'COUNT(DISTINCT signature) AS n', $from, $to, $filters, '' );
		return (int) ( $rows[0]['n'] ?? 0 );
	}

	/**
	 * Totals of the Logs screen cards for a period: every occurrence, per level, and distinct errors.
	 *
	 * @return array{total: int, distinct: int, levels: array<string, int>}
	 */
	public function error_totals( string $from, string $to ): array {
		$out = array(
			'total'    => 0,
			'distinct' => 0,
			'levels'   => array_fill_keys( Sanitizer::LEVELS, 0 ),
		);
		// The level is part of the signature, so distinct signatures per level add up.
		foreach ( $this->select_errors( 'level, SUM(count) AS n, COUNT(DISTINCT signature) AS d', $from, $to, array(), 'GROUP BY level' ) as $row ) {
			$out['total']    += (int) $row['n'];
			$out['distinct'] += (int) $row['d'];
			if ( array_key_exists( (string) $row['level'], $out['levels'] ) ) {
				$out['levels'][ (string) $row['level'] ] = (int) $row['n'];
			}
		}
		return $out;
	}

	/**
	 * The most recent occurrence of each signature in the period: stack, URL and user agent for the expanded row.
	 *
	 * @param list<string> $signatures
	 * @return array<string, array{stack: string, url: string, ua: string, last_seen: string}>
	 */
	public function latest_samples( array $signatures, string $from = '', string $to = '' ): array {
		$signatures = array_values( array_unique( array_filter( array_map( 'strval', $signatures ) ) ) );
		if ( ! $signatures ) {
			return array();
		}
		global $wpdb;
		list( $where, $args ) = Range::where( $from, $to );
		$where .= ( '' === $where ? 'WHERE' : ' AND' ) . ' kind = %s AND signature IN (' . implode( ', ', array_fill( 0, count( $signatures ), '%s' ) ) . ')';
		$args   = array_merge( $args, array( Schema::KIND_ERROR ), $signatures );
		$sql    = 'SELECT signature, stack, url, ua, created_at FROM ' . Schema::logs_table() . " {$where} ORDER BY created_at DESC, id DESC";
		$out    = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table, placeholders built above.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ) as $row ) {
			$key = (string) $row['signature'];
			if ( isset( $out[ $key ] ) ) {
				continue;
			}
			$out[ $key ] = array(
				'stack'     => (string) $row['stack'],
				'url'       => (string) $row['url'],
				'ua'        => (string) $row['ua'],
				'last_seen' => (string) $row['created_at'],
			);
		}
		return $out;
	}

	/** Deletes error entries only (never accesses or metrics): all of them, or those last seen before `$before` (UTC). */
	public function clear_errors( string $before = '' ): int {
		return $this->prune( Schema::KIND_ERROR, '' === $before ? '9999-12-31 23:59:59' : $before );
	}

	/**
	 * Metric summaries per name: the Monitoramento tab (Web Vitals, API timings, reachability, uptime).
	 *
	 * @return list<array{name: string, count: int, avg: float, min: float, max: float, good: int, needs_improvement: int, poor: int, ok: int, fail: int, last_seen: string}>
	 */
	public function metrics( string $from, string $to ): array {
		$rows = $this->select(
			"name, COUNT(*) AS n, AVG(value) AS avg_v, MIN(value) AS min_v, MAX(value) AS max_v, SUM(rating = 'good') AS good, SUM(rating = 'needs-improvement') AS ni, SUM(rating = 'poor') AS poor, SUM(rating = 'ok') AS ok, SUM(rating = 'fail') AS fail, MAX(created_at) AS last_seen",
			$from,
			$to,
			Schema::KIND_METRIC,
			'GROUP BY name ORDER BY name ASC'
		);
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'name'              => (string) $row['name'],
				'count'             => (int) $row['n'],
				'avg'               => round( (float) $row['avg_v'], 3 ),
				'min'               => (float) $row['min_v'],
				'max'               => (float) $row['max_v'],
				'good'              => (int) $row['good'],
				'needs_improvement' => (int) $row['ni'],
				'poor'              => (int) $row['poor'],
				'ok'                => (int) $row['ok'],
				'fail'              => (int) $row['fail'],
				'last_seen'         => (string) $row['last_seen'],
			);
		}
		return $out;
	}

	/** @return list<array<string, mixed>> newest first, for the tables of the Logs screen. */
	public function recent( string $kind, int $limit = 50, int $offset = 0 ): array {
		$columns = array(
			Schema::KIND_ERROR  => 'id, level, signature, count, message, stack, url, path, ua, first_seen, created_at',
			Schema::KIND_ACCESS => 'id, path, referrer, utm_source, utm_medium, utm_campaign, device, browser, os, country, status, duration_ms, bot, created_at',
			Schema::KIND_METRIC => 'id, name, value, rating, status, duration_ms, url, path, created_at',
		)[ $kind ] ?? '';
		if ( '' === $columns ) {
			return array();
		}
		return $this->select( $columns, '', '', $kind, 'ORDER BY created_at DESC, id DESC LIMIT ' . max( 1, min( 500, $limit ) ) . ' OFFSET ' . max( 0, $offset ) );
	}

	/** Deletes entries of one kind last seen before `$before` (UTC), in chunks. */
	public function prune( string $kind, string $before, int $chunk = 5000 ): int {
		global $wpdb;
		$total = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table.
			$deleted = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Schema::logs_table() . ' WHERE kind = %s AND created_at < %s LIMIT %d', $kind, $before, $chunk ) );
			$total  += $deleted;
		} while ( $deleted === $chunk );
		return $total;
	}

	/**
	 * SELECT on error entries with the period, an optional level and an optional LIKE search on message or path.
	 *
	 * @param array{level?: string, search?: string} $filters
	 * @return list<array<string, string>>
	 */
	private function select_errors( string $columns, string $from, string $to, array $filters, string $tail ): array {
		global $wpdb;
		list( $where, $args ) = Range::where( $from, $to );
		$where .= ( '' === $where ? 'WHERE' : ' AND' ) . ' kind = %s';
		$args[] = Schema::KIND_ERROR;
		$level  = (string) ( $filters['level'] ?? '' );
		if ( in_array( $level, Sanitizer::LEVELS, true ) ) {
			$where .= ' AND level = %s';
			$args[] = $level;
		}
		$search = trim( (string) ( $filters['search'] ?? '' ) );
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= ' AND (message LIKE %s OR path LIKE %s)';
			$args[] = $like;
			$args[] = $like;
		}
		$sql = "SELECT {$columns} FROM " . Schema::logs_table() . " {$where} {$tail}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table, placeholders built above.
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
	}

	/** @return list<array<string, string>> */
	private function select( string $columns, string $from, string $to, string $kind, string $tail ): array {
		global $wpdb;
		list( $where, $args ) = Range::where( $from, $to );
		if ( '' !== $kind ) {
			$where .= ( '' === $where ? 'WHERE' : ' AND' ) . ' kind = %s';
			$args[] = $kind;
		}
		$sql = "SELECT {$columns} FROM " . Schema::logs_table() . " {$where} {$tail}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table, placeholders built above.
		return (array) $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A );
	}
}
