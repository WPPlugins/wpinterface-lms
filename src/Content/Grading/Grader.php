<?php
/**
 * Grader contract.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionType;

defined( 'ABSPATH' ) || exit;

/**
 * One class per question type: it validates the question's definition on the way in, shows
 * students the options without the answer, cleans a submitted answer and grades it. Grading is
 * pure (no WordPress calls), so it is unit-tested against vectors in tests/vectors.
 */
interface Grader {

	/**
	 * The type this grader handles.
	 */
	public function type(): QuestionType;

	/**
	 * Validate and clean a question's options and answer.
	 *
	 * @param array<mixed> $options Raw options.
	 * @param array<mixed> $answer  Raw answer.
	 * @return array{options: array<string, mixed>, answer: array<string, mixed>}|\WP_Error
	 */
	public function sanitize_definition( array $options, array $answer );

	/**
	 * The options as a student sees them (nothing that reveals the answer).
	 *
	 * @param Question $question Question.
	 * @return array<string, mixed>
	 */
	public function public_options( Question $question ): array;

	/**
	 * Clean a submitted answer into the shape grade() expects.
	 *
	 * @param mixed $submitted Raw submission.
	 * @return array<string, mixed>
	 */
	public function sanitize_answer( $submitted ): array;

	/**
	 * Grade a clean answer.
	 *
	 * @param Question             $question Question.
	 * @param array<string, mixed> $answer   Clean answer.
	 */
	public function grade( Question $question, array $answer ): GradeResult;
}
