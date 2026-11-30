<?php
/**
 * Ohayo branding in wp-admin: the menu icon, and the logo in the plugin's row on the Plugins page.
 * The artwork is the O with the face on its own white plate (`assets/icon.svg`), the way the landing always shows the
 * logo on a white ground, so it reads on the dark admin menu.
 *
 * The Plugins page runs every description through kses after the `all_plugins` filter, which strips an `<img>`, so the
 * row logo is drawn with CSS (a `::before` on that row's description) instead.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Admin;

defined( 'ABSPATH' ) || exit;

class Branding {

	public const MENU_ICON = 'icon.svg';
	public const WORDMARK  = 'logo-wordmark.svg';

	public static function asset_url( string $file ): string {
		return OHAYO_CAP_URL . 'assets/' . $file;
	}

	/**
	 * Cache-buster for an asset: the plugin version plus the file's modification time. A fixed version string made
	 * browsers keep serving an old admin.js after an update (the page sketch and the page map silently did nothing).
	 */
	public static function asset_version( string $file ): string {
		$path  = OHAYO_CAP_DIR . 'assets/' . $file;
		$mtime = is_readable( $path ) ? filemtime( $path ) : false;
		return $mtime ? OHAYO_CAP_VERSION . '.' . $mtime : OHAYO_CAP_VERSION;
	}

	public function register_hooks(): void {
		add_action( 'admin_head', array( $this, 'print_css' ) );
	}

	public function print_css(): void {
		$css = $this->menu_css();
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) {
			$css .= $this->plugin_row_css();
		}
		echo '<style id="ohayo-cap-branding">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS, the URL is escaped below.
	}

	/**
	 * Core dims image menu icons to 60% and pads them for a dashicon grid. The logo is a full-colour plate, so it
	 * keeps full opacity and its own padding.
	 */
	public function menu_css(): string {
		return '#adminmenu .toplevel_page_ohayo-cap div.wp-menu-image img{opacity:1;padding:6px 0 0;width:20px;height:20px;border-radius:4px}';
	}

	/** The logo in front of the description, in this plugin's row only. */
	public function plugin_row_css(): string {
		return sprintf(
			'tr[data-plugin="%s"] .plugin-description::before{content:"";float:left;width:48px;height:48px;margin:2px 12px 4px 0;border-radius:10px;background:url("%s") center/cover no-repeat}',
			esc_attr( plugin_basename( OHAYO_CAP_FILE ) ),
			esc_url( self::asset_url( self::MENU_ICON ) )
		);
	}
}
