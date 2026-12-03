<?php
/**
 * "Ohayo > Logs" (DVB-741): errors and logs the landing sends (kind `error`, levels fatal/error/warning/info), grouped by
 * signature. Totals, period/level/text filters, paginated table with the latest stack, CSV export and "Limpar logs".
 * Accesses and metrics are not shown here. Every action checks the capability and a nonce.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Admin;

use OhayoCap\Analytics\LogsRepository;
use OhayoCap\Analytics\Range;
use OhayoCap\Analytics\Sanitizer;
use OhayoCap\Plugin;

defined( 'ABSPATH' ) || exit;

class LogsPage {

	public const SLUG          = 'ohayo-cap-logs';
	public const ACTION_EXPORT = 'ohayo_cap_logs_export';
	public const ACTION_CLEAR  = 'ohayo_cap_logs_clear';
	public const PER_PAGE      = 20;

	/** Preset periods in days (today included); anything else with dates is "custom". */
	public const PERIODS        = array( 'today' => 1, '7' => 7, '30' => 30, '90' => 90 );
	public const DEFAULT_PERIOD = '30';

	private const EXPORT_CHUNK = 200;

	public function __construct( private readonly LogsRepository $repository ) {}

	public function register_hooks(): void {
		// Priority 20: after SettingsPage registered the parent menu (10).
		add_action( 'admin_menu', array( $this, 'add_menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION_EXPORT, array( $this, 'handle_export' ) );
		add_action( 'admin_post_' . self::ACTION_CLEAR, array( $this, 'handle_clear' ) );
	}

	public function add_menu(): void {
		add_submenu_page(
			SettingsPage::SLUG,
			__( 'Logs', 'ohayo-cap-connector' ),
			__( 'Logs', 'ohayo-cap-connector' ),
			Plugin::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	private function guard(): void {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Você não tem permissão para ver os logs.', 'ohayo-cap-connector' ), '', array( 'response' => 403 ) );
		}
	}

	/** @return array<string, string> level => pt-BR label */
	public static function level_labels(): array {
		return array(
			'fatal'   => __( 'Fatal', 'ohayo-cap-connector' ),
			'error'   => __( 'Erro', 'ohayo-cap-connector' ),
			'warning' => __( 'Aviso', 'ohayo-cap-connector' ),
			'info'    => __( 'Info', 'ohayo-cap-connector' ),
		);
	}

	/**
	 * Filters from a request: the period (preset or custom days), level and search, plus the UTC range they make.
	 *
	 * @param array<string, mixed> $source $_GET or $_POST.
	 * @return array{period: string, from_input: string, to_input: string, level: string, search: string, range: array{from: string, to: string, from_day: string, to_day: string}}
	 */
	public function filters( array $source ): array {
		$read   = static fn ( string $key ): string => isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $source[ $key ] ) ) : '';
		$period = $read( 'period' );
		$from   = $read( 'from' );
		$to     = $read( 'to' );
		if ( ! array_key_exists( $period, self::PERIODS ) && 'custom' !== $period ) {
			$period = ( '' !== $from || '' !== $to ) ? 'custom' : self::DEFAULT_PERIOD;
		}
		if ( 'custom' === $period ) {
			$range = Range::parse( $from, $to );
		} else {
			$today = wp_date( 'Y-m-d' );
			$start = ( new \DateTimeImmutable( $today, wp_timezone() ) )->modify( '-' . ( self::PERIODS[ $period ] - 1 ) . ' days' )->format( 'Y-m-d' );
			$range = Range::parse( $start, $today );
		}
		$level = $read( 'level' );
		return array(
			'period'     => $period,
			'from_input' => 'custom' === $period ? $range['from_day'] : '',
			'to_input'   => 'custom' === $period ? $range['to_day'] : '',
			'level'      => in_array( $level, Sanitizer::LEVELS, true ) ? $level : '',
			'search'     => mb_substr( $read( 's' ), 0, 100 ),
			'range'      => $range,
		);
	}

	/**
	 * The filters as query arguments (for links, pagination, the export and the redirect after clearing).
	 *
	 * @param array{period: string, from_input: string, to_input: string, level: string, search: string} $filters
	 * @return array<string, string>
	 */
	private static function query_args( array $filters ): array {
		return array_filter(
			array(
				'period' => $filters['period'],
				'from'   => $filters['from_input'],
				'to'     => $filters['to_input'],
				'level'  => $filters['level'],
				's'      => $filters['search'],
			),
			static fn ( string $value ): bool => '' !== $value
		);
	}

	/**
	 * Every signature matching the filters with its latest sample, for the CSV (chunks of 200).
	 *
	 * @param array{level: string, search: string, range: array{from: string, to: string}} $filters
	 * @return list<array<string, mixed>>
	 */
	public function export_rows( array $filters ): array {
		$out    = array();
		$offset = 0;
		$query  = array( 'level' => $filters['level'], 'search' => $filters['search'] );
		do {
			$rows    = $this->repository->errors( $filters['range']['from'], $filters['range']['to'], self::EXPORT_CHUNK, $offset, $query );
			$samples = $this->repository->latest_samples( array_column( $rows, 'signature' ), $filters['range']['from'], $filters['range']['to'] );
			foreach ( $rows as $row ) {
				$out[] = $row + ( $samples[ $row['signature'] ] ?? array( 'stack' => '', 'url' => '', 'ua' => '' ) );
			}
			$offset += self::EXPORT_CHUNK;
		} while ( count( $rows ) === self::EXPORT_CHUNK );
		return $out;
	}

	public function handle_export(): void {
		$this->guard();
		check_admin_referer( self::ACTION_EXPORT );

		// The export follows the filters on screen (the link carries them).
		$filters = $this->filters( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified above.
		$csv     = self::csv( $this->export_rows( $filters ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="ohayo-logs-' . gmdate( 'Ymd-His' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, not HTML.
		exit;
	}

	public function handle_clear(): void {
		$this->guard();
		check_admin_referer( self::ACTION_CLEAR );

		$filters = $this->filters( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$scope   = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( (string) $_POST['scope'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$deleted = $this->repository->clear_errors( 'older' === $scope ? $filters['range']['from'] : '' );

		wp_safe_redirect(
			add_query_arg(
				array_merge( array( 'page' => self::SLUG ), self::query_args( $filters ), array( 'ohayo_cleared' => (string) $deleted ) ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * CSV with a UTF-8 BOM (Excel reads the accents); times in the site's time zone; free text neutralised.
	 *
	 * @param list<array<string, mixed>> $rows Rows of export_rows().
	 */
	public static function csv( array $rows ): string {
		$out = fopen( 'php://temp', 'r+' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'nivel', 'mensagem', 'pagina', 'ocorrencias', 'dias', 'primeira_vez', 'ultima_vez', 'url', 'user_agent', 'stack', 'assinatura' ), ',', '"', '\\' );
		foreach ( $rows as $row ) {
			fputcsv(
				$out,
				array(
					(string) $row['level'],
					PollPage::cell( (string) $row['message'] ),
					PollPage::cell( (string) $row['path'] ),
					(int) $row['count'],
					(int) $row['days'],
					get_date_from_gmt( (string) $row['first_seen'], 'Y-m-d H:i:s' ),
					get_date_from_gmt( (string) $row['last_seen'], 'Y-m-d H:i:s' ),
					PollPage::cell( (string) ( $row['url'] ?? '' ) ),
					PollPage::cell( (string) ( $row['ua'] ?? '' ) ),
					PollPage::cell( (string) ( $row['stack'] ?? '' ) ),
					(string) $row['signature'],
				),
				',',
				'"',
				'\\'
			);
		}
		rewind( $out );
		$csv = (string) stream_get_contents( $out );
		fclose( $out );
		return $csv;
	}

	/** `Y-m-d` to `d/m/Y` (no time zone math: it is already a local day). */
	private static function day_label( string $day ): string {
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $day );
		return false === $date ? $day : $date->format( 'd/m/Y' );
	}

	public function render(): void {
		$this->guard();

		$filters = $this->filters( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$range   = $filters['range'];
		$query   = array( 'level' => $filters['level'], 'search' => $filters['search'] );
		$totals  = $this->repository->error_totals( $range['from'], $range['to'] );
		$total   = $this->repository->count_errors( $range['from'], $range['to'], $query );
		$pages   = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged   = min( max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ), $pages ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rows    = $this->repository->errors( $range['from'], $range['to'], self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE, $query );
		$samples = $this->repository->latest_samples( array_column( $rows, 'signature' ), $range['from'], $range['to'] );
		$labels  = self::level_labels();
		$args    = self::query_args( $filters );
		$cleared = isset( $_GET['ohayo_cleared'] ) ? absint( $_GET['ohayo_cleared'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$export  = wp_nonce_url( add_query_arg( array_merge( array( 'action' => self::ACTION_EXPORT ), $args ), admin_url( 'admin-post.php' ) ), self::ACTION_EXPORT );
		$periods = array(
			'today'  => __( 'Hoje', 'ohayo-cap-connector' ),
			'7'      => __( 'Últimos 7 dias', 'ohayo-cap-connector' ),
			'30'     => __( 'Últimos 30 dias', 'ohayo-cap-connector' ),
			'90'     => __( 'Últimos 90 dias', 'ohayo-cap-connector' ),
			'custom' => __( 'Datas (de – até)', 'ohayo-cap-connector' ),
		);
		$from_label = self::day_label( $range['from_day'] );
		$to_label   = self::day_label( $range['to_day'] );
		?>
		<style>
			.ohayo-logs__cards{display:flex;gap:16px;flex-wrap:wrap;margin:16px 0}
			.ohayo-logs__card{background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:12px 18px;min-width:120px}
			.ohayo-logs__card strong{display:block;font-size:28px;line-height:1.2}
			.ohayo-logs__filter{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:12px 0}
			.ohayo-logs__badge{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;font-weight:600;color:#fff;white-space:nowrap}
			.ohayo-logs__badge[data-level="fatal"]{background:#8a1f11}
			.ohayo-logs__badge[data-level="error"]{background:#d63638}
			.ohayo-logs__badge[data-level="warning"]{background:#dba617;color:#1d2327}
			.ohayo-logs__badge[data-level="info"]{background:#2271b1}
			.ohayo-logs table td{vertical-align:top}
			.ohayo-logs details summary{cursor:pointer;word-break:break-word}
			.ohayo-logs details dl{margin:8px 0 0}
			.ohayo-logs details dt{font-weight:600;margin-top:6px}
			.ohayo-logs details dd{margin:0;word-break:break-all}
			.ohayo-logs pre{white-space:pre-wrap;max-height:240px;overflow:auto;background:#f6f7f7;padding:8px;margin:4px 0 0;font-size:12px}
			.ohayo-logs__actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:12px 0}
			.ohayo-logs__actions form{display:flex;gap:8px;align-items:center;margin:0}
		</style>
		<div class="wrap ohayo-cap ohayo-logs">
			<h1><?php esc_html_e( 'Logs da landing', 'ohayo-cap-connector' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Erros e avisos que a landing envia sozinha. O mesmo erro (nível, mensagem, ponto do código e página) vira uma linha só, com o número de vezes que aconteceu. Horários no fuso do site.', 'ohayo-cap-connector' ); ?></p>

			<?php if ( null !== $cleared ) : ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php echo esc_html( sprintf( /* translators: %d: number of rows removed */ _n( '%d registro de log removido.', '%d registros de log removidos.', $cleared, 'ohayo-cap-connector' ), $cleared ) ); ?>
				</p></div>
			<?php endif; ?>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="ohayo-logs__filter">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<label><?php esc_html_e( 'Período', 'ohayo-cap-connector' ); ?>
					<select name="period" id="ohayo-logs-period">
						<?php foreach ( $periods as $value => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $value ); ?>"<?php selected( $filters['period'], (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'De', 'ohayo-cap-connector' ); ?> <input type="date" name="from" class="ohayo-logs__date" value="<?php echo esc_attr( $filters['from_input'] ); ?>" /></label>
				<label><?php esc_html_e( 'até', 'ohayo-cap-connector' ); ?> <input type="date" name="to" class="ohayo-logs__date" value="<?php echo esc_attr( $filters['to_input'] ); ?>" /></label>
				<label><?php esc_html_e( 'Nível', 'ohayo-cap-connector' ); ?>
					<select name="level">
						<option value=""><?php esc_html_e( 'Todos', 'ohayo-cap-connector' ); ?></option>
						<?php foreach ( $labels as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>"<?php selected( $filters['level'], $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="screen-reader-text" for="ohayo-logs-search"><?php esc_html_e( 'Buscar na mensagem ou na página', 'ohayo-cap-connector' ); ?></label>
				<input type="search" id="ohayo-logs-search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Mensagem ou página', 'ohayo-cap-connector' ); ?>" />
				<button class="button"><?php esc_html_e( 'Filtrar', 'ohayo-cap-connector' ); ?></button>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>"><?php esc_html_e( 'Limpar filtros', 'ohayo-cap-connector' ); ?></a>
			</form>
			<script>
				( function () {
					var period = document.getElementById( 'ohayo-logs-period' );
					document.querySelectorAll( '.ohayo-logs__date' ).forEach( function ( input ) {
						input.addEventListener( 'change', function () { period.value = 'custom'; } );
					} );
				} )();
			</script>

			<p><?php echo esc_html( sprintf( /* translators: 1: first day, 2: last day */ __( 'Período: %1$s a %2$s', 'ohayo-cap-connector' ), $from_label, $to_label ) ); ?></p>

			<div class="ohayo-logs__cards">
				<div class="ohayo-logs__card"><span><?php esc_html_e( 'Ocorrências', 'ohayo-cap-connector' ); ?></span><strong data-logs="total"><?php echo esc_html( number_format_i18n( $totals['total'] ) ); ?></strong></div>
				<?php foreach ( $labels as $level => $label ) : ?>
					<div class="ohayo-logs__card"><span class="ohayo-logs__badge" data-level="<?php echo esc_attr( $level ); ?>"><?php echo esc_html( $label ); ?></span><strong data-logs="<?php echo esc_attr( $level ); ?>"><?php echo esc_html( number_format_i18n( $totals['levels'][ $level ] ) ); ?></strong></div>
				<?php endforeach; ?>
				<div class="ohayo-logs__card"><span><?php esc_html_e( 'Erros distintos', 'ohayo-cap-connector' ); ?></span><strong data-logs="distinct"><?php echo esc_html( number_format_i18n( $totals['distinct'] ) ); ?></strong></div>
			</div>

			<div class="ohayo-logs__actions">
				<a class="button button-primary" href="<?php echo esc_url( $export ); ?>"><?php echo esc_html( sprintf( /* translators: %d: number of distinct errors */ __( 'Exportar CSV (%d)', 'ohayo-cap-connector' ), $total ) ); ?></a>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Limpar os logs de erro? Não dá para desfazer.', 'ohayo-cap-connector' ) ); ?>');">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_CLEAR ); ?>" />
					<?php wp_nonce_field( self::ACTION_CLEAR ); ?>
					<?php foreach ( $args as $key => $value ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>" />
					<?php endforeach; ?>
					<select name="scope">
						<option value="all"><?php esc_html_e( 'Todos os logs', 'ohayo-cap-connector' ); ?></option>
						<option value="older"><?php echo esc_html( sprintf( /* translators: %s: first day of the period */ __( 'Só os anteriores a %s', 'ohayo-cap-connector' ), $from_label ) ); ?></option>
					</select>
					<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Limpar logs', 'ohayo-cap-connector' ); ?></button>
				</form>
			</div>

			<?php if ( 0 === $totals['total'] ) : ?>
				<div class="notice notice-info inline" data-logs="empty"><p>
					<?php esc_html_e( 'Nenhum log neste período. A landing envia erros e avisos para cá automaticamente quando algo dá errado no navegador ou no servidor dela; não é preciso fazer nada.', 'ohayo-cap-connector' ); ?>
				</p></div>
			<?php else : ?>
				<table class="widefat striped" data-logs="table">
					<thead><tr>
						<th><?php esc_html_e( 'Nível', 'ohayo-cap-connector' ); ?></th>
						<th><?php esc_html_e( 'Mensagem', 'ohayo-cap-connector' ); ?></th>
						<th><?php esc_html_e( 'Página', 'ohayo-cap-connector' ); ?></th>
						<th><?php esc_html_e( 'Ocorrências', 'ohayo-cap-connector' ); ?></th>
						<th><?php esc_html_e( 'Dias', 'ohayo-cap-connector' ); ?></th>
						<th><?php esc_html_e( 'Primeira vez', 'ohayo-cap-connector' ); ?></th>
						<th><?php esc_html_e( 'Última vez', 'ohayo-cap-connector' ); ?></th>
					</tr></thead>
					<tbody>
					<?php if ( ! $rows ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'Nenhum log encontrado com esses filtros.', 'ohayo-cap-connector' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $rows as $row ) : ?>
						<?php $sample = $samples[ $row['signature'] ] ?? array( 'stack' => '', 'url' => '', 'ua' => '' ); ?>
						<tr data-signature="<?php echo esc_attr( $row['signature'] ); ?>">
							<td><span class="ohayo-logs__badge" data-level="<?php echo esc_attr( $row['level'] ); ?>"><?php echo esc_html( $labels[ $row['level'] ] ?? $row['level'] ); ?></span></td>
							<td>
								<details>
									<summary><?php echo esc_html( $row['message'] ); ?></summary>
									<dl>
										<dt><?php esc_html_e( 'URL', 'ohayo-cap-connector' ); ?></dt>
										<dd><?php echo esc_html( '' !== $sample['url'] ? $sample['url'] : '—' ); ?></dd>
										<dt><?php esc_html_e( 'Navegador (user agent)', 'ohayo-cap-connector' ); ?></dt>
										<dd><?php echo esc_html( '' !== $sample['ua'] ? $sample['ua'] : '—' ); ?></dd>
										<dt><?php esc_html_e( 'Stack mais recente', 'ohayo-cap-connector' ); ?></dt>
										<dd><?php if ( '' !== $sample['stack'] ) : ?><pre><?php echo esc_html( $sample['stack'] ); ?></pre><?php else : ?>—<?php endif; ?></dd>
									</dl>
								</details>
							</td>
							<td><code><?php echo esc_html( '' !== $row['path'] ? $row['path'] : '—' ); ?></code></td>
							<td><?php echo esc_html( number_format_i18n( $row['count'] ) ); ?></td>
							<td><?php echo esc_html( (string) $row['days'] ); ?></td>
							<td><?php echo esc_html( get_date_from_gmt( $row['first_seen'], 'd/m/Y H:i' ) ); ?></td>
							<td><?php echo esc_html( get_date_from_gmt( $row['last_seen'], 'd/m/Y H:i' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<?php
				$pagination = paginate_links(
					array(
						'base'      => add_query_arg( array_merge( array( 'page' => self::SLUG ), $args, array( 'paged' => '%#%' ) ), admin_url( 'admin.php' ) ),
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
			<?php endif; ?>
		</div>
		<?php
	}
}
