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

			case Schema::TYPE_NUMBER:
				$text = trim( (string) $raw );
				if ( '' === $text ) {
					/* translators: %s: field label. */
					return $required ? sprintf( __( '%s é obrigatório.', 'ohayo-cap-connector' ), $label ) : array( 0 );
				}
				$min = (int) $def['min'];
				if ( 1 !== preg_match( '/^\d{1,4}$/', $text ) || (int) $text < $min || ( $max && (int) $text > $max ) ) {
					/* translators: 1: field label, 2: minimum, 3: maximum. */
					return sprintf( __( '%1$s precisa ser um número inteiro entre %2$d e %3$d.', 'ohayo-cap-connector' ), $label, $min, $max );
				}
				return array( (int) $text );

			case Schema::TYPE_TEXT:
			case Schema::TYPE_TEXTAREA:
				$value = Schema::TYPE_TEXT === $def['type'] ? sanitize_text_field( (string) $raw ) : sanitize_textarea_field( (string) $raw );
				$value = trim( $value );
				if ( '' === $value ) {
					// `empty_is_default`: clearing the field is how the editor brings the default back (Repository serves it).
					/* translators: %s: field label. */
					return $required && empty( $def['empty_is_default'] ) ? sprintf( __( '%s é obrigatório.', 'ohayo-cap-connector' ), $label ) : array( '' );
				}
				if ( $max && mb_strlen( $value ) > $max ) {
					/* translators: 1: field label, 2: character limit. */
					return sprintf( __( '%1$s passa de %2$d caracteres.', 'ohayo-cap-connector' ), $label, $max );
				}
				if ( ! empty( $def['pattern'] ) && 1 !== preg_match( (string) $def['pattern'], $value ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s está num formato inválido (veja a dica do campo).', 'ohayo-cap-connector' ), $label );
				}
				if ( ! empty( $def['date'] ) ) {
					$date = \DateTimeImmutable::createFromFormat( '!' . $def['date'], $value );
					if ( false === $date || $date->format( (string) $def['date'] ) !== $value ) {
						/* translators: %s: field label. */
						return sprintf( __( '%s precisa ser uma data válida (aaaa-mm-dd).', 'ohayo-cap-connector' ), $label );
					}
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

			case Schema::TYPE_SPOTIFY:
				$value = trim( (string) $raw );
				if ( '' === $value ) {
					return $required ? sprintf( /* translators: %s: field label. */ __( '%s é obrigatório.', 'ohayo-cap-connector' ), $label ) : array( '' );
				}
				$url = Spotify::normalize( $value );
				return null === $url ? Spotify::error( $label, $value ) : array( $url );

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
				foreach ( $this->link_rows( $raw ) as $row ) {
					list( $text, $target, $store ) = $row;
					$href = in_array( strtolower( $target ), Schema::LINK_TOKENS, true ) ? strtolower( $target ) : ( str_starts_with( $target, '@' ) ? null : ( 0 === strpos( $target, '#' ) && strlen( $target ) > 1 ? sanitize_text_field( $target ) : $this->clean_url( $target ) ) );
					if ( '' === $text || null === $href ) {
						/* translators: %s: the rejected link. */
						return sprintf( __( 'Link inválido: "%s". Preencha o texto e o link (https://…, #âncora, @loja ou @instagram).', 'ohayo-cap-connector' ), trim( $text . ' | ' . $target, ' |' ) );
					}
					if ( $max && mb_strlen( $text ) > $max ) {
						/* translators: 1: field label, 2: character limit. */
						return sprintf( __( '%1$s: o texto de cada link tem no máximo %2$d caracteres.', 'ohayo-cap-connector' ), $label, $max );
					}
					$items[] = array(
						'label' => $text,
						'href'  => $href,
						'store' => $store,
					);
				}
				if ( array() === $items && $required ) {
					return array( array() ); // Every link deleted: saved empty, the list serves the plugin's links again (Repository).
				}
				return $this->check_items( $items, $def, $label, false ) ?? array( $items );

			case Schema::TYPE_PHOTOS:
				$items = array();
				foreach ( is_array( $raw ) ? array_values( $raw ) : array() as $index => $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$image   = absint( $row['image'] ?? 0 );
					$slot    = sanitize_key( (string) ( $row['slot'] ?? '' ) );
					$slot    = '' !== $slot && null !== Defaults::image( $slot ) ? $slot : '';
					$caption = trim( sanitize_text_field( (string) ( $row['caption'] ?? '' ) ) );
					$element = sanitize_key( (string) ( $row['element'] ?? '' ) );
					if ( 0 === $image && '' === $slot ) {
						continue; // A row without a photo (added and never filled): nothing to show.
					}
					if ( $image && ! wp_attachment_is_image( $image ) ) {
						/* translators: 1: field label, 2: photo number. */
						return sprintf( __( '%1$s: a foto %2$d não é uma imagem da biblioteca de mídia.', 'ohayo-cap-connector' ), $label, $index + 1 );
					}
					if ( '' === $caption ) {
						/* translators: 1: field label, 2: photo number. */
						return sprintf( __( '%1$s: a foto %2$d precisa de legenda.', 'ohayo-cap-connector' ), $label, $index + 1 );
					}
					if ( $max && mb_strlen( $caption ) > $max ) {
						/* translators: 1: field label, 2: character limit. */
						return sprintf( __( '%1$s: cada legenda tem no máximo %2$d caracteres.', 'ohayo-cap-connector' ), $label, $max );
					}
					if ( ! empty( $def['elements'] ) && ! in_array( $element, Schema::ELEMENTS, true ) ) {
						/* translators: 1: field label, 2: photo number. */
						return sprintf( __( '%1$s: escolha o desenho da foto %2$d (água, fogo ou vento).', 'ohayo-cap-connector' ), $label, $index + 1 );
					}
					$items[] = array(
						'image'   => $image,
						'slot'    => $slot,
						'caption' => $caption,
						'element' => ! empty( $def['elements'] ) ? $element : '',
					);
				}
				return $this->check_photos( $items, $def, $label ) ?? array( $items );

			case Schema::TYPE_CHIPS:
				$items = array();
				foreach ( $this->chip_rows( $raw ) as list( $text, $tone, $line ) ) {
					if ( '' === $text || ! in_array( $tone, Schema::TONES, true ) ) {
						/* translators: 1: the rejected chip, 2: the accepted tones. */
						return sprintf( __( 'Chip inválido: "%1$s". Escreva o texto e escolha um destes tons: %2$s.', 'ohayo-cap-connector' ), $line, implode( ', ', Schema::TONES ) );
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
				$min = (int) ( $def['min_items'] ?? 0 );
				$top = (int) ( $def['max_items'] ?? 0 );
				if ( count( $items ) < max( 1, $min ) || ( $top && count( $items ) > $top ) ) {
					/* translators: 1: field label, 2: minimum chips, 3: maximum chips. */
					return sprintf( __( '%1$s: use de %2$d a %3$d chips.', 'ohayo-cap-connector' ), $label, max( 1, $min ), $top );
				}
				return array( $items );

			case Schema::TYPE_DATETIME:
				$value = trim( (string) $raw );
				if ( '' === $value ) {
					return $required ? sprintf( /* translators: %s: field label. */ __( '%s é obrigatório.', 'ohayo-cap-connector' ), $label ) : array( '' );
				}
				$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', str_replace( ' ', 'T', substr( $value, 0, 16 ) ), new \DateTimeZone( 'America/Sao_Paulo' ) );
				if ( false === $date || $date->format( 'Y-m-d\TH:i' ) !== str_replace( ' ', 'T', substr( $value, 0, 16 ) ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s precisa ser uma data e hora válidas.', 'ohayo-cap-connector' ), $label );
				}
				return array( $date->format( 'Y-m-d\TH:i' ) );

			case Schema::TYPE_TRACKS:
				$items = array();
				// A pasted embed code becomes its link before the line is cleaned (cleaning strips tags).
				foreach ( $this->lines( Spotify::inline_embeds( $this->as_text( $raw ) ) ) as $line ) {
					$parts  = array_map( 'trim', explode( '|', $line, 4 ) );
					$title  = sanitize_text_field( $parts[0] );
					$artist = sanitize_text_field( $parts[1] ?? '' );
					if ( '' === $title || '' === $artist ) {
						/* translators: %s: the rejected line. */
						return sprintf( __( 'Faixa inválida: "%s". Use: Título | Artista | m:ss | link do Spotify (os dois últimos são opcionais).', 'ohayo-cap-connector' ), $line );
					}
					if ( $max && ( mb_strlen( $title ) > $max || mb_strlen( $artist ) > $max ) ) {
						/* translators: 1: field label, 2: character limit. */
						return sprintf( __( '%1$s: título e artista têm no máximo %2$d caracteres.', 'ohayo-cap-connector' ), $label, $max );
					}
					$seconds = $this->seconds( $parts[2] ?? '' );
					if ( false === $seconds ) {
						/* translators: %s: the rejected line. */
						return sprintf( __( 'Duração inválida em "%s". Use m:ss (de 0:01 a 60:00) ou deixe vazio.', 'ohayo-cap-connector' ), $line );
					}
					$link = trim( $parts[3] ?? '' );
					$url  = '' === $link ? '' : Spotify::normalize( $link );
					if ( null === $url ) {
						return Spotify::is_short_link( $link )
							/* translators: %s: the rejected line. */
							? sprintf( __( 'O link da faixa em "%s" é um link curto (spotify.link), que não funciona aqui. Abra a faixa no Spotify e use "Compartilhar > Copiar link da música".', 'ohayo-cap-connector' ), $line )
							/* translators: %s: the rejected line. */
							: sprintf( __( 'O link da faixa em "%s" precisa ser do Spotify: https://open.spotify.com/track/…, spotify:track:… ou o código de "Incorporar".', 'ohayo-cap-connector' ), $line );
					}
					$items[] = array(
						'title'       => $title,
						'artist'      => $artist,
						'durationSec' => $seconds,
						'spotifyUrl'  => $url,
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

	/**
	 * @param array<int, array<string, mixed>> $items
	 * @param array<string, mixed>             $def
	 */
	private function check_photos( array $items, array $def, string $label ): ?string {
		$min = max( 1, (int) ( $def['min_items'] ?? 0 ) );
		$max = (int) ( $def['max_items'] ?? 0 );
		if ( count( $items ) < $min && ! empty( $def['required'] ) ) {
			// Saved empty, the list serves the site's photos again (Repository), so an empty list is not an error.
			return array() === $items ? null : sprintf( /* translators: 1: field label, 2: minimum photos. */ __( '%1$s precisa de pelo menos %2$d fotos.', 'ohayo-cap-connector' ), $label, $min );
		}
		if ( $max && count( $items ) > $max ) {
			/* translators: 1: field label, 2: maximum photos. */
			return sprintf( __( '%1$s aceita no máximo %2$d fotos.', 'ohayo-cap-connector' ), $label, $max );
		}
		return null;
	}

	/**
	 * The link list as rows of [text, target, through the store notice]. The form posts one array per row (the list
	 * editor); a draft, a test or an older form may send text, one link per line: "Text | URL" plus an optional "| loja".
	 * Rows with neither text nor link (a row added and left empty) are skipped.
	 *
	 * @return array<int, array{0: string, 1: string, 2: bool}>
	 */
	private function link_rows( mixed $raw ): array {
		$rows = array();
		if ( is_array( $raw ) && ( array() === $raw || is_array( reset( $raw ) ) ) ) {
			foreach ( $raw as $row ) {
				$text   = trim( sanitize_text_field( (string) ( $row['label'] ?? '' ) ) );
				$target = trim( (string) ( $row['href'] ?? '' ) );
				if ( '' === $text && '' === $target ) {
					continue;
				}
				$rows[] = array( $text, $target, ! empty( $row['store'] ) );
			}
			return $rows;
		}
		foreach ( $this->lines( $this->as_text( $raw ) ) as $line ) {
			$parts  = array_map( 'trim', explode( '|', $line ) );
			$rows[] = array( sanitize_text_field( $parts[0] ), $parts[1] ?? '', isset( $parts[2] ) && 'loja' === strtolower( $parts[2] ) );
		}
		return $rows;
	}

	/**
	 * Chips as [text, tone, shown], from the form's rows (`[n][label|tone]`, DVB-736), the stored array (same shape) or
	 * the old text form, one "Texto | tom" per line. Rows left blank (added and never filled) are skipped.
	 *
	 * @return array<int, array{0: string, 1: string, 2: string}>
	 */
	private function chip_rows( mixed $raw ): array {
		$rows = array();
		if ( is_array( $raw ) && ( array() === $raw || is_array( reset( $raw ) ) ) ) {
			foreach ( $raw as $row ) {
				$text = trim( sanitize_text_field( (string) ( is_array( $row ) ? ( $row['label'] ?? '' ) : '' ) ) );
				$tone = strtolower( trim( (string) ( is_array( $row ) ? ( $row['tone'] ?? '' ) : '' ) ) );
				if ( '' === $text ) {
					continue;
				}
				$tone   = '' !== $tone ? $tone : 'default';
				$rows[] = array( $text, $tone, $text . ' | ' . $tone );
			}
			return $rows;
		}
		foreach ( $this->lines( $this->as_text( $raw ) ) as $line ) {
			$parts  = array_map( 'trim', explode( '|', $line, 2 ) );
			$rows[] = array( sanitize_text_field( $parts[0] ), strtolower( '' !== ( $parts[1] ?? '' ) ? $parts[1] : 'default' ), $line );
		}
		return $rows;
	}

	/** List values (stored defaults) come back as arrays; the form posts text. Both end up as one line per item. */
	private function as_text( mixed $raw ): string {
		if ( ! is_array( $raw ) ) {
			return (string) $raw;
		}
		$lines = array();
		foreach ( $raw as $item ) {
			if ( is_array( $item ) && isset( $item['title'], $item['artist'] ) ) {
				$lines[] = Schema::track_line( $item ); // A track.
				continue;
			}
			if ( is_array( $item ) && isset( $item['tone'] ) ) {
				$lines[] = trim( ( $item['label'] ?? '' ) . ' | ' . $item['tone'] ); // A chip.
				continue;
			}
			$lines[] = is_array( $item ) ? trim( ( $item['label'] ?? '' ) . ' | ' . ( $item['href'] ?? '' ) . ( ! empty( $item['store'] ) ? ' | loja' : '' ) ) : (string) $item;
		}
		return implode( "\n", $lines );
	}

	/** "3:21", "1:02:05" or plain seconds to seconds; null for empty; false when it is not a duration in 1-3600 s. */
	private function seconds( string $text ): int|false|null {
		$text = trim( $text );
		if ( '' === $text ) {
			return null;
		}
		if ( 1 === preg_match( '/^(\d{1,2}):([0-5]\d)$/', $text, $m ) ) {
			$total = (int) $m[1] * 60 + (int) $m[2];
		} elseif ( 1 === preg_match( '/^(\d):([0-5]\d):([0-5]\d)$/', $text, $m ) ) {
			$total = (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3];
		} elseif ( 1 === preg_match( '/^\d{1,4}$/', $text ) ) {
			$total = (int) $text;
		} else {
			return false;
		}
		return $total >= 1 && $total <= 3600 ? $total : false;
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
