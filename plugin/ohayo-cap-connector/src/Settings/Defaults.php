<?php
/**
 * The site as it is today, shipped inside the plugin: the default images and the mock product cards.
 *
 * Nothing here is written to the database. A field that nobody has changed serves its default, so a fresh install
 * looks exactly like the landing does today, and a plugin update can improve a default nobody has touched. Texts live
 * next to their field in Schema; this class holds what does not fit in one field: the bundled images (assets/defaults/,
 * copied from ohayo_frontend public/) and the cards of the Drop showcase while the shop has no products yet.
 *
 * The copy is verbatim from the landing, typos included ("Cap Oniguiri"): changing it is the client's call.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Settings;

defined( 'ABSPATH' ) || exit;

final class Defaults {

	/** @var array<string, array{0: int, 1: int}> file => [width, height], read once per request. */
	private static array $sizes = array();

	/**
	 * Default image of each place that shows one: file in assets/defaults/ and its alt text. The alt belongs to the
	 * place, not to the file: the same photo has a different description on a product card and in "Modo protagonista".
	 *
	 * @return array<string, array{0: string, 1: string}> key => [file, alt]
	 */
	public static function images(): array {
		$provisional = 'Foto provisória até chegarem os lookinhos dos clientes.';
		return array(
			'tile_1'       => array( 'splash-tile-01.jpg', '' ),
			'tile_2'       => array( 'splash-tile-02.jpg', '' ),
			'tile_3'       => array( 'splash-tile-03.jpg', '' ),
			'tile_4'       => array( 'splash-tile-04.jpg', '' ),
			'tile_5'       => array( 'splash-tile-05.jpg', '' ),
			'protag_water' => array( 'fx-water.jpg', 'Pessoa de óculos escuros e camiseta preta de logo metal roxo na frente de uma estante de mangás, envolta por um dragão de água desenhado à mão.' ),
			'protag_fire'  => array( 'fx-fire.jpg', 'Pessoa em pose de luta, punhos fechados, camiseta preta de logo metal, dentro de um anel de fogo desenhado à mão, com a estante de mangás atrás.' ),
			'protag_wind'  => array( 'fx-wind.jpg', 'Pessoa sorrindo e piscando, mãos em pose, cercada por cortes de vento verde-ácido desenhados à mão, na frente da estante de mangás.' ),
			'snap_1'       => array( 'galera-festa.jpg', 'Quatro amigos numa festa em casa, de óculos escuros e roupa preta, no flash direto; um deles veste a camiseta de logo metal.' ),
			'snap_2'       => array( 'galera-sofa.jpg', 'Pessoa de óculos sentada num sofá cheio de pelúcias, com um console portátil na mão e camiseta preta de logo metal rosa.' ),
			'snap_3'       => array( 'crew.jpg', 'Cinco amigos de costas formando a palavra Ohayo com as camisetas.' ),
			'snap_4'       => array( 'galera-espelho.jpg', 'Selfie no espelho com camiseta off-white de logo metal, bermuda preta e cordão no pescoço.' ),
			'snap_5'       => array( 'fx-water.jpg', $provisional ),
			'snap_6'       => array( 'fx-fire.jpg', $provisional ),
			'snap_7'       => array( 'fx-wind.jpg', $provisional ),
			'snap_8'       => array( 'product-carinha.jpg', $provisional ),
			'sister_logo'  => array( 'cap-onigiri-logo.png', 'Capitão Onigiri' ),
			'product_1'    => array( 'fx-fire.jpg', 'Pessoa em pose de luta vestindo a camiseta preta de logo metal roxo, dentro de um anel de fogo desenhado, com uma estante de mangás atrás.' ),
			'product_2'    => array( 'galera-espelho.jpg', 'Selfie no espelho com a camiseta off-white de logo metal, bermuda preta e cordão no pescoço.' ),
			'product_3'    => array( 'product-carinha.jpg', 'Costas de uma camiseta preta com a carinha da Ohayo grande em branco.' ),
			'product_4'    => array( 'product-letra.jpg', 'Quatro amigos de costas, cada camiseta com uma letra grande em branco.' ),
			'product_5'    => array( 'fx-water.jpg', 'Foto provisória: pessoa de óculos escuros e camiseta preta de logo metal roxo, com um dragão de água desenhado.' ),
			'product_6'    => array( 'fx-wind.jpg', 'Foto provisória: pessoa sorrindo, cercada por cortes de vento verde-ácido desenhados à mão.' ),
			'product_7'    => array( 'galera-festa.jpg', 'Foto provisória: quatro amigos numa festa em casa, no flash direto.' ),
			'product_8'    => array( 'galera-sofa.jpg', 'Foto provisória: pessoa num sofá cheio de pelúcias, com camiseta preta de logo metal rosa.' ),
		);
	}

	/**
	 * A default image as the contract wants it: an absolute URL with its real size.
	 *
	 * @return array{src: string, alt: string, width: int, height: int}|null null for an unknown key.
	 */
	public static function image( string $key ): ?array {
		$def = self::images()[ $key ] ?? null;
		if ( ! $def ) {
			return null;
		}
		list( $width, $height ) = self::size( $def[0] );
		return array(
			'src'    => self::url( $def[0] ),
			'alt'    => $def[1],
			'width'  => $width,
			'height' => $height,
		);
	}

	public static function url( string $file ): string {
		return OHAYO_CAP_URL . 'assets/defaults/' . rawurlencode( $file );
	}

	/** @return array{0: int, 1: int} */
	private static function size( string $file ): array {
		if ( ! isset( self::$sizes[ $file ] ) ) {
			$info                 = @getimagesize( OHAYO_CAP_DIR . 'assets/defaults/' . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file must not break the payload.
			self::$sizes[ $file ] = is_array( $info ) ? array( (int) $info[0], (int) $info[1] ) : array( 300, 400 );
		}
		return self::$sizes[ $file ];
	}

	/**
	 * The eight cards the Drop showcase shows today, used while the shop category has no products (cards 5-8 are the
	 * landing's own placeholders for the carousel's second page). The image of card N is the default image product_N.
	 *
	 * @return array<int, array{name: string, sizes: string, badges: array<int, array{label: string, tone: string}>}>
	 */
	public static function products(): array {
		$drop = array( array( 'label' => 'Drop 03', 'tone' => 'drop' ) );
		return array(
			array( 'name' => 'Camiseta Metal Katana — preta', 'sizes' => 'P–XGG unissex', 'badges' => array( array( 'label' => 'Drop 03', 'tone' => 'drop' ), array( 'label' => 'Novo', 'tone' => 'new' ) ) ),
			array( 'name' => 'Camiseta Metal Katana — off-white', 'sizes' => 'P–XGG unissex', 'badges' => array( array( 'label' => 'Oversized', 'tone' => 'default' ) ) ),
			array( 'name' => 'Camiseta Carinha — preta', 'sizes' => 'P–XGG unissex', 'badges' => array( array( 'label' => 'Estampa nas costas', 'tone' => 'default' ) ) ),
			array( 'name' => 'Camiseta Letra — preta', 'sizes' => 'P–XGG unissex', 'badges' => array( array( 'label' => 'Escolhe a letra', 'tone' => 'default' ) ) ),
			array( 'name' => '[Peça 5 · vem do conector]', 'sizes' => 'P–XGG unissex', 'badges' => $drop ),
			array( 'name' => '[Peça 6 · vem do conector]', 'sizes' => 'P–XGG unissex', 'badges' => $drop ),
			array( 'name' => '[Peça 7 · vem do conector]', 'sizes' => 'P–XGG unissex', 'badges' => $drop ),
			array( 'name' => '[Peça 8 · vem do conector]', 'sizes' => 'P–XGG unissex', 'badges' => $drop ),
		);
	}
}
