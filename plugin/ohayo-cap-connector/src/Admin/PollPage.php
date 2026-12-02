<?php
/**
 * "Ohayo > Enquete": results of the splash poll ("Já conhece a Ohayo?"): totals, breakdown by place, recent answers,
 * a date filter and a CSV export (nonce + capability, UTF-8 BOM, no spreadsheet formula injection).
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Admin;

use DateTimeImmutable;
use OhayoCap\Plugin;
use OhayoCap\Poll\Repository;
use OhayoCap\Poll\Schema;

defined( 'ABSPATH' ) || exit;

class PollPage {

	public const SLUG   = 'ohayo-cap-poll';
	public const ACTION = 'ohayo_cap_poll_export';

	public function __construct( private readonly Repository $repository ) {}

	public function register_hooks(): void {
		// Priority 20: after SettingsPage registered the parent menu (10).
		add_action( 'admin_menu', array( $this, 'add_menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_export' ) );
	}

	public function add_menu(): void {
		add_submenu_page(
			SettingsPage::SLUG,
			__( 'Enquete', 'ohayo-cap-connector' ),
			__( 'Enquete', 'ohayo-cap-connector' ),
			Plugin::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * The date filter as UTC bounds. Dates are days in the site's time zone; `to` is inclusive (exclusive next midnight).
	 *
	 * @return array{from:string,to:string,from_input:string,to_input:string}
	 */
	public function range( string $from_input, string $to_input ): array {
		$zone = wp_timezone();
		$utc  = new \DateTimeZone( 'UTC' );
		$from = '';
		$to   = '';
		$from_ok = '';
		$to_ok   = '';
		$start   = DateTimeImmutable::createFromFormat( '!Y-m-d', $from_input, $zone );
		if ( $start && $start->format( 'Y-m-d' ) === $from_input ) {
			$from    = $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			$from_ok = $from_input;
		}
		$end = DateTimeImmutable::createFromFormat( '!Y-m-d', $to_input, $zone );
		if ( $end && $end->format( 'Y-m-d' ) === $to_input ) {
			$to    = $end->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			$to_ok = $to_input;
		}
		return array( 'from' => $from, 'to' => $to, 'from_input' => $from_ok, 'to_input' => $to_ok );
	}

	/** @return array{from:string,to:string,from_input:string,to_input:string} */
	private function range_from_request(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['from'] ) ) : '';
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['to'] ) ) : '';
		// phpcs:enable
		return $this->range( $from, $to );
	}

	public function handle_export(): void {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Você não tem permissão para exportar a enquete.', 'ohayo-cap-connector' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		$range = $this->range_from_request();
		$rows  = $this->repository->recent( $range['from'], $range['to'], 1000000 );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="ohayo-enquete-' . gmdate( 'Ymd-His' ) . '.csv"' );
		echo self::csv( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, not HTML.
		exit;
	}

	/**
	 * CSV with a UTF-8 BOM (Excel reads the accents) and `;`-free comma separator.
	 *
	 * @param list<array<string,string>> $rows Rows of the answers table.
	 */
	public static function csv( array $rows ): string {
		$out = fopen( 'php://temp', 'r+' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'data_hora', 'resposta', 'pais', 'estado', 'cidade', 'origem', 'visitor_id' ), ',', '"', '\\' );
		foreach ( $rows as $row ) {
			fputcsv(
				$out,
				array(
					wp_date( 'Y-m-d H:i:s', (int) strtotime( $row['created_at'] . ' UTC' ) ),
					Schema::ANSWER_YES === $row['answer'] ? 'Sim' : 'Não',
					self::cell( $row['country'] ),
					self::cell( $row['region'] ),
					self::cell( $row['city'] ),
					self::cell( $row['source'] ),
					$row['visitor_id'],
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

	/** Neutralises spreadsheet formulas: a cell starting with = + - @ tab or CR gets a leading apostrophe. */
	public static function cell( string $value ): string {
		return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}

	public function render(): void {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Você não tem permissão para ver esta página.', 'ohayo-cap-connector' ), '', array( 'response' => 403 ) );
		}

		$range   = $this->range_from_request();
		$totals  = $this->repository->totals( $range['from'], $range['to'] );
		$levels  = array(
			'country' => __( 'Por país', 'ohayo-cap-connector' ),
			'region'  => __( 'Por estado', 'ohayo-cap-connector' ),
			'city'    => __( 'Por cidade', 'ohayo-cap-connector' ),
		);
		$recent  = $this->repository->recent( $range['from'], $range['to'], 50 );
		$export  = wp_nonce_url(
			add_query_arg(
				array( 'action' => self::ACTION, 'from' => $range['from_input'], 'to' => $range['to_input'] ),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
		?>
		<style>
			.ohayo-poll__cards{display:flex;gap:16px;flex-wrap:wrap;margin:16px 0}
			.ohayo-poll__card{background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:12px 18px;min-width:140px}
			.ohayo-poll__card strong{display:block;font-size:28px;line-height:1.2}
			.ohayo-poll__bar{display:flex;height:14px;background:#f0f0f1;border-radius:2px;overflow:hidden;min-width:120px}
			.ohayo-poll__bar i{display:block;height:100%}
			.ohayo-poll__yes{background:#2271b1}.ohayo-poll__no{background:#d63638}
			.ohayo-poll table td,.ohayo-poll table th{vertical-align:middle}
			.ohayo-poll__legend span{margin-right:16px}
			.ohayo-poll__legend b{display:inline-block;width:10px;height:10px;margin-right:4px;border-radius:2px}
		</style>
		<div class="wrap ohayo-cap ohayo-poll">
			<h1><?php esc_html_e( 'Enquete: Já conhece a Ohayo?', 'ohayo-cap-connector' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Uma resposta por visitante (cookie anônimo). O local vem do país, estado e cidade que a hospedagem do site informa, nunca do IP, que não é guardado. A precisão é de cidade, no máximo, e pode vir vazia.', 'ohayo-cap-connector' ); ?></p>

			<form method="get" class="ohayo-poll__filter">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<label><?php esc_html_e( 'De', 'ohayo-cap-connector' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $range['from_input'] ); ?>" /></label>
				<label><?php esc_html_e( 'até', 'ohayo-cap-connector' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $range['to_input'] ); ?>" /></label>
				<button class="button"><?php esc_html_e( 'Filtrar', 'ohayo-cap-connector' ); ?></button>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>"><?php esc_html_e( 'Limpar', 'ohayo-cap-connector' ); ?></a>
				<a class="button button-primary" href="<?php echo esc_url( $export ); ?>"><?php esc_html_e( 'Exportar CSV', 'ohayo-cap-connector' ); ?></a>
			</form>

			<div class="ohayo-poll__cards">
				<div class="ohayo-poll__card"><span><?php esc_html_e( 'Respostas', 'ohayo-cap-connector' ); ?></span><strong data-poll="total"><?php echo esc_html( (string) $totals['total'] ); ?></strong></div>
				<div class="ohayo-poll__card"><span><?php esc_html_e( 'Sim', 'ohayo-cap-connector' ); ?></span><strong data-poll="yes"><?php echo esc_html( (string) $totals['yes'] ); ?></strong><span><?php echo esc_html( self::percent( $totals['yes'], $totals['total'] ) ); ?></span></div>
				<div class="ohayo-poll__card"><span><?php esc_html_e( 'Não', 'ohayo-cap-connector' ); ?></span><strong data-poll="no"><?php echo esc_html( (string) $totals['no'] ); ?></strong><span><?php echo esc_html( self::percent( $totals['no'], $totals['total'] ) ); ?></span></div>
			</div>
			<p class="ohayo-poll__legend"><span><b class="ohayo-poll__yes"></b><?php esc_html_e( 'Sim', 'ohayo-cap-connector' ); ?></span><span><b class="ohayo-poll__no"></b><?php esc_html_e( 'Não', 'ohayo-cap-connector' ); ?></span></p>

			<?php if ( 0 === $totals['total'] ) : ?>
				<p><?php esc_html_e( 'Nenhuma resposta neste período.', 'ohayo-cap-connector' ); ?></p>
			<?php else : ?>
				<?php foreach ( $levels as $level => $title ) : ?>
					<h2><?php echo esc_html( $title ); ?></h2>
					<table class="widefat striped" data-level="<?php echo esc_attr( $level ); ?>">
						<thead><tr>
							<th><?php esc_html_e( 'Local', 'ohayo-cap-connector' ); ?></th>
							<th><?php esc_html_e( 'Sim', 'ohayo-cap-connector' ); ?></th>
							<th><?php esc_html_e( 'Não', 'ohayo-cap-connector' ); ?></th>
							<th><?php esc_html_e( 'Total', 'ohayo-cap-connector' ); ?></th>
							<th><?php esc_html_e( 'Gráfico', 'ohayo-cap-connector' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $this->repository->by_place( $level, $range['from'], $range['to'] ) as $row ) : ?>
							<tr>
								<td><?php echo esc_html( self::place_label( $row, $level ) ); ?></td>
								<td><?php echo esc_html( (string) $row['yes'] ); ?></td>
								<td><?php echo esc_html( (string) $row['no'] ); ?></td>
								<td><?php echo esc_html( (string) $row['total'] ); ?></td>
								<td><div class="ohayo-poll__bar" title="<?php echo esc_attr( self::percent( $row['yes'], $row['total'] ) . ' ' . __( 'Sim', 'ohayo-cap-connector' ) ); ?>"><i class="ohayo-poll__yes" style="width:<?php echo esc_attr( (string) round( 100 * $row['yes'] / max( 1, $row['total'] ), 1 ) ); ?>%"></i><i class="ohayo-poll__no" style="width:<?php echo esc_attr( (string) round( 100 * $row['no'] / max( 1, $row['total'] ), 1 ) ); ?>%"></i></div></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endforeach; ?>

				<h2><?php esc_html_e( 'Últimas respostas', 'ohayo-cap-connector' ); ?></h2>
				<table class="widefat striped" data-level="recent">
					<thead><tr>
						<th><?php esc_html_e( 'Quando', 'ohayo-cap-connector' ); ?></th>
						<th><?php esc_html_e( 'Resposta', 'ohayo-cap-connector' ); ?></th>
						<th><?php esc_html_e( 'Local', 'ohayo-cap-connector' ); ?></th>
						<th><?php esc_html_e( 'Visitante', 'ohayo-cap-connector' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $recent as $row ) : ?>
						<tr>
							<td><?php echo esc_html( wp_date( 'd/m/Y H:i', (int) strtotime( $row['created_at'] . ' UTC' ) ) ); ?></td>
							<td><?php echo esc_html( Schema::ANSWER_YES === $row['answer'] ? __( 'Sim', 'ohayo-cap-connector' ) : __( 'Não', 'ohayo-cap-connector' ) ); ?></td>
							<td><?php echo esc_html( self::place_label( $row, 'city' ) ); ?></td>
							<td><code><?php echo esc_html( substr( $row['visitor_id'], 0, 8 ) ); ?></code></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function percent( int $part, int $total ): string {
		return $total > 0 ? number_format_i18n( 100 * $part / $total, 1 ) . '%' : '0%';
	}

	/** @param array<string,string|int> $row Place columns; empty places read "sem localização". */
	public static function place_label( array $row, string $level ): string {
		$parts = array();
		if ( 'city' === $level && '' !== (string) ( $row['city'] ?? '' ) ) {
			$parts[] = (string) $row['city'];
		}
		if ( in_array( $level, array( 'city', 'region' ), true ) && '' !== (string) ( $row['region'] ?? '' ) ) {
			$parts[] = (string) $row['region'];
		}
		if ( '' !== (string) ( $row['country'] ?? '' ) ) {
			$parts[] = (string) $row['country'];
		}
		return $parts ? implode( ', ', $parts ) : __( 'sem localização', 'ohayo-cap-connector' );
	}
}
