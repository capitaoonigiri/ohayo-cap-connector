<?php
/**
 * Date ranges of the analytics reads: local days (the site's time zone) in, UTC `Y-m-d H:i:s` bounds out.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Analytics;

defined( 'ABSPATH' ) || exit;

final class Range {

	public const DEFAULT_DAYS = 30;
	public const MAX_DAYS     = 731;

	/**
	 * `from` and `to` are local days (`Y-m-d`, both included). Missing or invalid: the last 30 days up to today.
	 *
	 * @return array{from: string, to: string, from_day: string, to_day: string} UTC bounds (to is exclusive) and the days.
	 */
	public static function parse( string $from = '', string $to = '' ): array {
		$zone  = wp_timezone();
		$today = new \DateTimeImmutable( 'today', $zone );
		$end   = self::day( $to, $zone ) ?? $today;
		$start = self::day( $from, $zone ) ?? $end->modify( '-' . ( self::DEFAULT_DAYS - 1 ) . ' days' );
		if ( $start > $end ) {
			list( $start, $end ) = array( $end, $start );
		}
		if ( $start->diff( $end )->days >= self::MAX_DAYS ) {
			$start = $end->modify( '-' . ( self::MAX_DAYS - 1 ) . ' days' );
		}
		$utc = new \DateTimeZone( 'UTC' );
		return array(
			'from'     => $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'to'       => $end->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'from_day' => $start->format( 'Y-m-d' ),
			'to_day'   => $end->format( 'Y-m-d' ),
		);
	}

	/** @return array{0: string, 1: list<string>} WHERE clause on created_at with placeholders, and its arguments. */
	public static function where( string $from, string $to ): array {
		$parts = array();
		$args  = array();
		if ( '' !== $from ) {
			$parts[] = 'created_at >= %s';
			$args[]  = $from;
		}
		if ( '' !== $to ) {
			$parts[] = 'created_at < %s';
			$args[]  = $to;
		}
		return array( $parts ? 'WHERE ' . implode( ' AND ', $parts ) : '', $args );
	}

	/** SQL for the local day of a UTC datetime column (the site's current UTC offset; no time zone tables needed). */
	public static function day_sql( string $column ): string {
		$offset = (int) wp_timezone()->getOffset( new \DateTimeImmutable( 'now' ) );
		return "DATE(DATE_ADD({$column}, INTERVAL {$offset} SECOND))";
	}

	private static function day( string $value, \DateTimeZone $zone ): ?\DateTimeImmutable {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return null;
		}
		$day = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $zone );
		return ( false === $day || $day->format( 'Y-m-d' ) !== $value ) ? null : $day;
	}
}
