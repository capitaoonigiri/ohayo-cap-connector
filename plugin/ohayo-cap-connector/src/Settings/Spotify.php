<?php
/**
 * Spotify links as an editor pastes them (DVB-746): a share link (`?si=…`, a `/intl-pt/` locale prefix, `/embed/`), a
 * `spotify:<kind>:<id>` URI or the "Incorporar" embed code (the iframe's `src` is used). Everything is stored as the
 * canonical `https://open.spotify.com/<kind>/<id>`, which the landing's `toSpotifyUri` (ohayo_frontend `src/lib/spotify.ts`)
 * accepts.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Settings;

defined( 'ABSPATH' ) || exit;

final class Spotify {

	/** What the landing's player can open. */
	public const KINDS = array( 'playlist', 'album', 'track', 'artist', 'episode', 'show' );

	public const HOST = 'open.spotify.com';

	/** Short links only redirect in a browser: the id is not in them. */
	private const SHORT_HOSTS = array( 'spotify.link', 'spotify.app.link' );

	/** The canonical `https://open.spotify.com/<kind>/<id>`, or null when the value is not a Spotify link we understand. */
	public static function normalize( string $value ): ?string {
		$parts = self::parse( $value );
		return null === $parts ? null : 'https://' . self::HOST . '/' . $parts[0] . '/' . $parts[1];
	}

	/** The embed player URL of a value (any accepted format), or null. */
	public static function embed_url( string $value ): ?string {
		$parts = self::parse( $value );
		return null === $parts ? null : 'https://' . self::HOST . '/embed/' . $parts[0] . '/' . $parts[1];
	}

	/** True for a `spotify.link/…` short link (it hides the id, so it cannot be stored). */
	public static function is_short_link( string $value ): bool {
		$value = self::unwrap( $value );
		if ( ! preg_match( '#^(https?://)?([^/?\#\s]+)#i', $value, $m ) ) {
			return false;
		}
		return in_array( strtolower( $m[2] ), self::SHORT_HOSTS, true );
	}

	/** Replaces each pasted `<iframe …>` (and its closing tag) by its `src`, so a line of text keeps the link. */
	public static function inline_embeds( string $text ): string {
		return (string) preg_replace_callback(
			'#<iframe\b[^>]*>(\s*</iframe\s*>)?#i',
			static fn ( array $m ): string => (string) self::iframe_src( $m[0] ),
			$text
		);
	}

	/**
	 * The pt-BR error for a value that is not accepted.
	 */
	public static function error( string $label, string $value ): string {
		if ( self::is_short_link( $value ) ) {
			/* translators: %s: field label. */
			return sprintf( __( '%s: links curtos (spotify.link) não funcionam aqui. Abra a playlist no Spotify e use "Compartilhar > Copiar link da playlist" ou "Incorporar playlist".', 'ohayo-cap-connector' ), $label );
		}
		/* translators: %s: field label. */
		return sprintf( __( '%s precisa ser um link do Spotify (https://open.spotify.com/playlist/…), um endereço spotify:playlist:… ou o código de "Incorporar" do Spotify.', 'ohayo-cap-connector' ), $label );
	}

	/** @return array{0: string, 1: string}|null [kind, id]. */
	private static function parse( string $value ): ?array {
		$value = self::unwrap( $value );
		if ( '' === $value ) {
			return null;
		}

		if ( preg_match( '/^spotify:([a-z]+):([A-Za-z0-9]+)$/', $value, $m ) ) {
			return in_array( $m[1], self::KINDS, true ) ? array( $m[1], $m[2] ) : null;
		}

		if ( preg_match( '#^open\.spotify\.com/#i', $value ) ) {
			$value = 'https://' . $value; // Pasted without the scheme.
		}
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) || self::HOST !== strtolower( (string) ( $parts['host'] ?? '' ) ) || isset( $parts['user'] ) ) {
			return null;
		}
		// The path is /<kind>/<id>, optionally behind a locale (/intl-pt/) or /embed/.
		$segments = array_values(
			array_filter(
				explode( '/', (string) ( $parts['path'] ?? '' ) ),
				static fn ( string $p ): bool => '' !== $p && 'embed' !== $p && ! str_starts_with( $p, 'intl-' )
			)
		);
		$kind     = $segments[0] ?? '';
		$id       = $segments[1] ?? '';
		if ( ! in_array( $kind, self::KINDS, true ) || 1 !== preg_match( '/^[A-Za-z0-9]+$/', $id ) ) {
			return null;
		}
		return array( $kind, $id );
	}

	/** The value itself, or the `src` of the embed code it contains. */
	private static function unwrap( string $value ): string {
		$value = trim( $value );
		if ( false !== stripos( $value, '<iframe' ) ) {
			return (string) self::iframe_src( $value );
		}
		return $value;
	}

	private static function iframe_src( string $html ): ?string {
		if ( ! preg_match( '#<iframe\b[^>]*?\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))#i', $html, $m ) ) {
			return null;
		}
		$src = '' !== ( $m[1] ?? '' ) ? $m[1] : ( '' !== ( $m[2] ?? '' ) ? $m[2] : ( $m[3] ?? '' ) );
		return trim( html_entity_decode( $src, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
