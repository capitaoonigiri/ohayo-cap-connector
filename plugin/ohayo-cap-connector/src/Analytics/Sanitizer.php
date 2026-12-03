<?php
/**
 * Validation of what the landing sends to `events` and `logs`: every field has a type and a length limit, query
 * strings are cut from paths and URLs, a referrer is kept as its domain only, and anything that looks like an e-mail
 * address or a phone/document number is redacted from free text. Nothing here reads the request IP.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Analytics;

defined( 'ABSPATH' ) || exit;

class Sanitizer {

	/** Event types the landing sends (DVB-740). Extend with the `ohayo_cap_event_types` filter. */
	public const EVENT_TYPES = array( 'page_view', 'channel_view', 'click', 'cta_click', 'store_click', 'player', 'poll', 'signup', 'dead_click', 'rage_click' );

	public const LEVELS  = array( 'fatal', 'error', 'warning', 'info' );
	public const DEVICES = array( 'mobile', 'tablet', 'desktop', 'bot', 'other' );
	public const RATINGS = array( 'good', 'needs-improvement', 'poor', 'ok', 'fail' );

	/** `meta` limits: a flat object of a few scalars, never contact data. */
	public const META_MAX_KEYS  = 12;
	public const META_MAX_BYTES = 1024;
	public const META_BLOCKED   = array( 'email', 'e-mail', 'mail', 'phone', 'telefone', 'tel', 'whatsapp', 'contact', 'contato', 'name', 'nome', 'cpf', 'cnpj', 'rg', 'ip', 'address', 'endereco', 'password', 'senha', 'token', 'cookie' );

	/** An event time older than this, or in the future beyond the skew, is replaced by the arrival time. */
	public const MAX_AGE_SECONDS  = 86400;
	public const MAX_SKEW_SECONDS = 300;

	/** @return list<string> */
	public static function event_types(): array {
		return array_values( array_unique( (array) apply_filters( 'ohayo_cap_event_types', self::EVENT_TYPES ) ) );
	}

	/**
	 * @param mixed $input One decoded event.
	 * @return array{errors: array<string, string>, values: array<string, mixed>}
	 */
	public static function event( mixed $input, int $now ): array {
		if ( ! is_array( $input ) ) {
			return array( 'errors' => array( 'item' => 'must be an object' ), 'values' => array() );
		}
		$errors = array();
		$type   = is_string( $input['type'] ?? null ) ? strtolower( trim( $input['type'] ) ) : '';
		if ( ! in_array( $type, self::event_types(), true ) ) {
			$errors['type'] = 'unknown type';
		}
		$meta = self::meta( $input['meta'] ?? null );
		if ( null === $meta ) {
			$errors['meta'] = 'must be a flat object of up to ' . self::META_MAX_KEYS . ' scalar values';
		}
		return array(
			'errors' => $errors,
			'values' => array(
				'type'         => $type,
				'target'       => self::text( $input['target'] ?? '', 120 ),
				'channel'      => self::slug( $input['channel'] ?? '', 40 ),
				'path'         => self::path( $input['path'] ?? '' ),
				'session_hash' => self::session_hash( $input['session_id'] ?? '' ),
				'meta'         => ( null === $meta || array() === $meta ) ? null : (string) wp_json_encode( $meta ),
				'created_at'   => self::time( $input['ts'] ?? null, $now ),
			),
		);
	}

	/**
	 * @param mixed $input One decoded log entry. `kind` defaults to error.
	 * @return array{errors: array<string, string>, values: array<string, mixed>}
	 */
	public static function log( mixed $input, int $now ): array {
		if ( ! is_array( $input ) ) {
			return array( 'errors' => array( 'item' => 'must be an object' ), 'values' => array() );
		}
		$kind = is_string( $input['kind'] ?? null ) ? strtolower( trim( $input['kind'] ) ) : Schema::KIND_ERROR;
		if ( ! in_array( $kind, Schema::KINDS, true ) ) {
			return array( 'errors' => array( 'kind' => 'must be error, access or metric' ), 'values' => array() );
		}
		$time   = self::time( $input['ts'] ?? null, $now );
		$values = array(
			'kind'         => $kind,
			'path'         => self::path( $input['path'] ?? '' ),
			'session_hash' => self::session_hash( $input['session_id'] ?? '' ),
			'first_seen'   => $time,
			'created_at'   => $time,
		);
		$errors = array();

		if ( Schema::KIND_ERROR === $kind ) {
			$level = is_string( $input['level'] ?? null ) ? strtolower( trim( $input['level'] ) ) : 'error';
			$level = 'warn' === $level ? 'warning' : $level;
			if ( ! in_array( $level, self::LEVELS, true ) ) {
				$errors['level'] = 'must be fatal, error, warning or info';
			}
			$message = self::text( $input['message'] ?? '', 500 );
			if ( '' === $message ) {
				$errors['message'] = 'is required';
			}
			$stack = self::text( $input['stack'] ?? '', 4000, true );
			$url   = self::url( $input['url'] ?? '' );
			if ( '' === $values['path'] && '' !== $url ) {
				$values['path'] = self::path( (string) wp_parse_url( $url, PHP_URL_PATH ) );
			}
			// Same message, same top of the stack, same page: the same error.
			$frame                = trim( (string) strtok( $stack, "\n" ) );
			$values['signature']  = sha1( $level . '|' . $message . '|' . $frame . '|' . $values['path'] );
			$values['dedupe_key'] = sha1( $values['signature'] . '|' . substr( $time, 0, 10 ) );
			$values += array(
				'level'   => $level,
				'message' => $message,
				'stack'   => '' === $stack ? null : $stack,
				'url'     => $url,
				'ua'      => self::text( $input['ua'] ?? '', 255 ),
			);
			return array( 'errors' => $errors, 'values' => $values );
		}

		if ( Schema::KIND_ACCESS === $kind ) {
			if ( '' === $values['path'] ) {
				$errors['path'] = 'is required';
			}
			$device  = self::slug( $input['device'] ?? '', 16 );
			$country = strtoupper( self::text( $input['country'] ?? '', 2 ) );
			$status  = self::int( $input['status'] ?? 0, 0, 599 );
			$values += array(
				'referrer'     => self::domain( $input['referrer'] ?? '' ),
				'utm_source'   => self::slug( $input['utm_source'] ?? '', 60 ),
				'utm_medium'   => self::slug( $input['utm_medium'] ?? '', 60 ),
				'utm_campaign' => self::slug( $input['utm_campaign'] ?? '', 80 ),
				'device'       => in_array( $device, self::DEVICES, true ) ? $device : ( '' === $device ? '' : 'other' ),
				'browser'      => self::text( $input['browser'] ?? '', 40 ),
				'os'           => self::text( $input['os'] ?? '', 40 ),
				'country'      => preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '',
				'status'       => $status < 100 ? 0 : $status,
				'duration_ms'  => self::int( $input['duration_ms'] ?? 0, 0, 600000 ),
				'bot'          => ! empty( $input['bot'] ) ? 1 : 0,
			);
			return array( 'errors' => $errors, 'values' => $values );
		}

		// Metric: Web Vitals (LCP, CLS, INP…), API timings, WordPress reachability, uptime checks.
		$name = is_string( $input['name'] ?? null ) ? trim( $input['name'] ) : '';
		if ( ! preg_match( '#^[A-Za-z0-9_.:/-]{1,60}$#', $name ) ) {
			$errors['name'] = 'must be 1-60 letters, digits or _ . : / -';
		}
		$value = $input['value'] ?? null;
		if ( ! is_int( $value ) && ! is_float( $value ) || ! is_finite( (float) $value ) || abs( (float) $value ) > 1e12 ) {
			$errors['value'] = 'must be a finite number';
		}
		$rating  = is_string( $input['rating'] ?? null ) ? strtolower( trim( $input['rating'] ) ) : '';
		$status  = self::int( $input['status'] ?? 0, 0, 599 );
		$values += array(
			'name'        => $name,
			'value'       => is_numeric( $value ) ? (float) $value : null,
			'rating'      => in_array( $rating, self::RATINGS, true ) ? $rating : '',
			'status'      => $status < 100 ? 0 : $status,
			'duration_ms' => self::int( $input['duration_ms'] ?? 0, 0, 600000 ),
			'url'         => self::url( $input['url'] ?? '' ),
		);
		return array( 'errors' => $errors, 'values' => $values );
	}

	/**
	 * Plain text without tags or control characters, contact-like values redacted, cut to `$max` characters.
	 */
	public static function text( mixed $value, int $max, bool $multiline = false ): string {
		if ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = wp_strip_all_tags( $value, ! $multiline );
		$value = (string) preg_replace( $multiline ? '/[\x00-\x09\x0B-\x1F\x7F]+/u' : '/[\x00-\x1F\x7F]+/u', ' ', $value );
		return mb_substr( trim( self::redact( $value ) ), 0, $max );
	}

	/**
	 * E-mail addresses and numbers of 10+ digits, punctuated or not (phones with area code, CPF, cards, IPv4 addresses),
	 * become `[redacted]`. Dates (8 digits) and line:column pairs are kept.
	 */
	public static function redact( string $value ): string {
		$value = (string) preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[redacted]', $value );
		return (string) preg_replace_callback(
			'/\+?\d[\d\s().-]{8,}\d/',
			static fn ( array $m ): string => strlen( (string) preg_replace( '/\D/', '', $m[0] ) ) >= 10 ? '[redacted]' : $m[0],
			$value
		);
	}

	/** A path only: starts with `/`, no query string or fragment (they may carry personal data). */
	public static function path( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$path = trim( (string) strtok( strtok( trim( $value ), '?' ) ?: '', '#' ) );
		if ( '' === $path || '/' !== $path[0] || preg_match( '/[\x00-\x20\x7F]/', $path ) ) {
			return '';
		}
		return mb_substr( self::redact( $path ), 0, 190 );
	}

	/** An http(s) URL without query string, fragment or credentials. */
	public static function url( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$parts = wp_parse_url( trim( $value ) );
		if ( ! is_array( $parts ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) || empty( $parts['host'] ) ) {
			return '';
		}
		$url = strtolower( $parts['scheme'] ) . '://' . strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . self::path( $parts['path'] ?? '/' );
		return mb_substr( $url, 0, 255 );
	}

	/** The referrer's host name only ("google.com"), from a URL or a bare domain. */
	public static function domain( mixed $value ): string {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return '';
		}
		$value = trim( $value );
		$host  = str_contains( $value, '//' ) ? (string) wp_parse_url( $value, PHP_URL_HOST ) : (string) strtok( $value, '/' );
		$host  = preg_replace( '/^www\./', '', strtolower( $host ) );
		return preg_match( '/^[a-z0-9.-]{1,120}$/', (string) $host ) ? (string) $host : '';
	}

	/** Lower-case slug (letters, digits, `_ . -`); anything else is dropped. */
	public static function slug( mixed $value, int $max ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = strtolower( trim( self::redact( $value ) ) );
		$value = (string) preg_replace( '/[^a-z0-9_.-]+/', '-', $value );
		return substr( trim( $value, '-' ), 0, $max );
	}

	/** The landing's random session id, kept only as a keyed hash. */
	public static function session_hash( mixed $value ): string {
		if ( ! is_string( $value ) || ! preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $value ) ) {
			return '';
		}
		return substr( hash_hmac( 'sha256', $value, wp_salt( 'auth' ) ), 0, 32 );
	}

	/** UTC `Y-m-d H:i:s` from a Unix time in seconds or milliseconds or an ISO 8601 string, clamped around `$now`. */
	public static function time( mixed $value, int $now ): string {
		$seconds = null;
		if ( is_int( $value ) || is_float( $value ) ) {
			$seconds = (int) ( $value > 1e11 ? $value / 1000 : $value );
		} elseif ( is_string( $value ) && '' !== trim( $value ) ) {
			$parsed  = strtotime( trim( $value ) );
			$seconds = false === $parsed ? null : $parsed;
		}
		if ( null === $seconds || $seconds < $now - self::MAX_AGE_SECONDS || $seconds > $now + self::MAX_SKEW_SECONDS ) {
			$seconds = $now;
		}
		return gmdate( 'Y-m-d H:i:s', min( $seconds, $now ) );
	}

	private static function int( mixed $value, int $min, int $max ): int {
		if ( ! is_numeric( $value ) ) {
			return $min;
		}
		return max( $min, min( $max, (int) round( (float) $value ) ) );
	}

	/**
	 * @return array<string, string|int|float|bool>|null null when the shape is wrong; contact-like keys are dropped.
	 */
	private static function meta( mixed $value ): ?array {
		if ( null === $value || array() === $value ) {
			return array();
		}
		if ( ! is_array( $value ) || array_is_list( $value ) || count( $value ) > self::META_MAX_KEYS ) {
			return null;
		}
		$out = array();
		foreach ( $value as $key => $item ) {
			$key = strtolower( (string) $key );
			if ( ! preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $key ) ) {
				return null;
			}
			if ( in_array( $key, self::META_BLOCKED, true ) || in_array( str_replace( '_', '', $key ), self::META_BLOCKED, true ) ) {
				continue;
			}
			if ( is_bool( $item ) || is_int( $item ) || ( is_float( $item ) && is_finite( $item ) ) ) {
				$out[ $key ] = $item;
			} elseif ( is_string( $item ) ) {
				$out[ $key ] = self::text( $item, 120 );
			} elseif ( null !== $item ) {
				return null;
			}
		}
		return strlen( (string) wp_json_encode( $out ) ) > self::META_MAX_BYTES ? null : $out;
	}
}
