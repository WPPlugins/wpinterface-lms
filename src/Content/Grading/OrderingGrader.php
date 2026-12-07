<?php
/**
 * Ordering .
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Definition: options {choices: [{id, text, image_id}] in the correct order, partial: bool}.
 * Students see them shuffled and submit {order: [ids]}. Partial credit counts positions that
 * match.
 */
final class OrderingGrader implements Grader {

	/**
	 * {@inheritDoc}
	 */
	public function type(): QuestionType {
		return QuestionType::Ordering;
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_definition( array $options, array $answer ) {
		unset( $answer );
		$choices = Choices::sanitize( $options['choices'] ?? array(), 2 );
		if ( is_wp_error( $choices ) ) {
			return $choices;
		}
		return array(
			'options' => array(
				'choices' => $choices,
				'partial' => TrueFalseGrader::bool( $options['partial'] ?? false ),
			),
			'answer'  => array(),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function public_options( Question $question ): array {
		return array( 'choices' => Choices::present( (array) ( $question->options['choices'] ?? array() ), true ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_answer( $submitted ): array {
		$raw = is_array( $submitted ) ? ( $submitted['order'] ?? $submitted ) : array();
		return array( 'order' => array_values( array_unique( array_filter( array_map( static fn( $id ): string => Choices::id( (string) $id ), (array) $raw ) ) ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function grade( Question $question, array $answer ): GradeResult {
		$expected = Choices::ids( (array) ( $question->options['choices'] ?? array() ) );
		$given    = (array) ( $answer['order'] ?? array() );
		if ( array() === $expected ) {
			return GradeResult::wrong( $question->points );
		}
		if ( ! ( $question->options['partial'] ?? false ) ) {
			return $given === $expected ? GradeResult::right( $question->points ) : GradeResult::wrong( $question->points );
		}
		$right = 0;
		foreach ( $expected as $i => $id ) {
			if ( ( $given[ $i ] ?? null ) === $id ) {
				++$right;
			}
		}
		return GradeResult::partial( $right / count( $expected ), $question->points );
	}
}
