<?php
/**
 * Persistence of the poll answers: insert (one row per visitor), totals, breakdown by place, recent answers.
 * Date filters are UTC `Y-m-d H:i:s` strings (inclusive start, exclusive end).
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Poll;

defined( 'ABSPATH' ) || exit;

class Repository {

	/**
	 * Inserts the answer unless this visitor already answered.
	 *
	 * @param array{visitor_id:string,answer:string,country:string,region:string,city:string,source:string} $row Validated row.
	 * @return bool True when a row was written, false for a duplicate visitor.
	 */
	public function insert( array $row ): bool {
		global $wpdb;
		$table = Schema::table();
		// INSERT IGNORE on the UNIQUE visitor_id: two parallel requests cannot both count.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		$affected = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$table} (visitor_id, answer, country, region, city, created_at, source) VALUES (%s, %s, %s, %s, %s, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$row['visitor_id'],
				$row['answer'],
				$row['country'],
				$row['region'],
				$row['city'],
				gmdate( 'Y-m-d H:i:s' ),
				$row['source']
			)
		);
		return 1 === (int) $affected;
	}

	/**
	 * @return array{yes:int,no:int,total:int}
	 */
	public function totals( string $from = '', string $to = '' ): array {
		global $wpdb;
		$table        = Schema::table();
		list($where, $args) = $this->where( $from, $to );
		$sql          = "SELECT answer, COUNT(*) AS n FROM {$table} {$where} GROUP BY answer"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- custom table, placeholders added by where().
		$rows         = $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A );
		$out          = array( 'yes' => 0, 'no' => 0, 'total' => 0 );
		foreach ( (array) $rows as $row ) {
			if ( isset( $out[ $row['answer'] ] ) ) {
				$out[ $row['answer'] ] = (int) $row['n'];
			}
		}
		$out['total'] = $out['yes'] + $out['no'];
		return $out;
	}

	/**
	 * Counts per place. `level` is `country`, `region` (country + region) or `city` (country + region + city).
	 * Empty places are grouped as one row with empty labels (shown as "sem localização" by the page).
	 *
	 * @return list<array{country:string,region:string,city:string,yes:int,no:int,total:int}>
	 */
	public function by_place( string $level, string $from = '', string $to = '', int $limit = 100 ): array {
		global $wpdb;
		$table  = Schema::table();
		$cols   = array( 'country' => array( 'country' ), 'region' => array( 'country', 'region' ), 'city' => array( 'country', 'region', 'city' ) )[ $level ] ?? array( 'country' );
		$select = implode( ', ', $cols );
		list($where, $args) = $this->where( $from, $to );
		$sql    = "SELECT {$select}, SUM(answer = 'yes') AS yes_n, SUM(answer = 'no') AS no_n, COUNT(*) AS n FROM {$table} {$where} GROUP BY {$select} ORDER BY n DESC, {$select} ASC LIMIT %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$args[] = $limit;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- custom table.
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		$out    = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'country' => (string) $row['country'],
				'region'  => (string) ( $row['region'] ?? '' ),
				'city'    => (string) ( $row['city'] ?? '' ),
				'yes'     => (int) $row['yes_n'],
				'no'      => (int) $row['no_n'],
				'total'   => (int) $row['n'],
			);
		}
		return $out;
	}

	/**
	 * Newest first.
	 *
	 * @return list<array<string,string>>
	 */
	public function recent( string $from = '', string $to = '', int $limit = 50 ): array {
		global $wpdb;
		$table  = Schema::table();
		list($where, $args) = $this->where( $from, $to );
		$sql    = "SELECT id, visitor_id, answer, country, region, city, created_at, source FROM {$table} {$where} ORDER BY created_at DESC, id DESC LIMIT %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$args[] = $limit;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- custom table.
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
	}

	/**
	 * @return array{0:string,1:list<string>} WHERE clause with placeholders and its arguments.
	 */
	private function where( string $from, string $to ): array {
		$parts = array();
		$args  = array();
		if ( '' !== $from ) {
			$parts[] = 'created_at >= %s';
			$args[]  = $from;
		}
		if ( '' !== $to ) {
			$parts[] = 'created_at < %s';
			$args[]  = $to;
		}
		return array( $parts ? 'WHERE ' . implode( ' AND ', $parts ) : '', $args );
	}
}
