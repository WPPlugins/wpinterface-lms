<?php
/**
 * True or false.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Definition: answer {correct: bool}. Submission: {value: bool}.
 */
final class TrueFalseGrader implements Grader {

	/**
	 * {@inheritDoc}
	 */
	public function type(): QuestionType {
		return QuestionType::TrueFalse;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array{options: array<string, mixed>, answer: array<string, mixed>}
	 */
	public function sanitize_definition( array $options, array $answer ): array {
		return array(
			'options' => array(),
			'answer'  => array( 'correct' => self::bool( $answer['correct'] ?? true ) ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function public_options( Question $question ): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_answer( $submitted ): array {
		$value = is_array( $submitted ) ? ( $submitted['value'] ?? null ) : $submitted;
		return array( 'value' => null === $value ? null : self::bool( $value ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function grade( Question $question, array $answer ): GradeResult {
		if ( ! isset( $answer['value'] ) ) {
			return GradeResult::wrong( $question->points );
		}
		return (bool) ( $question->answer['correct'] ?? true ) === $answer['value'] ? GradeResult::right( $question->points ) : GradeResult::wrong( $question->points );
	}

	/**
	 * A boolean from form or JSON input.
	 *
	 * @param mixed $value Value.
	 */
	public static function bool( $value ): bool {
		return in_array( $value, array( true, 1, '1', 'true', 'yes' ), true );
	}
}
