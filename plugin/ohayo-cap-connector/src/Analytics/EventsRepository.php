<?php
/**
 * Persistence and aggregates of the analytics events, for the dashboard (DVB-742). Date filters are UTC
 * `Y-m-d H:i:s` strings (inclusive start, exclusive end); days are grouped in the site's time zone.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Analytics;

defined( 'ABSPATH' ) || exit;

class EventsRepository {

	/** The funnel the dashboard shows by default: a visit, a channel opened, a click to the store or a CTA, a lead. */
	public const DEFAULT_FUNNEL = array( 'page_view', 'channel_view', 'store_click', 'signup' );

	/**
	 * @param list<array<string, mixed>> $rows Rows from Sanitizer::event().
	 * @return int Rows written.
	 */
	public function insert_many( array $rows ): int {
		global $wpdb;
		if ( array() === $rows ) {
			return 0;
		}
		$holders = array();
		$args    = array();
		foreach ( $rows as $row ) {
			$holders[] = '(%s, %s, %s, %s, %s, ' . ( null === $row['meta'] ? 'NULL' : '%s' ) . ', %s)';
			array_push( $args, $row['type'], $row['target'], $row['channel'], $row['path'], $row['session_hash'] );
			if ( null !== $row['meta'] ) {
				$args[] = $row['meta'];
			}
			$args[] = $row['created_at'];
		}
		$sql = 'INSERT INTO ' . Schema::events_table() . ' (type, target, channel, path, session_hash, meta, created_at) VALUES ' . implode( ', ', $holders );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table, placeholders built above.
		return (int) $wpdb->query( $wpdb->prepare( $sql, $args ) );
	}

	/** @return array<string, int> type => count, most frequent first. */
	public function by_type( string $from, string $to ): array {
		$out = array();
		foreach ( $this->select( 'type, COUNT(*) AS n', $from, $to, '', 'GROUP BY type ORDER BY n DESC, type ASC' ) as $row ) {
			$out[ (string) $row['type'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Counts per local day, optionally for one type. Days without events are not returned.
	 *
	 * @return list<array{day: string, type: string, count: int}>
	 */
	public function per_day( string $from, string $to, string $type = '' ): array {
		$day = Range::day_sql( 'created_at' );
		$out = array();
		foreach ( $this->select( "{$day} AS day, type, COUNT(*) AS n", $from, $to, $type, 'GROUP BY day, type ORDER BY day ASC, type ASC' ) as $row ) {
			$out[] = array( 'day' => (string) $row['day'], 'type' => (string) $row['type'], 'count' => (int) $row['n'] );
		}
		return $out;
	}

	/**
	 * The most clicked/viewed targets (what people try to click), optionally for one type.
	 *
	 * @return list<array{type: string, target: string, count: int, sessions: int}>
	 */
	public function by_target( string $from, string $to, string $type = '', int $limit = 20 ): array {
		$out = array();
		foreach ( $this->select( 'type, target, COUNT(*) AS n, COUNT(DISTINCT NULLIF(session_hash, \'\')) AS s', $from, $to, $type, 'GROUP BY type, target ORDER BY n DESC, target ASC LIMIT ' . max( 1, min( 200, $limit ) ) ) as $row ) {
			$out[] = array( 'type' => (string) $row['type'], 'target' => (string) $row['target'], 'count' => (int) $row['n'], 'sessions' => (int) $row['s'] );
		}
		return $out;
	}

	/** @return list<array{channel: string, count: int}> channel views per channel. */
	public function by_channel( string $from, string $to, int $limit = 20 ): array {
		$out = array();
		foreach ( $this->select( 'channel, COUNT(*) AS n', $from, $to, 'channel_view', 'GROUP BY channel ORDER BY n DESC, channel ASC LIMIT ' . max( 1, min( 200, $limit ) ) ) as $row ) {
			$out[] = array( 'channel' => (string) $row['channel'], 'count' => (int) $row['n'] );
		}
		return $out;
	}

	/**
	 * Sessions that reached each step, each step counting only sessions that also had every earlier step (order of the
	 * events inside the session is not checked). Events without a session id are left out.
	 *
	 * @param list<string> $steps Event types, 2 to 6.
	 * @return list<array{step: string, sessions: int}>
	 */
	public function funnel( string $from, string $to, array $steps = self::DEFAULT_FUNNEL ): array {
		global $wpdb;
		$steps = array_values( array_intersect( $steps, Sanitizer::event_types() ) );
		if ( count( $steps ) < 1 ) {
			return array();
		}
		$steps = array_slice( $steps, 0, 6 );
		$flags = array();
		$sums  = array();
		$args  = array();
		foreach ( $steps as $i => $step ) {
			$flags[] = "MAX(type = %s) AS s{$i}";
			$args[]  = $step;
			$sums[]  = 'COALESCE(SUM(' . implode( ' AND ', array_map( static fn ( int $j ): string => "s{$j}", range( 0, $i ) ) ) . "), 0) AS f{$i}";
		}
		list( $where, $where_args ) = Range::where( $from, $to );
		$where .= ( '' === $where ? 'WHERE' : ' AND' ) . " session_hash <> ''";
		$sql    = 'SELECT ' . implode( ', ', $sums ) . ' FROM (SELECT ' . implode( ', ', $flags ) . ' FROM ' . Schema::events_table() . " {$where} GROUP BY session_hash) AS per_session";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table, placeholders built above.
		$row = (array) $wpdb->get_row( $wpdb->prepare( $sql, array_merge( $args, $where_args ) ), ARRAY_A );
		$out = array();
		foreach ( $steps as $i => $step ) {
			$out[] = array( 'step' => $step, 'sessions' => (int) ( $row[ "f{$i}" ] ?? 0 ) );
		}
		return $out;
	}

	/** @return list<array<string, mixed>> newest first. */
	public function recent( int $limit = 50, int $offset = 0, string $type = '' ): array {
		$rows = $this->select( 'id, type, target, channel, path, meta, created_at', '', '', $type, 'ORDER BY id DESC LIMIT ' . max( 1, min( 500, $limit ) ) . ' OFFSET ' . max( 0, $offset ) );
		foreach ( $rows as &$row ) {
			$row['id']   = (int) $row['id'];
			$row['meta'] = null === $row['meta'] ? null : json_decode( (string) $row['meta'], true );
		}
		return $rows;
	}

	public function count( string $from = '', string $to = '', string $type = '' ): int {
		$rows = $this->select( 'COUNT(*) AS n', $from, $to, $type, '' );
		return (int) ( $rows[0]['n'] ?? 0 );
	}

	/** Deletes events older than `$before` (UTC) in chunks, so a big backlog does not lock the table. */
	public function prune( string $before, int $chunk = 5000 ): int {
		global $wpdb;
		$total = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table.
			$deleted = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Schema::events_table() . ' WHERE created_at < %s LIMIT %d', $before, $chunk ) );
			$total  += $deleted;
		} while ( $deleted === $chunk );
		return $total;
	}

	/** @return list<array<string, string>> */
	private function select( string $columns, string $from, string $to, string $type, string $tail ): array {
		global $wpdb;
		list( $where, $args ) = Range::where( $from, $to );
		if ( '' !== $type ) {
			$where .= ( '' === $where ? 'WHERE' : ' AND' ) . ' type = %s';
			$args[] = $type;
		}
		$sql = "SELECT {$columns} FROM " . Schema::events_table() . " {$where} {$tail}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table, placeholders built above.
		return (array) $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A );
	}
}
