<?php
/**
 * The sign-ups table: `{prefix}ohayo_signups`, created with dbDelta on activation and on upgrade, dropped on uninstall.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Signups;

defined( 'ABSPATH' ) || exit;

class Schema {

	/** Bump when the table definition changes: the next request runs dbDelta again. */
	public const DB_VERSION     = '1';
	public const VERSION_OPTION = 'ohayo_cap_signups_db_version';
	public const TYPES          = array( 'phone', 'email' );

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'ohayo_signups';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$collate = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			contact varchar(190) NOT NULL,
			type varchar(5) NOT NULL,
			source varchar(32) NOT NULL DEFAULT 'landing',
			status varchar(16) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY contact (contact),
			KEY type_created (type, created_at)
		) {$collate};"
		);
		update_option( self::VERSION_OPTION, self::DB_VERSION, true );
	}

	/** Cheap on every request: one autoloaded option. */
	public static function maybe_upgrade(): void {
		if ( get_option( self::VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function drop(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- table name is built from the prefix.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table() );
		delete_option( self::VERSION_OPTION );
	}
}
