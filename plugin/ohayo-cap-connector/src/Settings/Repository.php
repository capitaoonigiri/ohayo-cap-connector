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
		foreach ( Schema::fields() as $id => $def ) {
			if ( $def['required'] && array_key_exists( $id, $stored ) && in_array( $stored[ $id ], array( '', array(), null ), true ) ) {
				unset( $stored[ $id ] );
			}
		}
		return array_merge( Schema::defaults(), $stored );
	}

	public function get( string $key ): mixed {
		return $this->all()[ $key ] ?? null;
	}

	/** @param array<string, mixed> $values Already validated values. */
	public function save( array $values ): void {
		update_option( self::OPTION, array_intersect_key( $values, Schema::fields() ), false );
	}
}
