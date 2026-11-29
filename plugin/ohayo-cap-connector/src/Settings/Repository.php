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

	/** @return array<string, mixed> */
	public function all(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge( Schema::defaults(), is_array( $stored ) ? array_intersect_key( $stored, Schema::fields() ) : array() );
	}

	public function get( string $key ): mixed {
		return $this->all()[ $key ] ?? null;
	}

	/** @param array<string, mixed> $values Already validated values. */
	public function save( array $values ): void {
		update_option( self::OPTION, array_intersect_key( $values, Schema::fields() ), false );
	}
}
