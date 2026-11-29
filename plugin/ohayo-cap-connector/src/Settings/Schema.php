<?php
/**
 * Schema of the editable settings: groups (tabs), fields, types, limits and defaults.
 * Limits and defaults follow ohayo_frontend docs/cms/SPEC.md §4 and the copy that is on screen today.
 *
 * The tabs follow the order the landing shows things, so an editor finds a text where they see it. The field ids never
 * change when a field moves between tabs: they are the keys of the saved option.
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
	public const TYPE_CHIPS    = 'chips';
	public const TYPE_IMAGE    = 'image';
	public const TYPE_CATEGORY = 'category';
	public const TYPE_ORIGINS  = 'origins';

	/** Tones of a chip (`Tag` on the landing). */
	public const TONES = array( 'default', 'drop', 'new', 'acid', 'soldout' );

	/** @return array<string, string> group id => tab label, in the order the landing shows them. */
	public static function groups(): array {
		return array(
			'splash' => __( '1 · Splash', 'ohayo-cap-connector' ),
			'topo'   => __( '2 · Faixa e topo', 'ohayo-cap-connector' ),
			'rodape' => __( '3 · Marca irmã e rodapé', 'ohayo-cap-connector' ),
			'busca'  => __( '4 · Busca e compartilhamento', 'ohayo-cap-connector' ),
			'loja'   => __( '5 · Loja e ajustes', 'ohayo-cap-connector' ),
		);
	}

	/** One line under the tab title that says what the tab is on the page. */
	public static function group_intro( string $group ): string {
		$intro = array(
			'splash' => __( 'A primeira tela, antes da página. Os campos seguem a ordem em que aparecem na tela. A faixa que corre embaixo é a mesma da aba 2.', 'ohayo-cap-connector' ),
			'topo'   => __( 'O que aparece logo depois da splash, de cima para baixo: a faixa de avisos e a primeira seção da página.', 'ohayo-cap-connector' ),
			'rodape' => __( 'O fim da página. O conteúdo desta aba já é guardado, mas a landing ainda usa o texto fixo dela: mudar aqui não altera a página por enquanto.', 'ohayo-cap-connector' ),
			'busca'  => __( 'O que aparece no Google e quando alguém compartilha o link. Não aparece na página em si.', 'ohayo-cap-connector' ),
			'loja'   => __( 'Ajustes técnicos: a loja, o player de música, o Instagram e quais sites podem ler esta API.', 'ohayo-cap-connector' ),
		);
		return $intro[ $group ] ?? '';
	}

	/**
	 * The sections of the landing in the order the visitor sees them, and the tab that edits each one.
	 * `group` null means the section is still fixed in the code, so there is nothing to edit here yet.
	 *
	 * @return array<int, array{label: string, group: string|null}>
	 */
	public static function page_map(): array {
		return array(
			array( 'label' => __( 'Splash', 'ohayo-cap-connector' ), 'group' => 'splash' ),
			array( 'label' => __( 'Faixa', 'ohayo-cap-connector' ), 'group' => 'topo' ),
			array( 'label' => __( 'Topo', 'ohayo-cap-connector' ), 'group' => 'topo' ),
			array( 'label' => __( 'Drop', 'ohayo-cap-connector' ), 'group' => null ),
			array( 'label' => __( 'Modo protagonista', 'ohayo-cap-connector' ), 'group' => null ),
			array( 'label' => __( 'Trilha', 'ohayo-cap-connector' ), 'group' => null ),
			array( 'label' => __( 'A galera', 'ohayo-cap-connector' ), 'group' => null ),
			array( 'label' => __( 'O rolê', 'ohayo-cap-connector' ), 'group' => null ),
			array( 'label' => __( 'Cadastro', 'ohayo-cap-connector' ), 'group' => null ),
			array( 'label' => __( 'Marca irmã', 'ohayo-cap-connector' ), 'group' => 'rodape' ),
			array( 'label' => __( 'Rodapé', 'ohayo-cap-connector' ), 'group' => 'rodape' ),
		);
	}

	/** True when at least one field of the group reaches the landing today. */
	public static function group_is_live( string $group ): bool {
		foreach ( self::fields() as $def ) {
			if ( $def['group'] === $group && $def['live'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return array<string, array<string, mixed>> field id => definition
	 *   (group, type, label, help, required, max, min_items, max_items, default, live).
	 *   `live` is false while the field is saved but the landing does not read it yet.
	 */
	public static function fields(): array {
		$f = array();

		// 1 · Splash, in the order the texts show on screen.
		$f['splash_greeting']      = self::field( 'splash', self::TYPE_TEXT, __( 'Saudação', 'ohayo-cap-connector' ), array( 'default' => 'Bom dia, galera', 'required' => true, 'max' => 24, 'help' => __( 'A frase ao lado do equalizador.', 'ohayo-cap-connector' ) ) );
		$f['splash_kicker']        = self::field( 'splash', self::TYPE_TEXT, __( 'Linha acima do título', 'ohayo-cap-connector' ), array( 'default' => 'Drop 03 · no ar', 'required' => true, 'max' => 32 ) );
		$f['splash_title_1']       = self::field( 'splash', self::TYPE_TEXT, __( 'Título · linha 1', 'ohayo-cap-connector' ), array( 'default' => 'CHAMANDO', 'required' => true, 'max' => 12, 'help' => __( 'Cada linha do título entra animada, por isso são dois campos.', 'ohayo-cap-connector' ) ) );
		$f['splash_title_2']       = self::field( 'splash', self::TYPE_TEXT, __( 'Título · linha 2', 'ohayo-cap-connector' ), array( 'default' => 'GALERA...', 'required' => true, 'max' => 12 ) );
		$f['splash_sub']           = self::field( 'splash', self::TYPE_TEXT, __( 'Texto abaixo do título', 'ohayo-cap-connector' ), array( 'default' => 'Sozinho é uma letra. Junto é Ohayo.', 'required' => true, 'max' => 60 ) );
		$f['splash_poll_question'] = self::field( 'splash', self::TYPE_TEXT, __( 'Chamada · pergunta', 'ohayo-cap-connector' ), array( 'default' => 'Já conhece a Ohayo?', 'required' => true, 'max' => 32, 'help' => __( 'A pergunta do quadro final da splash.', 'ohayo-cap-connector' ) ) );
		$f['splash_poll_yes']      = self::field( 'splash', self::TYPE_TEXT, __( 'Chamada · botão "sim"', 'ohayo-cap-connector' ), array( 'default' => 'Sim', 'required' => true, 'max' => 16, 'help' => __( 'Leva o visitante para o Drop.', 'ohayo-cap-connector' ) ) );
		$f['splash_poll_no']       = self::field( 'splash', self::TYPE_TEXT, __( 'Chamada · botão "não"', 'ohayo-cap-connector' ), array( 'default' => 'Não', 'required' => true, 'max' => 16, 'help' => __( 'Leva o visitante para o topo da página.', 'ohayo-cap-connector' ) ) );
		$f['splash_bubble']        = self::field( 'splash', self::TYPE_TEXT, __( 'Balão do mascote', 'ohayo-cap-connector' ), array( 'default' => 'Bom dia :|', 'required' => true, 'max' => 16 ) );
		$f['splash_tags']          = self::field(
			'splash',
			self::TYPE_CHIPS,
			__( 'Chips (adesivos)', 'ohayo-cap-connector' ),
			array(
				'default'   => array(
					array( 'label' => 'Drop 03', 'tone' => 'drop' ),
					array( 'label' => 'Novo', 'tone' => 'new' ),
					array( 'label' => 'Veste todo mundo', 'tone' => 'default' ),
					array( 'label' => 'Rolê sexta 20h', 'tone' => 'acid' ),
					array( 'label' => 'オハヨ', 'tone' => 'default' ),
					array( 'label' => 'Metal Katana', 'tone' => 'drop' ),
					array( 'label' => '#ohayo', 'tone' => 'acid' ),
					array( 'label' => 'Do P ao XGG', 'tone' => 'drop' ),
				),
				'required'  => true,
				'max'       => 24,
				'min_items' => 2,
				'max_items' => 8,
				'help'      => __( 'Os adesivos que pulam na splash. Um por linha: Texto | tom. Tons: drop (roxo), new (magenta), acid (verde), default (branco), soldout (vermelho). Sem tom, vale default.', 'ohayo-cap-connector' ),
			)
		);

		// 2 · Faixa e topo, top to bottom as the page shows them.
		$f['ticker']            = self::field( 'topo', self::TYPE_LINES, __( 'Faixa de avisos', 'ohayo-cap-connector' ), array( 'default' => array( 'Drop 03 no ar', 'Veste todo mundo', 'Frete grátis acima de R$ 250', 'Rolê de lançamento sexta 20h' ), 'required' => true, 'max' => 40, 'min_items' => 2, 'max_items' => 8, 'help' => __( 'A faixa que corre embaixo da splash e logo abaixo do cabeçalho da página, a mesma nos dois lugares. Um aviso por linha (2 a 8, até 40 caracteres cada).', 'ohayo-cap-connector' ) ) );
		$f['hero_kicker']       = self::field( 'topo', self::TYPE_TEXT, __( 'Topo · linha de cima', 'ohayo-cap-connector' ), array( 'default' => 'Drop 03 · no ar · オハヨ', 'required' => true, 'max' => 40 ) );
		$f['hero_title']        = self::field( 'topo', self::TYPE_TEXT, __( 'Topo · título', 'ohayo-cap-connector' ), array( 'default' => 'CHEGOU A GALERA', 'required' => true, 'max' => 24 ) );
		$f['hero_figcaption']   = self::field( 'topo', self::TYPE_TEXT, __( 'Topo · legenda da foto', 'ohayo-cap-connector' ), array( 'default' => 'Cinco camisetas, uma palavra.', 'required' => true, 'max' => 48, 'help' => __( 'A foto da galera é fixa: a animação das carinhas é desenhada em cima dela.', 'ohayo-cap-connector' ) ) );
		$f['cap_message_label'] = self::field( 'topo', self::TYPE_TEXT, __( 'Mensagem da Cap · rótulo', 'ohayo-cap-connector' ), array( 'default' => 'Uma marca da Capitão Onigiri', 'max' => 40, 'help' => __( 'A caixinha acima da frase. Se um dos dois campos da mensagem ficar vazio, ela some.', 'ohayo-cap-connector' ) ) );
		$f['cap_message_body']  = self::field( 'topo', self::TYPE_TEXTAREA, __( 'Mensagem da Cap · texto', 'ohayo-cap-connector' ), array( 'default' => 'Sozinho é uma letra. Junto é Ohayo.', 'max' => 160 ) );
		$f['hero_heading']      = self::field( 'topo', self::TYPE_TEXT, __( 'Topo · frase', 'ohayo-cap-connector' ), array( 'default' => 'Sozinho é uma letra. Junto é Ohayo.', 'required' => true, 'max' => 60 ) );
		$f['hero_body']         = self::field( 'topo', self::TYPE_TEXTAREA, __( 'Topo · texto', 'ohayo-cap-connector' ), array( 'default' => 'Drop 03 tá no ar: camisetas metal, peso de fanzine, modelagem que veste todo mundo.', 'required' => true, 'max' => 160 ) );
		$f['hero_cta_signup']   = self::field( 'topo', self::TYPE_TEXT, __( 'Topo · botão de cadastro', 'ohayo-cap-connector' ), array( 'default' => 'Entra pro rolê →', 'required' => true, 'max' => 24 ) );
		$f['hero_cta_store']    = self::field( 'topo', self::TYPE_TEXT, __( 'Topo · link da loja', 'ohayo-cap-connector' ), array( 'default' => 'Ver o drop na loja', 'required' => true, 'max' => 32 ) );

		// 3 · Marca irmã e rodapé: saved, but the landing does not read them yet.
		$f['sister_logo_id'] = self::field( 'rodape', self::TYPE_IMAGE, __( 'Logo da Cap (PNG com partes brancas)', 'ohayo-cap-connector' ), array( 'default' => 0, 'live' => false ) );
		$f['footer_links']   = self::field( 'rodape', self::TYPE_LINKS, __( 'Links do rodapé', 'ohayo-cap-connector' ), array( 'default' => array(), 'max_items' => 10, 'live' => false, 'help' => __( 'Um por linha: Rótulo | URL. Acrescente "| loja" para passar pelo aviso da loja. Âncoras (#galera) valem.', 'ohayo-cap-connector' ) ) );

		// 4 · Busca e compartilhamento.
		$f['meta_title']       = self::field( 'busca', self::TYPE_TEXT, __( 'Título da página (SEO)', 'ohayo-cap-connector' ), array( 'default' => 'Ohayo — Chegou a galera', 'required' => true, 'max' => 60 ) );
		$f['meta_description'] = self::field( 'busca', self::TYPE_TEXTAREA, __( 'Descrição da página (SEO)', 'ohayo-cap-connector' ), array( 'default' => 'Drop 03 tá no ar: camisetas metal, peso de fanzine, modelagem que veste todo mundo.', 'required' => true, 'max' => 160 ) );
		$f['og_image_id']      = self::field( 'busca', self::TYPE_IMAGE, __( 'Imagem de compartilhamento (1200×630)', 'ohayo-cap-connector' ), array( 'default' => 0 ) );

		// 5 · Loja e ajustes.
		$f['store_url']      = self::field( 'loja', self::TYPE_URL, __( 'URL da loja', 'ohayo-cap-connector' ), array( 'default' => '', 'help' => __( 'Vazio usa a página da loja do WooCommerce.', 'ohayo-cap-connector' ) ) );
		$f['playlist_url']   = self::field( 'loja', self::TYPE_URL, __( 'Playlist do Spotify', 'ohayo-cap-connector' ), array( 'default' => '', 'host' => 'open.spotify.com' ) );
		$f['instagram_url']  = self::field( 'loja', self::TYPE_URL, __( 'Instagram', 'ohayo-cap-connector' ), array( 'default' => '' ) );
		$f['player_enabled'] = self::field( 'loja', self::TYPE_BOOL, __( 'Mostrar o player flutuante', 'ohayo-cap-connector' ), array( 'default' => true ) );
		$f['category']       = self::field( 'loja', self::TYPE_CATEGORY, __( 'Categoria de produtos da Ohayo', 'ohayo-cap-connector' ), array( 'default' => 'ohayo', 'required' => true, 'live' => false, 'help' => __( 'Os produtos desta categoria vão entrar na vitrine do Drop. Já é guardada, mas a vitrine ainda usa a lista fixa.', 'ohayo-cap-connector' ) ) );
		$f['allowed_origin'] = self::field( 'loja', self::TYPE_ORIGINS, __( 'Origem permitida (CORS)', 'ohayo-cap-connector' ), array( 'default' => array(), 'help' => __( 'Um site por linha, só protocolo e domínio. Ex.: https://ohayo.com.br. Só essas origens leem a API pelo navegador.', 'ohayo-cap-connector' ) ) );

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
				'live'     => true,
			),
			$extra
		);
	}
}
