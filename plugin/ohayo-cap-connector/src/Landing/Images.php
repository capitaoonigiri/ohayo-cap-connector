<?php
/**
 * Turns an image setting into the contract's ContentImage: the attachment the editor chose, or, when none is chosen
 * (or it was deleted), the image bundled in the plugin for that place.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Landing;

use OhayoCap\Settings\Defaults;

defined( 'ABSPATH' ) || exit;

final class Images {

	/**
	 * @param int    $attachment_id The saved id, 0 when none.
	 * @param string $default_key   Key in Defaults::images(), '' for a place without a default image.
	 * @return array{src: string, alt: string, width: int, height: int}|null null when there is neither.
	 */
	public static function resolve( int $attachment_id, string $default_key = '' ): ?array {
		return self::attachment( $attachment_id ) ?? ( '' !== $default_key ? Defaults::image( $default_key ) : null );
	}

	/** @return array{src: string, alt: string, width: int, height: int}|null null when the attachment is gone. */
	public static function attachment( int $id, string $fallback_alt = '' ): ?array {
		if ( $id <= 0 ) {
			return null;
		}
		$src = wp_get_attachment_image_src( $id, 'large' );
		if ( ! $src || empty( $src[0] ) ) {
			return null;
		}
		$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		return array(
			'src'    => (string) $src[0],
			'alt'    => '' !== $alt ? $alt : $fallback_alt,
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
		);
	}
}
