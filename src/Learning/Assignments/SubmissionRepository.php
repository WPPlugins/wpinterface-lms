<?php
/**
 * Submissions storage.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Assignments;

use PublicLMS\Core\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the submissions table.
 */
final class SubmissionRepository {

	/**
	 * A submission, or null.
	 *
	 * @param int $id Id.
	 */
	public function get( int $id ): ?Submission {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'submissions' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return is_array( $row ) ? Submission::from_row( $row ) : null;
	}

	/**
	 * A student's latest submission to an assignment, or null.
	 *
	 * @param int $user_id       User.
	 * @param int $assignment_id Assignment.
	 */
	public function latest( int $user_id, int $assignment_id ): ?Submission {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d AND assignment_id = %d ORDER BY id DESC LIMIT 1', Schema::table( 'submissions' ), $user_id, $assignment_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return is_array( $row ) ? Submission::from_row( $row ) : null;
	}

	/**
	 * Submissions waiting for a grade, oldest first.
	 *
	 * @param list<int> $course_ids Courses; empty for all.
	 * @param int       $limit      Maximum.
	 * @return list<Submission>
	 */
	public function ungraded( array $course_ids = array(), int $limit = 50 ): array {
		global $wpdb;
		$table  = Schema::table( 'submissions' );
		$limit  = max( 1, $limit );
		$course = array_values( array_unique( array_filter( array_map( 'intval', $course_ids ) ) ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; one placeholder per course.
		if ( array() === $course ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY submitted_at ASC LIMIT %d', $table, Submission::SUBMITTED, $limit ), ARRAY_A );
		} else {
			$placeholders = implode( ', ', array_fill( 0, count( $course ), '%d' ) );
			$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = %s AND course_id IN ( {$placeholders} ) ORDER BY submitted_at ASC LIMIT %d", $table, Submission::SUBMITTED, ...array_merge( $course, array( $limit ) ) ), ARRAY_A );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		return array_map( array( Submission::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}


	/**
	 * Create a submission.
	 *
	 * @param int                                                              $user_id       User.
	 * @param int                                                              $assignment_id Assignment.
	 * @param int                                                              $course_id     Course.
	 * @param string                                                           $content       Text.
	 * @param list<array{name: string, file: string, size: int, type: string}> $files     Files.
	 */
	public function create( int $user_id, int $assignment_id, int $course_id, string $content, array $files ): ?Submission {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			Schema::table( 'submissions' ),
			array(
				'user_id'       => $user_id,
				'assignment_id' => $assignment_id,
				'course_id'     => $course_id,
				'status'        => Submission::SUBMITTED,
				'content'       => $content,
				'attachments'   => (string) wp_json_encode( $files ),
				'submitted_at'  => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		return false === $ok ? null : $this->get( (int) $wpdb->insert_id );
	}

	/**
	 * Record a grade.
	 *
	 * @param int    $id        Submission.
	 * @param float  $grade     Points.
	 * @param string $feedback  Feedback.
	 * @param int    $grader_id Instructor.
	 */
	public function grade( int $id, float $grade, string $feedback, int $grader_id ): ?Submission {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			Schema::table( 'submissions' ),
			array(
				'status'    => Submission::GRADED,
				'grade'     => $grade,
				'feedback'  => $feedback,
				'grader_id' => $grader_id,
				'graded_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%s', '%f', '%s', '%d', '%s' ),
			array( '%d' )
		);
		return $this->get( $id );
	}
}
