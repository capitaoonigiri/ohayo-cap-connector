<?php
/**
 * The cards of the Drop showcase: the published products of the configured WooCommerce category (the real flow), or the
 * eight example cards the landing shows today while the category has none.
 *
 * Highlights rule (docs/cms/SPEC.md §4.6): published, not hidden from the catalog, the ones marked with the star first
 * (when none is marked, all of them), in the shop's own order (`menu_order`, then date), at most 8.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Landing;

use OhayoCap\Settings\Defaults;
use WC_Product;

defined( 'ABSPATH' ) || exit;

final class Products {

	public const LIMIT = 8;

	/**
	 * @return array<int, array<string, mixed>> 1 to 8 cards in the contract's Product shape.
	 */
	public function for_drop( string $category, string $store_url ): array {
		$cards = $this->from_shop( $category );
		return $cards ? $cards : $this->examples( $store_url );
	}

	/** @return array<int, array<string, mixed>> */
	private function from_shop( string $category ): array {
		if ( '' === $category || ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$all = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => 48,
				'category' => array( $category ),
				'orderby' => 'menu_order',
				'order'   => 'ASC',
				'return'  => 'objects',
			)
		);
		$visible  = array_values( array_filter( (array) $all, static fn ( $p ): bool => $p instanceof WC_Product && 'hidden' !== $p->get_catalog_visibility() ) );
		$featured = array_values( array_filter( $visible, static fn ( WC_Product $p ): bool => $p->is_featured() ) );
		$picked   = array_slice( $featured ? $featured : $visible, 0, self::LIMIT );
		return array_map( array( $this, 'card' ), $picked );
	}

	/** @return array<string, mixed> */
	private function card( WC_Product $product ): array {
		$price   = (string) $product->get_price();
		$regular = (string) $product->get_regular_price();
		$card    = array(
			'id'       => $product->get_id(),
			'sku'      => (string) $product->get_sku(),
			'name'     => $product->get_name(),
			'price'    => $this->money( $price, 'Consulte na loja' ),
			'sizes'    => $this->sizes( $product ),
			'image'    => Images::attachment( (int) $product->get_image_id(), $product->get_name() ) ?? Defaults::image( 'product_3' ),
			'badges'   => $product->is_on_sale() ? array( array( 'label' => 'Oferta', 'tone' => 'acid' ) ) : array(),
			'soldOut'  => ! $product->is_in_stock(),
			'url'      => (string) get_permalink( $product->get_id() ),
		);
		if ( $product->is_on_sale() && '' !== $regular && '' !== $price ) {
			$card['regularPrice'] = $this->money( $regular, '' );
		}
		return $card;
	}

	/** @return array{amount: string, currency: string, formatted: string} */
	private function money( string $value, string $empty_text ): array {
		if ( '' === $value || ! is_numeric( $value ) ) {
			return array( 'amount' => '', 'currency' => 'BRL', 'formatted' => $empty_text );
		}
		$number = (float) $value;
		// wc_price() returns HTML with a non-breaking space; the contract wants plain text.
		$text = trim( str_replace( "\xC2\xA0", ' ', html_entity_decode( wp_strip_all_tags( wc_price( $number ) ), ENT_QUOTES, 'UTF-8' ) ) );
		return array( 'amount' => number_format( $number, 2, '.', '' ), 'currency' => 'BRL', 'formatted' => $text );
	}

	/** @return array{label: string, options: string[]} */
	private function sizes( WC_Product $product ): array {
		$names = taxonomy_exists( 'pa_tamanho' ) ? wc_get_product_terms( $product->get_id(), 'pa_tamanho', array( 'fields' => 'names' ) ) : array();
		$names = array_values( array_filter( array_map( 'strval', is_array( $names ) ? $names : array() ) ) );
		if ( count( $names ) >= 2 ) {
			return array( 'label' => $names[0] . '–' . $names[ count( $names ) - 1 ] . ' unissex', 'options' => $names );
		}
		return array( 'label' => $names ? $names[0] : 'Tamanhos na loja', 'options' => $names );
	}

	/**
	 * The eight cards of the landing today.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function examples( string $store_url ): array {
		$cards = array();
		foreach ( Defaults::products() as $index => $example ) {
			$n       = $index + 1;
			$cards[] = array(
				'id'      => $n,
				'sku'     => '',
				'name'    => $example['name'],
				'price'   => array( 'amount' => '', 'currency' => 'BRL', 'formatted' => 'R$ [preço]' ),
				'sizes'   => array( 'label' => $example['sizes'], 'options' => array() ),
				'image'   => Defaults::image( "product_$n" ),
				'badges'  => $example['badges'],
				'soldOut' => false,
				'url'     => $store_url,
			);
		}
		return $cards;
	}
}
