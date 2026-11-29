<?php
/**
 * Schema of the editable settings: groups (tabs), fields, types, limits and defaults.
 * Limits and defaults follow ohayo_frontend docs/cms/SPEC.md §4 ("Today" column).
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Settings;

defined( 'ABSPATH' ) || exit;

final class Schema {

	public const TYPE_TEXT     = 'text';
	public const TYPE_TEXTAREA = 'textarea';
	public const TYPE_URL      = 'url';
	public const TYPE_BOOL     = 'bool';
	public const TYPE_LINES    = 'lines';
	public const TYPE_LINKS    = 'links';
	public const TYPE_IMAGE    = 'image';
	public const TYPE_CATEGORY = 'category';
	public const TYPE_ORIGINS  = 'origins';

	/** @return array<string, string> group id => tab label. */
	public static function groups(): array {
		return array(
			'geral'   => __( 'Geral', 'ohayo-cap-connector' ),
			'textos'  => __( 'Textos', 'ohayo-cap-connector' ),
			'imagens' => __( 'Imagens', 'ohayo-cap-connector' ),
			'links'   => __( 'Links', 'ohayo-cap-connector' ),
		);
	}

	/**
	 * @return array<string, array<string, mixed>> field id => definition
	 *   (group, type, label, help, required, max, min_items, max_items, default).
	 */
	public static function fields(): array {
		$f = array();

		// Geral.
		$f['category']       = self::field( 'geral', self::TYPE_CATEGORY, __( 'Categoria de produtos da Ohayo', 'ohayo-cap-connector' ), array( 'default' => 'ohayo', 'required' => true, 'help' => __( 'Os produtos desta categoria entram na vitrine do Drop da landing.', 'ohayo-cap-connector' ) ) );
		$f['allowed_origin'] = self::field( 'geral', self::TYPE_ORIGINS, __( 'Origem permitida (CORS)', 'ohayo-cap-connector' ), array( 'default' => array(), 'help' => __( 'Um site por linha, só protocolo e domínio. Ex.: https://ohayo.com.br. Só essas origens leem a API.', 'ohayo-cap-connector' ) ) );
		$f['store_url']      = self::field( 'geral', self::TYPE_URL, __( 'URL da loja', 'ohayo-cap-connector' ), array( 'default' => '', 'help' => __( 'Vazio usa a página da loja do WooCommerce.', 'ohayo-cap-connector' ) ) );
		$f['playlist_url']   = self::field( 'geral', self::TYPE_URL, __( 'Playlist do Spotify', 'ohayo-cap-connector' ), array( 'default' => '', 'host' => 'open.spotify.com' ) );
		$f['instagram_url']  = self::field( 'geral', self::TYPE_URL, __( 'Instagram', 'ohayo-cap-connector' ), array( 'default' => '' ) );
		$f['player_enabled'] = self::field( 'geral', self::TYPE_BOOL, __( 'Mostrar o player flutuante', 'ohayo-cap-connector' ), array( 'default' => true ) );

		// Textos.
		$f['meta_title']        = self::field( 'textos', self::TYPE_TEXT, __( 'Título da página (SEO)', 'ohayo-cap-connector' ), array( 'default' => 'Ohayo — Chegou a galera', 'required' => true, 'max' => 60 ) );
		$f['meta_description']  = self::field( 'textos', self::TYPE_TEXTAREA, __( 'Descrição da página (SEO)', 'ohayo-cap-connector' ), array( 'default' => 'Drop 03 tá no ar: camisetas metal, peso de fanzine, modelagem que veste todo mundo.', 'required' => true, 'max' => 160 ) );
		$f['ticker']            = self::field( 'textos', self::TYPE_LINES, __( 'Faixa de avisos', 'ohayo-cap-connector' ), array( 'default' => array( 'Drop 03 no ar', 'Veste todo mundo', 'Frete grátis acima de R$ 250', 'Rolê de lançamento sexta 20h' ), 'required' => true, 'max' => 40, 'min_items' => 2, 'max_items' => 8, 'help' => __( 'Um aviso por linha (2 a 8, até 40 caracteres cada).', 'ohayo-cap-connector' ) ) );
		$f['hero_kicker']       = self::field( 'textos', self::TYPE_TEXT, __( 'Topo · linha de cima', 'ohayo-cap-connector' ), array( 'default' => 'Drop 03 · no ar · オハヨ', 'required' => true, 'max' => 40 ) );
		$f['hero_title']        = self::field( 'textos', self::TYPE_TEXT, __( 'Topo · título', 'ohayo-cap-connector' ), array( 'default' => 'CHEGOU A GALERA', 'required' => true, 'max' => 24 ) );
		$f['hero_figcaption']   = self::field( 'textos', self::TYPE_TEXT, __( 'Topo · legenda da foto', 'ohayo-cap-connector' ), array( 'default' => 'Cinco camisetas, uma palavra.', 'required' => true, 'max' => 48 ) );
		$f['hero_heading']      = self::field( 'textos', self::TYPE_TEXT, __( 'Topo · frase', 'ohayo-cap-connector' ), array( 'default' => 'Sozinho é uma letra. Junto é Ohayo.', 'required' => true, 'max' => 60 ) );
		$f['hero_body']         = self::field( 'textos', self::TYPE_TEXTAREA, __( 'Topo · texto', 'ohayo-cap-connector' ), array( 'default' => 'Drop 03 tá no ar: camisetas metal, peso de fanzine, modelagem que veste todo mundo.', 'required' => true, 'max' => 160 ) );
		$f['hero_cta_signup']   = self::field( 'textos', self::TYPE_TEXT, __( 'Topo · botão de cadastro', 'ohayo-cap-connector' ), array( 'default' => 'Entra pro rolê →', 'required' => true, 'max' => 24 ) );
		$f['hero_cta_store']    = self::field( 'textos', self::TYPE_TEXT, __( 'Topo · link da loja', 'ohayo-cap-connector' ), array( 'default' => 'Ver o drop na loja', 'required' => true, 'max' => 32 ) );
		$f['cap_message_label'] = self::field( 'textos', self::TYPE_TEXT, __( 'Mensagem da Cap · rótulo', 'ohayo-cap-connector' ), array( 'default' => 'Uma marca da Capitão Onigiri', 'max' => 40 ) );
		$f['cap_message_body']  = self::field( 'textos', self::TYPE_TEXTAREA, __( 'Mensagem da Cap · texto', 'ohayo-cap-connector' ), array( 'default' => 'Sozinho é uma letra. Junto é Ohayo.', 'max' => 160 ) );

		// Imagens.
		$f['og_image_id']    = self::field( 'imagens', self::TYPE_IMAGE, __( 'Imagem de compartilhamento (1200×630)', 'ohayo-cap-connector' ), array( 'default' => 0 ) );
		$f['sister_logo_id'] = self::field( 'imagens', self::TYPE_IMAGE, __( 'Logo da Cap (PNG com partes brancas)', 'ohayo-cap-connector' ), array( 'default' => 0 ) );

		// Links.
		$f['footer_links'] = self::field( 'links', self::TYPE_LINKS, __( 'Links do rodapé', 'ohayo-cap-connector' ), array( 'default' => array(), 'max_items' => 10, 'help' => __( 'Um por linha: Rótulo | URL. Acrescente "| loja" para passar pelo aviso da loja. Âncoras (#galera) valem.', 'ohayo-cap-connector' ) ) );

		return $f;
	}

	/** @return array<string, mixed> field id => default. */
	public static function defaults(): array {
		return array_map( static fn ( array $def ): mixed => $def['default'], self::fields() );
	}

	/**
	 * @param array<string, mixed> $extra
	 * @return array<string, mixed>
	 */
	private static function field( string $group, string $type, string $label, array $extra = array() ): array {
		return array_merge(
			array(
				'group'    => $group,
				'type'     => $type,
				'label'    => $label,
				'help'     => '',
				'required' => false,
				'max'      => 0,
				'default'  => '',
			),
			$extra
		);
	}
}
