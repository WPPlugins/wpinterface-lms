<?php
/**
 * Daily maintenance.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

defined( 'ABSPATH' ) || exit;

/**
 * One WP-Cron event a day for housekeeping. Phase 0 prunes the log; activity retention,
 * expiries and reminders join it in later phases. Modules add work through the
 * publms_daily_maintenance action itself.
 */
final class Maintenance {

	public const HOOK = 'publms_daily_maintenance';

	/**
	 * Every WP-Cron hook the plugin schedules, so deactivation and uninstall clear them all.
	 * Pro's daily license check is listed by name, not by class reference.
	 */
	public const CRON_HOOKS = array( self::HOOK, 'publms_license_check', 'publms_drip', 'publms_reminders', 'publms_reports', 'publms_subscriptions_sweep', 'publms_bulk_import_batch', 'publms_certificates_daily', 'publms_ai_job', 'publms_outbox', 'publms_announcement_emails', 'publms_migration_batch' );

	/**
	 * Constructor.
	 *
	 * @param Logger $logger Logger.
	 */
	public function __construct( private readonly Logger $logger ) {
	}

	/**
	 * Book the daily event if it is missing. Hooked to init.
	 */
	public function schedule(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Run the housekeeping.
	 */
	public function run(): void {
		$removed = $this->logger->prune();
		if ( $removed > 0 ) {
			$this->logger->debug( sprintf( 'Maintenance removed %d old log entries.', $removed ) );
		}

		/**
		 * Fires once a day for housekeeping. Modules prune and expire here.
		 *
		 * @since 0.1.0
		 */
		do_action( 'publms_maintenance' );
	}

	/**
	 * Remove every scheduled event of the plugin on the current site.
	 */
	public static function unschedule_all(): void {
		foreach ( self::CRON_HOOKS as $hook ) {
			// Every event of the hook, whatever its arguments.
			wp_unschedule_hook( $hook );
			// Pro books its daily license check in Action Scheduler when WooCommerce (or another
			// plugin) provides it, and it outlives the plugin otherwise.
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( $hook );
			}
		}
	}
}
