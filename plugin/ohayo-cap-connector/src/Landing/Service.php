<?php
/**
 * Assembles the `ohayo/v1` landing payload from the saved settings (docs/CONTRACT.md).
 *
 * Only sections the settings can fully back are served; the landing falls back to its static copy, section by
 * section, for the rest. Nothing is invented here: a missing section is left out, never half-filled.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Landing;

use OhayoCap\Core\Cache;
use OhayoCap\Settings\Repository;

defined( 'ABSPATH' ) || exit;

class Service {

	public const VERSION        = 'ohayo/v1';
	public const UPDATED_OPTION = 'ohayo_cap_updated_at';
	public const CACHE_KEY      = 'landing';

	public function __construct(
		private readonly Repository $repository,
		private readonly Cache $cache
	) {}

	/** Stamps `updatedAt` on every settings change, before the cache is rebuilt. */
	public function register_hooks(): void {
		add_action( 'update_option_' . Repository::OPTION, array( $this, 'stamp' ), 5 );
		add_action( 'add_option_' . Repository::OPTION, array( $this, 'stamp' ), 5 );
	}

	public function stamp(): void {
		update_option( self::UPDATED_OPTION, gmdate( 'c' ), false );
	}

	/**
	 * Payload and its ETag, served from the versioned cache when it is warm.
	 *
	 * @return array{payload: array<string, mixed>, etag: string}
	 */
	public function get(): array {
		$cached = $this->cache->get( self::CACHE_KEY );
		if ( is_array( $cached ) && isset( $cached['payload'], $cached['etag'] ) ) {
			return $cached;
		}

		$payload = $this->build();
		$entry   = array(
			'payload' => $payload,
			'etag'    => '"' . md5( (string) wp_json_encode( $payload ) ) . '"',
		);
		$this->cache->set( self::CACHE_KEY, $entry );
		return $entry;
	}

	/** @return array<string, mixed> */
	public function build(): array {
		$s = $this->repository->all();

		$meta = array(
			'title'       => (string) $s['meta_title'],
			'description' => (string) $s['meta_description'],
		);
		$og   = $this->image( (int) $s['og_image_id'] );
		if ( $og ) {
			$meta['ogImage'] = $og;
		}

		$hero = array(
			'kicker'     => (string) $s['hero_kicker'],
			'title'      => (string) $s['hero_title'],
			'figcaption' => (string) $s['hero_figcaption'],
			'heading'    => (string) $s['hero_heading'],
			'body'       => (string) $s['hero_body'],
			'ctaSignup'  => (string) $s['hero_cta_signup'],
			'ctaStore'   => (string) $s['hero_cta_store'],
		);
		if ( '' !== $s['cap_message_label'] && '' !== $s['cap_message_body'] ) {
			$hero['capMessage'] = array(
				'label' => (string) $s['cap_message_label'],
				'body'  => (string) $s['cap_message_body'],
			);
		}

		return array(
			'version'   => self::VERSION,
			'updatedAt' => get_option( self::UPDATED_OPTION, null ) ?: null,
			'settings'  => array(
				'storeUrl'      => '' !== $s['store_url'] ? (string) $s['store_url'] : (string) wc_get_page_permalink( 'shop' ),
				'playlistUrl'   => (string) $s['playlist_url'],
				'playerEnabled' => (bool) $s['player_enabled'],
				'instagramUrl'  => (string) $s['instagram_url'],
			),
			'meta'      => $meta,
			'ticker'    => array_values( (array) $s['ticker'] ),
			'splash'    => $this->splash( $s ),
			'hero'      => $hero,
		);
	}

	/**
	 * The splash texts. `tiles` (the five photos) and the legacy `ctaEnter` / `ctaStore` buttons are left out on purpose:
	 * the landing keeps its static photos, and it no longer renders those two buttons (the poll replaced them).
	 *
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function splash( array $s ): array {
		return array(
			'greeting'   => (string) $s['splash_greeting'],
			'kicker'     => (string) $s['splash_kicker'],
			'titleLines' => array( (string) $s['splash_title_1'], (string) $s['splash_title_2'] ),
			'sub'        => (string) $s['splash_sub'],
			'bubble'     => (string) $s['splash_bubble'],
			'poll'       => array(
				'question' => (string) $s['splash_poll_question'],
				'yes'      => (string) $s['splash_poll_yes'],
				'no'       => (string) $s['splash_poll_no'],
			),
			'tags'       => array_map(
				static fn ( array $chip ): array => array(
					'label' => (string) $chip['label'],
					'tone'  => (string) $chip['tone'],
				),
				array_values( (array) $s['splash_tags'] )
			),
		);
	}

	/** @return array{src: string, alt: string, width: int, height: int}|null null when the attachment is gone. */
	private function image( int $id ): ?array {
		if ( $id <= 0 ) {
			return null;
		}
		$src = wp_get_attachment_image_src( $id, 'large' );
		if ( ! $src || empty( $src[0] ) ) {
			return null;
		}
		return array(
			'src'    => (string) $src[0],
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
		);
	}
}
