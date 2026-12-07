<?php
/**
 * Multiple choice.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Definition: options {choices, shuffle, partial: bool}, answer {correct: [ids]}. Submission:
 * {choices: [ids]}. With partial credit, each right pick adds 1/n and each wrong pick takes
 * 1/n away, never below zero.
 */
final class MultipleChoiceGrader implements Grader {

	/**
	 * {@inheritDoc}
	 */
	public function type(): QuestionType {
		return QuestionType::MultipleChoice;
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_definition( array $options, array $answer ) {
		$choices = Choices::sanitize( $options['choices'] ?? array(), 2 );
		if ( is_wp_error( $choices ) ) {
			return $choices;
		}
		$ids     = Choices::ids( $choices );
		$correct = array_values( array_unique( array_filter( array_map( static fn( $id ): string => Choices::id( (string) $id ), (array) ( $answer['correct'] ?? array() ) ), static fn( string $id ): bool => in_array( $id, $ids, true ) ) ) );
		if ( array() === $correct ) {
			return new \WP_Error( 'publms_question_answer', __( 'Mark at least one choice as correct.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		return array(
			'options' => array(
				'choices' => $choices,
				'shuffle' => TrueFalseGrader::bool( $options['shuffle'] ?? false ),
				'partial' => TrueFalseGrader::bool( $options['partial'] ?? false ),
			),
			'answer'  => array( 'correct' => $correct ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function public_options( Question $question ): array {
		return array( 'choices' => Choices::present( (array) ( $question->options['choices'] ?? array() ), (bool) ( $question->options['shuffle'] ?? false ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_answer( $submitted ): array {
		$raw = is_array( $submitted ) ? ( $submitted['choices'] ?? $submitted ) : array( $submitted );
		return array( 'choices' => array_values( array_unique( array_filter( array_map( static fn( $id ): string => Choices::id( (string) $id ), (array) $raw ) ) ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function grade( Question $question, array $answer ): GradeResult {
		$picked  = (array) ( $answer['choices'] ?? array() );
		$correct = (array) ( $question->answer['correct'] ?? array() );
		if ( array() === $correct ) {
			return GradeResult::wrong( $question->points );
		}
		$right = count( array_intersect( $picked, $correct ) );
		$wrong = count( array_diff( $picked, $correct ) );
		if ( ! ( $question->options['partial'] ?? false ) ) {
			return 0 === $wrong && count( $correct ) === $right ? GradeResult::right( $question->points ) : GradeResult::wrong( $question->points );
		}
		return GradeResult::partial( ( $right - $wrong ) / count( $correct ), $question->points );
	}
}
