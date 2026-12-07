<?php
/**
 * Image answering .
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Definition: options {choices: [{id, image_id, text (caption)}], case_sensitive}, answer
 * {answers: {id: [accepted]}}. Students type an answer under each image and submit
 * {answers: {id: text}}. Each image earns its share.
 */
final class ImageAnsweringGrader implements Grader {

	/**
	 * {@inheritDoc}
	 */
	public function type(): QuestionType {
		return QuestionType::ImageAnswering;
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_definition( array $options, array $answer ) {
		$choices = Choices::sanitize( $options['choices'] ?? array(), 1, false );
		if ( is_wp_error( $choices ) ) {
			return $choices;
		}
		$answers = array();
		foreach ( $choices as $choice ) {
			if ( 0 === $choice['image_id'] ) {
				return new \WP_Error( 'publms_question_images', __( 'Every item needs an image.', 'wpinterface-lms' ), array( 'status' => 400 ) );
			}
			$accepted = array();
			foreach ( (array) ( $answer['answers'][ $choice['id'] ] ?? array() ) as $value ) {
				$value = sanitize_text_field( (string) $value );
				if ( '' !== $value ) {
					$accepted[] = $value;
				}
			}
			if ( array() === $accepted ) {
				return new \WP_Error( 'publms_question_answer', __( 'Every image needs at least one accepted answer.', 'wpinterface-lms' ), array( 'status' => 400 ) );
			}
			$answers[ $choice['id'] ] = array_values( array_unique( $accepted ) );
		}
		return array(
			'options' => array(
				'choices'        => $choices,
				'case_sensitive' => TrueFalseGrader::bool( $options['case_sensitive'] ?? false ),
			),
			'answer'  => array( 'answers' => $answers ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function public_options( Question $question ): array {
		return array( 'choices' => Choices::present( (array) ( $question->options['choices'] ?? array() ), false ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_answer( $submitted ): array {
		$raw     = is_array( $submitted ) ? ( $submitted['answers'] ?? array() ) : array();
		$answers = array();
		foreach ( (array) $raw as $id => $value ) {
			$answers[ Choices::id( (string) $id ) ] = sanitize_text_field( (string) $value );
		}
		return array( 'answers' => $answers );
	}

	/**
	 * {@inheritDoc}
	 */
	public function grade( Question $question, array $answer ): GradeResult {
		$expected = (array) ( $question->answer['answers'] ?? array() );
		if ( array() === $expected ) {
			return GradeResult::wrong( $question->points );
		}
		$case  = (bool) ( $question->options['case_sensitive'] ?? false );
		$right = 0;
		foreach ( $expected as $id => $accepted ) {
			$given = Choices::normalise( (string) ( $answer['answers'][ $id ] ?? '' ), $case );
			foreach ( (array) $accepted as $value ) {
				if ( '' !== $given && Choices::normalise( (string) $value, $case ) === $given ) {
					++$right;
					break;
				}
			}
		}
		return GradeResult::partial( $right / count( $expected ), $question->points );
	}
}
