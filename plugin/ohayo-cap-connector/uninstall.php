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
delete_transient( 'ohayo_cap_v1_payload' );
