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
		wp_enqueue_style( 'ohayo-cap-admin', OHAYO_CAP_URL . 'assets/admin.css', array(), OHAYO_CAP_VERSION );
		wp_enqueue_script( 'ohayo-cap-admin', OHAYO_CAP_URL . 'assets/admin.js', array(), OHAYO_CAP_VERSION, true );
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

			<h2 class="nav-tab-wrapper ohayo-cap__tabs">
				<?php foreach ( $groups as $id => $label ) : ?>
					<a href="#ohayo-tab-<?php echo esc_attr( $id ); ?>" class="nav-tab<?php echo $id === $active ? ' nav-tab-active' : ''; ?>" data-tab="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</h2>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<?php wp_nonce_field( self::NONCE ); ?>

				<?php foreach ( $groups as $group_id => $group_label ) : ?>
					<section id="ohayo-tab-<?php echo esc_attr( $group_id ); ?>" class="ohayo-cap__panel" data-panel="<?php echo esc_attr( $group_id ); ?>"<?php echo $group_id === $active ? '' : ' hidden'; ?>>
						<table class="form-table" role="presentation">
							<?php
							foreach ( Schema::fields() as $id => $def ) {
								if ( $def['group'] === $group_id ) {
									$this->render_row( $id, $def, $values[ $id ] ?? $def['default'], $errors[ $id ] ?? '' );
								}
							}
							?>
						</table>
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
			<th scope="row"><label for="<?php echo esc_attr( $dom ); ?>"><?php echo esc_html( (string) $def['label'] ); ?><?php echo $def['required'] ? ' <span aria-hidden="true">*</span>' : ''; ?></label></th>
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
					case Schema::TYPE_URL:
						printf( '<input type="url" id="%1$s" name="%2$s" value="%3$s" class="regular-text code" placeholder="https://" />', esc_attr( $dom ), esc_attr( $name ), esc_attr( (string) $value ) );
						break;
					case Schema::TYPE_IMAGE:
						$this->render_image( $dom, $name, (int) $value );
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

	private function render_image( string $dom, string $name, int $attachment_id ): void {
		$url = $attachment_id ? wp_get_attachment_image_url( $attachment_id, 'medium' ) : '';
		?>
		<div class="ohayo-cap__image" data-image-field>
			<input type="hidden" id="<?php echo esc_attr( $dom ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $attachment_id ); ?>" />
			<img src="<?php echo esc_url( (string) $url ); ?>" alt="" <?php echo $url ? '' : 'hidden'; ?> />
			<button type="button" class="button" data-pick><?php esc_html_e( 'Escolher imagem', 'ohayo-cap-connector' ); ?></button>
			<button type="button" class="button-link" data-clear<?php echo $url ? '' : ' hidden'; ?>><?php esc_html_e( 'Remover', 'ohayo-cap-connector' ); ?></button>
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
}
