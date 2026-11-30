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

use OhayoCap\Plugin;
use OhayoCap\Settings\Defaults;
use OhayoCap\Settings\Repository;
use OhayoCap\Settings\Schema;
use OhayoCap\Settings\Service;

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
		wp_enqueue_style( 'ohayo-cap-admin', OHAYO_CAP_URL . 'assets/admin.css', array(), Branding::asset_version( 'admin.css' ) );
		wp_enqueue_script( 'ohayo-cap-admin', OHAYO_CAP_URL . 'assets/admin.js', array(), Branding::asset_version( 'admin.js' ), true );
		wp_localize_script(
			'ohayo-cap-admin',
			'ohayoCap',
			array(
				'pick'   => __( 'Escolher imagem', 'ohayo-cap-connector' ),
				'choose' => __( 'Usar esta imagem', 'ohayo-cap-connector' ),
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

				<?php foreach ( $groups as $group_id => $group_label ) : ?>
					<section id="ohayo-tab-<?php echo esc_attr( $group_id ); ?>" class="ohayo-cap__panel" data-panel="<?php echo esc_attr( $group_id ); ?>"<?php echo $group_id === $active ? '' : ' hidden'; ?>>
						<p class="ohayo-cap__intro"><?php echo esc_html( Schema::group_intro( $group_id ) ); ?></p>
						<div class="ohayo-cap__split<?php echo $this->has_preview( $group_id ) ? ' has-preview' : ''; ?>">
							<div class="ohayo-cap__fields">
								<table class="form-table" role="presentation">
									<?php
									foreach ( Schema::fields() as $id => $def ) {
										if ( $def['group'] === $group_id ) {
											$this->render_row( $id, $def, $values[ $id ] ?? $def['default'], $errors[ $id ] ?? '' );
										}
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
						printf( '<textarea id="%1$s" name="%2$s" rows="3" class="large-text"%3$s>%4$s</textarea>', esc_attr( $dom ), esc_attr( $name ), $limit ? ' maxlength="' . (int) $limit . '"' : '', esc_textarea( (string) $value ) );
						break;
					case Schema::TYPE_LINES:
					case Schema::TYPE_ORIGINS:
						printf( '<textarea id="%1$s" name="%2$s" rows="5" class="large-text code">%3$s</textarea>', esc_attr( $dom ), esc_attr( $name ), esc_textarea( is_array( $value ) ? implode( "\n", array_map( 'strval', $value ) ) : (string) $value ) );
						break;
					case Schema::TYPE_LINKS:
						printf( '<textarea id="%1$s" name="%2$s" rows="6" class="large-text code">%3$s</textarea>', esc_attr( $dom ), esc_attr( $name ), esc_textarea( $this->links_to_text( $value ) ) );
						break;
					case Schema::TYPE_TRACKS:
						printf( '<textarea id="%1$s" name="%2$s" rows="8" class="large-text code">%3$s</textarea>', esc_attr( $dom ), esc_attr( $name ), esc_textarea( $this->tracks_to_text( $value ) ) );
						break;
					case Schema::TYPE_DATETIME:
						printf( '<input type="datetime-local" id="%1$s" name="%2$s" value="%3$s" />', esc_attr( $dom ), esc_attr( $name ), esc_attr( (string) $value ) );
						break;
					case Schema::TYPE_CHIPS:
						printf( '<textarea id="%1$s" name="%2$s" rows="8" class="large-text code">%3$s</textarea>', esc_attr( $dom ), esc_attr( $name ), esc_textarea( $this->chips_to_text( $value ) ) );
						break;
					case Schema::TYPE_URL:
						printf( '<input type="url" id="%1$s" name="%2$s" value="%3$s" class="regular-text code" placeholder="https://" />', esc_attr( $dom ), esc_attr( $name ), esc_attr( (string) $value ) );
						break;
					case Schema::TYPE_IMAGE:
						$this->render_image( $dom, $name, (int) $value, (string) $def['default_image'] );
						break;
					case Schema::TYPE_CATEGORY:
						$this->render_category( $dom, $name, (string) $value );
						break;
					default:
						printf( '<input type="text" id="%1$s" name="%2$s" value="%3$s" class="regular-text"%4$s />', esc_attr( $dom ), esc_attr( $name ), esc_attr( (string) $value ), $limit ? ' maxlength="' . (int) $limit . '"' : '' );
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
				?>
			</td>
		</tr>
		<?php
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

	private function links_to_text( mixed $links ): string {
		if ( ! is_array( $links ) ) {
			return (string) $links;
		}
		$lines = array();
		foreach ( $links as $link ) {
			$lines[] = is_array( $link ) ? trim( $link['label'] . ' | ' . $link['href'] . ( ! empty( $link['store'] ) ? ' | loja' : '' ) ) : (string) $link;
		}
		return implode( "\n", $lines );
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

	/** @param array<string, mixed> $v */
	private function preview_splash( array $v ): void {
		?>
		<div class="oc-screen oc-splash" aria-hidden="true">
			<img class="oc-splash__logo" src="<?php echo esc_url( Branding::asset_url( Branding::WORDMARK ) ); ?>" alt="" />
			<p class="oc-say"><span data-bind="splash_greeting"><?php echo esc_html( $this->text( $v, 'splash_greeting' ) ); ?></span><i class="oc-eq"><b></b><b></b><b></b></i></p>
			<div class="oc-chips" data-bind-chips="splash_tags"><?php $this->chips( $v, 'splash_tags' ); ?></div>
			<div class="oc-splash__hero">
				<p class="oc-kick" data-bind="splash_kicker"><?php echo esc_html( $this->text( $v, 'splash_kicker' ) ); ?></p>
				<h3 class="oc-title"><span data-bind="splash_title_1"><?php echo esc_html( $this->text( $v, 'splash_title_1' ) ); ?></span><span data-bind="splash_title_2"><?php echo esc_html( $this->text( $v, 'splash_title_2' ) ); ?></span></h3>
				<p class="oc-sub" data-bind="splash_sub"><?php echo esc_html( $this->text( $v, 'splash_sub' ) ); ?></p>
				<p class="oc-poll-q" data-bind="splash_poll_question"><?php echo esc_html( $this->text( $v, 'splash_poll_question' ) ); ?></p>
				<p class="oc-poll-row"><span class="oc-btn oc-btn--drop" data-bind="splash_poll_yes"><?php echo esc_html( $this->text( $v, 'splash_poll_yes' ) ); ?></span><span class="oc-btn" data-bind="splash_poll_no"><?php echo esc_html( $this->text( $v, 'splash_poll_no' ) ); ?></span></p>
			</div>
			<p class="oc-mascot"><img src="<?php echo esc_url( Branding::asset_url( Branding::MENU_ICON ) ); ?>" alt="" /><span class="oc-bubble" data-bind="splash_bubble"><?php echo esc_html( $this->text( $v, 'splash_bubble' ) ); ?></span></p>
			<p class="oc-tiles"><i></i><i></i><i></i><i></i><i></i></p>
			<div class="oc-marquee" data-bind-ticker="ticker"><?php $this->ticker( $v ); ?></div>
		</div>
		<p class="description"><?php esc_html_e( 'Ao clicar num campo, o lugar dele fica marcado na prévia. As 5 fotos são fixas e os adesivos pulam pela tela, aqui eles aparecem parados. O balão e a enquete aparecem no quadro final.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_topo( array $v ): void {
		$cap = '' !== $this->text( $v, 'cap_message_label' ) && '' !== $this->text( $v, 'cap_message_body' );
		?>
		<div class="oc-screen oc-topo" aria-hidden="true">
			<div class="oc-topo__header"><img src="<?php echo esc_url( Branding::asset_url( Branding::WORDMARK ) ); ?>" alt="" /></div>
			<div class="oc-marquee" data-bind-ticker="ticker"><?php $this->ticker( $v ); ?></div>
			<div class="oc-topo__top">
				<p class="oc-label" data-bind="hero_kicker"><?php echo esc_html( $this->text( $v, 'hero_kicker' ) ); ?></p>
				<h3 class="oc-hero-title" data-bind="hero_title"><?php echo esc_html( $this->text( $v, 'hero_title' ) ); ?></h3>
			</div>
			<figure class="oc-topo__fig">
				<div class="oc-photo"><?php esc_html_e( 'foto da galera (fixa)', 'ohayo-cap-connector' ); ?></div>
				<figcaption class="oc-label" data-bind="hero_figcaption"><?php echo esc_html( $this->text( $v, 'hero_figcaption' ) ); ?></figcaption>
			</figure>
			<div class="oc-topo__bot">
				<p class="oc-capmsg" data-capmsg<?php echo $cap ? '' : ' hidden'; ?>><b data-bind="cap_message_label"><?php echo esc_html( $this->text( $v, 'cap_message_label' ) ); ?></b><span data-bind="cap_message_body"><?php echo esc_html( $this->text( $v, 'cap_message_body' ) ); ?></span></p>
				<h4 class="oc-heading" data-bind="hero_heading"><?php echo esc_html( $this->text( $v, 'hero_heading' ) ); ?></h4>
				<p class="oc-body" data-bind="hero_body"><?php echo esc_html( $this->text( $v, 'hero_body' ) ); ?></p>
				<p class="oc-ctas"><span class="oc-btn oc-btn--drop" data-bind="hero_cta_signup"><?php echo esc_html( $this->text( $v, 'hero_cta_signup' ) ); ?></span><span class="oc-link" data-bind="hero_cta_store"><?php echo esc_html( $this->text( $v, 'hero_cta_store' ) ); ?></span></p>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'A foto da galera é fixa. A caixinha da Cap só aparece quando o rótulo e o texto estão preenchidos.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** A bound text node of a sketch: server-rendered with the current value, kept in sync by assets/admin.js. */
	private function bound( array $v, string $id, string $tag = 'span', string $class = '' ): string {
		return sprintf( '<%1$s%2$s data-bind="%3$s">%4$s</%1$s>', $tag, '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '', esc_attr( $id ), esc_html( $this->text( $v, $id ) ) );
	}

	/** @param array<string, mixed> $v */
	private function preview_drop( array $v ): void {
		?>
		<div class="oc-screen oc-light oc-pad" aria-hidden="true">
			<p class="oc-lower"><b>DROP <?php echo $this->bound( $v, 'drop_number' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bound(). ?></b> — <?php echo $this->bound( $v, 'drop_name' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<?php echo $this->bound( $v, 'drop_heading', 'h4', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo $this->bound( $v, 'drop_description', 'p', 'oc-body' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<p class="oc-ctas"><?php echo $this->bound( $v, 'drop_cta_label', 'span', 'oc-btn oc-btn--drop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $this->bound( $v, 'drop_foot_note', 'span', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<div class="oc-cards"><i><?php esc_html_e( 'produto', 'ohayo-cap-connector' ); ?></i><i><?php esc_html_e( 'produto', 'ohayo-cap-connector' ); ?></i><i><?php esc_html_e( 'produto', 'ohayo-cap-connector' ); ?></i><i><?php esc_html_e( 'produto', 'ohayo-cap-connector' ); ?></i></div>
		</div>
		<p class="description"><?php esc_html_e( 'Os cards (foto, nome, preço, tamanhos) vêm dos produtos da categoria no WooCommerce; mudou o produto lá, muda aqui na landing.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_protagonista( array $v ): void {
		?>
		<div class="oc-screen oc-night oc-pad" aria-hidden="true">
			<?php echo $this->bound( $v, 'protag_title', 'h3', 'oc-title oc-title--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo $this->bound( $v, 'protag_lead', 'p', 'oc-sub' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="oc-frames">
				<figure><div class="oc-photo oc-photo--dark"><?php esc_html_e( 'água', 'ohayo-cap-connector' ); ?></div><?php echo $this->bound( $v, 'protag_water_caption', 'figcaption', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></figure>
				<figure><div class="oc-photo oc-photo--dark"><?php esc_html_e( 'fogo', 'ohayo-cap-connector' ); ?></div><?php echo $this->bound( $v, 'protag_fire_caption', 'figcaption', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></figure>
				<figure><div class="oc-photo oc-photo--dark"><?php esc_html_e( 'vento', 'ohayo-cap-connector' ); ?></div><?php echo $this->bound( $v, 'protag_wind_caption', 'figcaption', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></figure>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'Em cada foto, o desenho (dragão, anel de fogo, cortes de vento) é feito em cima pelo site e não muda.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_trilha( array $v ): void {
		?>
		<div class="oc-screen oc-light oc-pad" aria-hidden="true">
			<?php echo $this->bound( $v, 'trilha_title', 'h3', 'oc-hero-title oc-hero-title--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo $this->bound( $v, 'trilha_heading', 'h4', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo $this->bound( $v, 'trilha_body', 'p', 'oc-body' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<p class="oc-label" data-bind-summary="trilha"></p>
			<ol class="oc-tracks" data-bind-tracks="trilha_tracks"></ol>
		</div>
		<p class="description"><?php esc_html_e( 'O tempo total é a soma das durações. Sem duração, aparece [0:00] em cada faixa.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_galera( array $v ): void {
		?>
		<div class="oc-screen oc-light oc-pad" aria-hidden="true">
			<?php echo $this->bound( $v, 'galera_title', 'h3', 'oc-hero-title oc-hero-title--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo $this->bound( $v, 'galera_lead', 'p', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="oc-snaps">
				<?php for ( $n = 1; $n <= 8; $n++ ) : ?>
					<figure data-snap="<?php echo (int) $n; ?>"><div class="oc-photo"><?php echo (int) $n; ?></div><?php echo $this->bound( $v, "galera_snap_{$n}_caption", 'figcaption', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></figure>
				<?php endfor; ?>
			</div>
			<p class="oc-ctas"><?php echo $this->bound( $v, 'galera_hashtag', 'span', 'oc-chip' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $this->bound( $v, 'galera_ugc_text', 'span', 'oc-body' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
		</div>
		<p class="description"><?php esc_html_e( 'As fotos aparecem de 4 em 4 no carrossel. Uma foto sem legenda (5 a 8) sai do carrossel.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_role( array $v ): void {
		?>
		<div class="oc-screen oc-poster oc-pad" aria-hidden="true">
			<?php echo $this->bound( $v, 'event_label', 'p', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo $this->bound( $v, 'event_title', 'h3', 'oc-hero-title' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<p><?php echo $this->bound( $v, 'event_tag', 'span', 'oc-chip' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<p class="oc-when" data-bind-date="event_starts_at"></p>
			<dl class="oc-facts">
				<dt><?php esc_html_e( 'Lugar', 'ohayo-cap-connector' ); ?></dt><dd><?php echo $this->bound( $v, 'event_venue' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
				<dt><?php esc_html_e( 'Endereço', 'ohayo-cap-connector' ); ?></dt><dd><?php echo $this->bound( $v, 'event_address' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
				<dt><?php esc_html_e( 'Trilha', 'ohayo-cap-connector' ); ?></dt><dd><?php echo $this->bound( $v, 'event_lineup' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
				<dt><?php esc_html_e( 'Entrada', 'ohayo-cap-connector' ); ?></dt><dd><?php echo $this->bound( $v, 'event_entry' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
			</dl>
			<?php echo $this->bound( $v, 'event_body', 'p', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
		<p class="description"><?php esc_html_e( 'O dia da semana, a hora e a data do cartaz saem da "Data e hora". O texto de compartilhar só aparece na mensagem de quem usa o botão.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_cadastro( array $v ): void {
		?>
		<div class="oc-screen oc-light oc-pad" aria-hidden="true">
			<?php echo $this->bound( $v, 'signup_title', 'h3', 'oc-hero-title oc-hero-title--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo $this->bound( $v, 'signup_heading', 'h4', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo $this->bound( $v, 'signup_body', 'p', 'oc-body' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo $this->bound( $v, 'signup_field_label', 'p', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<p class="oc-input"><?php echo $this->bound( $v, 'signup_placeholder' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<p class="oc-ctas"><?php echo $this->bound( $v, 'signup_submit_label', 'span', 'oc-btn oc-btn--drop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $this->bound( $v, 'signup_privacy_note', 'span', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<div class="oc-capmsg"><b><?php esc_html_e( 'Depois de enviar', 'ohayo-cap-connector' ); ?></b><?php echo $this->bound( $v, 'signup_success_heading', 'span', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $this->bound( $v, 'signup_success_body' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		</div>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_rodape( array $v ): void {
		?>
		<div class="oc-screen oc-night oc-pad" aria-hidden="true">
			<?php echo $this->bound( $v, 'sister_eyebrow', 'p', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="oc-photo oc-photo--dark oc-logo"><?php esc_html_e( 'logo da Cap', 'ohayo-cap-connector' ); ?></div>
			<?php echo $this->bound( $v, 'sister_title', 'h3', 'oc-title oc-title--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="oc-body" data-bind-lines="sister_paragraphs" data-tag="p"></div>
			<?php echo $this->bound( $v, 'sister_note', 'p', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<p><?php echo $this->bound( $v, 'sister_cta_label', 'span', 'oc-btn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<div class="oc-footer">
				<?php echo $this->bound( $v, 'footer_sign', 'p', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<p class="oc-links" data-bind-links="footer_links"></p>
				<?php echo $this->bound( $v, 'footer_tagline', 'p', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'A seção da marca irmã fica sobre fundo preto. As fotos e o rodapé de crédito da DevButter são fixos.', 'ohayo-cap-connector' ); ?></p>
		<?php
	}

	/** @param array<string, mixed> $v */
	private function preview_aviso( array $v ): void {
		?>
		<div class="oc-screen oc-modal-bg oc-pad" aria-hidden="true">
			<div class="oc-modal">
				<?php echo $this->bound( $v, 'notice_kicker', 'p', 'oc-label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $this->bound( $v, 'notice_title', 'h4', 'oc-heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<ul class="oc-list" data-bind-lines="notice_items" data-tag="li"></ul>
				<p class="oc-ctas"><?php echo $this->bound( $v, 'notice_confirm', 'span', 'oc-btn oc-btn--drop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $this->bound( $v, 'notice_cancel', 'span', 'oc-btn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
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
		$value = $v[ $id ] ?? Schema::fields()[ $id ]['default'];
		$lines = array_filter( array_map( 'trim', explode( "\n", $this->chips_to_text( $value ) ) ) );
		foreach ( $lines as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$tone  = strtolower( $parts[1] ?? 'default' );
			printf( '<span class="oc-chip" data-tone="%1$s">%2$s</span>', esc_attr( in_array( $tone, Schema::TONES, true ) ? $tone : 'default' ), esc_html( $parts[0] ) );
		}
	}

	/** One track per line, "Título | Artista | m:ss | link". Accepts the saved array or the text of a rejected draft. */
	private function tracks_to_text( mixed $tracks ): string {
		if ( ! is_array( $tracks ) ) {
			return (string) $tracks;
		}
		return implode( "\n", array_map( static fn ( $t ): string => is_array( $t ) ? Schema::track_line( $t ) : (string) $t, $tracks ) );
	}

	/** One chip per line, "Texto | tom". Accepts the saved array or the text of a rejected draft. */
	private function chips_to_text( mixed $chips ): string {
		if ( ! is_array( $chips ) ) {
			return (string) $chips;
		}
		$lines = array();
		foreach ( $chips as $chip ) {
			$lines[] = is_array( $chip ) ? trim( ( $chip['label'] ?? '' ) . ' | ' . ( $chip['tone'] ?? 'default' ) ) : (string) $chip;
		}
		return implode( "\n", $lines );
	}
}
