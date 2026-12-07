<?php
/**
 * Fill in the blanks .
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Definition: options {text: "The capital of {{1}} is {{2}}.", case_sensitive}, answer
 * {blanks: {"1": ["France"], "2": ["Paris"]}}. Students see the text with the blanks as
 * inputs and submit {blanks: {"1": "...", "2": "..."}}. Each blank earns its share.
 */
final class FillBlanksGrader implements Grader {

	private const PATTERN = '/\{\{\s*([A-Za-z0-9_-]{1,20})\s*\}\}/';

	/**
	 * {@inheritDoc}
	 */
	public function type(): QuestionType {
		return QuestionType::FillBlanks;
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_definition( array $options, array $answer ) {
		$text = sanitize_textarea_field( (string) ( $options['text'] ?? '' ) );
		preg_match_all( self::PATTERN, $text, $matches );
		$ids = array_values( array_unique( $matches[1] ) );
		if ( array() === $ids ) {
			return new \WP_Error( 'publms_question_blanks', __( 'Mark at least one blank as {{1}}, {{2}} and so on.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$blanks = array();
		foreach ( $ids as $id ) {
			$accepted = array();
			foreach ( (array) ( $answer['blanks'][ $id ] ?? array() ) as $value ) {
				$value = sanitize_text_field( (string) $value );
				if ( '' !== $value ) {
					$accepted[] = $value;
				}
			}
			if ( array() === $accepted ) {
				return new \WP_Error(
					'publms_question_blanks',
					/* translators: %s: blank id. */
					sprintf( __( 'Blank {{%s}} needs at least one accepted answer.', 'wpinterface-lms' ), $id ),
					array( 'status' => 400 )
				);
			}
			$blanks[ $id ] = array_values( array_unique( $accepted ) );
		}
		return array(
			'options' => array(
				'text'           => $text,
				'case_sensitive' => TrueFalseGrader::bool( $options['case_sensitive'] ?? false ),
			),
			'answer'  => array( 'blanks' => $blanks ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function public_options( Question $question ): array {
		$text = (string) ( $question->options['text'] ?? '' );
		preg_match_all( self::PATTERN, $text, $matches );
		return array(
			'text'   => $text,
			'blanks' => array_values( array_unique( $matches[1] ) ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_answer( $submitted ): array {
		$raw    = is_array( $submitted ) ? ( $submitted['blanks'] ?? array() ) : array();
		$blanks = array();
		foreach ( (array) $raw as $id => $value ) {
			$blanks[ substr( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $id ), 0, 20 ) ] = sanitize_text_field( (string) $value );
		}
		return array( 'blanks' => $blanks );
	}

	/**
	 * {@inheritDoc}
	 */
	public function grade( Question $question, array $answer ): GradeResult {
		$expected = (array) ( $question->answer['blanks'] ?? array() );
		if ( array() === $expected ) {
			return GradeResult::wrong( $question->points );
		}
		$case  = (bool) ( $question->options['case_sensitive'] ?? false );
		$right = 0;
		foreach ( $expected as $id => $accepted ) {
			$given = Choices::normalise( (string) ( $answer['blanks'][ $id ] ?? '' ), $case );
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
