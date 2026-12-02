<?php
/**
 * Persistence of the sign-ups (custom table). Every query is prepared; contacts never reach a log.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Signups;

defined( 'ABSPATH' ) || exit;

class Repository {

	/** @return bool true when inserted, false when the contact was already there (or the insert failed). */
	public function insert( string $contact, string $type, string $source ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table.
		$rows = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . Schema::table() . ' (contact, type, source, status, created_at) VALUES (%s, %s, %s, %s, %s)',
				$contact,
				$type,
				$source,
				'active',
				gmdate( 'Y-m-d H:i:s' )
			)
		);
		return 1 === $rows;
	}

	public function exists( string $contact ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Schema::table() . ' WHERE contact = %s', $contact ) );
	}

	/**
	 * @param array{search?: string, type?: string} $filters
	 * @return array{0: string, 1: array<int, string>} WHERE clause and its arguments.
	 */
	private function where( array $filters ): array {
		global $wpdb;
		$sql  = ' WHERE 1=1';
		$args = array();
		if ( ! empty( $filters['type'] ) && in_array( $filters['type'], Schema::TYPES, true ) ) {
			$sql   .= ' AND type = %s';
			$args[] = $filters['type'];
		}
		if ( isset( $filters['search'] ) && '' !== $filters['search'] ) {
			$sql   .= ' AND contact LIKE %s';
			$args[] = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
		}
		return array( $sql, $args );
	}

	/** @param array{search?: string, type?: string} $filters */
	public function count( array $filters = array() ): int {
		global $wpdb;
		list( $where, $args ) = $this->where( $filters );
		$sql                  = 'SELECT COUNT(*) FROM ' . Schema::table() . $where;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( $args ? $wpdb->prepare( $sql, $args ) : $sql );
	}

	/**
	 * @param array{search?: string, type?: string} $filters
	 * @param int                                  $limit   0 means no limit (the CSV export).
	 * @return array<int, array<string, mixed>>
	 */
	public function find( array $filters, int $limit = 0, int $offset = 0 ): array {
		global $wpdb;
		list( $where, $args ) = $this->where( $filters );
		$sql                  = 'SELECT id, contact, type, source, status, created_at FROM ' . Schema::table() . $where . ' ORDER BY id DESC';
		if ( $limit > 0 ) {
			$sql   .= ' LIMIT %d OFFSET %d';
			$args[] = $limit;
			$args[] = max( 0, $offset );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return (array) $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A );
	}

	/** @return array{all: int, phone: int, email: int} */
	public function counts(): array {
		return array(
			'all'   => $this->count(),
			'phone' => $this->count( array( 'type' => 'phone' ) ),
			'email' => $this->count( array( 'type' => 'email' ) ),
		);
	}

	public function delete( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 1 === $wpdb->delete( Schema::table(), array( 'id' => $id ), array( '%d' ) );
	}
}
