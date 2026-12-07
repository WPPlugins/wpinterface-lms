<?php
/**
 * Short answer.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Definition: options {case_sensitive: bool}, answer {accepted: [strings]}. Submission:
 * {text: string}. Right when the text matches any accepted answer after whitespace and
 * (unless case-sensitive) case are normalised.
 */
final class ShortAnswerGrader implements Grader {

	/**
	 * {@inheritDoc}
	 */
	public function type(): QuestionType {
		return QuestionType::ShortAnswer;
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_definition( array $options, array $answer ) {
		$accepted = array();
		foreach ( (array) ( $answer['accepted'] ?? array() ) as $text ) {
			$text = sanitize_text_field( (string) $text );
			if ( '' !== $text ) {
				$accepted[] = $text;
			}
		}
		if ( array() === $accepted ) {
			return new \WP_Error( 'publms_question_answer', __( 'Give at least one accepted answer.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		return array(
			'options' => array( 'case_sensitive' => TrueFalseGrader::bool( $options['case_sensitive'] ?? false ) ),
			'answer'  => array( 'accepted' => array_values( array_unique( $accepted ) ) ),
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
		$text = is_array( $submitted ) ? ( $submitted['text'] ?? '' ) : $submitted;
		return array( 'text' => sanitize_text_field( (string) $text ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function grade( Question $question, array $answer ): GradeResult {
		$case  = (bool) ( $question->options['case_sensitive'] ?? false );
		$given = Choices::normalise( (string) ( $answer['text'] ?? '' ), $case );
		if ( '' === $given ) {
			return GradeResult::wrong( $question->points );
		}
		foreach ( (array) ( $question->answer['accepted'] ?? array() ) as $accepted ) {
			if ( Choices::normalise( (string) $accepted, $case ) === $given ) {
				return GradeResult::right( $question->points );
			}
		}
		return GradeResult::wrong( $question->points );
	}
}
