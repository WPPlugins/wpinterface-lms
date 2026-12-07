<?php
/**
 * Single choice.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Definition: options {choices: [{id, text, image_id}], shuffle: bool}, answer {correct: id}.
 * Submission: {choice: id}.
 */
final class SingleChoiceGrader implements Grader {

	/**
	 * {@inheritDoc}
	 */
	public function type(): QuestionType {
		return QuestionType::SingleChoice;
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_definition( array $options, array $answer ) {
		$choices = Choices::sanitize( $options['choices'] ?? array(), 2 );
		if ( is_wp_error( $choices ) ) {
			return $choices;
		}
		$correct = Choices::id( (string) ( $answer['correct'] ?? '' ) );
		if ( ! in_array( $correct, Choices::ids( $choices ), true ) ) {
			return new \WP_Error( 'publms_question_answer', __( 'Mark one choice as correct.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		return array(
			'options' => array(
				'choices' => $choices,
				'shuffle' => TrueFalseGrader::bool( $options['shuffle'] ?? false ),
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
		$choice = is_array( $submitted ) ? ( $submitted['choice'] ?? '' ) : $submitted;
		return array( 'choice' => Choices::id( (string) $choice ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function grade( Question $question, array $answer ): GradeResult {
		$choice = (string) ( $answer['choice'] ?? '' );
		return '' !== $choice && (string) ( $question->answer['correct'] ?? '' ) === $choice ? GradeResult::right( $question->points ) : GradeResult::wrong( $question->points );
	}
}
