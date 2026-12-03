<?php
/**
 * Assembles the `ohayo/v1` landing payload from the saved settings (docs/CONTRACT.md).
 *
 * Every section of the landing is served. A field nobody has changed serves its default (the site as it is today, see
 * Schema and Defaults), so a fresh install needs no setup. Images come from the media library, or from the plugin's own
 * folder while none is chosen.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Landing;

use OhayoCap\Core\Cache;
use OhayoCap\Settings\Repository;
use OhayoCap\Settings\Schema;

defined( 'ABSPATH' ) || exit;

class Service {

	public const VERSION        = 'ohayo/v1';
	public const UPDATED_OPTION = 'ohayo_cap_updated_at';
	public const CACHE_KEY      = 'landing';

	private Products $products;

	public function __construct(
		private readonly Repository $repository,
		private readonly Cache $cache,
		?Products $products = null
	) {
		$this->products = $products ?? new Products();
	}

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
		$s     = $this->repository->all();
		$store = '' !== $s['store_url'] ? (string) $s['store_url'] : (string) wc_get_page_permalink( 'shop' );

		$meta = array(
			'title'       => (string) $s['meta_title'],
			'description' => (string) $s['meta_description'],
		);
		$og   = Images::attachment( (int) $s['og_image_id'] );
		if ( $og ) {
			$meta['ogImage'] = $og;
		}

		return array(
			'version'      => self::VERSION,
			'updatedAt'    => get_option( self::UPDATED_OPTION, null ) ?: null,
			'settings'     => array(
				'storeUrl'      => $store,
				'playlistUrl'   => (string) $s['playlist_url'],
				'playerEnabled' => (bool) $s['player_enabled'],
				'instagramUrl'  => (string) $s['instagram_url'],
			),
			'meta'         => $meta,
			'ticker'       => array_values( (array) $s['ticker'] ),
			'splash'       => $this->splash( $s ),
			'hero'         => $this->hero( $s ),
			'drop'         => $this->drop( $s, $store ),
			'protagonista' => $this->protagonista( $s ),
			'trilha'       => $this->trilha( $s ),
			'galera'       => $this->galera( $s ),
			'event'        => $this->event( $s ),
			'signup'       => $this->signup( $s ),
			'sisterBrand'  => $this->sister_brand( $s, $store ),
			'header'       => $this->header( $s, $store ),
			'footer'       => $this->footer( $s, $store ),
			'storeNotice'  => $this->store_notice( $s ),
			'privacy'      => $this->privacy( $s ),
		);
	}

	/**
	 * The text of the site's /privacidade page (DVB-745): plain text with light formatting ("## " heading, "- " item,
	 * **bold**, blank line between paragraphs). An empty title, date or body serves its default (Repository).
	 *
	 * @param array<string, mixed> $s
	 * @return array{title: string, updatedAt: string, body: string}
	 */
	private function privacy( array $s ): array {
		return array(
			'title'     => (string) $s['privacy_title'],
			'updatedAt' => (string) $s['privacy_updated'],
			'body'      => (string) $s['privacy_body'],
		);
	}

	/**
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function splash( array $s ): array {
		$tiles = array();
		for ( $n = 1; $n <= 5; $n++ ) {
			$tile = Images::resolve( (int) $s[ "splash_tile_$n" ], "tile_$n" );
			if ( $tile ) {
				$tiles[] = $tile;
			}
		}
		return array(
			'greeting'   => (string) $s['splash_greeting'],
			'kicker'     => (string) $s['splash_kicker'],
			'title'      => (string) $s['splash_title'],
			'titleSize'  => (int) $s['splash_title_size'],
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
			'tiles'      => $tiles,
		);
	}

	/**
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function hero( array $s ): array {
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
		return $hero;
	}

	/**
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function drop( array $s, string $store ): array {
		$category = (string) $s['category'];
		$link     = '' !== $category ? get_term_link( $category, 'product_cat' ) : null;
		return array(
			'id'          => max( 1, (int) $s['drop_number'] ),
			'slug'        => sanitize_title( (string) $s['drop_name'] ) ?: 'drop',
			'number'      => (string) $s['drop_number'],
			'name'        => (string) $s['drop_name'],
			'heading'     => (string) $s['drop_heading'],
			'description' => (string) $s['drop_description'],
			'footNote'    => (string) $s['drop_foot_note'],
			'ctaLabel'    => (string) $s['drop_cta_label'],
			'url'         => is_string( $link ) && '' !== $link ? $link : $store,
			'products'    => $this->products->for_drop( $category, $store ),
		);
	}

	/**
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function protagonista( array $s ): array {
		$frames = array();
		foreach ( $this->photos( $s['protag_items'] ) as $i => $item ) {
			$frames[] = array(
				// Older lists may have no drawing: they take water, fire and wind in turn.
				'element' => in_array( $item['element'], Schema::ELEMENTS, true ) ? $item['element'] : Schema::ELEMENTS[ $i % 3 ],
				'image'   => $item['image'],
				'caption' => $item['caption'],
			);
		}
		return array(
			'title'  => (string) $s['protag_title'],
			'lead'   => (string) $s['protag_lead'],
			'frames' => $frames,
		);
	}

	/**
	 * A photo list as the payload needs it: each item with its image resolved (the chosen attachment, or the bundled photo
	 * of its slot) and a caption. An item whose attachment is gone and has no bundled photo is left out.
	 *
	 * @return array<int, array{image: array<string, mixed>, caption: string, element: string}>
	 */
	private function photos( mixed $items ): array {
		$out = array();
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$image   = Images::resolve( (int) ( $item['image'] ?? 0 ), (string) ( $item['slot'] ?? '' ) );
			$caption = trim( (string) ( $item['caption'] ?? '' ) );
			if ( $image && '' !== $caption ) {
				$out[] = array(
					'image'   => $image,
					'caption' => $caption,
					'element' => (string) ( $item['element'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function trilha( array $s ): array {
		return array(
			'title'     => (string) $s['trilha_title'],
			'heading'   => (string) $s['trilha_heading'],
			'body'      => (string) $s['trilha_body'],
			'sideLabel' => (string) $s['trilha_side_label'],
			'tracks'    => array_map(
				static fn ( array $track ): array => array(
					'title'       => (string) $track['title'],
					'artist'      => (string) $track['artist'],
					'durationSec' => isset( $track['durationSec'] ) && (int) $track['durationSec'] > 0 ? (int) $track['durationSec'] : null,
					'spotifyUrl'  => (string) ( $track['spotifyUrl'] ?? '' ),
				),
				array_values( (array) $s['trilha_tracks'] )
			),
		);
	}

	/**
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function galera( array $s ): array {
		$snaps = array_map(
			static fn ( array $item ): array => array(
				'image'   => $item['image'],
				'caption' => $item['caption'],
			),
			$this->photos( $s['galera_items'] )
		);
		return array(
			'title'    => (string) $s['galera_title'],
			'lead'     => (string) $s['galera_lead'],
			'snaps'    => $snaps,
			'hashtag'  => (string) $s['galera_hashtag'],
			'ugcText'  => (string) $s['galera_ugc_text'],
		);
	}

	/**
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function event( array $s ): array {
		$starts = null;
		if ( '' !== (string) $s['event_starts_at'] ) {
			$date   = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $s['event_starts_at'], new \DateTimeZone( 'America/Sao_Paulo' ) );
			$starts = $date ? $date->format( 'c' ) : null;
		}
		return array(
			'title'      => (string) $s['event_title'],
			'label'      => (string) $s['event_label'],
			'tag'        => (string) $s['event_tag'],
			'startsAt'   => $starts,
			'venue'      => (string) $s['event_venue'],
			'address'    => (string) $s['event_address'],
			'mapUrl'     => (string) $s['event_map_url'],
			'lineup'     => (string) $s['event_lineup'],
			'entry'      => (string) $s['event_entry'],
			'body'       => (string) $s['event_body'],
			'shareTitle' => (string) $s['event_share_title'],
			'shareText'  => (string) $s['event_share_text'],
		);
	}

	/**
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function signup( array $s ): array {
		return array(
			'title'          => (string) $s['signup_title'],
			'heading'        => (string) $s['signup_heading'],
			'body'           => (string) $s['signup_body'],
			'fieldLabel'     => (string) $s['signup_field_label'],
			'placeholder'    => (string) $s['signup_placeholder'],
			'submitLabel'    => (string) $s['signup_submit_label'],
			'privacyNote'    => (string) $s['signup_privacy_note'],
			'successHeading' => (string) $s['signup_success_heading'],
			'successBody'    => (string) $s['signup_success_body'],
		);
	}

	/**
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function sister_brand( array $s, string $store ): array {
		$photos = array_values( array_filter( array( Images::attachment( (int) $s['sister_photo_1'] ), Images::attachment( (int) $s['sister_photo_2'] ) ) ) );
		return array(
			'eyebrow'    => (string) $s['sister_eyebrow'],
			'logo'       => Images::resolve( (int) $s['sister_logo_id'], 'sister_logo' ),
			'title'      => (string) $s['sister_title'],
			'paragraphs' => array_values( (array) $s['sister_paragraphs'] ),
			'note'       => (string) $s['sister_note'],
			'cta'        => array(
				'label' => (string) $s['sister_cta_label'],
				'href'  => $store,
				'store' => true,
			),
			'images'     => $photos,
		);
	}

	/**
	 * The black header bar: its links and the store button label. The logo is fixed in the landing (the splash flies its
	 * logo into it) and the button goes to `settings.storeUrl`.
	 *
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function header( array $s, string $store ): array {
		return array(
			'nav'        => $this->links( $s['header_nav'], $s, $store ),
			'storeLabel' => (string) $s['header_store_label'],
		);
	}

	/**
	 * Links with the placeholders resolved: `@loja` is the store URL, `@instagram` the Instagram (`#galera` while empty).
	 *
	 * @param array<string, mixed> $s
	 * @return array<int, array{label: string, href: string, store: bool}>
	 */
	private function links( mixed $list, array $s, string $store ): array {
		$links = array();
		foreach ( is_array( $list ) ? $list : array() as $link ) {
			$href = (string) $link['href'];
			if ( '@loja' === $href ) {
				$href = $store;
			} elseif ( '@instagram' === $href ) {
				$href = '' !== $s['instagram_url'] ? (string) $s['instagram_url'] : '#galera';
			}
			$links[] = array(
				'label' => (string) $link['label'],
				'href'  => $href,
				'store' => ! empty( $link['store'] ),
			);
		}
		return $links;
	}

	/**
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function footer( array $s, string $store ): array {
		$links = $this->links( $s['footer_links'], $s, $store );
		return array(
			'sign'    => (string) $s['footer_sign'],
			'links'   => $links,
			'tagline' => (string) $s['footer_tagline'],
		);
	}

	/**
	 * @param array<string, mixed> $s
	 * @return array<string, mixed>
	 */
	private function store_notice( array $s ): array {
		return array(
			'kicker'     => (string) $s['notice_kicker'],
			'title'      => (string) $s['notice_title'],
			'items'      => array_values( (array) $s['notice_items'] ),
			'confirm'    => (string) $s['notice_confirm'],
			'cancel'     => (string) $s['notice_cancel'],
			'closeLabel' => (string) $s['notice_close_label'],
		);
	}
}
