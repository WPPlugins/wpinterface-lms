<?php
/**
 * WP-CLI: wp publms enrollment.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Cli;

use PublicLMS\Container\Container;
use PublicLMS\Learning\Enrollment;
use PublicLMS\Learning\EnrollmentRepository;
use PublicLMS\Learning\EnrollmentService;
use PublicLMS\Learning\ProgressService;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Enroll and remove students, and read their progress.
 */
final class EnrollmentCommand {

	/**
	 * Constructor.
	 *
	 * @param Container $container Service container.
	 */
	public function __construct( private readonly Container $container ) {
	}

	/**
	 * List enrollments.
	 *
	 * ## OPTIONS
	 *
	 * [--course=<id>]
	 * : Only this course.
	 *
	 * [--user=<user>]
	 * : Only this user (id, login or email).
	 *
	 * [--status=<status>]
	 * : active, completed, expired or cancelled.
	 *
	 * [--per_page=<n>]
	 * : Rows (default 100).
	 *
	 * [--format=<format>]
	 * : table (default), json, csv, yaml or count.
	 *
	 * @subcommand list
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function list_( array $args, array $assoc_args ): void {
		unset( $args );
		$status = (string) ( $assoc_args['status'] ?? '' );
		if ( isset( $assoc_args['user'] ) ) {
			$items = $this->repository()->for_user( $this->user_id( (string) $assoc_args['user'] ), '' === $status ? array() : array( $status ) );
			if ( isset( $assoc_args['course'] ) ) {
				$items = array_values( array_filter( $items, static fn( Enrollment $e ): bool => $e->course_id === (int) $assoc_args['course'] ) );
			}
			$total = count( $items );
		} else {
			$result = $this->repository()->query( (int) ( $assoc_args['course'] ?? 0 ), $status, 1, max( 1, (int) ( $assoc_args['per_page'] ?? 100 ) ) );
			$items  = $result['items'];
			$total  = $result['total'];
		}
		$format = (string) ( $assoc_args['format'] ?? 'table' );
		if ( 'count' === $format ) {
			WP_CLI::line( (string) $total );
			return;
		}
		$rows = array_map(
			static function ( Enrollment $e ): array {
				$user = get_userdata( $e->user_id );
				return array(
					'id'          => $e->id,
					'user'        => false === $user ? $e->user_id : $user->user_login,
					'course'      => $e->course_id,
					'status'      => $e->status,
					'progress'    => $e->progress . '%',
					'source'      => $e->source,
					'enrolled_at' => $e->enrolled_at,
				);
			},
			$items
		);
		WP_CLI\Utils\format_items( $format, $rows, array( 'id', 'user', 'course', 'status', 'progress', 'source', 'enrolled_at' ) );
	}

	/**
	 * Enroll a user in a course.
	 *
	 * ## OPTIONS
	 *
	 * <course>
	 * : Course id.
	 *
	 * <user>
	 * : User id, login or email.
	 *
	 * [--expires=<date>]
	 * : Expiry, any date strtotime() reads (GMT).
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function add( array $args, array $assoc_args ): void {
		$expires = null;
		if ( isset( $assoc_args['expires'] ) ) {
			$time = strtotime( (string) $assoc_args['expires'] );
			if ( false === $time ) {
				WP_CLI::error( 'The expiry is not a date.' );
			}
			$expires = gmdate( 'Y-m-d H:i:s', (int) $time );
		}
		$result = $this->service()->enroll( $this->user_id( (string) ( $args[1] ?? '' ) ), (int) ( $args[0] ?? 0 ), EnrollmentService::SOURCE_MANUAL, 0, $expires );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( sprintf( 'Enrollment %d is %s.', $result->id, $result->status ) );
	}

	/**
	 * Cancel a user's enrollment (their progress stays, so re-enrolling resumes it).
	 *
	 * ## OPTIONS
	 *
	 * <course>
	 * : Course id.
	 *
	 * <user>
	 * : User id, login or email.
	 *
	 * [--delete]
	 * : Delete the enrollment and its progress instead.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function remove( array $args, array $assoc_args ): void {
		$enrollment = $this->enrollment( $args );
		if ( isset( $assoc_args['delete'] ) ) {
			$this->repository()->delete( $enrollment );
			WP_CLI::success( sprintf( 'Enrollment %d deleted.', $enrollment->id ) );
			return;
		}
		$this->service()->cancel( $enrollment );
		WP_CLI::success( sprintf( 'Enrollment %d cancelled.', $enrollment->id ) );
	}

	/**
	 * Show a user's progress in a course.
	 *
	 * ## OPTIONS
	 *
	 * <course>
	 * : Course id.
	 *
	 * <user>
	 * : User id, login or email.
	 *
	 * [--format=<format>]
	 * : table (default) or json.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function progress( array $args, array $assoc_args ): void {
		$enrollment = $this->enrollment( $args );
		$summary    = $this->container->get( ProgressService::class )->summary( $enrollment, $enrollment->course_id );
		if ( 'json' === ( $assoc_args['format'] ?? 'table' ) ) {
			WP_CLI::line( (string) wp_json_encode( $summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		WP_CLI::line( sprintf( '%d%% (%d of %d), status %s', $summary['percent'], $summary['done'], $summary['total'], $enrollment->status ) );
		WP_CLI\Utils\format_items( 'table', $summary['items'], array( 'id', 'type', 'title', 'status' ) );
	}

	/**
	 * Start a course over: clear a user's progress and reactivate the enrollment.
	 *
	 * ## OPTIONS
	 *
	 * <course>
	 * : Course id.
	 *
	 * <user>
	 * : User id, login or email.
	 *
	 * @param list<string> $args Positional arguments.
	 */
	public function reset( array $args ): void {
		$enrollment = $this->container->get( ProgressService::class )->reset( $this->enrollment( $args ) );
		WP_CLI::success( sprintf( 'Enrollment %d reset to %d%%.', $enrollment->id, $enrollment->progress ) );
	}

	/**
	 * The enrollment named by <course> <user>, or an error.
	 *
	 * @param list<string> $args Positional arguments.
	 */
	private function enrollment( array $args ): Enrollment {
		$enrollment = $this->repository()->find( $this->user_id( (string) ( $args[1] ?? '' ) ), (int) ( $args[0] ?? 0 ) );
		if ( null === $enrollment ) {
			WP_CLI::error( 'That user is not enrolled in that course.' );
		}
		return $enrollment;
	}

	/**
	 * A user id from an id, login or email, or an error.
	 *
	 * @param string $value Value.
	 */
	private function user_id( string $value ): int {
		$user = is_numeric( $value ) ? get_userdata( (int) $value ) : ( get_user_by( 'login', $value ) ?: get_user_by( 'email', $value ) ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- Login, then email.
		if ( false === $user ) {
			WP_CLI::error( sprintf( 'User not found: %s', $value ) );
		}
		return (int) $user->ID;
	}

	/**
	 * Enrollment service.
	 */
	private function service(): EnrollmentService {
		return $this->container->get( EnrollmentService::class );
	}

	/**
	 * Enrollment storage.
	 */
	private function repository(): EnrollmentRepository {
		return $this->container->get( EnrollmentRepository::class );
	}
}
