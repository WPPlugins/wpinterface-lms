<?php
/**
 * WP-CLI: wp publms migrate.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Migration;

use PublicLMS\Core\Capabilities;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Bring courses, students and progress over from another LMS plugin.
 */
final class MigrateCommand {

	/**
	 * Constructor.
	 *
	 * @param Migrator $migrator Migrator.
	 */
	public function __construct( private readonly Migrator $migrator ) {
	}

	/**
	 * List the plugins this site holds courses for.
	 *
	 * ## EXAMPLES
	 *
	 *     wp publms migrate sources
	 *
	 * @subcommand sources
	 */
	public function sources(): void {
		$rows = $this->migrator->detected();
		if ( array() === $rows ) {
			WP_CLI::log( 'No other LMS plugin\'s courses were found.' );
			return;
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'label', 'courses' ) );
	}

	/**
	 * Bring everything over from one plugin. Safe to run again: what was brought over before is
	 * skipped, and new students and progress are added.
	 *
	 * ## OPTIONS
	 *
	 * <source>
	 * : tutor, learndash, lifterlms, learnpress or masteriyo.
	 *
	 * [--dry-run]
	 * : Read everything and report what would come over and what would be skipped, without
	 * changing anything.
	 *
	 * ## EXAMPLES
	 *
	 *     wp publms migrate run tutor --dry-run
	 *     wp publms migrate run tutor
	 *
	 * @param list<string>         $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 */
	public function run( array $args, array $assoc_args = array() ): void {
		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false ) ) {
			$this->preview( (string) ( $args[0] ?? '' ) );
			return;
		}
		if ( 0 === get_current_user_id() ) {
			$admins = get_users(
				array(
					'capability' => Capabilities::MANAGE_LMS,
					'number'     => 1,
					'fields'     => 'ID',
				)
			);
			if ( array() === $admins ) {
				WP_CLI::error( 'No user manages the LMS; pass --user=<login>.' );
			}
			wp_set_current_user( (int) $admins[0] );
			WP_CLI::log( sprintf( 'Running as %s (pass --user to choose).', wp_get_current_user()->user_login ) );
		}
		if ( 'running' === $this->migrator->status()['status'] ) {
			$this->migrator->cancel();
		}
		$state = $this->migrator->start( (string) ( $args[0] ?? '' ) );
		if ( is_wp_error( $state ) ) {
			WP_CLI::error( $state->get_error_message() );
		}
		wp_clear_scheduled_hook( Migrator::HOOK );
		$bar = WP_CLI\Utils\make_progress_bar( sprintf( 'Bringing over %d courses', (int) $state['total'] ), (int) $state['total'] );
		$at  = 0;
		while ( 'running' === $state['status'] ) {
			$state = $this->migrator->batch( 5.0, false );
			$bar->tick( max( 0, (int) $state['offset'] - $at ) );
			$at = (int) $state['offset'];
		}
		$bar->finish();
		self::warnings( $state );
		WP_CLI::success( sprintf( '%1$d courses (%2$d new), %3$d lessons and quizzes, %4$d questions, %5$d students, %6$d reviews.', $state['courses'], $state['created'], $state['items'], $state['questions'], $state['students'], $state['reviews'] ) );
	}

	/**
	 * The dry run: count what would come over, course by course, writing nothing.
	 *
	 * @param string $source Source id.
	 */
	private function preview( string $source ): void {
		$state = $this->migrator->preview( $source, true, 5.0 );
		if ( is_wp_error( $state ) ) {
			WP_CLI::error( $state->get_error_message() );
		}
		$bar = WP_CLI\Utils\make_progress_bar( sprintf( 'Reading %d courses', (int) $state['total'] ), (int) $state['total'] );
		$bar->tick( (int) $state['offset'] );
		$at = (int) $state['offset'];
		while ( 'running' === $state['status'] ) {
			$state = $this->migrator->preview( $source, false, 5.0 );
			if ( is_wp_error( $state ) ) {
				WP_CLI::error( $state->get_error_message() );
			}
			$bar->tick( max( 0, (int) $state['offset'] - $at ) );
			$at = (int) $state['offset'];
		}
		$bar->finish();
		WP_CLI::log( sprintf( 'Preview of bringing courses over from %s. Nothing was changed.', $state['label'] ) );
		$rows = array(
			'Courses'                                      => sprintf( '%1$d (%2$d new)', $state['courses'], $state['created'] ),
			'New sections'                                 => $state['sections'],
			'New lessons'                                  => $state['lessons'],
			'New quizzes'                                  => $state['quizzes'],
			'New questions'                                => $state['questions'],
			'New assignments'                              => $state['assignments'],
			'Students in courses'                          => sprintf( '%1$d (%2$d new enrollments)', $state['students'], $state['enrollments'] ),
			'Lessons, quizzes and assignments marked done' => $state['progress'],
			'Reviews'                                      => $state['reviews'],
		);
		WP_CLI\Utils\format_items(
			'table',
			array_map(
				static fn( string $what, $count ): array => array(
					'what'  => $what,
					'count' => (string) $count,
				),
				array_keys( $rows ),
				array_values( $rows )
			),
			array( 'what', 'count' )
		);
		WP_CLI::log( 'Orders and payments are not brought over.' );
		self::warnings( $state );
		WP_CLI::success( sprintf( '%d courses read. Run again without --dry-run to bring them over.', (int) $state['offset'] ) );
	}

	/**
	 * Print a job's or a preview's warnings.
	 *
	 * @param array<string, mixed> $state State.
	 */
	private static function warnings( array $state ): void {
		foreach ( (array) $state['warnings'] as $warning ) {
			WP_CLI::warning( (string) $warning );
		}
		if ( (int) $state['unlisted'] > 0 ) {
			WP_CLI::warning( sprintf( '%d more not listed.', (int) $state['unlisted'] ) );
		}
	}
}
