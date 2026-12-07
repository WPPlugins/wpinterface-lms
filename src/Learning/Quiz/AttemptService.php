<?php
/**
 * Taking quizzes.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Quiz;

use PublicLMS\Content\Grading\GradeResult;
use PublicLMS\Content\Grading\GraderRegistry;
use PublicLMS\Content\Grading\GradingService;
use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionRepository;
use PublicLMS\Core\Capabilities;
use PublicLMS\Learning\AccessPolicy;
use PublicLMS\Learning\ActivityLog;
use PublicLMS\Learning\EnrollmentRepository;
use PublicLMS\Learning\ProgressService;

defined( 'ABSPATH' ) || exit;

/**
 * The attempt engine (plan L2): start an attempt (respecting the attempt limit, dealing the
 * questions once, setting the deadline), submit it (graded on the server, never trusting the
 * client), and let an instructor grade the answers that need a person. A passed attempt
 * completes the quiz in the student's progress.
 */
final class AttemptService {

	// Seconds after the deadline a submission is still accepted (slow networks).
	public const GRACE = 30;

	/**
	 * Constructor.
	 *
	 * @param AttemptRepository    $attempts    Attempts.
	 * @param QuestionRepository   $questions   Questions.
	 * @param GraderRegistry       $graders     Graders.
	 * @param GradingService       $grading     Grading.
	 * @param AccessPolicy         $access      Access.
	 * @param EnrollmentRepository $enrollments Enrollments.
	 * @param ProgressService      $progress    Progress.
	 * @param ActivityLog          $activity    Activity log.
	 */
	public function __construct(
		private readonly AttemptRepository $attempts,
		private readonly QuestionRepository $questions,
		private readonly GraderRegistry $graders,
		private readonly GradingService $grading,
		private readonly AccessPolicy $access,
		private readonly EnrollmentRepository $enrollments,
		private readonly ProgressService $progress,
		private readonly ActivityLog $activity
	) {
	}

	/**
	 * The attempt a user has open on a quiz, submitting it first when its time ran out.
	 *
	 * @param int $user_id User.
	 * @param int $quiz_id Quiz.
	 */
	public function open( int $user_id, int $quiz_id ): ?Attempt {
		foreach ( $this->attempts->for_user( $user_id, $quiz_id ) as $attempt ) {
			if ( Attempt::STARTED !== $attempt->status ) {
				continue;
			}
			if ( $attempt->deadline() > 0 && time() > $attempt->deadline() + self::GRACE ) {
				// Time ran out with the page closed: grade what the server last saved.
				$this->finish( $attempt, self::draft_answers( $attempt ), true );
				return null;
			}
			return $attempt;
		}
		return null;
	}

	/**
	 * Attempts used and allowed.
	 *
	 * @param int $user_id User.
	 * @param int $quiz_id Quiz.
	 * @return array{used: int, allowed: int, left: int|null, passed: bool, best: float}
	 */
	public function usage( int $user_id, int $quiz_id ): array {
		$allowed = (int) ( Meta::settings( $quiz_id )['attempts_allowed'] ?? 0 );
		$used    = 0;
		$passed  = false;
		$best    = 0.0;
		foreach ( $this->attempts->for_user( $user_id, $quiz_id ) as $attempt ) {
			if ( Attempt::STARTED === $attempt->status ) {
				continue;
			}
			++$used;
			$passed = $passed || $attempt->passed;
			$best   = max( $best, $attempt->percent() );
		}
		return array(
			'used'    => $used,
			'allowed' => $allowed,
			'left'    => $allowed > 0 ? max( 0, $allowed - $used ) : null,
			'passed'  => $passed,
			'best'    => $best,
		);
	}

