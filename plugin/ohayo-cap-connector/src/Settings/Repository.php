<?php
/**
 * Persistence of the settings: one option row, merged over the schema defaults on read.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Settings;

defined( 'ABSPATH' ) || exit;

class Repository {

	public const OPTION = 'ohayo_cap_settings';

	/**
	 * What the landing reads: the defaults, overridden by what was saved. A required field that was saved empty falls
	 * back to its default: the landing needs a value there, and an older version of the plugin saved some of these
	 * lists empty (the footer links), which would have dropped the whole section to the static copy.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		$raw    = get_option( self::OPTION, array() );
		$stored = is_array( $raw ) ? array_intersect_key( $raw, Schema::fields() ) : array();
		// Before the single title field the headline was two fields (one per line): join them so a saved title survives.
		if ( is_array( $raw ) && ! isset( $stored['splash_title'] ) && ( isset( $raw['splash_title_1'] ) || isset( $raw['splash_title_2'] ) ) ) {
			$joined = trim( (string) ( $raw['splash_title_1'] ?? '' ) . ' ' . (string) ( $raw['splash_title_2'] ?? '' ) );
			if ( '' !== $joined ) {
				$stored['splash_title'] = $joined;
			}
		}
		if ( is_array( $raw ) ) {
			$stored = array_merge( $stored, self::migrate_photos( $raw, $stored ) );
		}
		foreach ( Schema::fields() as $id => $def ) {
			if ( $def['required'] && array_key_exists( $id, $stored ) && in_array( $stored[ $id ], array( '', array(), null ), true ) ) {
				unset( $stored[ $id ] );
			}
		}
		return array_merge( Schema::defaults(), $stored );
	}

	/**
	 * Before the photo lists (DVB-726) each photo was two fields: Modo protagonista had one image and caption per element
	 * (`protag_water_image`, `protag_water_caption`, …) and A galera eight slots (`galera_snap_N_image`, `…_caption`,
	 * slots 5 to 8 left out with an empty caption). A saved option that still has them becomes the list on read, so an
	 * edit made before the update survives it; the next save stores the list.
	 *
	 * @param array<string, mixed> $raw    The saved option.
	 * @param array<string, mixed> $stored What is already read from it.
	 * @return array<string, mixed> the migrated lists.
	 */
	private static function migrate_photos( array $raw, array $stored ): array {
		$out = array();
		if ( ! isset( $stored['protag_items'] ) && array() !== preg_grep( '/^protag_(water|fire|wind)_(image|caption)$/', array_keys( $raw ) ) ) {
			$items = array();
			foreach ( Schema::protag_default_items() as $item ) {
				$element = $item['element'];
				$caption = trim( (string) ( $raw[ "protag_{$element}_caption" ] ?? '' ) );
				$items[] = array_merge(
					$item,
					array(
						'image'   => absint( $raw[ "protag_{$element}_image" ] ?? 0 ),
						'caption' => '' !== $caption ? $caption : $item['caption'],
					)
				);
			}
			$out['protag_items'] = $items;
		}
		if ( ! isset( $stored['galera_items'] ) && array() !== preg_grep( '/^galera_snap_\d+_(image|caption)$/', array_keys( $raw ) ) ) {
			$items = array();
			foreach ( Schema::galera_default_items() as $i => $item ) {
				$n       = $i + 1;
				$caption = array_key_exists( "galera_snap_{$n}_caption", $raw ) ? trim( (string) $raw[ "galera_snap_{$n}_caption" ] ) : $item['caption'];
				if ( '' === $caption ) {
					continue; // An empty caption took the photo out of the carousel.
				}
				$items[] = array_merge(
					$item,
					array(
						'image'   => absint( $raw[ "galera_snap_{$n}_image" ] ?? 0 ),
						'caption' => $caption,
					)
				);
			}
			$out['galera_items'] = $items;
		}
		return $out;
	}

	public function get( string $key ): mixed {
		return $this->all()[ $key ] ?? null;
	}

	/** @param array<string, mixed> $values Already validated values. */
	public function save( array $values ): void {
		update_option( self::OPTION, array_intersect_key( $values, Schema::fields() ), false );
	}
}
