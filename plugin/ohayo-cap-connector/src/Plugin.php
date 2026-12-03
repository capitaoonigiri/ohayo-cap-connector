<?php
/**
 * Bootstrap: wires the services together and guards the WooCommerce dependency.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap;

use OhayoCap\Admin\Branding;
use OhayoCap\Analytics\EventsRepository;
use OhayoCap\Analytics\LogsRepository;
use OhayoCap\Analytics\Schema as AnalyticsSchema;
use OhayoCap\Analytics\Service as AnalyticsService;
use OhayoCap\Admin\LogsPage;
use OhayoCap\Admin\PollPage;
use OhayoCap\Admin\SettingsPage;
use OhayoCap\Admin\SignupsPage;
use OhayoCap\Api\AnalyticsRoute;
use OhayoCap\Api\Router;
use OhayoCap\Api\SignupsRoute;
use OhayoCap\Core\Cache;
use OhayoCap\Core\Logger;
use OhayoCap\Landing\Revalidate;
use OhayoCap\Landing\Service as LandingService;
use OhayoCap\Poll\Repository as PollRepository;
use OhayoCap\Poll\Schema as PollSchema;
use OhayoCap\Poll\Service as PollService;
use OhayoCap\Settings\Repository;
use OhayoCap\Settings\Service;
use OhayoCap\Signups\Repository as SignupsRepository;
use OhayoCap\Signups\Schema as SignupsSchema;
use OhayoCap\Signups\Service as SignupsService;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** Capability needed to open and save the Ohayo page (administrators and shop managers). */
	public const CAPABILITY = 'manage_woocommerce';

	public static function boot(): void {
		load_plugin_textdomain( 'ohayo-cap-connector', false, dirname( plugin_basename( OHAYO_CAP_FILE ) ) . '/languages' );

		// Before the WooCommerce guard: the plugin row keeps its logo even while the notice asks for WooCommerce.
		( new Branding() )->register_hooks();

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( self::class, 'woocommerce_missing_notice' ) );
			return;
		}

		$logger     = new Logger();
		$cache      = new Cache( $logger );
		$repository = new Repository();
		$service    = new Service( $repository, $logger );

		$landing = new LandingService( $repository, $cache );

		PollSchema::maybe_install();
		$poll_repository = new PollRepository();
		$poll            = new PollService( $poll_repository, $logger );

		$cache->register_hooks();
		$landing->register_hooks();
		( new Revalidate( $logger ) )->register_hooks();
		( new Router( $landing, $repository, $poll ) )->register_hooks();
		( new SettingsPage( $service, $repository ) )->register_hooks();

		// Sign-ups: the table is created on activation, and on any request after an update (dbDelta is idempotent).
		SignupsSchema::maybe_upgrade();
		$signups_repository = new SignupsRepository();
		( new SignupsRoute( new SignupsService( $signups_repository ), $logger ) )->register_hooks();
		( new SignupsPage( $signups_repository ) )->register_hooks();

		( new PollPage( $poll_repository ) )->register_hooks();

		// Analytics events and frontend logs (DVB-739): tables on activation and after an update, daily retention job.
		AnalyticsSchema::maybe_install();
		$events_repository = new EventsRepository();
		$logs_repository   = new LogsRepository();
		$analytics         = new AnalyticsService( $events_repository, $logs_repository, $repository, $logger );
		$analytics->register_hooks();
		( new AnalyticsRoute( $analytics, $events_repository, $logs_repository ) )->register_hooks();
		( new LogsPage( $logs_repository ) )->register_hooks();
	}

	/** Activation: every table the plugin owns, and the daily retention job. */
	public static function activate(): void {
		SignupsSchema::install();
		PollSchema::install();
		AnalyticsSchema::install();
		AnalyticsService::schedule();
	}

	public static function deactivate(): void {
		AnalyticsService::unschedule();
	}

	public static function woocommerce_missing_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Ohayo CAP Connector precisa do WooCommerce ativo.', 'ohayo-cap-connector' ) . '</p></div>';
	}
}
