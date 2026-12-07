<?php
/**
 * Core services.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

use PublicLMS\Container\Container;
use PublicLMS\Core\Edition\Edition;
use PublicLMS\Core\Install\Installer;
use PublicLMS\Core\Install\Schema;
use PublicLMS\Core\Install\Upgrader;
use PublicLMS\Core\Settings\Field;
use PublicLMS\Core\Settings\FieldType;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Core\Settings\Section;
use PublicLMS\Core\Settings\SettingsRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Settings, pages, logging, scheduled maintenance, the status report and database upgrades.
 */
final class CoreModule implements Module {

	// How a lesson is marked complete (plan Section 4.3, L1).
	public const COMPLETE_MANUAL    = 'manual';
	public const COMPLETE_AUTOMATIC = 'automatic';

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'core';
	}

	/**
	 * {@inheritDoc}
	 */
	public function feature(): ?string {
		return null;
	}

	/**
	 * Define services.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$registry = $container->get( SettingsRegistry::class );
		foreach ( self::sections() as $section ) {
			$registry->add( $section );
		}

		$container->set( Options::class, static fn( Container $c ): Options => new Options( $c->get( SettingsRegistry::class ) ) );
		$container->set(
			Logger::class,
			static fn( Container $c ): Logger => new Logger(
				static fn(): bool => (bool) $c->get( Options::class )->get( 'advanced', 'debug_logging' )
			)
		);
		$container->set( Schema::class, static fn(): Schema => new Schema() );
		$container->set(
			Upgrader::class,
			static fn( Container $c ): Upgrader => new Upgrader(
				$c->get( Schema::class ),
				$c->get( Edition::class )->name(),
				$c->get( Logger::class )
			)
		);
		$container->set( Maintenance::class, static fn( Container $c ): Maintenance => new Maintenance( $c->get( Logger::class ) ) );
		$container->set( Pages::class, static fn(): Pages => new Pages() );
		$container->set( PageCache::class, static fn( Container $c ): PageCache => new PageCache( $c->get( Pages::class ) ) );
		$container->set(
			StatusReport::class,
			static fn( Container $c ): StatusReport => new StatusReport(
				$c->get( Edition::class ),
				$c->get( Schema::class ),
				$c->get( Upgrader::class ),
				$c->get( Pages::class )
			)
		);
	}

	/**
	 * The core settings schema (plan Section 4.8, A3). Modules add their own sections.
	 *
	 * @return list<Section>
	 */
	public static function sections(): array {
		return array(
			new Section(
				'general',
				array(
					// Courses per page on the archive and in course lists.
					new Field( 'courses_per_page', FieldType::INTEGER, 12, array(), 1, 100 ),
					// Whether anyone may apply to become an instructor from the front end.
					new Field( 'instructor_registration', FieldType::BOOLEAN, false ),
					// Instructors' courses wait for someone who manages courses before going live.
					new Field( 'instructor_review', FieldType::BOOLEAN, true ),
					// Whether instructor profiles are public pages.
					new Field( 'public_profiles', FieldType::BOOLEAN, false ),
				)
			),
			new Section(
				'learning',
				array(
					// Manual: the student presses "Mark complete". Automatic: opening a lesson completes it.
					new Field(
						'complete_mode',
						FieldType::SELECT,
						self::COMPLETE_MANUAL,
						array(
							self::COMPLETE_MANUAL    => self::COMPLETE_MANUAL,
							self::COMPLETE_AUTOMATIC => self::COMPLETE_AUTOMATIC,
						)
					),
					// Students may retake a completed course.
					new Field( 'allow_retake', FieldType::BOOLEAN, true ),
					// Days the activity log is kept; progress and enrollments are kept for good.
					new Field( 'activity_retention_days', FieldType::INTEGER, 365, array(), 30, 3650 ),
					// Hold new course reviews until someone approves them.
					new Field( 'reviews_moderation', FieldType::BOOLEAN, false ),
				)
			),
			new Section(
				'emails',
				array(
					// Empty: WordPress's defaults.
					new Field( 'from_name', FieldType::TEXT, '' ),
					new Field( 'from_email', FieldType::EMAIL, '' ),
					// Which emails are sent (templates/emails/).
					new Field( 'enrolled', FieldType::BOOLEAN, true ),
					new Field( 'completed', FieldType::BOOLEAN, true ),
					new Field( 'graded', FieldType::BOOLEAN, true ),
					new Field( 'qa', FieldType::BOOLEAN, true ),
					new Field( 'instructor', FieldType::BOOLEAN, true ),
					// Course announcements to enrolled students (0.6.0).
					new Field( 'announcement', FieldType::BOOLEAN, true ),
					// Store emails (0.5.0): receipts and payment instructions, refunds, and the
					// new-order notice to the store.
					new Field( 'order_receipt', FieldType::BOOLEAN, true ),
					new Field( 'order_refunded', FieldType::BOOLEAN, true ),
					new Field( 'order_admin', FieldType::BOOLEAN, true ),
					// Adoption plan R3 (1.0.0): reminders after a quiet spell, and a digest of
					// content that opened. Off on sites that had the plugin before (migration 13).
					new Field( 'reminder', FieldType::BOOLEAN, true ),
					new Field( 'reminder_days', FieldType::INTEGER, 14, array(), 3, 90 ),
					new Field( 'reminder_max', FieldType::INTEGER, 2, array(), 1, 10 ),
					new Field( 'unlocked', FieldType::BOOLEAN, true ),
				)
			),
			new Section(
				'advanced',
				array(
					new Field( 'delete_data_on_uninstall', FieldType::BOOLEAN, false ),
					// When an account is deleted (not on a privacy erasure request): keep its
					// certificates, which carry the name as printed, so their codes still verify.
					new Field( 'keep_certificates_of_deleted_users', FieldType::BOOLEAN, false ),
					new Field( 'debug_logging', FieldType::BOOLEAN, false ),
				)
			),
		);
	}

	/**
	 * Attach hooks.
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		// WordPress.org loads the free edition's translations itself; Pro loads its own
		// (src/Pro/TranslationsModule.php).
		add_action( 'init', array( $container->get( Upgrader::class ), 'maybe_upgrade' ), 20 );
		$maintenance = $container->get( Maintenance::class );
		add_action( 'init', array( $maintenance, 'schedule' ), 30 );
		add_action( Maintenance::HOOK, array( $maintenance, 'run' ) );
		$container->get( PageCache::class )->hooks();
		add_action( 'wp_initialize_site', array( Installer::class, 'on_new_site' ), 200 );
		add_filter( 'wpmu_drop_tables', array( Installer::class, 'site_tables' ), 10, 2 );
		Roles::hooks();
	}
}
