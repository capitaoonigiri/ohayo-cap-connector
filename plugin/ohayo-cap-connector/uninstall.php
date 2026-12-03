<?php
/**
 * Removes the plugin's data when it is deleted from the admin.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'ohayo_cap_settings' );
delete_option( 'ohayo_cap_cache_version' );
delete_option( 'ohayo_cap_updated_at' );
delete_option( 'ohayo_cap_poll_db_version' );

// The sign-ups table (personal data) goes with the plugin.
require_once __DIR__ . '/src/Signups/Schema.php';
\OhayoCap\Signups\Schema::drop();

// Cached payloads are transients named ohayo_cap_v{cache version}_… and form drafts ohayo_cap_draft_{user}: the name
// carries a counter, so they are removed by prefix (a transient and its timeout are two rows).
global $wpdb;
$ohayo_cap_prefix = $wpdb->esc_like( '_transient_ohayo_cap_' ) . '%';
$ohayo_cap_timeout = $wpdb->esc_like( '_transient_timeout_ohayo_cap_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup on uninstall.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $ohayo_cap_prefix, $ohayo_cap_timeout ) );

// The poll answers table. uninstall.php runs without the plugin's autoloader, so the name is built here.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-off cleanup on uninstall.
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'ohayo_poll_answers' );

// Analytics events and frontend logs (DVB-739), their schema version and the retention job.
require_once __DIR__ . '/src/Analytics/Schema.php';
\OhayoCap\Analytics\Schema::drop();
wp_clear_scheduled_hook( 'ohayo_cap_analytics_prune' );
