<?php
/**
 * "Cadastros": the sign-ups saved from the landing. List with search, type filter and counts, CSV export and delete.
 * Submenu of the Ohayo menu; same capability as the settings page; every action carries a nonce.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Admin;

use OhayoCap\Plugin;
use OhayoCap\Signups\Csv;
use OhayoCap\Signups\Repository;

defined( 'ABSPATH' ) || exit;

class SignupsPage {

	public const SLUG          = 'ohayo-cap-signups';
	public const ACTION_EXPORT = 'ohayo_cap_signups_export';
	public const ACTION_DELETE = 'ohayo_cap_signups_delete';
	private const PER_PAGE     = 20;

	public function __construct( private readonly Repository $repository ) {}

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION_EXPORT, array( $this, 'handle_export' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( $this, 'handle_delete' ) );
	}

	public function add_menu(): void {
		add_submenu_page(
			SettingsPage::SLUG,
			__( 'Cadastros', 'ohayo-cap-connector' ),
			__( 'Cadastros', 'ohayo-cap-connector' ),
			Plugin::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	private function guard(): void {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Você não tem permissão para ver os cadastros.', 'ohayo-cap-connector' ), '', array( 'response' => 403 ) );
		}
	}

	/** @return array{search: string, type: string} */
	private function filters_from( array $source ): array {
		$type = isset( $source['type'] ) ? sanitize_key( wp_unslash( $source['type'] ) ) : '';
		return array(
			'search' => isset( $source['s'] ) ? sanitize_text_field( wp_unslash( $source['s'] ) ) : '',
			'type'   => in_array( $type, array( 'phone', 'email' ), true ) ? $type : '',
		);
	}

	public function handle_export(): void {
		$this->guard();
		check_admin_referer( self::ACTION_EXPORT );

		// The export follows the filter on screen (the form carries it).
		$filters = $this->filters_from( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified above.
		$csv     = Csv::build( $this->repository->find( $filters ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="ohayo-cadastros-' . gmdate( 'Ymd-His' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, not HTML.
		exit;
	}

	public function handle_delete(): void {
		$this->guard();
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified next line.
		check_admin_referer( self::ACTION_DELETE . '_' . $id );

		$ok       = $id > 0 && $this->repository->delete( $id );
		$redirect = add_query_arg(
			array(
				'page'          => self::SLUG,
				'ohayo_deleted' => $ok ? '1' : '0',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	public function render(): void {
		$this->guard();

		$filters = $this->filters_from( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged   = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$total   = $this->repository->count( $filters );
		$pages   = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged   = min( $paged, $pages );
		$rows    = $this->repository->find( $filters, self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE );
		$counts  = $this->repository->counts();
		$deleted = isset( $_GET['ohayo_deleted'] ) ? sanitize_key( wp_unslash( $_GET['ohayo_deleted'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base    = array( 'page' => self::SLUG );
		$query   = array_filter( array( 's' => $filters['search'], 'type' => $filters['type'] ) );
		?>
		<div class="wrap ohayo-cap">
			<h1><?php esc_html_e( 'Cadastros da landing', 'ohayo-cap-connector' ); ?></h1>

			<?php if ( '1' === $deleted ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Contato removido.', 'ohayo-cap-connector' ); ?></p></div>
			<?php elseif ( '0' === $deleted ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Não foi possível remover o contato.', 'ohayo-cap-connector' ); ?></p></div>
			<?php endif; ?>

			<div class="notice notice-info inline"><p>
				<?php esc_html_e( 'LGPD: estes contatos foram dados por quem quis receber aviso de drop, rolê e trilha. Use só para isso, exporte só o necessário e remova o contato de quem pedir (botão "Remover" na linha).', 'ohayo-cap-connector' ); ?>
			</p></div>

			<ul class="subsubsub">
				<?php
				$links = array(
					''      => sprintf( /* translators: %d: count */ __( 'Todos (%d)', 'ohayo-cap-connector' ), $counts['all'] ),
					'phone' => sprintf( /* translators: %d: count */ __( 'WhatsApp (%d)', 'ohayo-cap-connector' ), $counts['phone'] ),
					'email' => sprintf( /* translators: %d: count */ __( 'E-mail (%d)', 'ohayo-cap-connector' ), $counts['email'] ),
				);
				$last  = array_key_last( $links );
				foreach ( $links as $type => $label ) :
					$url = add_query_arg( array_filter( array_merge( $base, array( 'type' => $type ) ) ), admin_url( 'admin.php' ) );
					?>
					<li><a href="<?php echo esc_url( $url ); ?>"<?php echo $type === $filters['type'] ? ' class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a><?php echo $type === $last ? '' : ' |'; ?></li>
				<?php endforeach; ?>
			</ul>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="search-box">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<?php if ( '' !== $filters['type'] ) : ?>
					<input type="hidden" name="type" value="<?php echo esc_attr( $filters['type'] ); ?>" />
				<?php endif; ?>
				<label class="screen-reader-text" for="ohayo-signups-search"><?php esc_html_e( 'Buscar contato', 'ohayo-cap-connector' ); ?></label>
				<input type="search" id="ohayo-signups-search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" />
				<input type="submit" class="button" value="<?php esc_attr_e( 'Buscar', 'ohayo-cap-connector' ); ?>" />
			</form>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:12px 0">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_EXPORT ); ?>" />
				<?php wp_nonce_field( self::ACTION_EXPORT ); ?>
				<?php if ( '' !== $filters['type'] ) : ?>
					<input type="hidden" name="type" value="<?php echo esc_attr( $filters['type'] ); ?>" />
				<?php endif; ?>
				<?php if ( '' !== $filters['search'] ) : ?>
					<input type="hidden" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" />
				<?php endif; ?>
				<button type="submit" class="button button-primary"><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Exportar CSV (%d)', 'ohayo-cap-connector' ), $total ) ); ?></button>
			</form>

			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Contato', 'ohayo-cap-connector' ); ?></th>
					<th><?php esc_html_e( 'Tipo', 'ohayo-cap-connector' ); ?></th>
					<th><?php esc_html_e( 'Origem', 'ohayo-cap-connector' ); ?></th>
					<th><?php esc_html_e( 'Status', 'ohayo-cap-connector' ); ?></th>
					<th><?php esc_html_e( 'Cadastrado em', 'ohayo-cap-connector' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'Nenhum cadastro ainda.', 'ohayo-cap-connector' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $row['contact'] ); ?></td>
						<td><?php echo esc_html( 'phone' === $row['type'] ? __( 'WhatsApp', 'ohayo-cap-connector' ) : __( 'E-mail', 'ohayo-cap-connector' ) ); ?></td>
						<td><?php echo esc_html( (string) $row['source'] ); ?></td>
						<td><?php echo esc_html( (string) $row['status'] ); ?></td>
						<td><?php echo esc_html( get_date_from_gmt( (string) $row['created_at'], 'd/m/Y H:i' ) ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Remover este contato? Não dá para desfazer.', 'ohayo-cap-connector' ) ); ?>');">
								<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_DELETE ); ?>" />
								<input type="hidden" name="id" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
								<?php wp_nonce_field( self::ACTION_DELETE . '_' . $row['id'] ); ?>
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Remover', 'ohayo-cap-connector' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php
			$pagination = paginate_links(
				array(
					'base'      => add_query_arg( array_merge( $base, $query, array( 'paged' => '%#%' ) ), admin_url( 'admin.php' ) ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $pages,
					'prev_text' => '‹',
					'next_text' => '›',
				)
			);
			if ( $pagination ) {
				echo '<div class="tablenav bottom"><div class="tablenav-pages">' . wp_kses_post( $pagination ) . '</div></div>';
			}
			?>
		</div>
		<?php
	}
}
