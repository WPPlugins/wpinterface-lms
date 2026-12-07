<?php
/**
 * Reads behind the staff screens.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

use PublicLMS\Core\Install\Schema;
use PublicLMS\Learning\Assignments\Submission;
use PublicLMS\Learning\Quiz\Attempt;

defined( 'ABSPATH' ) || exit;

/**
 * Paginated lists of students, enrollments and work waiting for a grade, limited to a staff
 * scope (StaffScope::courses()). The SQL of each query is fixed: optional filters are written
 * as `( %d = 0 OR column = %d )`, and id lists as one placeholder per id.
 */
final class StaffQueries {

	/**
	 * Students with their enrollment counts.
	 *
	 * @param list<int>|null $scope    Courses, or null for all.
	 * @param string         $search   Name, login or email.
	 * @param int            $course   Only this course; 0 for all.
	 * @param int            $page     Page.
	 * @param int            $per_page Rows per page.
	 * @return array{items: list<array{user_id: int, courses: int, completed: int, progress: int, last_enrolled: string}>, total: int}
	 */
	public function students( ?array $scope, string $search, int $course, int $page, int $per_page ): array {
		global $wpdb;
		[ $all, $ids ]        = StaffScope::sql_args( $scope );
		[ $any_user, $users ] = $this->user_filter( $search );
		$ph_c                 = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$ph_u                 = implode( ', ', array_fill( 0, count( $users ), '%d' ) );
		$table                = Schema::table( 'enrollments' );
		$where                = array_merge( array( $table, $all ), $ids, array( $course, $course, $any_user ), $users );
		$offset               = max( 0, ( $page - 1 ) * $per_page );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; one placeholder per id.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT( DISTINCT user_id ) FROM %i WHERE ( %d = 1 OR course_id IN ( {$ph_c} ) ) AND ( %d = 0 OR course_id = %d ) AND ( %d = 1 OR user_id IN ( {$ph_u} ) )", ...$where ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, COUNT(*) AS courses, SUM( status = 'completed' ) AS completed, ROUND( AVG( progress_cached ) ) AS progress, MAX( enrolled_at ) AS last_enrolled FROM %i WHERE ( %d = 1 OR course_id IN ( {$ph_c} ) ) AND ( %d = 0 OR course_id = %d ) AND ( %d = 1 OR user_id IN ( {$ph_u} ) ) GROUP BY user_id ORDER BY last_enrolled DESC, user_id DESC LIMIT %d OFFSET %d", ...array_merge( $where, array( $per_page, $offset ) ) ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$items = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$items[] = array(
				'user_id'       => (int) $row['user_id'],
				'courses'       => (int) $row['courses'],
				'completed'     => (int) $row['completed'],
				'progress'      => (int) $row['progress'],
				'last_enrolled' => (string) $row['last_enrolled'],
			);
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Enrollments, newest first.
	 *
	 * @param list<int>|null $scope    Courses, or null for all.
	 * @param int            $course   Only this course; 0 for all.
	 * @param string         $status   Only this status; '' for all.
	 * @param int            $user     Only this user; 0 for all.
	 * @param string         $search   Student name, login or email.
	 * @param int            $page     Page.
	 * @param int            $per_page Rows per page.
	 * @return array{items: list<Enrollment>, total: int}
	 */
	public function enrollments( ?array $scope, int $course, string $status, int $user, string $search, int $page, int $per_page ): array {
		global $wpdb;
		[ $all, $ids ]        = StaffScope::sql_args( $scope );
		[ $any_user, $users ] = $this->user_filter( $search );
		$ph_c                 = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$ph_u                 = implode( ', ', array_fill( 0, count( $users ), '%d' ) );
		$where                = array_merge( array( Schema::table( 'enrollments' ), $all ), $ids, array( $course, $course, $status, $status, $user, $user, $any_user ), $users );
		$offset               = max( 0, ( $page - 1 ) * $per_page );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; one placeholder per id.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( %d = 1 OR course_id IN ( {$ph_c} ) ) AND ( %d = 0 OR course_id = %d ) AND ( %s = '' OR status = %s ) AND ( %d = 0 OR user_id = %d ) AND ( %d = 1 OR user_id IN ( {$ph_u} ) )", ...$where ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %d = 1 OR course_id IN ( {$ph_c} ) ) AND ( %d = 0 OR course_id = %d ) AND ( %s = '' OR status = %s ) AND ( %d = 0 OR user_id = %d ) AND ( %d = 1 OR user_id IN ( {$ph_u} ) ) ORDER BY enrolled_at DESC, id DESC LIMIT %d OFFSET %d", ...array_merge( $where, array( $per_page, $offset ) ) ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		return array(
			'items' => array_map( array( Enrollment::class, 'from_row' ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Work waiting for a grade (or already graded): assignment submissions and quiz attempts
	 * with answers a person must grade, oldest first so nothing waits forever.
	 *
	 * @param list<int>|null $scope    Courses, or null for all.
	 * @param int            $course   Only this course; 0 for all.
	 * @param string         $kind     submission, attempt or '' for both.
	 * @param bool           $graded   Graded work instead of waiting work.
	 * @param int            $page     Page.
	 * @param int            $per_page Rows per page.
	 * @return array{items: list<array{kind: string, id: int, user_id: int, course_id: int, item_id: int, date: string, status: string, score: string}>, total: int}
	 */
	public function grading( ?array $scope, int $course, string $kind, bool $graded, int $page, int $per_page ): array {
		global $wpdb;
		[ $all, $ids ] = StaffScope::sql_args( $scope );
		$ph            = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$want_s        = '' === $kind || 'submission' === $kind ? 1 : 0;
		$want_a        = '' === $kind || 'attempt' === $kind ? 1 : 0;
		$s_st          = $graded ? Submission::GRADED : Submission::SUBMITTED;
		$a_st          = $graded ? Attempt::GRADED : Attempt::PENDING;
		$order         = $graded ? 'DESC' : 'ASC';
		$args          = array_merge(
			array( Schema::table( 'submissions' ), $want_s, $s_st, $all ),
			$ids,
			array( $course, $course, Schema::table( 'quiz_attempts' ), $want_a, $a_st, $all ),
			$ids,
			array( $course, $course )
		);
		// Graded attempts include ones graded automatically; only those a person graded matter.
		$manual = $graded ? 1 : 0;
		$args   = array_merge( $args, array( $manual, '%' . $wpdb->esc_like( '"graded_by"' ) . '%' ) );
		$offset = max( 0, ( $page - 1 ) * $per_page );
		$union  = "SELECT 'submission' AS kind, id, user_id, course_id, assignment_id AS item_id, COALESCE( graded_at, submitted_at ) AS date, status, COALESCE( grade, '' ) AS score FROM %i WHERE %d = 1 AND status = %s AND ( %d = 1 OR course_id IN ( {$ph} ) ) AND ( %d = 0 OR course_id = %d )
			UNION ALL
			SELECT 'attempt' AS kind, id, user_id, course_id, quiz_id AS item_id, COALESCE( graded_at, submitted_at ) AS date, status, score FROM %i WHERE %d = 1 AND status = %s AND ( %d = 1 OR course_id IN ( {$ph} ) ) AND ( %d = 0 OR course_id = %d ) AND ( %d = 0 OR data LIKE %s )";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom tables; fixed SQL with one placeholder per id.
		$total     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ( {$union} ) AS work", ...$args ) );
		$page_args = array_merge( $args, array( $per_page, $offset ) );
		if ( $graded ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM ( {$union} ) AS work ORDER BY date DESC, id DESC LIMIT %d OFFSET %d", ...$page_args ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM ( {$union} ) AS work ORDER BY date ASC, id ASC LIMIT %d OFFSET %d", ...$page_args ), ARRAY_A );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$items = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$items[] = array(
				'kind'      => (string) $row['kind'],
				'id'        => (int) $row['id'],
				'user_id'   => (int) $row['user_id'],
				'course_id' => (int) $row['course_id'],
				'item_id'   => (int) $row['item_id'],
				'date'      => (string) $row['date'],
				'status'    => (string) $row['status'],
				'score'     => (string) $row['score'],
			);
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * How many pieces of work wait for a grade in a scope (for menu counts).
	 *
	 * @param list<int>|null $scope Courses, or null for all.
	 */
	public function waiting( ?array $scope ): int {
		return $this->grading( $scope, 0, '', false, 1, 1 )['total'];
	}

	/**
	 * A user filter from a search: [ 1, [0] ] for no search, [ 0, ids ] otherwise.
	 *
	 * @param string $search Search words.
	 * @return array{0: int, 1: list<int>}
	 */
	private function user_filter( string $search ): array {
		$search = trim( $search );
		if ( '' === $search ) {
			return array( 1, array( 0 ) );
		}
		$query = new \WP_User_Query(
			array(
				'search'         => '*' . $search . '*',
				'search_columns' => array( 'user_login', 'user_email', 'display_name', 'user_nicename' ),
				'fields'         => 'ID',
				'number'         => 500,
				'count_total'    => false,
			)
		);
		$ids   = array_map( 'intval', (array) $query->get_results() );
		return array( 0, array() === $ids ? array( 0 ) : $ids );
	}
}
