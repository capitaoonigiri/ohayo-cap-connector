<?php
/**
 * Validates submitted settings against the schema and saves them (the cache flushes itself on the option hook).
 * Nothing is saved when any field is invalid (the admin shows every error at once).
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Settings;

use OhayoCap\Core\Logger;

defined( 'ABSPATH' ) || exit;

class Service {

	public function __construct(
		private readonly Repository $repository,
		private readonly Logger $logger
	) {}

	/**
	 * @param array<string, mixed> $input Raw submitted values (already unslashed), keyed by field id.
	 * @return array{values: array<string, mixed>, errors: array<string, string>}
	 */
	public function validate( array $input ): array {
		$values = array();
		$errors = array();

		foreach ( Schema::fields() as $id => $def ) {
			$raw    = $input[ $id ] ?? null;
			$result = $this->sanitize( $def, $raw );
			if ( is_string( $result ) ) {
				$errors[ $id ] = $result;
				$values[ $id ] = $raw;
				continue;
			}
			$values[ $id ] = $result[0];
		}

		return array(
			'values' => $values,
			'errors' => $errors,
		);
	}

	/**
	 * Validates and saves. Returns the errors (empty when saved).
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, string>
	 */
	public function save( array $input ): array {
		$result = $this->validate( $input );
		if ( $result['errors'] ) {
			$this->logger->warning( 'Settings rejected', array( 'fields' => implode( ',', array_keys( $result['errors'] ) ) ) );
			return $result['errors'];
		}

		$this->repository->save( $result['values'] );
		$this->logger->info( 'Settings saved', array( 'user' => get_current_user_id() ) );
		return array();
	}

	/**
	 * @param array<string, mixed> $def
	 * @return array{0: mixed}|string a one-item array with the clean value, or the error message.
	 */
	private function sanitize( array $def, mixed $raw ): array|string {
		$label    = (string) $def['label'];
		$required = (bool) $def['required'];
		$max      = (int) $def['max'];

		switch ( $def['type'] ) {
			case Schema::TYPE_BOOL:
				return array( ! empty( $raw ) );

			case Schema::TYPE_TEXT:
			case Schema::TYPE_TEXTAREA:
				$value = Schema::TYPE_TEXT === $def['type'] ? sanitize_text_field( (string) $raw ) : sanitize_textarea_field( (string) $raw );
				$value = trim( $value );
				if ( '' === $value ) {
					/* translators: %s: field label. */
					return $required ? sprintf( __( '%s é obrigatório.', 'ohayo-cap-connector' ), $label ) : array( '' );
				}
				if ( $max && mb_strlen( $value ) > $max ) {
					/* translators: 1: field label, 2: character limit. */
					return sprintf( __( '%1$s passa de %2$d caracteres.', 'ohayo-cap-connector' ), $label, $max );
				}
				return array( $value );

			case Schema::TYPE_URL:
				$value = trim( (string) $raw );
				if ( '' === $value ) {
					return array( '' );
				}
				$url = $this->clean_url( $value );
				if ( null === $url || ( ! empty( $def['host'] ) && wp_parse_url( $url, PHP_URL_HOST ) !== $def['host'] ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s precisa ser um endereço http(s) válido.', 'ohayo-cap-connector' ), $label );
				}
				return array( $url );

			case Schema::TYPE_LINES:
				$items = $this->lines( $this->as_text( $raw ) );
				return $this->check_items( $items, $def, $label, true ) ?? array( $items );

			case Schema::TYPE_ORIGINS:
				$items = array();
				foreach ( $this->lines( $this->as_text( $raw ) ) as $line ) {
					$origin = $this->clean_origin( $line );
					if ( null === $origin ) {
						/* translators: %s: the rejected value. */
						return sprintf( __( 'Origem inválida: "%s". Use só protocolo e domínio, como https://ohayo.com.br.', 'ohayo-cap-connector' ), $line );
					}
					$items[] = $origin;
				}
				return array( array_values( array_unique( $items ) ) );

			case Schema::TYPE_LINKS:
				$items = array();
				foreach ( $this->lines( $this->as_text( $raw ) ) as $line ) {
					$parts = array_map( 'trim', explode( '|', $line ) );
					$href  = $parts[1] ?? '';
					$href  = 0 === strpos( $href, '#' ) && strlen( $href ) > 1 ? sanitize_text_field( $href ) : $this->clean_url( $href );
					if ( '' === ( $parts[0] ?? '' ) || null === $href ) {
						/* translators: %s: the rejected line. */
						return sprintf( __( 'Link inválido: "%s". Use: Rótulo | URL.', 'ohayo-cap-connector' ), $line );
					}
					$items[] = array(
						'label' => sanitize_text_field( $parts[0] ),
						'href'  => $href,
						'store' => isset( $parts[2] ) && 'loja' === strtolower( $parts[2] ),
					);
				}
				return $this->check_items( $items, $def, $label, false ) ?? array( $items );

			case Schema::TYPE_CHIPS:
				$items = array();
				foreach ( $this->lines( $this->as_text( $raw ) ) as $line ) {
					$parts = array_map( 'trim', explode( '|', $line, 2 ) );
					$text  = sanitize_text_field( $parts[0] );
					$tone  = strtolower( '' !== ( $parts[1] ?? '' ) ? $parts[1] : 'default' );
					if ( '' === $text || ! in_array( $tone, Schema::TONES, true ) ) {
						/* translators: 1: the rejected line, 2: the accepted tones. */
						return sprintf( __( 'Chip inválido: "%1$s". Use: Texto | tom, com o tom sendo um destes: %2$s.', 'ohayo-cap-connector' ), $line, implode( ', ', Schema::TONES ) );
					}
					if ( $max && mb_strlen( $text ) > $max ) {
						/* translators: 1: field label, 2: character limit. */
						return sprintf( __( '%1$s: cada chip tem no máximo %2$d caracteres.', 'ohayo-cap-connector' ), $label, $max );
					}
					$items[] = array(
						'label' => $text,
						'tone'  => $tone,
					);
				}
				return $this->check_items( $items, $def, $label, false ) ?? array( $items );

			case Schema::TYPE_IMAGE:
				$id = absint( $raw );
				if ( $id && ! wp_attachment_is_image( $id ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s: escolha uma imagem da biblioteca de mídia.', 'ohayo-cap-connector' ), $label );
				}
				return array( $id );

			case Schema::TYPE_CATEGORY:
				$slug = sanitize_title( (string) $raw );
				if ( '' === $slug || ! term_exists( $slug, 'product_cat' ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s: escolha uma categoria que exista no WooCommerce.', 'ohayo-cap-connector' ), $label );
				}
				return array( $slug );
		}

		return array( $raw );
	}

	/**
	 * @param array<int, mixed>    $items
	 * @param array<string, mixed> $def
	 * @return string|null the error, or null when the list is fine.
	 */
	private function check_items( array $items, array $def, string $label, bool $strings ): ?string {
		$min = (int) ( $def['min_items'] ?? 0 );
		$max = (int) ( $def['max_items'] ?? 0 );
		if ( ( ! $items && $def['required'] ) || count( $items ) < $min ) {
			/* translators: 1: field label, 2: minimum items. */
			return sprintf( __( '%1$s precisa de pelo menos %2$d linhas.', 'ohayo-cap-connector' ), $label, max( 1, $min ) );
		}
		if ( $max && count( $items ) > $max ) {
			/* translators: 1: field label, 2: maximum items. */
			return sprintf( __( '%1$s aceita no máximo %2$d linhas.', 'ohayo-cap-connector' ), $label, $max );
		}
		if ( $strings && ! empty( $def['max'] ) ) {
			foreach ( $items as $item ) {
				if ( mb_strlen( (string) $item ) > (int) $def['max'] ) {
					/* translators: 1: field label, 2: character limit. */
					return sprintf( __( '%1$s: cada linha tem no máximo %2$d caracteres.', 'ohayo-cap-connector' ), $label, (int) $def['max'] );
				}
			}
		}
		return null;
	}

	/** List values (stored defaults) come back as arrays; the form posts text. Both end up as one line per item. */
	private function as_text( mixed $raw ): string {
		if ( ! is_array( $raw ) ) {
			return (string) $raw;
		}
		$lines = array();
		foreach ( $raw as $item ) {
			if ( is_array( $item ) && isset( $item['tone'] ) ) {
				$lines[] = trim( ( $item['label'] ?? '' ) . ' | ' . $item['tone'] ); // A chip.
				continue;
			}
			$lines[] = is_array( $item ) ? trim( ( $item['label'] ?? '' ) . ' | ' . ( $item['href'] ?? '' ) . ( ! empty( $item['store'] ) ? ' | loja' : '' ) ) : (string) $item;
		}
		return implode( "\n", $lines );
	}

	/** @return string[] trimmed, non-empty lines. */
	private function lines( string $text ): array {
		$lines = preg_split( '/\R/u', $text ) ?: array();
		return array_values( array_filter( array_map( static fn ( string $l ): string => trim( sanitize_text_field( $l ) ), $lines ), static fn ( string $l ): bool => '' !== $l ) );
	}

	private function clean_url( string $value ): ?string {
		$url    = esc_url_raw( $value, array( 'http', 'https' ) );
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		return '' !== $url && in_array( $scheme, array( 'http', 'https' ), true ) && wp_parse_url( $url, PHP_URL_HOST ) ? $url : null;
	}

	/** Accepts scheme://host[:port] only; returns it lower-cased, or null. */
	private function clean_origin( string $value ): ?string {
		$value = rtrim( strtolower( trim( $value ) ), '/' );
		$parts = wp_parse_url( $value );
		if ( ! $parts || empty( $parts['host'] ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) ) {
			return null;
		}
		if ( isset( $parts['path'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || isset( $parts['user'] ) ) {
			return null;
		}
		if ( ! $this->is_valid_host( $parts['host'] ) ) {
			return null;
		}
		return $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}

	/**
	 * wp_parse_url() only splits the string, so "bad host.example", "qa.example\other" and "*.example.com" all come
	 * back as a host (DVB-509 QA). A host is valid when it is an RFC 952/1123 hostname (this covers localhost, IPv4
	 * and punycode names) or an IPv6 literal in brackets. Wildcards are not part of the contract.
	 */
	private function is_valid_host( string $host ): bool {
		if ( str_starts_with( $host, '[' ) && str_ends_with( $host, ']' ) ) {
			return false !== filter_var( substr( $host, 1, -1 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 );
		}
		return false !== filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME );
	}
}
