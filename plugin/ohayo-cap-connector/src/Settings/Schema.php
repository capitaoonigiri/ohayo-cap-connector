<?php
/**
 * Schema of the editable settings: groups (tabs), fields, types, limits and defaults.
 * Limits follow ohayo_frontend docs/cms/SPEC.md §4. The defaults are the copy on the landing today (verbatim), so a fresh
 * install shows the site as it is; the images they point at are bundled in assets/defaults/ (see Defaults).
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
	public const TYPE_NUMBER   = 'number';
	public const TYPE_LINES    = 'lines';
	public const TYPE_LINKS    = 'links';
	public const TYPE_CHIPS    = 'chips';
	public const TYPE_TRACKS   = 'tracks';
	public const TYPE_DATETIME = 'datetime';
	public const TYPE_IMAGE    = 'image';
	public const TYPE_CATEGORY = 'category';
	public const TYPE_ORIGINS  = 'origins';
	/** A list of photos: each one an attachment (or a bundled default), a caption and, for Modo protagonista, a drawing. */
	public const TYPE_PHOTOS   = 'photos';
	/** A Spotify link, `spotify:` URI or embed code, stored as `https://open.spotify.com/<kind>/<id>` (see Spotify). */
	public const TYPE_SPOTIFY  = 'spotify';

	/** The hand-drawn effects of Modo protagonista (the art is fixed in the landing). */
	public const ELEMENTS = array( 'water', 'fire', 'wind' );

	/** Tones of a chip (`Tag` on the landing). */
	public const TONES = array( 'default', 'drop', 'new', 'acid', 'soldout' );

	/** Placeholders a link can use instead of a URL; they follow the store and Instagram settings. */
	public const LINK_TOKENS = array( '@loja', '@instagram' );

	/** @return array<string, string> group id => tab label, in the order the landing shows them. */
	public static function groups(): array {
		return array(
			'splash'      => __( '1 · Splash', 'ohayo-cap-connector' ),
			'topo'        => __( '2 · Faixa e topo', 'ohayo-cap-connector' ),
			'drop'        => __( '3 · Drop', 'ohayo-cap-connector' ),
			'protagonista' => __( '4 · Modo protagonista', 'ohayo-cap-connector' ),
			'trilha'      => __( '5 · Trilha', 'ohayo-cap-connector' ),
			'galera'      => __( '6 · A galera', 'ohayo-cap-connector' ),
			'role'        => __( '7 · O rolê', 'ohayo-cap-connector' ),
			'cadastro'    => __( '8 · Cadastro', 'ohayo-cap-connector' ),
			'rodape'      => __( '9 · Marca irmã', 'ohayo-cap-connector' ),
			'cabecalho'   => __( '10 · Cabeçalho e rodapé', 'ohayo-cap-connector' ),
			'aviso'       => __( '11 · Aviso da loja', 'ohayo-cap-connector' ),
			'busca'       => __( '12 · Busca e compartilhamento', 'ohayo-cap-connector' ),
			'loja'        => __( '13 · Loja e ajustes', 'ohayo-cap-connector' ),
			'privacidade' => __( '14 · Privacidade', 'ohayo-cap-connector' ),
		);
	}

	/** One line under the tab title that says what the tab is on the page. */
	public static function group_intro( string $group ): string {
		$intro = array(
			'splash'       => __( 'A primeira tela, antes da página. Os campos seguem a ordem em que aparecem na tela. A faixa que corre embaixo é a mesma da aba 2.', 'ohayo-cap-connector' ),
			'topo'         => __( 'O que aparece logo depois da splash, de cima para baixo: a faixa de avisos e a primeira seção da página.', 'ohayo-cap-connector' ),
			'drop'         => __( 'A vitrine do drop. Os cards vêm dos produtos da categoria escolhida no WooCommerce; enquanto ela estiver vazia, a vitrine mostra os cards de exemplo do site.', 'ohayo-cap-connector' ),
			'protagonista' => __( 'As fotos com o desenho por cima (água, fogo ou vento), de 1 a 6. O desenho é feito pelo site; aqui você escolhe a foto, a legenda e qual desenho vai em cada uma.', 'ohayo-cap-connector' ),
			'trilha'       => __( 'A trilha sonora do drop e o player. Uma faixa por linha: Título | Artista | m:ss | link da faixa no Spotify. A duração e o link são opcionais.', 'ohayo-cap-connector' ),
			'galera'       => __( 'O carrossel de fotos da galera, de 4 em 4, com 1 a 12 fotos. Adicione, tire e arraste as fotos para mudar a ordem.', 'ohayo-cap-connector' ),
			'role'         => __( 'O cartaz do rolê de lançamento. Enquanto a data estiver vazia, o cartaz mostra "SEXTA 20H [dd/mm]".', 'ohayo-cap-connector' ),
			'cadastro'     => __( 'O formulário para entrar na lista. As mensagens de erro do formulário são fixas.', 'ohayo-cap-connector' ),
			'rodape'       => __( 'A seção da marca irmã, antes do rodapé.', 'ohayo-cap-connector' ),
			'cabecalho'    => __( 'O cabeçalho preto que fica no topo de todos os canais e o rodapé no fim da página. O logo e o crédito da DevButter são fixos.', 'ohayo-cap-connector' ),
			'aviso'        => __( 'A janela que abre antes da primeira ida à loja, quando alguém clica num link de compra.', 'ohayo-cap-connector' ),
			'busca'        => __( 'O que aparece no Google e quando alguém compartilha o link. Não aparece na página em si.', 'ohayo-cap-connector' ),
			'loja'         => __( 'Ajustes técnicos: a loja, o player flutuante e quais sites podem ler esta API.', 'ohayo-cap-connector' ),
			'privacidade'  => __( 'O texto da página /privacidade do site (política de privacidade, LGPD). Não aparece na landing em si. Qualquer mudança aqui precisa de revisão jurídica antes de salvar.', 'ohayo-cap-connector' ),
		);
		return $intro[ $group ] ?? '';
	}

	/**
	 * The sections of the landing in the order the visitor sees them, and the tab that edits each one.
	 *
	 * @return array<int, array{label: string, group: string|null}>
	 */
	public static function page_map(): array {
		return array(
			array( 'label' => __( 'Splash', 'ohayo-cap-connector' ), 'group' => 'splash' ),
			array( 'label' => __( 'Cabeçalho', 'ohayo-cap-connector' ), 'group' => 'cabecalho' ),
			array( 'label' => __( 'Faixa', 'ohayo-cap-connector' ), 'group' => 'topo' ),
			array( 'label' => __( 'Topo', 'ohayo-cap-connector' ), 'group' => 'topo' ),
			array( 'label' => __( 'Drop', 'ohayo-cap-connector' ), 'group' => 'drop' ),
			array( 'label' => __( 'Modo protagonista', 'ohayo-cap-connector' ), 'group' => 'protagonista' ),
			array( 'label' => __( 'Trilha', 'ohayo-cap-connector' ), 'group' => 'trilha' ),
			array( 'label' => __( 'A galera', 'ohayo-cap-connector' ), 'group' => 'galera' ),
			array( 'label' => __( 'O rolê', 'ohayo-cap-connector' ), 'group' => 'role' ),
			array( 'label' => __( 'Cadastro', 'ohayo-cap-connector' ), 'group' => 'cadastro' ),
			array( 'label' => __( 'Marca irmã', 'ohayo-cap-connector' ), 'group' => 'rodape' ),
			array( 'label' => __( 'Rodapé', 'ohayo-cap-connector' ), 'group' => 'cabecalho' ),
			array( 'label' => __( 'Aviso da loja', 'ohayo-cap-connector' ), 'group' => 'aviso' ),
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
	 *   (group, type, label, help, required, max, min_items, max_items, default, live, default_image, pattern).
	 *   `live` is false while a field is saved but the landing does not read it yet (none today).
	 *   `default_image` is the key in Defaults::images() served while no image is chosen.
	 */
	public static function fields(): array {
		$f = array();

		// 1 · Splash, in the order the texts show on screen.
		$f['splash_greeting']      = self::field( 'splash', self::TYPE_TEXT, __( 'Saudação', 'ohayo-cap-connector' ), array( 'default' => 'Bom dia, galera', 'required' => true, 'max' => 24, 'help' => __( 'A frase ao lado do equalizador.', 'ohayo-cap-connector' ) ) );
		$f['splash_kicker']        = self::field( 'splash', self::TYPE_TEXT, __( 'Linha acima do título', 'ohayo-cap-connector' ), array( 'default' => 'Drop 03 · no ar', 'required' => true, 'max' => 32 ) );
		$f['splash_title']         = self::field( 'splash', self::TYPE_TEXT, __( 'Título', 'ohayo-cap-connector' ), array( 'default' => 'CHAMANDO GALERA...', 'required' => true, 'max' => 40, 'help' => __( 'Um texto só: o título quebra em linhas sozinho, conforme o tamanho da tela, e cada palavra entra animada.', 'ohayo-cap-connector' ) ) );
		$f['splash_title_size']    = self::field( 'splash', self::TYPE_NUMBER, __( 'Título · tamanho da fonte (%)', 'ohayo-cap-connector' ), array( 'default' => 100, 'required' => true, 'min' => 50, 'max' => 150, 'help' => __( '100 é o tamanho de hoje. Títulos longos pedem menos (por exemplo 70); de 50 a 150.', 'ohayo-cap-connector' ) ) );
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
				'help'      => __( 'Os adesivos que pulam na splash, de 2 a 8. Adicione um por vez, escolha a cor e use as setas para mudar a ordem. Cores: drop (roxo), new (magenta), acid (verde), default (branco), soldout (vermelho).', 'ohayo-cap-connector' ),
			)
		);
		for ( $n = 1; $n <= 5; $n++ ) {
			$f[ "splash_tile_$n" ] = self::field( 'splash', self::TYPE_IMAGE, sprintf( /* translators: %d: photo number. */ __( 'Foto %d do fundo', 'ohayo-cap-connector' ), $n ), array( 'default' => 0, 'default_image' => "tile_$n", 'help' => 1 === $n ? __( 'As cinco fotos pequenas que formam o fundo da splash, da esquerda para a direita. Sem escolha, vale a foto do site.', 'ohayo-cap-connector' ) : '' ) );
		}

		// 2 · Faixa e topo, top to bottom as the page shows them.
		$f['ticker']            = self::field( 'topo', self::TYPE_LINES, __( 'Faixa de avisos', 'ohayo-cap-connector' ), array( 'default' => array( 'Drop 03 no ar', 'Veste todo mundo', 'Frete grátis acima de R$ 250', 'Rolê de lançamento sexta 20h' ), 'required' => true, 'max' => 40, 'min_items' => 2, 'max_items' => 8, 'help' => __( 'A faixa que corre embaixo da splash e logo abaixo do cabeçalho da página, a mesma nos dois lugares. Um aviso por linha (2 a 8, até 40 caracteres cada).', 'ohayo-cap-connector' ) ) );
		$f['hero_kicker']       = self::field( 'topo', self::TYPE_TEXT, __( 'Topo · linha de cima', 'ohayo-cap-connector' ), array( 'default' => 'Drop 03 · no ar · オハヨ', 'required' => true, 'max' => 40 ) );
		$f['hero_title']        = self::field( 'topo', self::TYPE_TEXT, __( 'Topo · título', 'ohayo-cap-connector' ), array( 'default' => 'CHEGOU A GALERA', 'required' => true, 'max' => 24 ) );
		$f['hero_figcaption']   = self::field( 'topo', self::TYPE_TEXT, __( 'Topo · legenda da foto', 'ohayo-cap-connector' ), array( 'default' => 'Cinco camisetas, uma palavra.', 'required' => true, 'max' => 48, 'help' => __( 'A foto da galera é fixa: a animação das carinhas é desenhada em cima dela.', 'ohayo-cap-connector' ) ) );
		$f['cap_message_label'] = self::field( 'topo', self::TYPE_TEXT, __( 'Mensagem da Cap · rótulo', 'ohayo-cap-connector' ), array( 'default' => 'Uma marca da Capitão Onigiri', 'max' => 40, 'help' => __( 'A caixinha acima da frase. Se um dos dois campos da mensagem ficar vazio, ela some.', 'ohayo-cap-connector' ) ) );
		$f['cap_message_body']  = self::field( 'topo', self::TYPE_TEXTAREA, __( 'Mensagem da Cap · texto', 'ohayo-cap-connector' ), array( 'default' => 'A Ohayo é uma marca da Capitão Onigiri. As peças são vendidas e entregues pela loja da Cap.', 'max' => 160 ) );
		$f['hero_heading']      = self::field( 'topo', self::TYPE_TEXT, __( 'Topo · frase', 'ohayo-cap-connector' ), array( 'default' => 'Sozinho é uma letra. Junto é Ohayo.', 'required' => true, 'max' => 60 ) );
		$f['hero_body']         = self::field( 'topo', self::TYPE_TEXTAREA, __( 'Topo · texto', 'ohayo-cap-connector' ), array( 'default' => 'Drop 03 tá no ar: camisetas metal, peso de fanzine, modelagem que veste todo mundo.', 'required' => true, 'max' => 160 ) );
		$f['hero_cta_signup']   = self::field( 'topo', self::TYPE_TEXT, __( 'Topo · botão de cadastro', 'ohayo-cap-connector' ), array( 'default' => 'Entra pro rolê →', 'required' => true, 'max' => 24 ) );
		$f['hero_cta_store']    = self::field( 'topo', self::TYPE_TEXT, __( 'Topo · link da loja', 'ohayo-cap-connector' ), array( 'default' => 'Ver o drop na loja', 'required' => true, 'max' => 32 ) );

		// 3 · Drop: the texts around the showcase, and where its cards come from.
		$f['drop_number']      = self::field( 'drop', self::TYPE_TEXT, __( 'Número do drop', 'ohayo-cap-connector' ), array( 'default' => '03', 'required' => true, 'max' => 2, 'pattern' => '/^\d{2}$/', 'help' => __( 'Dois dígitos. Aparece como "DROP 03".', 'ohayo-cap-connector' ) ) );
		$f['drop_name']        = self::field( 'drop', self::TYPE_TEXT, __( 'Nome do drop', 'ohayo-cap-connector' ), array( 'default' => 'Metal Katana', 'required' => true, 'max' => 24 ) );
		$f['drop_heading']     = self::field( 'drop', self::TYPE_TEXT, __( 'Frase', 'ohayo-cap-connector' ), array( 'default' => 'Arte pesada, palavra gentil.', 'required' => true, 'max' => 60 ) );
		$f['drop_description'] = self::field( 'drop', self::TYPE_TEXTAREA, __( 'Texto', 'ohayo-cap-connector' ), array( 'default' => 'Camiseta metal, carinha nas costas, letra pra montar a palavra com a galera. Tudo unissex, do P ao XGG. A compra rola na loja da Cap Oniguiri.', 'required' => true, 'max' => 280 ) );
		$f['drop_foot_note']   = self::field( 'drop', self::TYPE_TEXT, __( 'Nota embaixo do botão', 'ohayo-cap-connector' ), array( 'default' => 'Frete grátis acima de R$ 250', 'max' => 48 ) );
		$f['drop_cta_label']   = self::field( 'drop', self::TYPE_TEXT, __( 'Botão', 'ohayo-cap-connector' ), array( 'default' => 'Ver o drop inteiro na loja', 'required' => true, 'max' => 32, 'help' => __( 'Leva para a categoria do drop na loja.', 'ohayo-cap-connector' ) ) );
		$f['category']         = self::field( 'drop', self::TYPE_CATEGORY, __( 'Categoria dos produtos do drop', 'ohayo-cap-connector' ), array( 'default' => 'ohayo', 'required' => true, 'help' => __( 'Os cards da vitrine vêm dos produtos publicados desta categoria (os marcados com a estrela primeiro, no máximo 8). Enquanto ela não tiver produtos, a vitrine mostra os 8 cards de exemplo do site.', 'ohayo-cap-connector' ) ) );

		// 4 · Modo protagonista.
		$f['protag_title'] = self::field( 'protagonista', self::TYPE_TEXT, __( 'Título', 'ohayo-cap-connector' ), array( 'default' => 'MODO PROTAGONISTA', 'required' => true, 'max' => 24 ) );
		$f['protag_lead']  = self::field( 'protagonista', self::TYPE_TEXT, __( 'Frase', 'ohayo-cap-connector' ), array( 'default' => 'Nesse quarto, você é o protagonista.', 'required' => true, 'max' => 60 ) );
		$f['protag_items'] = self::field(
			'protagonista',
			self::TYPE_PHOTOS,
			__( 'Fotos', 'ohayo-cap-connector' ),
			array(
				'default'   => self::protag_default_items(),
				'required'  => true,
				'max'       => 32,
				'min_items' => 1,
				'max_items' => 6,
				'elements'  => true,
				'help'      => __( 'Retrato 3:4 com a pessoa no centro: o desenho é feito em volta do meio da foto. De 1 a 6 fotos; o mesmo desenho pode repetir.', 'ohayo-cap-connector' ),
			)
		);

		// 5 · Trilha.
		$f['trilha_title']      = self::field( 'trilha', self::TYPE_TEXT, __( 'Título', 'ohayo-cap-connector' ), array( 'default' => 'TRILHA SONORA DO DROP', 'required' => true, 'max' => 32 ) );
		$f['trilha_heading']    = self::field( 'trilha', self::TYPE_TEXT, __( 'Frase', 'ohayo-cap-connector' ), array( 'default' => 'Todo drop tem trilha sonora.', 'required' => true, 'max' => 60 ) );
		$f['trilha_body']       = self::field( 'trilha', self::TYPE_TEXTAREA, __( 'Texto', 'ohayo-cap-connector' ), array( 'default' => 'A setlist que tocou enquanto a gente desenhava o Drop 03. Fone no talo, mangá na mochila.', 'required' => true, 'max' => 160 ) );
		$f['trilha_side_label'] = self::field( 'trilha', self::TYPE_TEXT, __( 'Nome do lado do disco', 'ohayo-cap-connector' ), array( 'default' => 'Lado A', 'required' => true, 'max' => 12, 'help' => __( 'Aparece na linha "Lado A · 6 faixas · tempo total".', 'ohayo-cap-connector' ) ) );
		$tracks = array();
		for ( $n = 0; $n < 6; $n++ ) {
			$tracks[] = array( 'title' => '[Nome da faixa]', 'artist' => '[Artista]', 'durationSec' => null, 'spotifyUrl' => '' );
		}
		$f['trilha_tracks'] = self::field( 'trilha', self::TYPE_TRACKS, __( 'Faixas', 'ohayo-cap-connector' ), array( 'default' => $tracks, 'required' => true, 'max' => 48, 'min_items' => 1, 'max_items' => 12, 'help' => __( 'Uma por linha: Título | Artista | m:ss | link da faixa no Spotify. A duração e o link são opcionais (com o link, os botões de anterior e próxima do player funcionam). O link pode ser o de "Compartilhar", um endereço spotify:track:… ou o código de "Incorporar". De 1 a 12 faixas.', 'ohayo-cap-connector' ) ) );
		$f['playlist_url']  = self::field( 'trilha', self::TYPE_SPOTIFY, __( 'Playlist do Spotify', 'ohayo-cap-connector' ), array( 'default' => '', 'help' => __( 'A playlist do player da seção e do player flutuante. Vale o link de "Compartilhar > Copiar link da playlist" (https://open.spotify.com/playlist/…), um endereço spotify:playlist:… ou o código de "Incorporar playlist" inteiro. Links curtos (spotify.link) não funcionam. Vazio: o player roda a demonstração, sem áudio.', 'ohayo-cap-connector' ) ) );

		// 6 · A galera.
		$f['galera_title'] = self::field( 'galera', self::TYPE_TEXT, __( 'Título', 'ohayo-cap-connector' ), array( 'default' => 'A GALERA', 'required' => true, 'max' => 24 ) );
		$f['galera_lead']  = self::field( 'galera', self::TYPE_TEXT, __( 'Frase', 'ohayo-cap-connector' ), array( 'default' => 'Pra quem cresceu de madrugada vendo anime.', 'required' => true, 'max' => 60 ) );
		$f['galera_items'] = self::field(
			'galera',
			self::TYPE_PHOTOS,
			__( 'Fotos', 'ohayo-cap-connector' ),
			array(
				'default'   => self::galera_default_items(),
				'required'  => true,
				'max'       => 24,
				'min_items' => 1,
				'max_items' => 12,
				'help'      => __( 'Retratos. De 1 a 12 fotos, cada uma com legenda; o site mostra de 4 em 4.', 'ohayo-cap-connector' ),
			)
		);
		$f['galera_hashtag']  = self::field( 'galera', self::TYPE_TEXT, __( 'Hashtag', 'ohayo-cap-connector' ), array( 'default' => '#ohayo', 'required' => true, 'max' => 20, 'pattern' => '/^#\S+$/', 'help' => __( 'Começa com #.', 'ohayo-cap-connector' ) ) );
		$f['galera_ugc_text'] = self::field( 'galera', self::TYPE_TEXT, __( 'Chamada para postar', 'ohayo-cap-connector' ), array( 'default' => 'Posta com #ohayo. A gente reposta.', 'required' => true, 'max' => 60 ) );

		// 7 · O rolê.
		$f['event_title']       = self::field( 'role', self::TYPE_TEXT, __( 'Título', 'ohayo-cap-connector' ), array( 'default' => 'O ROLÊ', 'required' => true, 'max' => 24 ) );
		$f['event_label']       = self::field( 'role', self::TYPE_TEXT, __( 'Linha do cartaz', 'ohayo-cap-connector' ), array( 'default' => 'Rolê de lançamento · Drop 03', 'required' => true, 'max' => 40 ) );
		$f['event_tag']         = self::field( 'role', self::TYPE_TEXT, __( 'Adesivo verde', 'ohayo-cap-connector' ), array( 'default' => 'Rolê sexta', 'required' => true, 'max' => 20 ) );
		$f['event_starts_at']   = self::field( 'role', self::TYPE_DATETIME, __( 'Data e hora', 'ohayo-cap-connector' ), array( 'default' => '', 'help' => __( 'Horário de Brasília. O cartaz escreve o dia da semana, a hora e a data a partir daqui. Vazio: o cartaz mostra "SEXTA 20H [dd/mm]".', 'ohayo-cap-connector' ) ) );
		$f['event_venue']       = self::field( 'role', self::TYPE_TEXT, __( 'Lugar', 'ohayo-cap-connector' ), array( 'default' => '[Nome do lugar]', 'required' => true, 'max' => 40 ) );
		$f['event_address']     = self::field( 'role', self::TYPE_TEXT, __( 'Endereço', 'ohayo-cap-connector' ), array( 'default' => '[Rua, número · bairro]', 'required' => true, 'max' => 80 ) );
		$f['event_map_url']     = self::field( 'role', self::TYPE_URL, __( 'Link do mapa', 'ohayo-cap-connector' ), array( 'default' => '', 'help' => __( 'Opcional. Com o link, o endereço vira um link para o mapa.', 'ohayo-cap-connector' ) ) );
		$f['event_lineup']      = self::field( 'role', self::TYPE_TEXT, __( 'Quem toca', 'ohayo-cap-connector' ), array( 'default' => '[Quem toca]', 'required' => true, 'max' => 60 ) );
		$f['event_entry']       = self::field( 'role', self::TYPE_TEXT, __( 'Entrada', 'ohayo-cap-connector' ), array( 'default' => '[Valor]', 'required' => true, 'max' => 32, 'help' => __( 'Texto livre: "Grátis", "R$ 20 na porta".', 'ohayo-cap-connector' ) ) );
		$f['event_body']        = self::field( 'role', self::TYPE_TEXT, __( 'Frase final', 'ohayo-cap-connector' ), array( 'default' => 'Traz a galera. Quem colar, colou.', 'required' => true, 'max' => 80 ) );
		$f['event_share_title'] = self::field( 'role', self::TYPE_TEXT, __( 'Compartilhar · título', 'ohayo-cap-connector' ), array( 'default' => 'Rolê de lançamento Ohayo', 'required' => true, 'max' => 60 ) );
		$f['event_share_text']  = self::field( 'role', self::TYPE_TEXT, __( 'Compartilhar · texto', 'ohayo-cap-connector' ), array( 'default' => 'Drop 03. Sexta, 20h. Chama a galera.', 'required' => true, 'max' => 120, 'help' => __( 'O que vai na mensagem quando alguém usa o botão de compartilhar do cartaz.', 'ohayo-cap-connector' ) ) );

		// 8 · Cadastro.
		$f['signup_title']           = self::field( 'cadastro', self::TYPE_TEXT, __( 'Título', 'ohayo-cap-connector' ), array( 'default' => 'ENTRA PRO ROLÊ', 'required' => true, 'max' => 24 ) );
		$f['signup_heading']         = self::field( 'cadastro', self::TYPE_TEXT, __( 'Frase', 'ohayo-cap-connector' ), array( 'default' => 'Entra pro rolê. A gente avisa quando o drop cair.', 'required' => true, 'max' => 60 ) );
		$f['signup_body']            = self::field( 'cadastro', self::TYPE_TEXTAREA, __( 'Texto', 'ohayo-cap-connector' ), array( 'default' => 'Drop novo, rolê marcado e trilha nova chegam primeiro pra quem tá na lista.', 'required' => true, 'max' => 120 ) );
		$f['signup_field_label']     = self::field( 'cadastro', self::TYPE_TEXT, __( 'Nome do campo', 'ohayo-cap-connector' ), array( 'default' => 'WhatsApp ou e-mail', 'required' => true, 'max' => 24 ) );
		$f['signup_placeholder']     = self::field( 'cadastro', self::TYPE_TEXT, __( 'Exemplo dentro do campo', 'ohayo-cap-connector' ), array( 'default' => '(11) 90000-0000 ou voce@email.com', 'required' => true, 'max' => 40 ) );
		$f['signup_submit_label']    = self::field( 'cadastro', self::TYPE_TEXT, __( 'Botão', 'ohayo-cap-connector' ), array( 'default' => 'Quero entrar', 'required' => true, 'max' => 20 ) );
		$f['signup_privacy_note']    = self::field( 'cadastro', self::TYPE_TEXT, __( 'Nota de privacidade', 'ohayo-cap-connector' ), array( 'default' => 'Sem spam. Só drop, rolê e trilha.', 'required' => true, 'max' => 60 ) );
		$f['signup_success_heading'] = self::field( 'cadastro', self::TYPE_TEXT, __( 'Depois de enviar · título', 'ohayo-cap-connector' ), array( 'default' => 'Pronto, tá no rolê.', 'required' => true, 'max' => 40 ) );
		$f['signup_success_body']    = self::field( 'cadastro', self::TYPE_TEXT, __( 'Depois de enviar · texto', 'ohayo-cap-connector' ), array( 'default' => 'A gente chama quando o drop cair. :|', 'required' => true, 'max' => 80 ) );

		// 9 · Marca irmã.
		$f['sister_eyebrow']   = self::field( 'rodape', self::TYPE_TEXT, __( 'Marca irmã · linha de cima', 'ohayo-cap-connector' ), array( 'default' => 'Marca irmã', 'required' => true, 'max' => 24 ) );
		$f['sister_logo_id']   = self::field( 'rodape', self::TYPE_IMAGE, __( 'Marca irmã · logo da Cap (PNG com partes brancas)', 'ohayo-cap-connector' ), array( 'default' => 0, 'default_image' => 'sister_logo', 'help' => __( 'Aparece sobre fundo preto. Também é o logo da tela "Canal CAP" quando alguém vai para a loja.', 'ohayo-cap-connector' ) ) );
		$f['sister_title']     = self::field( 'rodape', self::TYPE_TEXT, __( 'Marca irmã · título', 'ohayo-cap-connector' ), array( 'default' => 'A gente nasceu da Cap', 'required' => true, 'max' => 32 ) );
		$f['sister_paragraphs'] = self::field( 'rodape', self::TYPE_LINES, __( 'Marca irmã · texto', 'ohayo-cap-connector' ), array( 'default' => array( '[Narrativa do conceito da marca Cap: 2 a 3 frases. Vem do SISTER_BRAND e depois do conector.]' ), 'required' => true, 'max' => 280, 'min_items' => 1, 'max_items' => 3, 'help' => __( 'Um parágrafo por linha, de 1 a 3, até 280 caracteres cada.', 'ohayo-cap-connector' ) ) );
		$f['sister_note']      = self::field( 'rodape', self::TYPE_TEXT, __( 'Marca irmã · nota', 'ohayo-cap-connector' ), array( 'default' => 'As coleções da Ohayo são vendidas e entregues pela loja da Capitão Onigiri.', 'required' => true, 'max' => 120 ) );
		$f['sister_cta_label'] = self::field( 'rodape', self::TYPE_TEXT, __( 'Marca irmã · botão', 'ohayo-cap-connector' ), array( 'default' => 'Conhecer a loja da Cap', 'required' => true, 'max' => 32, 'help' => __( 'Leva para a loja (a URL está na aba 13).', 'ohayo-cap-connector' ) ) );
		$f['sister_photo_1']   = self::field( 'rodape', self::TYPE_IMAGE, __( 'Marca irmã · foto 1', 'ohayo-cap-connector' ), array( 'default' => 0, 'help' => __( 'Opcional, retrato 3:4. Sem foto, a seção mostra o espaço reservado "[Foto Cap 1 · conector]".', 'ohayo-cap-connector' ) ) );
		$f['sister_photo_2']   = self::field( 'rodape', self::TYPE_IMAGE, __( 'Marca irmã · foto 2', 'ohayo-cap-connector' ), array( 'default' => 0 ) );

		// 10 · Cabeçalho e rodapé.
		$f['header_nav']         = self::field(
			'cabecalho',
			self::TYPE_LINKS,
			__( 'Cabeçalho · links', 'ohayo-cap-connector' ),
			array(
				'default'   => array(
					array( 'label' => 'Drop', 'href' => '#drop', 'store' => false ),
					array( 'label' => 'Rolê', 'href' => '#role', 'store' => false ),
					array( 'label' => 'Trilha', 'href' => '#trilha', 'store' => false ),
					array( 'label' => 'A galera', 'href' => '#galera', 'store' => false ),
				),
				'required'  => true,
				'max'       => 24,
				'min_items' => 1,
				'max_items' => 6,
				'help'      => __( 'Os links do cabeçalho, de 1 a 6. Âncoras (#drop) levam para o canal; @loja é a URL da loja e @instagram é o Instagram.', 'ohayo-cap-connector' ),
			)
		);
		$f['header_store_label'] = self::field( 'cabecalho', self::TYPE_TEXT, __( 'Cabeçalho · botão da loja', 'ohayo-cap-connector' ), array( 'default' => 'Loja Cap Oniguiri', 'required' => true, 'max' => 24, 'help' => __( 'O botão leva para a URL da loja (aba 13) e passa pelo aviso da loja.', 'ohayo-cap-connector' ) ) );
		$f['footer_sign']      = self::field( 'cabecalho', self::TYPE_TEXT, __( 'Rodapé · assinatura', 'ohayo-cap-connector' ), array( 'default' => 'Ohayo. Até o próximo rolê.', 'required' => true, 'max' => 40 ) );
		$f['footer_links']     = self::field(
			'cabecalho',
			self::TYPE_LINKS,
			__( 'Rodapé · links', 'ohayo-cap-connector' ),
			array(
				'default'   => array(
					array( 'label' => 'Drop', 'href' => '#drop', 'store' => false ),
					array( 'label' => 'Rolê', 'href' => '#role', 'store' => false ),
					array( 'label' => 'Trilha', 'href' => '#trilha', 'store' => false ),
					array( 'label' => 'A galera', 'href' => '#galera', 'store' => false ),
					array( 'label' => 'Loja Cap Oniguiri', 'href' => '@loja', 'store' => true ),
					array( 'label' => 'Guia de tamanhos', 'href' => '@loja', 'store' => true ),
					array( 'label' => 'Trocas', 'href' => '@loja', 'store' => true ),
					array( 'label' => 'Instagram', 'href' => '@instagram', 'store' => false ),
				),
				'required'  => true,
				'max'       => 32,
				'min_items' => 1,
				'max_items' => 10,
				'help'      => __( 'De 1 a 10 links. Âncoras (#galera) valem. @loja é a URL da loja e @instagram é o Instagram, os dois configurados nesta página.', 'ohayo-cap-connector' ),
			)
		);
		$f['footer_tagline']   = self::field( 'cabecalho', self::TYPE_TEXT, __( 'Rodapé · frase final', 'ohayo-cap-connector' ), array( 'default' => 'Ohayo · uma marca Cap Oniguiri', 'required' => true, 'max' => 48 ) );
		$f['instagram_url']    = self::field( 'cabecalho', self::TYPE_URL, __( 'Instagram', 'ohayo-cap-connector' ), array( 'default' => '', 'help' => __( 'Para onde vai o link "@instagram" do rodapé. Vazio: o link leva para a seção A galera.', 'ohayo-cap-connector' ) ) );

		// 11 · Aviso da loja.
		$f['notice_kicker']      = self::field( 'aviso', self::TYPE_TEXT, __( 'Linha de cima', 'ohayo-cap-connector' ), array( 'default' => 'Indo pra loja', 'required' => true, 'max' => 24 ) );
		$f['notice_title']       = self::field( 'aviso', self::TYPE_TEXT, __( 'Título', 'ohayo-cap-connector' ), array( 'default' => 'Você vai pra loja da Capitão Onigiri', 'required' => true, 'max' => 60 ) );
		$f['notice_items']       = self::field( 'aviso', self::TYPE_LINES, __( 'Itens da lista', 'ohayo-cap-connector' ), array( 'default' => array( 'A Ohayo é uma marca da Capitão Onigiri.', 'As peças são vendidas e entregues pela loja da Cap.', 'Pode confiar: é a casa da gente.' ), 'required' => true, 'max' => 80, 'min_items' => 1, 'max_items' => 4, 'help' => __( 'Um item por linha, de 1 a 4, até 80 caracteres cada.', 'ohayo-cap-connector' ) ) );
		$f['notice_confirm']     = self::field( 'aviso', self::TYPE_TEXT, __( 'Botão de seguir', 'ohayo-cap-connector' ), array( 'default' => 'Bora pra loja ↗', 'required' => true, 'max' => 24 ) );
		$f['notice_cancel']      = self::field( 'aviso', self::TYPE_TEXT, __( 'Botão de ficar', 'ohayo-cap-connector' ), array( 'default' => 'Fica aqui', 'required' => true, 'max' => 24 ) );
		$f['notice_close_label'] = self::field( 'aviso', self::TYPE_TEXT, __( 'Texto do botão de fechar (leitor de tela)', 'ohayo-cap-connector' ), array( 'default' => 'Fechar e ficar na Ohayo', 'required' => true, 'max' => 40 ) );

		// 12 · Busca e compartilhamento.
		$f['meta_title']       = self::field( 'busca', self::TYPE_TEXT, __( 'Título da página (SEO)', 'ohayo-cap-connector' ), array( 'default' => 'Ohayo — Chegou a galera', 'required' => true, 'max' => 60 ) );
		$f['meta_description'] = self::field( 'busca', self::TYPE_TEXTAREA, __( 'Descrição da página (SEO)', 'ohayo-cap-connector' ), array( 'default' => 'Drop 03 tá no ar: camisetas metal, peso de fanzine, modelagem que veste todo mundo.', 'required' => true, 'max' => 160 ) );
		$f['og_image_id']      = self::field( 'busca', self::TYPE_IMAGE, __( 'Imagem de compartilhamento (1200×630)', 'ohayo-cap-connector' ), array( 'default' => 0 ) );

		// 13 · Loja e ajustes.
		$f['store_url']      = self::field( 'loja', self::TYPE_URL, __( 'URL da loja', 'ohayo-cap-connector' ), array( 'default' => '', 'help' => __( 'Vazio usa a página da loja do WooCommerce.', 'ohayo-cap-connector' ) ) );
		$f['player_enabled'] = self::field( 'loja', self::TYPE_BOOL, __( 'Mostrar o player flutuante', 'ohayo-cap-connector' ), array( 'default' => true ) );
		$f['allowed_origin'] = self::field( 'loja', self::TYPE_ORIGINS, __( 'Origem permitida (CORS)', 'ohayo-cap-connector' ), array( 'default' => array(), 'help' => __( 'Um site por linha, só protocolo e domínio. Ex.: https://ohayo.com.br. Só essas origens leem a API pelo navegador.', 'ohayo-cap-connector' ) ) );

		// Retention of the analytics stored by the plugin (DVB-739): a daily job deletes what is older. Read by the plugin, not the landing.
		$f['retention_events_days']  = self::field( 'loja', self::TYPE_NUMBER, __( 'Guardar eventos (cliques, visitas, leads) por quantos dias', 'ohayo-cap-connector' ), array( 'default' => 180, 'required' => true, 'min' => 1, 'max' => 730, 'help' => __( 'Os gráficos do painel usam esses eventos. De 1 a 730 dias; uma rotina diária apaga os mais antigos.', 'ohayo-cap-connector' ) ) );
		$f['retention_errors_days']  = self::field( 'loja', self::TYPE_NUMBER, __( 'Guardar erros do site por quantos dias', 'ohayo-cap-connector' ), array( 'default' => 90, 'required' => true, 'min' => 1, 'max' => 730 ) );
		$f['retention_access_days']  = self::field( 'loja', self::TYPE_NUMBER, __( 'Guardar acessos por quantos dias', 'ohayo-cap-connector' ), array( 'default' => 30, 'required' => true, 'min' => 1, 'max' => 730, 'help' => __( 'Os acessos são o registro mais volumoso, por isso ficam menos tempo.', 'ohayo-cap-connector' ) ) );
		$f['retention_metrics_days'] = self::field( 'loja', self::TYPE_NUMBER, __( 'Guardar dados de monitoramento por quantos dias', 'ohayo-cap-connector' ), array( 'default' => 60, 'required' => true, 'min' => 1, 'max' => 730 ) );

		// 14 · Privacidade: the text of the site's /privacidade page (DVB-745). Not part of the landing page itself.
		$f['privacy_title']   = self::field( 'privacidade', self::TYPE_TEXT, __( 'Título da página', 'ohayo-cap-connector' ), array( 'default' => 'Política de privacidade', 'required' => true, 'max' => 80 ) );
		$f['privacy_updated'] = self::field( 'privacidade', self::TYPE_TEXT, __( 'Atualizada em', 'ohayo-cap-connector' ), array( 'default' => '2026-12-03', 'required' => true, 'max' => 10, 'date' => 'Y-m-d', 'help' => __( 'A data da última revisão do texto. Mude quando o texto mudar.', 'ohayo-cap-connector' ) ) );
		$f['privacy_body']    = self::field( 'privacidade', self::TYPE_TEXTAREA, __( 'Texto', 'ohayo-cap-connector' ), array( 'default' => PrivacyDefault::body(), 'required' => true, 'max' => 20000, 'rows' => 24, 'empty_is_default' => true, 'help' => __( 'Formatação: "## " no começo da linha faz um título, "- " faz um item de lista, **negrito** deixa em negrito e uma linha em branco separa os parágrafos. Vazio: volta o texto padrão.', 'ohayo-cap-connector' ) ) );

		return $f;
	}

	/** A track as one editable line: "Title | Artist", plus " | m:ss" and " | link" only when they are set. */
	public static function track_line( array $track ): string {
		$seconds  = isset( $track['durationSec'] ) ? (int) $track['durationSec'] : 0;
		$duration = $seconds > 0 ? sprintf( '%d:%02d', intdiv( $seconds, 60 ), $seconds % 60 ) : '';
		$url      = (string) ( $track['spotifyUrl'] ?? '' );
		$line     = $track['title'] . ' | ' . $track['artist'];
		if ( '' !== $duration || '' !== $url ) {
			$line .= ' | ' . $duration;
		}
		if ( '' !== $url ) {
			$line .= ' | ' . $url;
		}
		return $line;
	}

	/**
	 * Modo protagonista as the site shows it today: water, fire and wind, each with its bundled photo (`slot`).
	 *
	 * @return array<int, array{image: int, slot: string, caption: string, element: string}>
	 */
	public static function protag_default_items(): array {
		return array(
			array( 'image' => 0, 'slot' => 'protag_water', 'caption' => '01 · Água — dragão', 'element' => 'water' ),
			array( 'image' => 0, 'slot' => 'protag_fire', 'caption' => '02 · Fogo — anel', 'element' => 'fire' ),
			array( 'image' => 0, 'slot' => 'protag_wind', 'caption' => '03 · Vento — corte', 'element' => 'wind' ),
		);
	}

	/**
	 * A galera as the site shows it today: four photos and four provisional ones, each with its bundled photo (`slot`).
	 *
	 * @return array<int, array{image: int, slot: string, caption: string, element: string}>
	 */
	public static function galera_default_items(): array {
		$captions = array( 'Festa em casa', 'Sofá das pelúcias', 'Fila do rolê', 'Espelho do quarto', '[Lookinho de cliente]', '[Lookinho de cliente]', '[Lookinho de cliente]', '[Lookinho de cliente]' );
		$items    = array();
		foreach ( $captions as $i => $caption ) {
			$items[] = array( 'image' => 0, 'slot' => 'snap_' . ( $i + 1 ), 'caption' => $caption, 'element' => '' );
		}
		return $items;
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
				'group'         => $group,
				'type'          => $type,
				'label'         => $label,
				'help'          => '',
				'required'      => false,
				'max'           => 0,
				'default'       => '',
				'live'          => true,
				'default_image' => '',
				'pattern'       => '',
				'min'           => 0,
			),
			$extra
		);
	}
}