	/**
	 * Whether a user may take a quiz: a logged-in user who may open it. The REST routes check this
	 * before they run, and start() again.
	 *
	 * @param int $user_id User.
	 * @param int $quiz_id Quiz.
	 * @return true|\WP_Error
	 */
	public function may_take( int $user_id, int $quiz_id ): bool|\WP_Error {
		if ( PostTypes::QUIZ !== get_post_type( $quiz_id ) ) {
			return new \WP_Error( 'publms_not_found', __( 'Quiz not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$decision = $this->access->can_access_item( $user_id, $quiz_id );
		if ( ! $decision->granted || $user_id <= 0 ) {
			return new \WP_Error( 'publms_forbidden', $user_id <= 0 ? __( 'Log in to take this quiz.', 'wpinterface-lms' ) : $decision->message(), array( 'status' => $user_id <= 0 ? 401 : 403 ) );
		}
		return true;
	}

	/**
	 * Whether an attempt is the user's own.
	 *
	 * @param int $user_id    User.
	 * @param int $attempt_id Attempt.
	 * @return true|\WP_Error
	 */
	public function owns( int $user_id, int $attempt_id ): bool|\WP_Error {
		$attempt = $this->attempts->get( $attempt_id );
		if ( $user_id <= 0 || null === $attempt || $attempt->user_id !== $user_id ) {
			return new \WP_Error( 'publms_not_found', __( 'Attempt not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		return true;
	}

	/**
	 * Start (or resume) an attempt.
	 *
	 * @param int $user_id User.
	 * @param int $quiz_id Quiz.
	 * @return Attempt|\WP_Error
	 */
	public function start( int $user_id, int $quiz_id ) {
		$allowed = $this->may_take( $user_id, $quiz_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$open = $this->open( $user_id, $quiz_id );
		if ( null !== $open ) {
			return $open;
		}
		$usage = $this->usage( $user_id, $quiz_id );
		if ( 0 === $usage['left'] ) {
			return new \WP_Error( 'publms_no_attempts', __( 'You have used every attempt at this quiz.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		$settings  = Meta::settings( $quiz_id );
		$questions = array_values( array_filter( $this->questions->for_quiz( $quiz_id ), fn( Question $q ): bool => $this->graders->supports( $q->type ) ) );
		if ( array() === $questions ) {
			return new \WP_Error( 'publms_quiz_empty', __( 'This quiz has no questions yet.', 'wpinterface-lms' ), array( 'status' => 409 ) );
		}
		if ( ! empty( $settings['randomize'] ) ) {
			shuffle( $questions );
		}
		$shown = (int) ( $settings['questions_shown'] ?? 0 );
		if ( $shown > 0 ) {
			$questions = array_slice( $questions, 0, $shown );
		}
		$limit     = (int) ( $settings['time_limit'] ?? 0 );
		$course_id = (int) get_post_meta( $quiz_id, Meta::COURSE_ID, true );
		$attempt   = $this->attempts->create(
			$user_id,
			$quiz_id,
			$course_id,
			$usage['used'] + 1,
			(float) array_sum( array_map( static fn( Question $q ): float => $q->points, $questions ) ),
			array(
				'questions' => array_map( static fn( Question $q ): int => $q->id, $questions ),
				'deadline'  => $limit > 0 ? time() + $limit * MINUTE_IN_SECONDS : 0,
			)
		);
		if ( null === $attempt ) {
			return new \WP_Error( 'publms_db', __( 'The attempt could not be started.', 'wpinterface-lms' ), array( 'status' => 500 ) );
		}
		$enrollment = $this->enrollments->find( $user_id, $course_id );
		if ( null !== $enrollment ) {
			$this->progress->start( $enrollment, $quiz_id, 'quiz' );
		}
		$this->activity->record( $user_id, 'quiz_started', $course_id, $quiz_id, array( 'attempt' => $attempt->id ) );
		return $attempt;
	}

	/**
	 * The questions of an attempt as the student sees them (no answers).
	 *
	 * @param Attempt $attempt Attempt.
	 * @return list<array<string, mixed>>
	 */
	public function public_questions( Attempt $attempt ): array {
		$found = $this->questions->find_many( $attempt->question_ids() );
		$out   = array();
		foreach ( $attempt->question_ids() as $id ) {
			$question = $found[ $id ] ?? null;
			if ( null === $question || ! $this->graders->supports( $question->type ) ) {
				continue;
			}
			$public = $question->public_array( $this->graders->for( $question->type )->public_options( $question ) );
			// A picture or a sound the question refers to (adoption plan R4).
			$public['media'] = QuestionRepository::media_for_display( $question->options['media'] ?? null );
			$out[]           = $public;
		}
		return $out;
	}

	/**
	 * Keep the answers typed so far on the open attempt (adoption plan R4). The quiz page saves
	 * them every 30 seconds and when it is left; a reopened page restores them, and a timed attempt
	 * that ran out with the page closed is graded from them. Grading never reads a draft otherwise.
	 *
	 * @param int                               $attempt_id Attempt.
	 * @param int                               $user_id    The student.
	 * @param list<array{0: string, 1: string}> $pairs Name/value pairs of the quiz form's answer fields.
	 * @return true|\WP_Error
	 */
	public function save_draft( int $attempt_id, int $user_id, array $pairs ) {
		$attempt = $this->attempts->get( $attempt_id );
		if ( null === $attempt || $attempt->user_id !== $user_id || Attempt::STARTED !== $attempt->status ) {
			return new \WP_Error( 'publms_not_found', __( 'Attempt not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		if ( $attempt->deadline() > 0 && time() > $attempt->deadline() + self::GRACE ) {
			return new \WP_Error( 'publms_attempt_closed', __( 'The time for this attempt is over.', 'wpinterface-lms' ), array( 'status' => 409 ) );
		}
		$clean = array();
		foreach ( array_slice( $pairs, 0, 500 ) as $pair ) {
			if ( ! is_array( $pair ) || ! isset( $pair[0], $pair[1] ) || ! is_scalar( $pair[0] ) || ! is_scalar( $pair[1] ) ) {
				continue;
			}
			$name = (string) $pair[0];
			// Only the quiz's own answer fields: answers[12], answers[12][], answers[12][key].
			if ( 1 !== preg_match( '/^answers\[\d+\](\[[A-Za-z0-9_-]*\])?\z/', $name ) ) {
				continue;
			}
			$clean[] = array( $name, mb_substr( sanitize_textarea_field( (string) $pair[1] ), 0, 5000 ) );
		}
		$this->attempts->update(
			$attempt->id,
			array(
				'data' => array(
					'draft'    => $clean,
					'draft_at' => time(),
				) + $attempt->data,
			)
		);
		return true;
	}

	/**
	 * The saved draft of an attempt as name/value pairs, for the quiz page to restore.
	 *
	 * @param Attempt $attempt Attempt.
	 * @return list<array{0: string, 1: string}>
	 */
	public static function draft( Attempt $attempt ): array {
		return array_values( array_filter( (array) ( $attempt->data['draft'] ?? array() ), 'is_array' ) );
	}

	/**
	 * A draft as the answers submit() takes, by question id.
	 *
	 * @param Attempt $attempt Attempt.
	 * @return array<int, mixed>
	 */
	public static function draft_answers( Attempt $attempt ): array {
		$query = array();
		foreach ( self::draft( $attempt ) as $pair ) {
			$query[] = rawurlencode( (string) $pair[0] ) . '=' . rawurlencode( (string) $pair[1] );
		}
		parse_str( implode( '&', $query ), $parsed );
		$answers = array();
		foreach ( (array) ( $parsed['answers'] ?? array() ) as $question => $answer ) {
			$answers[ (int) $question ] = $answer;
		}
		return $answers;
	}

	/**
	 * Submit an attempt.
	 *
	 * @param int               $attempt_id Attempt.
	 * @param int               $user_id    The student submitting.
	 * @param array<int, mixed> $answers    Raw answers by question id.
	 * @return Attempt|\WP_Error
	 */
	public function submit( int $attempt_id, int $user_id, array $answers ) {
		$attempt = $this->attempts->get( $attempt_id );
		if ( null === $attempt || $attempt->user_id !== $user_id ) {
			return new \WP_Error( 'publms_not_found', __( 'Attempt not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		if ( Attempt::STARTED !== $attempt->status ) {
			return new \WP_Error( 'publms_attempt_closed', __( 'This attempt was already submitted.', 'wpinterface-lms' ), array( 'status' => 409 ) );
		}
		$late = $attempt->deadline() > 0 && time() > $attempt->deadline() + self::GRACE;
		return $this->finish( $attempt, $late ? array() : $answers, $late );
	}

	/**
	 * Grade and close an attempt.
	 *
	 * @param Attempt           $attempt Attempt.
	 * @param array<int, mixed> $answers Raw answers by question id.
	 * @param bool              $late    Whether time ran out (answers are then discarded).
	 */
	private function finish( Attempt $attempt, array $answers, bool $late ): Attempt {
		$found     = $this->questions->find_many( $attempt->question_ids() );
		$questions = array();
		foreach ( $attempt->question_ids() as $id ) {
			if ( isset( $found[ $id ] ) && $this->graders->supports( $found[ $id ]->type ) ) {
				$questions[] = $found[ $id ];
			}
		}
		$summary = $this->grading->grade_all( $questions, $answers );
		$rows    = array();
		foreach ( $questions as $question ) {
			$result                = $summary['results'][ $question->id ];
			$rows[ $question->id ] = array(
				'answer'   => $this->graders->for( $question->type )->sanitize_answer( $answers[ $question->id ] ?? null ),
				'correct'  => $result->correct,
				'points'   => $result->points,
				'feedback' => $result->feedback,
			);
		}
		$this->attempts->save_answers( $attempt->id, $rows );
		$updated = $this->attempts->update(
			$attempt->id,
			array(
				'status'       => $summary['pending'] > 0 ? Attempt::PENDING : Attempt::GRADED,
				'submitted_at' => current_time( 'mysql', true ),
				'graded_at'    => $summary['pending'] > 0 ? null : current_time( 'mysql', true ),
				'score'        => $summary['score'],
				'max_score'    => $summary['max'],
				'passed'       => 0 === $summary['pending'] && $this->passes( $attempt->quiz_id, $summary['percent'] ),
				'time_spent'   => max( 0, time() - (int) strtotime( $attempt->started_at . ' UTC' ) ),
				// The draft is not needed once the answers are in.
				'data'         => array_diff_key( $attempt->data, array_flip( array( 'draft', 'draft_at' ) ) ) + array( 'late' => $late ),
			)
		) ?? $attempt;
		$this->activity->record(
			$attempt->user_id,
			'quiz_submitted',
			$attempt->course_id,
			$attempt->quiz_id,
			array(
				'attempt' => $attempt->id,
				'percent' => $updated->percent(),
			)
		);
		$this->record_progress( $updated );

		/**
		 * Fires after an attempt is submitted and graded automatically.
		 *
		 * @since 0.3.0
		 * @param Attempt $attempt The attempt.
		 */
		do_action( 'publms_attempt_submitted', $updated );
		return $updated;
	}

	/**
	 * An instructor grades an answer that needs a person.
	 *
	 * @param int    $attempt_id  Attempt.
	 * @param int    $question_id Question.
	 * @param float  $points      Points awarded (capped to the question's points).
	 * @param string $feedback    Feedback to the student.
	 * @param int    $grader_id   The instructor.
	 * @return Attempt|\WP_Error
	 */
	public function grade_answer( int $attempt_id, int $question_id, float $points, string $feedback, int $grader_id ) {
		$attempt = $this->attempts->get( $attempt_id );
		if ( null === $attempt ) {
			return new \WP_Error( 'publms_not_found', __( 'Attempt not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		if ( ! $this->may_grade( $grader_id, $attempt->course_id ) ) {
			return new \WP_Error( 'publms_forbidden', __( 'Sorry, you are not allowed to grade this.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		$answers  = $this->attempts->answers( $attempt->id );
		$question = $this->questions->find( $question_id );
		if ( null === $question || ! isset( $answers[ $question_id ] ) ) {
			return new \WP_Error( 'publms_not_found', __( 'That question is not part of this attempt.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$result = GradeResult::partial( $question->points > 0 ? $points / $question->points : 0, $question->points );
		$this->attempts->save_answers(
			$attempt->id,
			array(
				$question_id => array(
					'answer'   => $answers[ $question_id ]['answer'],
					'correct'  => $result->correct,
					'points'   => $result->points,
					'feedback' => sanitize_textarea_field( $feedback ),
				),
			)
		);
		$answers = $this->attempts->answers( $attempt->id );
		$score   = (float) array_sum( array_column( $answers, 'points' ) );
		$pending = count( array_filter( $answers, static fn( array $a ): bool => null === $a['correct'] ) );
		$percent = $attempt->max_score > 0 ? round( $score / $attempt->max_score * 100, 2 ) : 0.0;
		$updated = $this->attempts->update(
			$attempt->id,
			array(
				'score'     => round( $score, 2 ),
				'status'    => $pending > 0 ? Attempt::PENDING : Attempt::GRADED,
				'graded_at' => $pending > 0 ? null : current_time( 'mysql', true ),
				'passed'    => 0 === $pending && $this->passes( $attempt->quiz_id, $percent ),
				// Marks the attempt as graded by a person, for the graded work list.
				'data'      => array( 'graded_by' => $grader_id ) + $attempt->data,
			)
		) ?? $attempt;
		if ( 0 === $pending ) {
			$this->activity->record(
				$attempt->user_id,
				'quiz_graded',
				$attempt->course_id,
				$attempt->quiz_id,
				array(
					'attempt' => $attempt->id,
					'percent' => $percent,
				)
			);
			$this->record_progress( $updated );

			/**
			 * Fires when an instructor finishes grading an attempt.
			 *
			 * @since 0.3.0
			 * @param Attempt $attempt   The attempt.
			 * @param int     $grader_id The instructor.
			 */
			do_action( 'publms_attempt_graded', $updated, $grader_id );
		}//end if
		return $updated;
	}

	/**
	 * What the student sees after submitting: the score, and per question whether it was right,
	 * with the right answer and explanation when the quiz shows them. While answers wait for an
	 * instructor, each says so ('pending'), and 'pending_max' is the points they are worth.
	 *
	 * @param Attempt $attempt Attempt.
	 * @return array<string, mixed>
	 */
	public function result( Attempt $attempt ): array {
		$settings = Meta::settings( $attempt->quiz_id );
		$feedback = 'never' !== ( $settings['feedback'] ?? 'after_submit' );
		$reveal   = $feedback && ! empty( $settings['show_answers'] );
		$answers  = $this->attempts->answers( $attempt->id );
		$found    = $this->questions->find_many( $attempt->question_ids() );
		$items    = array();
		$waiting  = 0.0;
		foreach ( $attempt->question_ids() as $id ) {
			$question = $found[ $id ] ?? null;
			if ( null === $question ) {
				continue;
			}
			$pending = array_key_exists( $id, $answers ) && null === $answers[ $id ]['correct'];
			if ( $pending ) {
				$waiting += (float) $question->points;
			}
			$row = array(
				'id'      => $id,
				'title'   => $question->title,
				'type'    => $question->type->value,
				'answer'  => $answers[ $id ]['answer'] ?? array(),
				'points'  => $feedback ? ( $answers[ $id ]['points'] ?? 0.0 ) : null,
				'max'     => $question->points,
				'correct' => $feedback ? ( $answers[ $id ]['correct'] ?? false ) : null,
				'pending' => $pending,
			);
			if ( $feedback && '' !== ( $answers[ $id ]['feedback'] ?? '' ) ) {
				$row['feedback'] = $answers[ $id ]['feedback'];
			}
			if ( $reveal ) {
				$row['solution']    = $question->answer;
				$row['options']     = $question->options;
				$row['explanation'] = $question->explanation;
			}
			$items[] = $row;
		}//end foreach
		// Points by question type, when the quiz shows results (adoption plan R4).
		$by_type = array();
		if ( $feedback ) {
			foreach ( $items as $row ) {
				$question          = $found[ $row['id'] ];
				$key               = $row['type'];
				$by_type[ $key ] ??= array(
					'label'     => $question->type->label(),
					'questions' => 0,
					'points'    => 0.0,
					'max'       => 0.0,
					'pending'   => 0,
				);
				++$by_type[ $key ]['questions'];
				$by_type[ $key ]['pending'] += $row['pending'] ? 1 : 0;
				$by_type[ $key ]['points']  += (float) $row['points'];
				$by_type[ $key ]['max']     += (float) $row['max'];
			}
		}
		return $attempt->to_array() + array(
			'passing_grade' => (int) ( $settings['passing_grade'] ?? 70 ),
			'questions'     => $items,
			'pending_max'   => $waiting,
			'by_type'       => count( $by_type ) > 1 ? array_values( $by_type ) : array(),
			'usage'         => $this->usage( $attempt->user_id, $attempt->quiz_id ),
		);
	}

	/**
	 * What a grader sees: every question with the student's answer and the solution as text,
	 * the points given and the points possible, and whether it still needs a person.
	 *
	 * @param Attempt $attempt Attempt.
	 * @return array<string, mixed>
	 */
	public function grading_view( Attempt $attempt ): array {
		$answers = $this->attempts->answers( $attempt->id );
		$found   = $this->questions->find_many( $attempt->question_ids() );
		$items   = array();
		foreach ( $attempt->question_ids() as $id ) {
			$question = $found[ $id ] ?? null;
			if ( null === $question ) {
				continue;
			}
			$given   = (array) ( $answers[ $id ]['answer'] ?? array() );
			$items[] = array(
				'id'          => $id,
				'title'       => $question->title,
				'content'     => $question->content,
				'type'        => $question->type->value,
				'type_label'  => $question->type->label(),
				'max'         => $question->points,
				'points'      => (float) ( $answers[ $id ]['points'] ?? 0 ),
				'correct'     => $answers[ $id ]['correct'] ?? false,
				'needs_grade' => array_key_exists( $id, $answers ) && null === $answers[ $id ]['correct'],
				'feedback'    => (string) ( $answers[ $id ]['feedback'] ?? '' ),
				'answer'      => AnswerFormatter::text( $question, $given ),
				'solution'    => AnswerFormatter::text( $question, $question->answer, true ),
				'explanation' => $question->explanation,
			);
		}//end foreach
		$user = get_userdata( $attempt->user_id );
		return $attempt->to_array() + array(
			'student'       => false === $user ? '' : $user->display_name,
			'student_email' => false === $user ? '' : $user->user_email,
			'quiz'          => get_the_title( $attempt->quiz_id ),
			'course'        => get_the_title( $attempt->course_id ),
			'passing_grade' => (int) ( Meta::settings( $attempt->quiz_id )['passing_grade'] ?? 70 ),
			'questions'     => $items,
		);
	}

	/**
	 * Whether a user may grade a course's quizzes.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	public function may_grade( int $user_id, int $course_id ): bool {
		return user_can( $user_id, Capabilities::GRADE ) && user_can( $user_id, 'edit_post', $course_id );
	}

	/**
	 * Whether a percentage passes a quiz.
	 *
	 * @param int   $quiz_id Quiz.
	 * @param float $percent Percentage.
	 */
	private function passes( int $quiz_id, float $percent ): bool {
		return $percent >= (int) ( Meta::settings( $quiz_id )['passing_grade'] ?? 70 );
	}

	/**
	 * Move the quiz's progress for the student: passed completes it, a graded fail marks it
	 * failed (never undoing an earlier pass), pending marks it submitted.
	 *
	 * @param Attempt $attempt Attempt.
	 */
	private function record_progress( Attempt $attempt ): void {
		$enrollment = $this->enrollments->find( $attempt->user_id, $attempt->course_id );
		if ( null === $enrollment ) {
			return;
		}
		$current = $this->progress->statuses( $enrollment )[ $attempt->quiz_id ] ?? '';
		if ( ProgressService::COMPLETED === $current ) {
			return;
		}
		$status = $attempt->passed ? ProgressService::COMPLETED : ( Attempt::PENDING === $attempt->status ? ProgressService::SUBMITTED : ProgressService::FAILED );
		$this->progress->set(
			$enrollment,
			$attempt->quiz_id,
			'quiz',
			$status,
			array(
				'attempt' => $attempt->id,
				'percent' => $attempt->percent(),
			)
		);
	}
}
