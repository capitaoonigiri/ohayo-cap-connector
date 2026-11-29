<?php
/**
 * Bootstrap: wires the services together and guards the WooCommerce dependency.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap;

use OhayoCap\Admin\SettingsPage;
use OhayoCap\Core\Cache;
use OhayoCap\Core\Logger;
use OhayoCap\Settings\Repository;
use OhayoCap\Settings\Service;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** Capability needed to open and save the Ohayo page (administrators and shop managers). */
	public const CAPABILITY = 'manage_woocommerce';

	public static function boot(): void {
		load_plugin_textdomain( 'ohayo-cap-connector', false, dirname( plugin_basename( OHAYO_CAP_FILE ) ) . '/languages' );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( self::class, 'woocommerce_missing_notice' ) );
			return;
		}

		$logger     = new Logger();
		$cache      = new Cache( $logger );
		$repository = new Repository();
		$service    = new Service( $repository, $logger );

		$cache->register_hooks();
		( new SettingsPage( $service, $repository ) )->register_hooks();
	}

	public static function woocommerce_missing_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Ohayo CAP Connector precisa do WooCommerce ativo.', 'ohayo-cap-connector' ) . '</p></div>';
	}
}
