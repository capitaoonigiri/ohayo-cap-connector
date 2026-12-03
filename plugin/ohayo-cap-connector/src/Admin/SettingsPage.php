<?php
/**
 * The "Ohayo" admin menu: one form with tabs, saved through admin-post.php.
 * Save flow: nonce + capability → validate → (errors: back to the form with every message, nothing saved)
 * or (ok: write the option, flush the cache).
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Admin;

use OhayoCap\Landing\Images;
use OhayoCap\Landing\Products;
use OhayoCap\Plugin;
use OhayoCap\Settings\Defaults;
use OhayoCap\Settings\Repository;
use OhayoCap\Settings\Schema;
use OhayoCap\Settings\Service;
use OhayoCap\Settings\Spotify;

defined( 'ABSPATH' ) || exit;

class SettingsPage {

	public const SLUG   = 'ohayo-cap';
	public const ACTION = 'ohayo_cap_save';
	private const NONCE = 'ohayo_cap_save';

	public function __construct(
		private readonly Service $service,
		private readonly Repository $repository
	) {}

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function add_menu(): void {
		add_menu_page(
			__( 'Ohayo', 'ohayo-cap-connector' ),
			__( 'Ohayo', 'ohayo-cap-connector' ),
			Plugin::CAPABILITY,
			self::SLUG,
			array( $this, 'render' ),
			Branding::asset_url( Branding::MENU_ICON ),
			56
		);
	}

	public function enqueue( string $hook ): void {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_media();
		// The landing's own fonts (same stylesheet as its layout), so the page sketches read like the page.
		wp_enqueue_style( 'ohayo-cap-fonts', 'https://fonts.googleapis.com/css2?family=Bungee&family=Space+Grotesk:wght@400;500;700&family=Space+Mono:wght@400;700&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'ohayo-cap-admin', OHAYO_CAP_URL . 'assets/admin.css', array( 'ohayo-cap-fonts' ), Branding::asset_version( 'admin.css' ) );
		wp_enqueue_script( 'ohayo-cap-admin', OHAYO_CAP_URL . 'assets/admin.js', array(), Branding::asset_version( 'admin.js' ), true );
		wp_localize_script(
			'ohayo-cap-admin',
			'ohayoCap',
			array(
				'pick'   => __( 'Escolher imagem', 'ohayo-cap-connector' ),
				'choose' => __( 'Usar esta imagem', 'ohayo-cap-connector' ),
				'many'   => __( 'Escolher fotos', 'ohayo-cap-connector' ),
				'upload' => rest_url( 'wp/v2/media' ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
				'busy'   => __( 'Enviando…', 'ohayo-cap-connector' ),
				'restore' => __( 'Voltar a lista para o padrão do plugin? O que foi mudado nela some quando você salvar.', 'ohayo-cap-connector' ),
				'failed' => __( 'Não foi possível enviar esta imagem. Use JPG, PNG ou WebP.', 'ohayo-cap-connector' ),
				'site'   => __( 'foto padrão do site', 'ohayo-cap-connector' ),
			)
		);
	}

	public function handle_save(): void {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Você não tem permissão para editar o conteúdo da Ohayo.', 'ohayo-cap-connector' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::NONCE );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$input  = isset( $_POST['ohayo'] ) && is_array( $_POST['ohayo'] ) ? wp_unslash( $_POST['ohayo'] ) : array();
		$errors = $this->service->save( $input );

		$draft_key = 'ohayo_cap_draft_' . get_current_user_id();
		if ( $errors ) {
			set_transient( $draft_key, array( 'input' => $input, 'errors' => $errors ), MINUTE_IN_SECONDS );
			$status = 'error';
		} else {
			delete_transient( $draft_key );
			$status = 'saved';
		}

		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'ohayo_status' => $status ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function render(): void {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Você não tem permissão para ver esta página.', 'ohayo-cap-connector' ), '', array( 'response' => 403 ) );
		}

		$status = isset( $_GET['ohayo_status'] ) ? sanitize_key( wp_unslash( $_GET['ohayo_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$draft  = 'error' === $status ? get_transient( 'ohayo_cap_draft_' . get_current_user_id() ) : false;
		$errors = is_array( $draft ) ? (array) $draft['errors'] : array();
		$values = is_array( $draft ) ? array_merge( $this->repository->all(), (array) $draft['input'] ) : $this->repository->all();
		$groups = Schema::groups();
		$first  = array_key_first( $groups );
		$active = $first;
		foreach ( array_keys( $errors ) as $id ) {
			$active = Schema::fields()[ $id ]['group'];
			break;
		}
		?>
		<div class="wrap ohayo-cap">
			<h1 class="ohayo-cap__title">
				<img class="ohayo-cap__logo" src="<?php echo esc_url( Branding::asset_url( Branding::WORDMARK ) ); ?>" alt="Ohayo" height="34" />
				<span><?php esc_html_e( 'conteúdo da landing', 'ohayo-cap-connector' ); ?></span>
			</h1>

			<?php if ( 'saved' === $status ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Salvo. A landing já puxa o conteúdo novo.', 'ohayo-cap-connector' ); ?></p></div>
			<?php elseif ( $errors ) : ?>
				<div class="notice notice-error"><p><strong><?php esc_html_e( 'Nada foi salvo. Corrija e tente de novo:', 'ohayo-cap-connector' ); ?></strong></p>
					<ul class="ohayo-cap__errors">
						<?php foreach ( $errors as $message ) : ?>
							<li><?php echo esc_html( $message ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<?php $this->render_page_map(); ?>

			<h2 class="nav-tab-wrapper ohayo-cap__tabs">
				<?php foreach ( $groups as $id => $label ) : ?>
					<a href="#ohayo-tab-<?php echo esc_attr( $id ); ?>" class="nav-tab<?php echo $id === $active ? ' nav-tab-active' : ''; ?>" data-tab="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?><?php echo Schema::group_is_live( $id ) ? '' : ' <span class="ohayo-cap__soon">' . esc_html__( 'em breve', 'ohayo-cap-connector' ) . '</span>'; ?></a>
				<?php endforeach; ?>
			</h2>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<?php wp_nonce_field( self::NONCE ); ?>
				<datalist id="ohayo-link-targets">
					<?php foreach ( array( '#topo', '#drop', '#protagonista', '#trilha', '#galera', '#role', '#entra', '#cap', '@loja', '@instagram' ) as $target ) : ?>
						<option value="<?php echo esc_attr( $target ); ?>"></option>
					<?php endforeach; ?>
				</datalist>

				<?php foreach ( $groups as $group_id => $group_label ) : ?>
					<section id="ohayo-tab-<?php echo esc_attr( $group_id ); ?>" class="ohayo-cap__panel" data-panel="<?php echo esc_attr( $group_id ); ?>"<?php echo $group_id === $active ? '' : ' hidden'; ?>>
						<p class="ohayo-cap__intro"><?php echo esc_html( Schema::group_intro( $group_id ) ); ?></p>
						<div class="ohayo-cap__split<?php echo $this->has_preview( $group_id ) ? ' has-preview' : ''; ?>">
							<div class="ohayo-cap__fields">
								<table class="form-table" role="presentation">
									<?php
									foreach ( Schema::fields() as $id => $def ) {
										if ( $def['group'] !== $group_id ) {
											continue;
										}
										$this->render_row( $id, $def, $values[ $id ] ?? $def['default'], $errors[ $id ] ?? '' );
									}
									?>
								</table>
							</div>
							<?php $this->render_preview( $group_id, $values ); ?>
						</div>
					</section>
				<?php endforeach; ?>

<?php submit_button( __( 'Salvar', 'ohayo-cap-connector' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * @param array<string, mixed> $def
	 */
	private function render_row( string $id, array $def, mixed $value, string $error ): void {
		$name  = 'ohayo[' . $id . ']';
		$dom   = 'ohayo-' . $id;
		$limit = (int) $def['max'];
		?>
		<tr<?php echo $error ? ' class="ohayo-cap__invalid"' : ''; ?>>
			<th scope="row"><label for="<?php echo esc_attr( $dom ); ?>"><?php echo esc_html( (string) $def['label'] ); ?><?php echo $def['required'] ? ' <span aria-hidden="true">*</span>' : ''; ?></label><?php echo $def['live'] ? '' : ' <span class="ohayo-cap__soon" title="' . esc_attr__( 'Já é guardado, mas a landing ainda não lê este campo', 'ohayo-cap-connector' ) . '">' . esc_html__( 'em breve na landing', 'ohayo-cap-connector' ) . '</span>'; ?></th>
			<td>
				<?php
				switch ( $def['type'] ) {
					case Schema::TYPE_BOOL:
						printf( '<label><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s /> %4$s</label>', esc_attr( $dom ), esc_attr( $name ), checked( ! empty( $value ), true, false ), esc_html__( 'Ligado', 'ohayo-cap-connector' ) );
						break;
					case Schema::TYPE_TEXTAREA:
						printf( '<textarea id="%1$s" name="%2$s" rows="%5$d" class="large-text"%3$s>%4$s</textarea>', esc_attr( $dom ), esc_attr( $name ), $limit ? ' maxlength="' . (int) $limit . '"' : '', esc_textarea( (string) $value ), (int) ( $def['rows'] ?? 3 ) );
						break;
					case Schema::TYPE_LINES:
					case Schema::TYPE_ORIGINS:
						printf( '<textarea id="%1$s" name="%2$s" rows="5" class="large-text code">%3$s</textarea>', esc_attr( $dom ), esc_attr( $name ), esc_textarea( is_array( $value ) ? implode( "\n", array_map( 'strval', $value ) ) : (string) $value ) );
						break;
					case Schema::TYPE_LINKS:
						$this->render_links( $id, $def, $value );
						break;
					case Schema::TYPE_PHOTOS:
						$this->render_photos( $id, $def, $value );
						break;
					case Schema::TYPE_TRACKS:
						printf( '<textarea id="%1$s" name="%2$s" rows="8" class="large-text code">%3$s</textarea>', esc_attr( $dom ), esc_attr( $name ), esc_textarea( $this->tracks_to_text( $value ) ) );
						break;
					case Schema::TYPE_NUMBER:
						printf( '<input type="number" id="%1$s" name="%2$s" value="%3$s" min="%4$d" max="%5$d" step="1" class="small-text" />', esc_attr( $dom ), esc_attr( $name ), esc_attr( (string) $value ), (int) $def['min'], $limit );
						break;
					case Schema::TYPE_DATETIME:
						printf( '<input type="datetime-local" id="%1$s" name="%2$s" value="%3$s" />', esc_attr( $dom ), esc_attr( $name ), esc_attr( (string) $value ) );
						break;
					case Schema::TYPE_CHIPS:
						$this->render_chips( $id, $def, $value );
						break;
					case Schema::TYPE_URL:
						printf( '<input type="url" id="%1$s" name="%2$s" value="%3$s" class="regular-text code" placeholder="https://" />', esc_attr( $dom ), esc_attr( $name ), esc_attr( (string) $value ) );
						break;
					case Schema::TYPE_SPOTIFY:
						// Text, not url: the embed code and spotify: URIs must get through the browser's own check.
						printf( '<input type="text" id="%1$s" name="%2$s" value="%3$s" class="large-text code" placeholder="https://open.spotify.com/playlist/…" spellcheck="false" autocomplete="off" />', esc_attr( $dom ), esc_attr( $name ), esc_attr( (string) $value ) );
						break;
					case Schema::TYPE_IMAGE:
						$this->render_image( $dom, $name, (int) $value, (string) $def['default_image'] );
						break;
					case Schema::TYPE_CATEGORY:
						$this->render_category( $dom, $name, (string) $value );
						break;
					default:
						printf( '<input type="%5$s" id="%1$s" name="%2$s" value="%3$s" class="regular-text"%4$s />', esc_attr( $dom ), esc_attr( $name ), esc_attr( (string) $value ), $limit ? ' maxlength="' . (int) $limit . '"' : '', empty( $def['date'] ) ? 'text' : 'date' );
				}
				if ( $limit && in_array( $def['type'], array( Schema::TYPE_TEXT, Schema::TYPE_TEXTAREA ), true ) ) {
					/* translators: %d: character limit. */
					echo '<span class="ohayo-cap__limit">' . esc_html( sprintf( __( 'até %d caracteres', 'ohayo-cap-connector' ), $limit ) ) . '</span>';
				}
				if ( $error ) {
					echo '<p class="ohayo-cap__error" role="alert">' . esc_html( $error ) . '</p>';
				}
				if ( $def['help'] ) {
					echo '<p class="description">' . esc_html( (string) $def['help'] ) . '</p>';
				}
				if ( Schema::TYPE_SPOTIFY === $def['type'] ) {
					$this->render_spotify_preview( (string) $this->repository->get( $id ) ); // The saved value, not a rejected draft.
				}
				?>
			</td>
		</tr>
		<?php
	}

	/** The Spotify player for a valid saved value (DVB-746), so the editor sees the playlist they pasted is the right one. */
	private function render_spotify_preview( string $saved ): void {
		$embed = '' !== trim( $saved ) ? Spotify::embed_url( $saved ) : null;
		if ( null === $embed ) {
			return;
		}
		printf(
			'<div class="ohayo-cap__spotify"><p class="ohayo-cap__spotify-label">%1$s</p><iframe src="%2$s" title="%3$s" width="100%%" height="152" loading="lazy" allow="encrypted-media"></iframe></div>',
			esc_html__( 'Prévia do que está salvo:', 'ohayo-cap-connector' ),
			esc_url( $embed ),
			esc_attr__( 'Prévia do player do Spotify', 'ohayo-cap-connector' )
		);
	}

	/**
	 * An image field. While no image is chosen it shows the photo the site uses today (bundled in the plugin), marked as
	 * such; choosing one replaces it, and "Remover" brings the site's photo back.
	 */
	private function render_image( string $dom, string $name, int $attachment_id, string $default_key = '' ): void {
		$chosen  = $attachment_id ? wp_get_attachment_image_url( $attachment_id, 'medium' ) : '';
		$default = '' !== $default_key ? Defaults::image( $default_key ) : null;
		$shown   = $chosen ? $chosen : ( $default ? $default['src'] : '' );
		?>
		<div class="ohayo-cap__image" data-image-field<?php echo $default ? ' data-default="' . esc_url( $default['src'] ) . '"' : ''; ?>>
			<input type="hidden" id="<?php echo esc_attr( $dom ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $attachment_id ); ?>" />
			<img src="<?php echo esc_url( (string) $shown ); ?>" alt="" <?php echo $shown ? '' : 'hidden'; ?> />
			<?php if ( $default ) : ?>
				<span class="ohayo-cap__soon ohayo-cap__default-note"<?php echo $chosen ? ' hidden' : ''; ?>><?php esc_html_e( 'foto padrão do site', 'ohayo-cap-connector' ); ?></span>
			<?php endif; ?>
			<button type="button" class="button" data-pick><?php esc_html_e( 'Escolher imagem', 'ohayo-cap-connector' ); ?></button>
			<button type="button" class="button-link" data-clear<?php echo $chosen ? '' : ' hidden'; ?>><?php echo $default ? esc_html__( 'Voltar para a foto do site', 'ohayo-cap-connector' ) : esc_html__( 'Remover', 'ohayo-cap-connector' ); ?></button>
		</div>
		<?php
	}

	/**
	 * A link list (DVB-725): one row per link with its text, its target and the store-notice toggle, a trash button per
	 * row, a + button to add one and "Restaurar padrão" to bring back the plugin's links. The rows post as
	 * `ohayo[id][n][label|href|store]`; admin.js renumbers them after every add, delete or move.
	 *
	 * @param array<string, mixed> $def
	 */
	private function render_links( string $id, array $def, mixed $value ): void {
		$rows     = $this->link_list( $value );
		$defaults = $this->link_list( $def['default'] );
		$max      = (int) $def['max_items'];
		?>
		<div class="oc-rep" data-links="<?php echo esc_attr( $id ); ?>" data-max="<?php echo (int) $max; ?>" data-defaults="<?php echo esc_attr( (string) wp_json_encode( $defaults ) ); ?>">
			<div class="oc-rep__head" aria-hidden="true"><span><?php esc_html_e( 'Texto', 'ohayo-cap-connector' ); ?></span><span><?php esc_html_e( 'Link', 'ohayo-cap-connector' ); ?></span></div>
			<div class="oc-rep__rows" id="ohayo-<?php echo esc_attr( $id ); ?>" data-rows data-empty="<?php esc_attr_e( 'Nenhum link. Clique em Adicionar link ou em Restaurar padrão.', 'ohayo-cap-connector' ); ?>">
				<?php
				foreach ( $rows as $n => $row ) {
					$this->link_row( $id, (int) $def['max'], (string) $n, $row );
				}
				?>
			</div>
			<template data-row-template><?php $this->link_row( $id, (int) $def['max'], '__n__', array( 'label' => '', 'href' => '', 'store' => false ) ); ?></template>
			<p class="oc-rep__bar">
				<button type="button" class="button oc-rep__add" data-rep-add><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Adicionar link', 'ohayo-cap-connector' ); ?></button>
				<button type="button" class="button-link" data-rep-reset><span class="dashicons dashicons-undo" aria-hidden="true"></span> <?php esc_html_e( 'Restaurar padrão', 'ohayo-cap-connector' ); ?></button>
				<?php /* translators: %d: maximum number of links. */ ?>
				<span class="oc-rep__count description"><?php echo esc_html( sprintf( __( 'até %d links', 'ohayo-cap-connector' ), $max ) ); ?></span>
			</p>
		</div>
		<?php
	}

	/** @param array{label: string, href: string, store: bool} $row */
	private function link_row( string $id, int $limit, string $n, array $row ): void {
		$base = 'ohayo[' . $id . '][' . $n . ']';
		?>
		<div class="oc-rep__row" data-row>
			<input type="text" name="<?php echo esc_attr( $base . '[label]' ); ?>" data-k="label" value="<?php echo esc_attr( $row['label'] ); ?>"<?php echo $limit ? ' maxlength="' . (int) $limit . '"' : ''; ?> placeholder="<?php esc_attr_e( 'Texto do botão', 'ohayo-cap-connector' ); ?>" aria-label="<?php esc_attr_e( 'Texto do link', 'ohayo-cap-connector' ); ?>" />
			<input type="text" class="code" name="<?php echo esc_attr( $base . '[href]' ); ?>" data-k="href" value="<?php echo esc_attr( $row['href'] ); ?>" placeholder="https://…, #ancora, @loja" aria-label="<?php esc_attr_e( 'Para onde o link leva', 'ohayo-cap-connector' ); ?>" list="ohayo-link-targets" />
			<label class="oc-rep__store" title="<?php esc_attr_e( 'Antes de abrir, mostra o aviso de que a pessoa vai para a loja da Cap', 'ohayo-cap-connector' ); ?>"><input type="checkbox" name="<?php echo esc_attr( $base . '[store]' ); ?>" data-k="store" value="1" <?php checked( $row['store'] ); ?> /> <?php esc_html_e( 'aviso da loja', 'ohayo-cap-connector' ); ?></label>
			<span class="oc-rep__tools">
				<button type="button" class="button-link oc-rep__icon" data-rep-up aria-label="<?php esc_attr_e( 'Subir', 'ohayo-cap-connector' ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
				<button type="button" class="button-link oc-rep__icon" data-rep-down aria-label="<?php esc_attr_e( 'Descer', 'ohayo-cap-connector' ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
				<button type="button" class="button-link oc-rep__icon oc-rep__del" data-rep-del aria-label="<?php esc_attr_e( 'Excluir link', 'ohayo-cap-connector' ); ?>" title="<?php esc_attr_e( 'Excluir', 'ohayo-cap-connector' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
			</span>
		</div>
		<?php
	}

	/**
	 * A chip list (DVB-736): one row per chip with its text and its tone, arrows to reorder, a trash button, "Adicionar
	 * chip" and "Restaurar padrão". Rows post as `ohayo[id][n][label|tone]` and share the link list's script (admin.js).
	 *
	 * @param array<string, mixed> $def
	 */
	private function render_chips( string $id, array $def, mixed $value ): void {
		$rows = $this->chip_list( $value );
		$max  = (int) $def['max_items'];
		?>
		<div class="oc-rep oc-rep--chips" data-chips="<?php echo esc_attr( $id ); ?>" data-max="<?php echo (int) $max; ?>" data-defaults="<?php echo esc_attr( (string) wp_json_encode( $this->chip_list( $def['default'] ) ) ); ?>">
			<div class="oc-rep__head" aria-hidden="true"><span><?php esc_html_e( 'Texto', 'ohayo-cap-connector' ); ?></span><span><?php esc_html_e( 'Cor', 'ohayo-cap-connector' ); ?></span></div>
			<div class="oc-rep__rows" id="ohayo-<?php echo esc_attr( $id ); ?>" data-rows data-empty="<?php esc_attr_e( 'Nenhum chip. Clique em Adicionar chip ou em Restaurar padrão.', 'ohayo-cap-connector' ); ?>">
				<?php
				foreach ( $rows as $n => $row ) {
					$this->chip_row( $id, (int) $def['max'], (string) $n, $row );
				}
				?>
			</div>
			<template data-row-template><?php $this->chip_row( $id, (int) $def['max'], '__n__', array( 'label' => '', 'tone' => 'default' ) ); ?></template>
			<p class="oc-rep__bar">
				<button type="button" class="button oc-rep__add" data-rep-add><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Adicionar chip', 'ohayo-cap-connector' ); ?></button>
				<button type="button" class="button-link" data-rep-reset><span class="dashicons dashicons-undo" aria-hidden="true"></span> <?php esc_html_e( 'Restaurar padrão', 'ohayo-cap-connector' ); ?></button>
				<?php /* translators: 1: minimum chips, 2: maximum chips. */ ?>
				<span class="oc-rep__count description"><?php echo esc_html( sprintf( __( 'de %1$d a %2$d chips', 'ohayo-cap-connector' ), max( 1, (int) $def['min_items'] ), $max ) ); ?></span>
			</p>
		</div>
		<?php
	}

	/** @param array{label: string, tone: string} $row */
	private function chip_row( string $id, int $limit, string $n, array $row ): void {
		$base  = 'ohayo[' . $id . '][' . $n . ']';
		$names = array(
			'default' => __( 'branco (default)', 'ohayo-cap-connector' ),
			'drop'    => __( 'roxo (drop)', 'ohayo-cap-connector' ),
			'new'     => __( 'magenta (new)', 'ohayo-cap-connector' ),
			'acid'    => __( 'verde (acid)', 'ohayo-cap-connector' ),
			'soldout' => __( 'vermelho (soldout)', 'ohayo-cap-connector' ),
		);
		?>
		<div class="oc-rep__row" data-row>
			<input type="text" name="<?php echo esc_attr( $base . '[label]' ); ?>" data-k="label" value="<?php echo esc_attr( $row['label'] ); ?>"<?php echo $limit ? ' maxlength="' . (int) $limit . '"' : ''; ?> placeholder="<?php esc_attr_e( 'Texto do chip', 'ohayo-cap-connector' ); ?>" aria-label="<?php esc_attr_e( 'Texto do chip', 'ohayo-cap-connector' ); ?>" />
			<select name="<?php echo esc_attr( $base . '[tone]' ); ?>" data-k="tone" aria-label="<?php esc_attr_e( 'Cor do chip', 'ohayo-cap-connector' ); ?>">
				<?php foreach ( Schema::TONES as $tone ) : ?>
					<option value="<?php echo esc_attr( $tone ); ?>" <?php selected( $row['tone'], $tone ); ?>><?php echo esc_html( $names[ $tone ] ?? $tone ); ?></option>
				<?php endforeach; ?>
			</select>
			<span class="oc-rep__tools">
				<button type="button" class="button-link oc-rep__icon" data-rep-up aria-label="<?php esc_attr_e( 'Subir', 'ohayo-cap-connector' ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
				<button type="button" class="button-link oc-rep__icon" data-rep-down aria-label="<?php esc_attr_e( 'Descer', 'ohayo-cap-connector' ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
				<button type="button" class="button-link oc-rep__icon oc-rep__del" data-rep-del aria-label="<?php esc_attr_e( 'Excluir chip', 'ohayo-cap-connector' ); ?>" title="<?php esc_attr_e( 'Excluir', 'ohayo-cap-connector' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
			</span>
		</div>
		<?php
	}

	/**
	 * The chips as rows: from the saved array, the rows of a rejected draft, or the old "Texto | tom" text. A tone the
	 * plugin does not know falls back to default.
	 *
	 * @return array<int, array{label: string, tone: string}>
	 */
	private function chip_list( mixed $chips ): array {
		$rows  = array();
		$items = is_array( $chips ) ? $chips : (array) preg_split( '/\R/u', (string) $chips );
		foreach ( $items as $chip ) {
			if ( is_array( $chip ) ) {
				$label = (string) ( $chip['label'] ?? '' );
				$tone  = strtolower( (string) ( $chip['tone'] ?? '' ) );
			} else {
				$parts = array_map( 'trim', explode( '|', (string) $chip, 2 ) );
				$label = $parts[0];
				$tone  = strtolower( $parts[1] ?? '' );
			}
			if ( '' === trim( $label ) ) {
				continue;
			}
			$rows[] = array(
				'label' => $label,
				'tone'  => in_array( $tone, Schema::TONES, true ) ? $tone : 'default',
			);
		}
		return $rows;
	}

	/**
	 * A photo list (DVB-726):a grid of cards, one per photo, with its caption (and, for Modo protagonista, the drawing).
	 * "Adicionar fotos" picks several from the library, files dropped on the grid are uploaded to it, a card is dragged
	 * (or moved with the arrows) to reorder and removed with the trash button. "Restaurar padrão" brings back the site's
	 * photos. Cards post as `ohayo[id][n][image|slot|caption|element]`; admin.js renumbers them.
	 *
	 * @param array<string, mixed> $def
	 */
	private function render_photos( string $id, array $def, mixed $value ): void {
		$rows     = $this->photo_list( $value );
		$defaults = array_map(
			static function ( array $item ): array {
				$image       = Defaults::image( $item['slot'] );
				$item['src'] = $image ? $image['src'] : '';
				return $item;
			},
			$this->photo_list( $def['default'] )
		);
		$elements = ! empty( $def['elements'] );
		$max      = (int) $def['max_items'];
		?>
		<div class="oc-gallery" data-photos="<?php echo esc_attr( $id ); ?>" data-max="<?php echo (int) $max; ?>" data-defaults="<?php echo esc_attr( (string) wp_json_encode( $defaults ) ); ?>">
			<div class="oc-gallery__bar">
				<button type="button" class="button button-primary" data-photos-add><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Adicionar fotos', 'ohayo-cap-connector' ); ?></button>
				<button type="button" class="button-link" data-rep-reset><span class="dashicons dashicons-undo" aria-hidden="true"></span> <?php esc_html_e( 'Restaurar padrão', 'ohayo-cap-connector' ); ?></button>
				<?php /* translators: %d: maximum number of photos. */ ?>
				<span class="description"><?php echo esc_html( sprintf( __( 'Até %d fotos. Arraste uma foto para mudar a ordem; solte arquivos do computador aqui para enviar ao WordPress.', 'ohayo-cap-connector' ), $max ) ); ?></span>
			</div>
			<div class="oc-gallery__grid" id="ohayo-<?php echo esc_attr( $id ); ?>" data-rows>
				<?php
				foreach ( $rows as $n => $row ) {
					$this->photo_card( $id, (int) $def['max'], $elements, (string) $n, $row );
				}
				?>
			</div>
			<template data-row-template><?php $this->photo_card( $id, (int) $def['max'], $elements, '__n__', array( 'image' => 0, 'slot' => '', 'caption' => '', 'element' => $elements ? 'water' : '' ) ); ?></template>
		</div>
		<?php
	}

	/** @param array{image: int, slot: string, caption: string, element: string} $row */
	private function photo_card( string $id, int $limit, bool $elements, string $n, array $row ): void {
		$base    = 'ohayo[' . $id . '][' . $n . ']';
		$chosen  = $row['image'] ? wp_get_attachment_image_url( $row['image'], 'medium' ) : '';
		$default = '' !== $row['slot'] ? Defaults::image( $row['slot'] ) : null;
		$shown   = $chosen ? $chosen : ( $default ? $default['src'] : '' );
		?>
		<div class="oc-slot" data-row draggable="true">
			<div class="oc-slot__thumb">
				<span class="oc-slot__n" data-n><?php echo '__n__' === $n ? '' : (int) $n + 1; ?></span>
				<img src="<?php echo esc_url( (string) $shown ); ?>" alt="" draggable="false" <?php echo $shown ? '' : 'hidden'; ?> />
				<span class="oc-slot__note"<?php echo ! $chosen && $default ? '' : ' hidden'; ?>><?php esc_html_e( 'foto padrão do site', 'ohayo-cap-connector' ); ?></span>
				<span class="oc-slot__busy" hidden></span>
			</div>
			<input type="hidden" name="<?php echo esc_attr( $base . '[image]' ); ?>" data-k="image" value="<?php echo esc_attr( (string) $row['image'] ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( $base . '[slot]' ); ?>" data-k="slot" value="<?php echo esc_attr( $row['slot'] ); ?>" />
			<input type="text" name="<?php echo esc_attr( $base . '[caption]' ); ?>" data-k="caption" value="<?php echo esc_attr( $row['caption'] ); ?>"<?php echo $limit ? ' maxlength="' . (int) $limit . '"' : ''; ?> placeholder="<?php esc_attr_e( 'Legenda', 'ohayo-cap-connector' ); ?>" aria-label="<?php esc_attr_e( 'Legenda da foto', 'ohayo-cap-connector' ); ?>" />
			<?php if ( $elements ) : ?>
				<select name="<?php echo esc_attr( $base . '[element]' ); ?>" data-k="element" aria-label="<?php esc_attr_e( 'Desenho por cima da foto', 'ohayo-cap-connector' ); ?>">
					<?php foreach ( array( 'water' => __( 'Água · dragão', 'ohayo-cap-connector' ), 'fire' => __( 'Fogo · anel', 'ohayo-cap-connector' ), 'wind' => __( 'Vento · cortes', 'ohayo-cap-connector' ) ) as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $row['element'], $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
			<div class="oc-slot__actions">
				<button type="button" class="button button-small" data-slot-pick><?php esc_html_e( 'Trocar', 'ohayo-cap-connector' ); ?></button>
				<span class="oc-slot__move">
					<button type="button" class="button button-small" data-rep-up aria-label="<?php esc_attr_e( 'Mover para trás', 'ohayo-cap-connector' ); ?>">←</button>
					<button type="button" class="button button-small" data-rep-down aria-label="<?php esc_attr_e( 'Mover para frente', 'ohayo-cap-connector' ); ?>">→</button>
				</span>
				<button type="button" class="button-link oc-rep__icon oc-rep__del" data-rep-del aria-label="<?php esc_attr_e( 'Excluir foto', 'ohayo-cap-connector' ); ?>" title="<?php esc_attr_e( 'Excluir', 'ohayo-cap-connector' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
			</div>
		</div>
		<?php
	}

	private function render_category( string $dom, string $name, string $selected ): void {
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		echo '<select id="' . esc_attr( $dom ) . '" name="' . esc_attr( $name ) . '">';
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $term->slug ), selected( $selected, $term->slug, false ), esc_html( $term->name ) );
			}
		}
		echo '</select>';
	}

	/**
	 * A link list as rows, from the saved array, the rows of a rejected draft or the text of an older form.
	 *
	 * @return array<int, array{label: string, href: string, store: bool}>
	 */
	private function link_list( mixed $links ): array {
		$rows = array();
		if ( is_array( $links ) ) {
			foreach ( $links as $link ) {
				if ( is_array( $link ) ) {
					$rows[] = array(
						'label' => (string) ( $link['label'] ?? '' ),
						'href'  => (string) ( $link['href'] ?? '' ),
						'store' => ! empty( $link['store'] ),
					);
				}
			}
			return $rows;
		}
		foreach ( preg_split( '/\R/u', (string) $links ) ?: array() as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( '' !== $parts[0] ) {
				$rows[] = array(
					'label' => $parts[0],
					'href'  => $parts[1] ?? '',
					'store' => isset( $parts[2] ) && 'loja' === strtolower( $parts[2] ),
				);
			}
		}
		return $rows;
	}

	/**
	 * A photo list as rows, from the saved array or the rows of a rejected draft.
	 *
	 * @return array<int, array{image: int, slot: string, caption: string, element: string}>
	 */
	private function photo_list( mixed $items ): array {
		$rows = array();
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			if ( is_array( $item ) ) {
				$rows[] = array(
					'image'   => absint( $item['image'] ?? 0 ),
					'slot'    => sanitize_key( (string) ( $item['slot'] ?? '' ) ),
					'caption' => (string) ( $item['caption'] ?? '' ),
					'element' => sanitize_key( (string) ( $item['element'] ?? '' ) ),
				);
			}
		}
		return $rows;
	}

	/**
	 * The photos of a list as the sketch shows them (the chosen attachment, or the bundled photo of its slot).
	 *
	 * @param array<string, mixed> $v
	 * @return array<int, array{src: string, caption: string}>
	 */
	private function sketch_photos( array $v, string $id ): array {
		$out = array();
		foreach ( $this->photo_list( $v[ $id ] ?? Schema::fields()[ $id ]['default'] ) as $row ) {
			$image = Images::resolve( $row['image'], $row['slot'] );
			if ( $image ) {
				$out[] = array(
					'src'     => (string) $image['src'],
					'caption' => $row['caption'],
				);
			}
		}
		return $out;
	}

	private function has_preview( string $group ): bool {
		return method_exists( $this, 'preview_' . $group );
	}

	/** The landing's sections in the order the visitor sees them, each one a shortcut to the tab that edits it. */
	private function render_page_map(): void {
		?>
		<nav class="ohayo-cap__map" aria-label="<?php esc_attr_e( 'Ordem das seções da landing', 'ohayo-cap-connector' ); ?>">
			<p class="ohayo-cap__map-title"><?php esc_html_e( 'A landing, de cima para baixo', 'ohayo-cap-connector' ); ?></p>
			<ol>
				<?php foreach ( Schema::page_map() as $item ) : ?>
					<?php if ( null === $item['group'] ) : ?>
						<li class="is-fixed" title="<?php esc_attr_e( 'Ainda fixo no código: não dá para editar aqui', 'ohayo-cap-connector' ); ?>"><span><?php echo esc_html( $item['label'] ); ?></span></li>
					<?php else : ?>
						<li class="is-editable<?php echo Schema::group_is_live( $item['group'] ) ? '' : ' is-soon'; ?>"><a href="#ohayo-tab-<?php echo esc_attr( $item['group'] ); ?>" data-goto="<?php echo esc_attr( $item['group'] ); ?>"><?php echo esc_html( $item['label'] ); ?></a></li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ol>
			<p class="description"><?php esc_html_e( 'Verde: dá para editar aqui. Cinza: ainda fixo no código. Tracejado: já guarda, mas a landing ainda não lê.', 'ohayo-cap-connector' ); ?></p>
		</nav>
		<?php
	}

	/**
	 * A sketch of the page next to the form, so the editor sees where each text lands. Server-rendered with the current
	 * values and kept in sync while typing by assets/admin.js (`data-bind`, `data-bind-chips`, `data-bind-ticker`).
	 *
	 * @param array<string, mixed> $v
	 */
	private function render_preview( string $group, array $v ): void {
		if ( ! $this->has_preview( $group ) ) {
			return;
		}
		?>
		<aside class="ohayo-cap__preview" aria-label="<?php esc_attr_e( 'Prévia aproximada da página', 'ohayo-cap-connector' ); ?>">
			<p class="ohayo-cap__preview-title"><?php esc_html_e( 'Prévia aproximada', 'ohayo-cap-connector' ); ?></p>
			<?php
			$this->{'preview_' . $group}( $v );
			?>
		</aside>
		<?php
	}

	/*
	 * Page sketches (DVB-709, DVB-714): each tab shows its section the way the landing draws it on a phone (375px wide),
	 * with the landing's fonts, colors, photos and frames. Text and photos follow the form live (assets/admin.js).
	 */

	/** The black header bar every channel of the landing shows on top. */
	private function sketch_header(): string {
		return sprintf(
			'<div class="oc-hd"><img src="%1$s" alt="" /><span class="oc-hd__store"><span data-bind="header_store_label">%2$s</span> <i>↗</i></span></div>',
			esc_url( Branding::asset_url( Branding::WORDMARK ) ),
			esc_html__( 'Loja Cap Oniguiri', 'ohayo-cap-connector' )
		);
	}

	/** The "CANAL 0n" stamp of each channel. */
	private function channel( int $n ): string {
		return '<span class="oc-ch">' . esc_html( sprintf( 'CANAL %02d', $n ) ) . '</span>';
	}

	/** The tilted TV "lower third" that titles a section, with its "faixa n de 6" strip. */
	private function lower_third( string $title_html, int $track, string $subtitle_html = '' ): string {
		return sprintf(
			'<div class="oc-lt"><p class="oc-lt__main"><span class="oc-lt__kicker">%1$s</span>%2$s</p><p class="oc-lt__cap">%3$s</p></div>',
			$title_html,
			'' !== $subtitle_html ? '<span class="oc-lt__title">' . $subtitle_html . '</span>' : '',
			esc_html( sprintf( /* translators: %d: section number. */ __( 'Faixa %d de 6', 'ohayo-cap-connector' ), $track ) )
		);
	}

	/** A photo of the sketch: the chosen image or the site's default, kept in sync with the image field by admin.js. */
	private function photo( array $v, string $field, string $default_key, string $class = '' ): string {
		$image = Images::resolve( (int) ( $v[ $field ] ?? 0 ), $default_key );
		return sprintf( '<img class="%1$s" src="%2$s" alt="" data-bind-img="%3$s" />', esc_attr( $class ), esc_url( $image['src'] ?? '' ), esc_attr( $field ) );
	}

	/** A bound text node of a sketch: server-rendered with the current value, kept in sync by assets/admin.js. */
	private function bound( array $v, string $id, string $tag = 'span', string $class = '' ): string {
		return sprintf( '<%1$s%2$s data-bind="%3$s">%4$s</%1$s>', $tag, '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '', esc_attr( $id ), esc_html( $this->text( $v, $id ) ) );
	}

	/** @param array<string, mixed> $v */
	private function preview_splash( array $v ): void {
		?>
		<div class="oc-screen oc-splash" aria-hidden="true">
			<div class="oc-splash__top"><img class="oc-splash__logo" src="<?php echo esc_url( Branding::asset_url( Branding::WORDMARK ) ); ?>" alt="" /></div>
			<p class="oc-say"><i class="oc-eq"><b></b><b></b><b></b><b></b></i><span data-bind="splash_greeting"><?php echo esc_html( $this->text( $v, 'splash_greeting' ) ); ?></span></p>
			<div class="oc-chips" data-bind-chips="splash_tags"><?php $this->chips( $v, 'splash_tags' ); ?></div>
			<div class="oc-splash__hero">
				<p class="oc-kick" data-bind="splash_kicker"><?php echo esc_html( $this->text( $v, 'splash_kicker' ) ); ?></p>
				<h3 class="oc-title" data-bind-scale="splash_title_size" style="--oc-scale:<?php echo esc_attr( (string) ( (int) $this->text( $v, 'splash_title_size' ) / 100 ) ); ?>"><span data-bind="splash_title"><?php echo esc_html( $this->text( $v, 'splash_title' ) ); ?></span></h3>
				<p class="oc-sub" data-bind="splash_sub"><?php echo esc_html( $this->text( $v, 'splash_sub' ) ); ?></p>
				<p class="oc-poll-q" data-bind="splash_poll_question"><?php echo esc_html( $this->text( $v, 'splash_poll_question' ) ); ?></p>
				<p class="oc-poll-row"><span class="oc-btn oc-btn--drop" data-bind="splash_poll_yes"><?php echo esc_html( $this->text( $v, 'splash_poll_yes' ) ); ?></span><span class="oc-btn" data-bind="splash_poll_no"><?php echo esc_html( $this->text( $v, 'splash_poll_no' ) ); ?></span></p>
			</div>
			<p class="oc-tiles">
				<?php for ( $n = 1; $n <= 5; $n++ ) : ?>
					<span><?php echo $this->photo( $v, "splash_tile_$n", "tile_$n" ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in photo(). ?></span>
				<?php endfor; ?>
			</p>
			<p class="oc-mascot"><span class="oc-face"><img src="<?php echo esc_url( Branding::asset_url( Branding::MENU_ICON ) ); ?>" alt="" /></span><span class="oc-bubble" data-bind="splash_bubble"><?php echo esc_html( $this->text( $v, 'splash_bubble' ) ); ?></span></p>
			<div class="oc-marquee" data-bind-ticker="ticker"><?php $this->ticker( $v ); ?></div>
		</div>
		<p class="description"><?php esc_html_e( 'O quadro final da splash. Ao clicar num campo, o lugar dele fica marcado na prévia. A saudação e os adesivos aparecem antes, durante a animação; aqui ficam parados.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_topo( array $v ): void {
		$cap  = '' !== $this->text( $v, 'cap_message_label' ) && '' !== $this->text( $v, 'cap_message_body' );
		$crew = Defaults::image( 'snap_3' );
		?>
		<div class="oc-screen oc-light" aria-hidden="true">
			<?php echo $this->sketch_header(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
			<div class="oc-marquee oc-marquee--sm" data-bind-ticker="ticker"><?php $this->ticker( $v ); ?></div>
			<div class="oc-sec">
				<?php echo $this->bound( $v, 'hero_kicker', 'p', 'oc-label oc-label--ink' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="oc-hero-row"><?php echo $this->bound( $v, 'hero_title', 'h3', 'oc-hero-title' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $this->channel( 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				<figure class="oc-crew">
					<div class="oc-crew__frame"><img src="<?php echo esc_url( $crew['src'] ?? '' ); ?>" alt="" /><span class="oc-crew__replay">↻ <?php esc_html_e( 'De novo', 'ohayo-cap-connector' ); ?></span></div>
					<?php echo $this->bound( $v, 'hero_figcaption', 'figcaption', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</figure>
				<p class="oc-capmsg" data-capmsg<?php echo $cap ? '' : ' hidden'; ?>><b data-bind="cap_message_label"><?php echo esc_html( $this->text( $v, 'cap_message_label' ) ); ?></b><span data-bind="cap_message_body"><?php echo esc_html( $this->text( $v, 'cap_message_body' ) ); ?></span></p>
				<?php echo $this->bound( $v, 'hero_heading', 'h4', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->bound( $v, 'hero_body', 'p', 'oc-body oc-body--ink' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<p class="oc-ctas oc-ctas--stack"><?php echo $this->bound( $v, 'hero_cta_signup', 'span', 'oc-btn oc-btn--drop oc-btn--lg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $this->bound( $v, 'hero_cta_store', 'span', 'oc-link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'A foto da galera é fixa: as carinhas são desenhadas em cima dela. A caixinha da Cap só aparece quando o rótulo e o texto estão preenchidos.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_drop( array $v ): void {
		$cards = array_slice( ( new Products() )->for_drop( $this->text( $v, 'category' ), $this->text( $v, 'store_url' ) ), 0, 4 );
		$title = 'DROP ' . $this->bound( $v, 'drop_number' );
		$name  = '— ' . $this->bound( $v, 'drop_name' );
		?>
		<div class="oc-screen oc-light" aria-hidden="true">
			<?php echo $this->sketch_header(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="oc-sec">
				<?php echo $this->channel( 2 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->lower_third( $title, 1, $name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from bound(). ?>
				<?php echo $this->bound( $v, 'drop_heading', 'h4', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->bound( $v, 'drop_description', 'p', 'oc-body' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="oc-cards">
					<?php foreach ( $cards as $card ) : ?>
						<div class="oc-card">
							<div class="oc-card__img">
								<img src="<?php echo esc_url( (string) ( $card['image']['src'] ?? '' ) ); ?>" alt="" />
								<?php if ( ! empty( $card['soldOut'] ) ) : ?>
									<span class="oc-chip" data-tone="soldout"><?php esc_html_e( 'Esgotou', 'ohayo-cap-connector' ); ?></span>
								<?php elseif ( ! empty( $card['badges'][0]['label'] ) ) : ?>
									<span class="oc-chip" data-tone="<?php echo esc_attr( (string) ( $card['badges'][0]['tone'] ?? 'default' ) ); ?>"><?php echo esc_html( (string) $card['badges'][0]['label'] ); ?></span>
								<?php endif; ?>
							</div>
							<div class="oc-card__body">
								<b><?php echo esc_html( (string) $card['name'] ); ?></b>
								<span class="oc-card__price"><?php echo esc_html( (string) ( $card['price']['formatted'] ?? '' ) ); ?></span>
								<span class="oc-label"><?php echo esc_html( (string) ( $card['sizes']['label'] ?? '' ) ); ?></span>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<p class="oc-ctas oc-ctas--stack"><?php echo $this->bound( $v, 'drop_cta_label', 'span', 'oc-btn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $this->bound( $v, 'drop_foot_note', 'span', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'Os 4 primeiros cards da vitrine, como estão na loja agora: foto, nome, preço e tamanhos vêm dos produtos da categoria no WooCommerce. Trocou a categoria? Salve para ver os novos cards aqui.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_protagonista( array $v ): void {
		?>
		<div class="oc-screen oc-night" aria-hidden="true">
			<?php echo $this->sketch_header(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="oc-sec">
				<?php echo $this->channel( 3 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->lower_third( $this->bound( $v, 'protag_title' ), 2 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->bound( $v, 'protag_lead', 'h4', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="oc-frames" data-bind-photos="protag_items">
					<?php foreach ( $this->sketch_photos( $v, 'protag_items' ) as $photo ) : ?>
						<figure><img src="<?php echo esc_url( $photo['src'] ); ?>" alt="" /><figcaption class="oc-label"><?php echo esc_html( $photo['caption'] ); ?></figcaption></figure>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'As fotos passam de lado, como no celular; no computador ficam lado a lado (até 3 por linha). Em cada uma, o desenho escolhido (dragão, anel de fogo, cortes de vento) é feito em cima pelo site.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_trilha( array $v ): void {
		?>
		<div class="oc-screen oc-light" aria-hidden="true">
			<?php echo $this->sketch_header(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="oc-sec">
				<?php echo $this->channel( 4 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->lower_third( $this->bound( $v, 'trilha_title' ), 3 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->bound( $v, 'trilha_heading', 'h4', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->bound( $v, 'trilha_body', 'p', 'oc-body' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<p class="oc-label oc-label--ink oc-tracks__head" data-bind-summary="trilha"></p>
				<ol class="oc-tracks" data-bind-tracks="trilha_tracks"></ol>
				<div class="oc-player"><p class="oc-player__bar"><span><?php esc_html_e( 'Playlist · Drop', 'ohayo-cap-connector' ); ?> <?php echo esc_html( $this->text( $v, 'drop_number' ) ); ?></span><span><?php esc_html_e( 'Ao vivo', 'ohayo-cap-connector' ); ?></span></p><p class="oc-player__body">♫ <?php esc_html_e( 'Player do Spotify', 'ohayo-cap-connector' ); ?></p></div>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'O tempo total é a soma das durações. Sem duração, aparece [0:00] na faixa.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_galera( array $v ): void {
		?>
		<div class="oc-screen oc-light oc-paper" aria-hidden="true">
			<?php echo $this->sketch_header(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="oc-sec">
				<?php echo $this->channel( 5 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->lower_third( $this->bound( $v, 'galera_title' ), 4 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->bound( $v, 'galera_lead', 'h4', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="oc-snaps" data-bind-photos="galera_items" data-limit="4" data-item-class="oc-polaroid" data-caption-class="oc-label oc-label--ink">
					<?php foreach ( array_slice( $this->sketch_photos( $v, 'galera_items' ), 0, 4 ) as $photo ) : ?>
						<figure class="oc-polaroid"><img src="<?php echo esc_url( $photo['src'] ); ?>" alt="" /><figcaption class="oc-label oc-label--ink"><?php echo esc_html( $photo['caption'] ); ?></figcaption></figure>
					<?php endforeach; ?>
				</div>
				<p class="oc-pager"><span class="oc-pager__btn">‹</span><span class="oc-label oc-label--ink" data-bind-pages="galera_items"><?php echo esc_html( '1 / ' . max( 1, (int) ceil( count( $this->sketch_photos( $v, 'galera_items' ) ) / 4 ) ) ); ?></span><span class="oc-pager__btn">›</span></p>
				<p class="oc-ugc"><?php echo $this->bound( $v, 'galera_hashtag', 'span', 'oc-chip' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $this->bound( $v, 'galera_ugc_text', 'span', 'oc-body oc-body--ink' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'A primeira página do carrossel (fotos 1 a 4); as outras vêm nas páginas seguintes, de 4 em 4. Com menos de 4 fotos, elas ficam centralizadas.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_role( array $v ): void {
		?>
		<div class="oc-screen oc-night" aria-hidden="true">
			<?php echo $this->sketch_header(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="oc-sec">
				<?php echo $this->channel( 6 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->lower_third( $this->bound( $v, 'event_title' ), 5 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="oc-poster">
					<span class="oc-poster__face"><img src="<?php echo esc_url( Branding::asset_url( Branding::MENU_ICON ) ); ?>" alt="" /></span>
					<?php echo $this->bound( $v, 'event_label', 'p', 'oc-label oc-label--ink' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<p><?php echo $this->bound( $v, 'event_tag', 'span', 'oc-chip' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
					<p class="oc-when"><span data-bind-date-part="day">SEXTA</span><span class="oc-when__time" data-bind-date-part="time">20H</span></p>
					<dl class="oc-facts">
						<dt><?php esc_html_e( 'Data', 'ohayo-cap-connector' ); ?></dt><dd data-bind-date-part="date">[dd/mm]</dd>
						<dt><?php esc_html_e( 'Lugar', 'ohayo-cap-connector' ); ?></dt><dd><?php echo $this->bound( $v, 'event_venue' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
						<dt><?php esc_html_e( 'Endereço', 'ohayo-cap-connector' ); ?></dt><dd><?php echo $this->bound( $v, 'event_address' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
						<dt><?php esc_html_e( 'Trilha', 'ohayo-cap-connector' ); ?></dt><dd><?php echo $this->bound( $v, 'event_lineup' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
						<dt><?php esc_html_e( 'Entrada', 'ohayo-cap-connector' ); ?></dt><dd><?php echo $this->bound( $v, 'event_entry' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
					</dl>
					<?php echo $this->bound( $v, 'event_body', 'p', 'oc-body oc-body--ink' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<p><span class="oc-btn"><?php esc_html_e( 'Chama a galera', 'ohayo-cap-connector' ); ?></span></p>
				</div>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'O dia da semana, a hora e a data do cartaz saem da "Data e hora". O botão abre o compartilhar do celular com o título e o texto de compartilhamento.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_cadastro( array $v ): void {
		?>
		<div class="oc-screen oc-light" aria-hidden="true">
			<?php echo $this->sketch_header(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="oc-sec">
				<?php echo $this->channel( 7 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->lower_third( $this->bound( $v, 'signup_title' ), 6 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->bound( $v, 'signup_heading', 'h4', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->bound( $v, 'signup_body', 'p', 'oc-body' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->bound( $v, 'signup_field_label', 'p', 'oc-label oc-label--ink' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<p class="oc-input"><?php echo $this->bound( $v, 'signup_placeholder' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
				<p><?php echo $this->bound( $v, 'signup_submit_label', 'span', 'oc-btn oc-btn--drop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
				<?php echo $this->bound( $v, 'signup_privacy_note', 'p', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="oc-capmsg oc-capmsg--done"><b><?php esc_html_e( 'Depois de enviar', 'ohayo-cap-connector' ); ?></b><?php echo $this->bound( $v, 'signup_success_heading', 'span', 'oc-heading oc-heading--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $this->bound( $v, 'signup_success_body' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'A caixa de baixo é o que aparece no lugar do formulário depois que a pessoa se cadastra.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_rodape( array $v ): void {
		?>
		<div class="oc-screen oc-night" aria-hidden="true">
			<?php echo $this->sketch_header(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="oc-sec">
				<?php echo $this->channel( 8 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->bound( $v, 'sister_eyebrow', 'p', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->photo( $v, 'sister_logo_id', 'sister_logo', 'oc-sister-logo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->bound( $v, 'sister_title', 'h3', 'oc-sister-title' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="oc-body oc-body--ink" data-bind-lines="sister_paragraphs" data-tag="p"></div>
				<?php echo $this->bound( $v, 'sister_note', 'p', 'oc-body oc-body--ink oc-body--bold' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<p><span class="oc-btn oc-btn--drop"><span data-bind="sister_cta_label"><?php echo esc_html( $this->text( $v, 'sister_cta_label' ) ); ?></span> ↗</span></p>
				<div class="oc-sister-photos">
					<?php for ( $n = 1; $n <= 2; $n++ ) : ?>
						<?php $image = Images::attachment( (int) ( $v[ "sister_photo_$n" ] ?? 0 ) ); ?>
						<span><?php if ( $image ) : ?><img src="<?php echo esc_url( $image['src'] ); ?>" alt="" data-bind-img="sister_photo_<?php echo (int) $n; ?>" /><?php else : ?><?php echo esc_html( sprintf( /* translators: %d: photo number. */ __( '[Foto Cap %d]', 'ohayo-cap-connector' ), $n ) ); ?><?php endif; ?></span>
					<?php endfor; ?>
				</div>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'A seção da marca irmã fica sobre fundo preto. O rodapé está na aba 10.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_cabecalho( array $v ): void {
		?>
		<div class="oc-screen oc-night" aria-hidden="true">
			<div class="oc-hd oc-hd--nav"><img src="<?php echo esc_url( Branding::asset_url( Branding::WORDMARK ) ); ?>" alt="" /><span class="oc-hd__nav" data-bind-links="header_nav"></span><span class="oc-hd__store"><span data-bind="header_store_label"><?php echo esc_html( $this->text( $v, 'header_store_label' ) ); ?></span> <i>↗</i></span></div>
			<p class="oc-sketch-gap"><?php esc_html_e( '… a página …', 'ohayo-cap-connector' ); ?></p>
			<div class="oc-sec oc-footer">
				<span class="oc-face oc-face--lg"><img src="<?php echo esc_url( Branding::asset_url( Branding::MENU_ICON ) ); ?>" alt="" /></span>
				<?php echo $this->bound( $v, 'footer_sign', 'h4', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<p class="oc-links" data-bind-links="footer_links"></p>
				<?php echo $this->bound( $v, 'footer_tagline', 'p', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
			<p class="oc-credit"><?php esc_html_e( 'desenvolvido por DevButter', 'ohayo-cap-connector' ); ?></p>
		</div>
		<p class="description"><?php esc_html_e( 'O cabeçalho fica no topo de todos os canais; no celular os links somem e fica só o logo e o botão da loja. O logo e o crédito da DevButter são fixos.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_aviso( array $v ): void {
		?>
		<div class="oc-screen oc-modal-bg" aria-hidden="true">
			<?php echo $this->sketch_header(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="oc-sec">
				<div class="oc-modal">
					<?php echo $this->bound( $v, 'notice_kicker', 'p', 'oc-label oc-label--violet' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php echo $this->bound( $v, 'notice_title', 'h4', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<ul class="oc-list" data-bind-lines="notice_items" data-tag="li"></ul>
					<p class="oc-ctas oc-ctas--stack"><?php echo $this->bound( $v, 'notice_confirm', 'span', 'oc-btn oc-btn--drop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $this->bound( $v, 'notice_cancel', 'span', 'oc-btn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
				</div>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'A janela abre uma vez por visita, antes do primeiro clique em qualquer link da loja. O texto de fechar é só para leitor de tela.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_busca( array $v ): void {
		?>
		<div class="oc-serp" aria-hidden="true">
			<p class="oc-serp__url"><?php echo esc_html( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></p>
			<p class="oc-serp__title" data-bind="meta_title"><?php echo esc_html( $this->text( $v, 'meta_title' ) ); ?></p>
			<p class="oc-serp__desc" data-bind="meta_description"><?php echo esc_html( $this->text( $v, 'meta_description' ) ); ?></p>
		</div>
		<p class="description"><?php esc_html_e( 'Parecido com o resultado do Google. A imagem de compartilhamento aparece quando o link é enviado no WhatsApp, Instagram e redes.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** A field as plain text for the preview (list fields come back as arrays: not shown as text). */
	private function text( array $values, string $id ): string {
		$value = $values[ $id ] ?? ( Schema::fields()[ $id ]['default'] ?? '' );
		return is_array( $value ) ? '' : trim( (string) $value );
	}

	/** @param array<string, mixed> $v */
	private function ticker( array $v ): void {
		$value = $v['ticker'] ?? Schema::fields()['ticker']['default'];
		$items = is_array( $value ) ? $value : (array) preg_split( '/\R/u', (string) $value );
		foreach ( array_filter( array_map( 'trim', array_map( 'strval', $items ) ) ) as $item ) {
			echo '<span>' . esc_html( $item ) . '</span>';
		}
	}

	/** @param array<string, mixed> $v */
	private function chips( array $v, string $id ): void {
		foreach ( $this->chip_list( $v[ $id ] ?? Schema::fields()[ $id ]['default'] ) as $chip ) {
			printf( '<span class="oc-chip" data-tone="%1$s">%2$s</span>', esc_attr( $chip['tone'] ), esc_html( $chip['label'] ) );
		}
	}

	/** One track per line, "Título | Artista | m:ss | link". Accepts the saved array or the text of a rejected draft. */
	private function tracks_to_text( mixed $tracks ): string {
		if ( ! is_array( $tracks ) ) {
			return (string) $tracks;
		}
		return implode( "\n", array_map( static fn ( $t ): string => is_array( $t ) ? Schema::track_line( $t ) : (string) $t, $tracks ) );
	}
}
