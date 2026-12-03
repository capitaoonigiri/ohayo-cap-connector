<?php
/**
 * Plugin Name:       Ohayo CAP Connector
 * Description:       Lets the CAP team edit the content of the Ohayo landing page (texts, images, links, product category, allowed origin) and serves it to the landing.
 * Version:           0.3.0
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Requires Plugins:  woocommerce
 * Author:            DevButter
 * Text Domain:       ohayo-cap-connector
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

define( 'OHAYO_CAP_VERSION', '0.3.0' );
define( 'OHAYO_CAP_FILE', __FILE__ );
define( 'OHAYO_CAP_DIR', plugin_dir_path( __FILE__ ) );
define( 'OHAYO_CAP_URL', plugin_dir_url( __FILE__ ) );

// PSR-4 style autoloader: OhayoCap\Core\Logger => src/Core/Logger.php.
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'OhayoCap\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$path = OHAYO_CAP_DIR . 'src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

register_activation_hook( __FILE__, array( \OhayoCap\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \OhayoCap\Plugin::class, 'deactivate' ) );
add_action( 'plugins_loaded', array( \OhayoCap\Plugin::class, 'boot' ) );
