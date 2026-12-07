<?php
/**
 * Open ended.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Definition: options {min_words: int, max_words: int}, answer {model: string} (a model answer
 * the instructor sees while grading). Submission: {text: string}. Always graded by a person;
 * an empty submission is wrong outright.
 */
final class OpenEndedGrader implements Grader {

	/**
	 * {@inheritDoc}
	 */
	public function type(): QuestionType {
		return QuestionType::OpenEnded;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array{options: array<string, mixed>, answer: array<string, mixed>}
	 */
	public function sanitize_definition( array $options, array $answer ): array {
		return array(
			'options' => array(
				'min_words' => max( 0, (int) ( $options['min_words'] ?? 0 ) ),
				'max_words' => max( 0, (int) ( $options['max_words'] ?? 0 ) ),
			),
			'answer'  => array( 'model' => sanitize_textarea_field( (string) ( $answer['model'] ?? '' ) ) ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function public_options( Question $question ): array {
		return array(
			'min_words' => (int) ( $question->options['min_words'] ?? 0 ),
			'max_words' => (int) ( $question->options['max_words'] ?? 0 ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_answer( $submitted ): array {
		$text = is_array( $submitted ) ? ( $submitted['text'] ?? '' ) : $submitted;
		return array( 'text' => sanitize_textarea_field( (string) $text ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function grade( Question $question, array $answer ): GradeResult {
		return '' === trim( (string) ( $answer['text'] ?? '' ) ) ? GradeResult::wrong( $question->points ) : GradeResult::pending( $question->points );
	}
}
