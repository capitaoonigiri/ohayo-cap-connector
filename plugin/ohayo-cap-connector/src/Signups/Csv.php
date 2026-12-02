<?php
/**
 * CSV export of the sign-ups: UTF-8 with BOM (so Excel reads accents), comma separated, cells neutralised against
 * formula injection.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Signups;

defined( 'ABSPATH' ) || exit;

class Csv {

	public const HEADER = array( 'id', 'contato', 'tipo', 'origem', 'status', 'criado_em_utc' );

	/**
	 * A cell starting with = + - @ tab or CR is read as a formula by spreadsheets: prefix it with an apostrophe.
	 * A phone ("+5511...") is therefore exported as text ('+5511...), which is what it is.
	 */
	public static function cell( mixed $value ): string {
		$text = (string) $value;
		if ( '' !== $text && in_array( $text[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $text;
		}
		return $text;
	}

	/** @param array<int, array<string, mixed>> $rows */
	public static function build( array $rows ): string {
		$stream = fopen( 'php://temp', 'r+' );
		fputcsv( $stream, self::HEADER, ',', '"', '\\' );
		foreach ( $rows as $row ) {
			fputcsv(
				$stream,
				array_map( array( self::class, 'cell' ), array( $row['id'], $row['contact'], $row['type'], $row['source'], $row['status'], $row['created_at'] ) ),
				',',
				'"',
				'\\'
			);
		}
		rewind( $stream );
		$csv = (string) stream_get_contents( $stream );
		fclose( $stream );
		return "\xEF\xBB\xBF" . $csv;
	}
}
