<?php
/**
 * Database versioning and migrations.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Install;

use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Logger;
use PublicLMS\Core\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Brings the database in line with this release. Safe to run repeatedly.
 */
final class Upgrader {

	/**
	 * Current database version. Bump it and add a migration whenever stored data changes shape.
	 */
	public const DB_VERSION = 15;

	public const VERSION_OPTION = 'publms_db_version';
	public const EDITION_OPTION = 'publms_db_edition';
	public const LOCK_OPTION    = 'publms_upgrade_lock';
	public const LOCK_SECONDS   = 300;

	/**
	 * Constructor.
	 *
	 * @param Schema      $schema  Table schema.
	 * @param string      $edition Running edition slug.
	 * @param Logger|null $logger  Logger; absent during activation.
	 */
	public function __construct(
		private readonly Schema $schema,
		private readonly string $edition,
		private readonly ?Logger $logger = null
	) {
	}

	/**
	 * Installed database version (0 when never installed).
	 */
	public function installed_version(): int {
		return (int) get_option( self::VERSION_OPTION, 0 );
	}

	/**
	 * Whether the schema or edition changed since the last run.
	 */
	public function needs_upgrade(): bool {
		return $this->installed_version() < self::DB_VERSION
			|| get_option( self::EDITION_OPTION ) !== $this->edition;
	}

	/**
	 * Upgrade if needed. Hooked to init.
	 */
	public function maybe_upgrade(): void {
		if ( $this->needs_upgrade() ) {
			$this->run();
		}
	}

	/**
	 * Create tables, roles and capabilities, run pending migrations and record the new version.
	 *
	 * @return bool False when another request holds the lock or the tables could not be created.
	 */
	public function run(): bool {
		if ( ! $this->acquire_lock() ) {
			return false;
		}

		try {
			$from    = $this->installed_version();
			$tables  = $this->schema->install( $this->edition );
			$missing = array_diff( $this->schema->tables_for( $this->edition ), $tables );
			if ( array() !== $missing ) {
				// Leave the version unchanged so the next request retries.
				$this->log_error( sprintf( 'Database upgrade stopped: could not create tables %s.', implode( ', ', $missing ) ) );
				return false;
			}

			Roles::add();
			Capabilities::add();

			foreach ( $this->migrations() as $version => $migration ) {
				if ( $version > $from && $version <= self::DB_VERSION ) {
					$migration();
					update_option( self::VERSION_OPTION, $version, true );
				}
			}

			// Never move the version backwards, e.g. after a plugin downgrade.
			$to = max( $from, self::DB_VERSION );
			update_option( self::VERSION_OPTION, $to, true );
			update_option( self::EDITION_OPTION, $this->edition, true );
			add_option( 'publms_installed_at', time(), '', false );

			// Post types and their rewrite rules changed: flush once the request's rules are known.
			update_option( 'publms_flush_rewrite', 1, true );

			$this->logger?->info( sprintf( 'Database upgraded from version %d to %d (%s).', $from, $to, $this->edition ) );

			/**
			 * Fires after the database is upgraded.
			 *
			 * @since 0.1.0
			 * @param int    $from    Previous database version.
			 * @param int    $to      New database version.
			 * @param string $edition Edition slug.
			 */
			do_action( 'publms_upgraded', $from, $to, $this->edition );
		} finally {
			$this->release_lock();
		}//end try

		return true;
	}

	/**
	 * Migrations keyed by the database version they produce.
	 *
	 * @return array<int, callable(): void>
	 */
	public function migrations(): array {
		return array(
			1  => static function (): void {
				// Initial schema (Phase 0); tables are created by Schema::install().
			},
			2  => static function (): void {
				// Phase 1 (Pro): the question_banks table arrived; Schema::install() made it. The
				// free edition records the version too, so the table appears on a move to Pro.
			},
			3  => static function (): void {
				// 0.4.0: question banks became free (plan Section 3.3, revised); Schema::install()
				// created the table for free sites.
			},
			4  => static function (): void {
				// 0.5.0: native checkout (ADR 0001); Schema::install() created the orders,
				// order_items, transactions, coupons and coupon_uses tables.
			},
			5  => static function (): void {
				// 0.6.0: notes (with bookmarks) and announcements (plan L9).
			},
			6  => static function (): void {
				// 0.7.0 (ADR 0004): order lines are typed products. Lines from 0.5 and 0.6 are
				// courses; their product id is the course. Pro adds subscriptions and gifts.
				global $wpdb;
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET object_id = course_id WHERE item_type = 'course' AND object_id = 0", Schema::table( 'order_items' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-off migration.
			},
			7  => static function (): void {
				// 0.7.0 (ADR 0005): order lines carry a quantity; Pro adds groups and their members.
			},
			8  => static function (): void {
				// 0.7.0 (ADR 0006): Pro adds earnings and withdrawals.
			},
			9  => static function (): void {
				// 0.7.0 (plan C3): certificates can expire.
			},
			10 => static function (): void {
				// 0.8.0 (ADR 0007): Pro adds AI jobs.
			},
			11 => static function (): void {
				// 0.8.0 (ADR 0008): Pro adds the outbox for webhooks and integrations.
			},
			12 => static function (): void {
				// 0.8.0 (ADR 0009): Pro adds the audit log.
			},
			13 => static function (): void {
				// 1.0.0 (adoption plan R3): reminders and "now open" emails start on for new sites
				// but stay off on sites that had the plugin before, so an update sends nothing new
				// until the owner turns them on. Pro adds cohort dates to groups (R6).
				if ( false === get_option( 'publms_installed_at' ) ) {
					return;
				}
				$settings = get_option( \PublicLMS\Core\Settings\Options::OPTION, array() );
				$settings = is_array( $settings ) ? $settings : array();
				$emails   = isset( $settings['emails'] ) && is_array( $settings['emails'] ) ? $settings['emails'] : array();
				$emails  += array(
					'reminder' => false,
					'unlocked' => false,
				);
				$settings['emails'] = $emails;
				update_option( \PublicLMS\Core\Settings\Options::OPTION, $settings );
			},
			14 => static function (): void {
				// 1.0.0: the plugin was renamed from public-learning-management-system to
				// wpinterface-lms (WordPress.org review). Saved blocks and the private files folder
				// follow; settings, tables and hooks keep their publms_ names.
				self::rename_blocks( 'public-learning-management-system/', 'wpinterface-lms/' );
				\PublicLMS\Learning\Assignments\PrivateUploads::move_legacy();
			},
			15 => static function (): void {
				// 1.0.2: instructors no longer read other people's private courses; they keep
				// reading their own as authors.
				$role = get_role( Roles::INSTRUCTOR );
				if ( null !== $role ) {
					$role->remove_cap( 'read_private_publms_courses' );
				}
			},
		);
	}

