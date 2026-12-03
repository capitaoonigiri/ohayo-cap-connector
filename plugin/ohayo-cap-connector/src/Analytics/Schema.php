<?php
/**
 * Analytics tables (DVB-739): `{prefix}ohayo_events` (page views, clicks, leads sent by the landing) and
 * `{prefix}ohayo_logs` (frontend entries of three kinds: error, access, metric). Created with dbDelta on activation and
 * whenever the stored schema version is older, dropped on uninstall. No IP address and no contact data in either table.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Analytics;

defined( 'ABSPATH' ) || exit;

class Schema {

	/** Bump when a table definition changes: dbDelta runs again on the next request. */
	public const VERSION        = '1';
	public const VERSION_OPTION = 'ohayo_cap_analytics_db_version';

	public const KIND_ERROR  = 'error';
	public const KIND_ACCESS = 'access';
	public const KIND_METRIC = 'metric';
	public const KINDS       = array( self::KIND_ERROR, self::KIND_ACCESS, self::KIND_METRIC );

	public static function events_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'ohayo_events';
	}

	public static function logs_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'ohayo_logs';
	}

	/** Cheap when current: one autoloaded option. */
	public static function maybe_install(): void {
		if ( self::VERSION === get_option( self::VERSION_OPTION ) ) {
			return;
		}
		self::install();
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$events  = self::events_table();
		$logs    = self::logs_table();
		$collate = $wpdb->get_charset_collate();

		// session_hash is an HMAC of the landing's random session id: it links the events of one visit for the funnel,
		// and cannot be turned back into the id. created_at is the event time (UTC), clamped to the time it arrived.
		dbDelta(
			"CREATE TABLE {$events} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				type varchar(24) NOT NULL,
				target varchar(120) NOT NULL DEFAULT '',
				channel varchar(40) NOT NULL DEFAULT '',
				path varchar(190) NOT NULL DEFAULT '',
				session_hash char(32) NOT NULL DEFAULT '',
				meta text NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY type_created (type, created_at),
				KEY created_at (created_at),
				KEY type_target (type, target(100)),
				KEY session_hash (session_hash)
			) {$collate};"
		);

		// One table for the three kinds of the Logs screen. Errors are de-duplicated per signature and day
		// (dedupe_key is UNIQUE, NULL for accesses and metrics) and carry a count; first_seen/created_at are the
		// first and last time that day.
		dbDelta(
			"CREATE TABLE {$logs} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				kind varchar(8) NOT NULL,
				level varchar(8) NOT NULL DEFAULT '',
				signature char(40) NOT NULL DEFAULT '',
				dedupe_key char(40) NULL DEFAULT NULL,
				count int(10) unsigned NOT NULL DEFAULT 1,
				message varchar(500) NOT NULL DEFAULT '',
				stack text NULL,
				url varchar(255) NOT NULL DEFAULT '',
				path varchar(190) NOT NULL DEFAULT '',
				ua varchar(255) NOT NULL DEFAULT '',
				referrer varchar(120) NOT NULL DEFAULT '',
				utm_source varchar(60) NOT NULL DEFAULT '',
				utm_medium varchar(60) NOT NULL DEFAULT '',
				utm_campaign varchar(80) NOT NULL DEFAULT '',
				device varchar(16) NOT NULL DEFAULT '',
				browser varchar(40) NOT NULL DEFAULT '',
				os varchar(40) NOT NULL DEFAULT '',
				country char(2) NOT NULL DEFAULT '',
				status smallint(5) unsigned NOT NULL DEFAULT 0,
				duration_ms int(10) unsigned NOT NULL DEFAULT 0,
				bot tinyint(1) unsigned NOT NULL DEFAULT 0,
				name varchar(60) NOT NULL DEFAULT '',
				value double NULL DEFAULT NULL,
				rating varchar(20) NOT NULL DEFAULT '',
				session_hash char(32) NOT NULL DEFAULT '',
				first_seen datetime NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY dedupe_key (dedupe_key),
				KEY kind_created (kind, created_at),
				KEY kind_name (kind, name, created_at),
				KEY signature (signature)
			) {$collate};"
		);
		update_option( self::VERSION_OPTION, self::VERSION, true );
	}

	public static function drop(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- table names are built from the prefix.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::events_table() . ', ' . self::logs_table() );
		delete_option( self::VERSION_OPTION );
	}
}
