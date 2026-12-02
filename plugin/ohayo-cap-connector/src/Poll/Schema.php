<?php
/**
 * Poll answers table: `{prefix}ohayo_poll_answers`, created with dbDelta when the stored schema version is older.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Poll;

defined( 'ABSPATH' ) || exit;

class Schema {

	/** Bump when the table definition changes: dbDelta runs again on the next request. */
	public const VERSION        = '1';
	public const VERSION_OPTION = 'ohayo_cap_poll_db_version';

	public const ANSWER_YES = 'yes';
	public const ANSWER_NO  = 'no';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'ohayo_poll_answers';
	}

	/** Creates or upgrades the table when needed. Cheap when current: one autoloaded option. */
	public static function maybe_install(): void {
		if ( self::VERSION === get_option( self::VERSION_OPTION ) ) {
			return;
		}
		self::install();
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$collate = $wpdb->get_charset_collate();
		// One row per visitor (UNIQUE visitor_id). No IP address, no user agent: only a random id and a coarse place.
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				visitor_id char(36) NOT NULL,
				answer varchar(3) NOT NULL,
				country char(2) NOT NULL DEFAULT '',
				region varchar(80) NOT NULL DEFAULT '',
				city varchar(120) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				source varchar(40) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				UNIQUE KEY visitor_id (visitor_id),
				KEY created_at (created_at),
				KEY place (country, region, city)
			) {$collate};"
		);
		update_option( self::VERSION_OPTION, self::VERSION, true );
	}

	public static function drop(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from the prefix.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table() );
		delete_option( self::VERSION_OPTION );
	}
}
