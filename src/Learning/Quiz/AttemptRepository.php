<?php
/**
 * Quiz attempts storage.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Quiz;

use PublicLMS\Core\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes quiz_attempts and attempt_answers.
 */
final class AttemptRepository {

	/**
	 * An attempt, or null.
	 *
	 * @param int $id Id.
	 */
	public function get( int $id ): ?Attempt {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'quiz_attempts' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return is_array( $row ) ? Attempt::from_row( $row ) : null;
	}

	/**
	 * A user's attempts at a quiz, newest first.
	 *
	 * @param int $user_id User.
	 * @param int $quiz_id Quiz.
	 * @return list<Attempt>
	 */
	public function for_user( int $user_id, int $quiz_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d AND quiz_id = %d ORDER BY attempt_no DESC', Schema::table( 'quiz_attempts' ), $user_id, $quiz_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return array_map( array( Attempt::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * A user's latest submitted attempts across every quiz, newest first.
	 *
	 * @param int $user_id User.
	 * @param int $limit   Rows.
	 * @return list<Attempt>
	 */
	public function recent_for_user( int $user_id, int $limit = 10 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE user_id = %d AND status <> 'started' ORDER BY id DESC LIMIT %d", Schema::table( 'quiz_attempts' ), $user_id, max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return array_map( array( Attempt::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Attempts waiting for an instructor, oldest first.
	 *
	 * @param list<int> $course_ids Courses to look in; empty for all.
	 * @param int       $limit      Maximum.
	 * @return list<Attempt>
	 */
	public function pending( array $course_ids = array(), int $limit = 50 ): array {
		global $wpdb;
		$table  = Schema::table( 'quiz_attempts' );
		$limit  = max( 1, $limit );
		$course = array_values( array_unique( array_filter( array_map( 'intval', $course_ids ) ) ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; one placeholder per course.
		if ( array() === $course ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY submitted_at ASC LIMIT %d', $table, Attempt::PENDING, $limit ), ARRAY_A );
		} else {
			$placeholders = implode( ', ', array_fill( 0, count( $course ), '%d' ) );
			$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = %s AND course_id IN ( {$placeholders} ) ORDER BY submitted_at ASC LIMIT %d", $table, Attempt::PENDING, ...array_merge( $course, array( $limit ) ) ), ARRAY_A );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		return array_map( array( Attempt::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}


	/**
	 * Create an attempt.
	 *
	 * @param int                  $user_id    User.
	 * @param int                  $quiz_id    Quiz.
	 * @param int                  $course_id  Course.
	 * @param int                  $attempt_no Attempt number.
	 * @param float                $max_score  Points possible.
	 * @param array<string, mixed> $data       Question order and deadline.
	 */
	public function create( int $user_id, int $quiz_id, int $course_id, int $attempt_no, float $max_score, array $data ): ?Attempt {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			Schema::table( 'quiz_attempts' ),
			array(
				'user_id'    => $user_id,
				'quiz_id'    => $quiz_id,
				'course_id'  => $course_id,
				'attempt_no' => $attempt_no,
				'status'     => Attempt::STARTED,
				'started_at' => current_time( 'mysql', true ),
				'max_score'  => $max_score,
				'data'       => (string) wp_json_encode( $data ),
			),
			array( '%d', '%d', '%d', '%d', '%s', '%s', '%f', '%s' )
		);
		return false === $ok ? null : $this->get( (int) $wpdb->insert_id );
	}

	/**
	 * Update an attempt's fields.
	 *
	 * @param int                  $id     Attempt.
	 * @param array<string, mixed> $fields Fields.
	 */
	public function update( int $id, array $fields ): ?Attempt {
		global $wpdb;
		if ( isset( $fields['data'] ) && is_array( $fields['data'] ) ) {
			$fields['data'] = (string) wp_json_encode( $fields['data'] );
		}
		if ( isset( $fields['passed'] ) ) {
			$fields['passed'] = $fields['passed'] ? 1 : 0;
		}
		$wpdb->update( Schema::table( 'quiz_attempts' ), $fields, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return $this->get( $id );
	}

	/**
	 * Save the graded answers of an attempt (one row per question).
	 *
	 * @param int                                                                                                  $attempt_id Attempt.
	 * @param array<int, array{answer: array<string, mixed>, correct: bool|null, points: float, feedback: string}> $answers    By question id.
	 */
	public function save_answers( int $attempt_id, array $answers ): void {
		global $wpdb;
		$table = Schema::table( 'attempt_answers' );
		foreach ( $answers as $question_id => $answer ) {
			$json = (string) wp_json_encode( $answer['answer'] );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table.
			if ( null === $answer['correct'] ) {
				$wpdb->query(
					$wpdb->prepare(
						'INSERT INTO %i ( attempt_id, question_id, answer, is_correct, points_awarded, feedback ) VALUES ( %d, %d, %s, NULL, %f, %s ) ON DUPLICATE KEY UPDATE answer = VALUES(answer), is_correct = NULL, points_awarded = VALUES(points_awarded), feedback = VALUES(feedback)',
						$table,
						$attempt_id,
						(int) $question_id,
						$json,
						$answer['points'],
						$answer['feedback']
					)
				);
			} else {
				$wpdb->query(
					$wpdb->prepare(
						'INSERT INTO %i ( attempt_id, question_id, answer, is_correct, points_awarded, feedback ) VALUES ( %d, %d, %s, %d, %f, %s ) ON DUPLICATE KEY UPDATE answer = VALUES(answer), is_correct = VALUES(is_correct), points_awarded = VALUES(points_awarded), feedback = VALUES(feedback)',
						$table,
						$attempt_id,
						(int) $question_id,
						$json,
						$answer['correct'] ? 1 : 0,
						$answer['points'],
						$answer['feedback']
					)
				);
			}//end if
			// phpcs:enable WordPress.DB.DirectDatabaseQuery
		}//end foreach
	}

	/**
	 * The saved answers of an attempt.
	 *
	 * @param int $attempt_id Attempt.
	 * @return array<int, array{answer: array<string, mixed>, correct: bool|null, points: float, feedback: string}> By question id.
	 */
	public function answers( int $attempt_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT question_id, answer, is_correct, points_awarded, feedback FROM %i WHERE attempt_id = %d', Schema::table( 'attempt_answers' ), $attempt_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$answer                           = json_decode( (string) $row['answer'], true );
			$out[ (int) $row['question_id'] ] = array(
				'answer'   => is_array( $answer ) ? $answer : array(),
				'correct'  => null === $row['is_correct'] ? null : (bool) $row['is_correct'],
				'points'   => (float) $row['points_awarded'],
				'feedback' => (string) $row['feedback'],
			);
		}
		return $out;
	}
}
