<?php
/**
 * Grading of answers.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\Question;

defined( 'ABSPATH' ) || exit;

/**
 * Grades a submitted answer through its question's grader, and a whole set of answers into a
 * score. The quiz attempt engine (Phase 2) is its only caller besides the tests.
 */
final class GradingService {

	/**
	 * Constructor.
	 *
	 * @param GraderRegistry $graders Graders.
	 */
	public function __construct( private readonly GraderRegistry $graders ) {
	}

	/**
	 * Clean and grade one answer.
	 *
	 * @param Question $question  Question.
	 * @param mixed    $submitted Raw submission.
	 */
	public function grade( Question $question, $submitted ): GradeResult {
		$grader = $this->graders->for( $question->type );
		$result = $grader->grade( $question, $grader->sanitize_answer( $submitted ) );

		/**
		 * Filter a graded answer.
		 *
		 * @since 0.2.0
		 * @param GradeResult $result   Result.
		 * @param Question    $question Question.
		 * @param mixed       $submitted Raw submission.
		 */
		$filtered = apply_filters( 'publms_grade_result', $result, $question, $submitted );
		return $filtered instanceof GradeResult ? $filtered : $result;
	}

	/**
	 * Grade a set of answers.
	 *
	 * @param list<Question>    $questions Questions.
	 * @param array<int, mixed> $answers   Raw submissions keyed by question id; missing ones count as unanswered.
	 * @return array{score: float, max: float, percent: float, pending: int, results: array<int, GradeResult>}
	 */
	public function grade_all( array $questions, array $answers ): array {
		$score   = 0.0;
		$max     = 0.0;
		$pending = 0;
		$results = array();
		foreach ( $questions as $question ) {
			$result                   = $this->grade( $question, $answers[ $question->id ] ?? null );
			$results[ $question->id ] = $result;
			$score                   += $result->points;
			$max                     += $result->max;
			if ( $result->needs_review() ) {
				++$pending;
			}
		}
		return array(
			'score'   => round( $score, 2 ),
			'max'     => round( $max, 2 ),
			'percent' => $max > 0 ? round( $score / $max * 100, 2 ) : 0.0,
			'pending' => $pending,
			'results' => $results,
		);
	}
}
