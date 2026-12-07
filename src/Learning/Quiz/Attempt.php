<?php
/**
 * A quiz attempt.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Quiz;

defined( 'ABSPATH' ) || exit;

/**
 * One row of quiz_attempts. data holds the question order the attempt was dealt and its
 * deadline, so a reload shows the same questions and the timer cannot be reset.
 */
final class Attempt {

	public const STARTED = 'started';
	public const PENDING = 'pending';
	public const GRADED  = 'graded';

	/**
	 * Constructor.
	 *
	 * @param int                  $id           Id.
	 * @param int                  $user_id      Student.
	 * @param int                  $quiz_id      Quiz.
	 * @param int                  $course_id    Course.
	 * @param int                  $attempt_no   1 for the first attempt.
	 * @param string               $status       One of the class constants.
	 * @param string               $started_at   GMT.
	 * @param string|null          $submitted_at GMT.
	 * @param float                $score        Points earned.
	 * @param float                $max_score    Points possible.
	 * @param bool                 $passed       Whether it passed.
	 * @param int                  $time_spent   Seconds.
	 * @param array<string, mixed> $data         questions (ids in order), deadline (Unix time or 0), late.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $user_id,
		public readonly int $quiz_id,
		public readonly int $course_id,
		public readonly int $attempt_no,
		public readonly string $status,
		public readonly string $started_at,
		public readonly ?string $submitted_at,
		public readonly float $score,
		public readonly float $max_score,
		public readonly bool $passed,
		public readonly int $time_spent,
		public readonly array $data
	) {
	}

	/**
	 * From a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function from_row( array $row ): self {
		$data = json_decode( (string) ( $row['data'] ?? '' ), true );
		return new self(
			(int) $row['id'],
			(int) $row['user_id'],
			(int) $row['quiz_id'],
			(int) $row['course_id'],
			(int) $row['attempt_no'],
			(string) $row['status'],
			(string) $row['started_at'],
			null === $row['submitted_at'] ? null : (string) $row['submitted_at'],
			(float) $row['score'],
			(float) $row['max_score'],
			(bool) $row['passed'],
			(int) $row['time_spent'],
			is_array( $data ) ? $data : array()
		);
	}

	/**
	 * Question ids in the order this attempt shows them.
	 *
	 * @return list<int>
	 */
	public function question_ids(): array {
		return array_values( array_map( 'intval', (array) ( $this->data['questions'] ?? array() ) ) );
	}

	/**
	 * Unix time the attempt must be submitted by, or 0 for no limit.
	 */
	public function deadline(): int {
		return (int) ( $this->data['deadline'] ?? 0 );
	}

	/**
	 * Percentage scored.
	 */
	public function percent(): float {
		return $this->max_score > 0 ? round( $this->score / $this->max_score * 100, 2 ) : 0.0;
	}

	/**
	 * As the REST API returns it.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'           => $this->id,
			'quiz_id'      => $this->quiz_id,
			'course_id'    => $this->course_id,
			'attempt_no'   => $this->attempt_no,
			'status'       => $this->status,
			'started_at'   => $this->started_at,
			'submitted_at' => $this->submitted_at,
			'score'        => $this->score,
			'max_score'    => $this->max_score,
			'percent'      => $this->percent(),
			'passed'       => $this->passed,
			'deadline'     => $this->deadline(),
			'late'         => ! empty( $this->data['late'] ),
		);
	}
}