	/**
	 * Rename blocks saved under an old namespace: in posts of every type (pages, templates,
	 * template parts, patterns), in block widgets, and in the plugin note of customized templates.
	 *
	 * @param string $from Old namespace with its slash, e.g. "old-slug/".
	 * @param string $to   New namespace with its slash.
	 */
	public static function rename_blocks( string $from, string $to ): void {
		global $wpdb;
		$pairs = array(
			'<!-- wp:' . $from  => '<!-- wp:' . $to,
			'<!-- /wp:' . $from => '<!-- /wp:' . $to,
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- One-off migration over post content.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_content LIKE %s', $wpdb->posts, '%' . $wpdb->esc_like( '<!-- wp:' . $from ) . '%' ) );
		foreach ( $pairs as $old => $new ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET post_content = REPLACE( post_content, %s, %s ) WHERE post_content LIKE %s', $wpdb->posts, $old, $new, '%' . $wpdb->esc_like( $old ) . '%' ) );
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_value = %s WHERE meta_key = %s AND meta_value = %s', $wpdb->postmeta, rtrim( $to, '/' ), 'plugin', rtrim( $from, '/' ) ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			clean_post_cache( $id );
		}

		$widgets = get_option( 'widget_block' );
		if ( is_array( $widgets ) ) {
			$changed = false;
			foreach ( $widgets as $key => $widget ) {
				if ( is_array( $widget ) && isset( $widget['content'] ) && is_string( $widget['content'] ) && str_contains( $widget['content'], $from ) ) {
					$widgets[ $key ]['content'] = strtr( $widget['content'], $pairs );
					$changed                    = true;
				}
			}
			if ( $changed ) {
				update_option( 'widget_block', $widgets );
			}
		}
	}

	/**
	 * Take the upgrade lock atomically. A lock older than LOCK_SECONDS is taken over.
	 *
	 * WordPress's add_option() is not atomic (it checks, then upserts), so the lock is written with
	 * INSERT IGNORE and a conditional UPDATE, and success is read from the affected rows.
	 */
	private function acquire_lock(): bool {
		global $wpdb;
		$now = time();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Atomic lock; the options cache is cleared below.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )",
				self::LOCK_OPTION,
				(string) $now
			)
		);
		$taken    = 1 === (int) $inserted;
		if ( ! $taken ) {
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST( option_value AS UNSIGNED ) < %d",
					(string) $now,
					self::LOCK_OPTION,
					$now - self::LOCK_SECONDS
				)
			);
			$taken   = 1 === (int) $updated;
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		$this->forget_cached_lock();
		return $taken;
	}

	/**
	 * Release the lock.
	 */
	private function release_lock(): void {
		delete_option( self::LOCK_OPTION );
		$this->forget_cached_lock();
	}

	/**
	 * Drop cached copies of the lock option written outside the options API.
	 */
	private function forget_cached_lock(): void {
		wp_cache_delete( self::LOCK_OPTION, 'options' );
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ self::LOCK_OPTION ] ) ) {
			unset( $notoptions[ self::LOCK_OPTION ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}
	}

	/**
	 * Log an error. During activation there is no logger yet, so it goes to debug.log if enabled.
	 *
	 * @param string $message Message.
	 */
	private function log_error( string $message ): void {
		if ( null !== $this->logger ) {
			$this->logger->error( $message );
			return;
		}
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( sprintf( '[%s] ERROR: %s', Logger::SOURCE, $message ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Activation runs before the log table exists.
		}
	}
}
