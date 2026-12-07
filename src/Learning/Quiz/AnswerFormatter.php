<?php
/**
 * Answers as readable text.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Quiz;

use PublicLMS\Content\Grading\MatchingGrader;
use PublicLMS\Content\Questions\Question;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a stored answer (choice ids, pair keys, blanks) into the words a grader reads, for each
 * question type. Types this class does not know (an add-on's own types) format themselves through
 * the publms_format_answer filter; until they do, the raw values show.
 */
final class AnswerFormatter {

	/**
	 * A student's answer, or a question's solution, as text.
	 *
	 * @param Question             $question Question.
	 * @param array<string, mixed> $answer   Clean answer (as graders store it) or solution.
	 * @param bool                 $solution Whether $answer is the question's solution.
	 */
	public static function text( Question $question, array $answer, bool $solution = false ): string {
		$choices = array();
		foreach ( (array) ( $question->options['choices'] ?? array() ) as $choice ) {
			if ( is_array( $choice ) && isset( $choice['id'] ) ) {
				$choices[ (string) $choice['id'] ] = (string) ( $choice['text'] ?? '' );
			}
		}
		$name = static fn( $id ): string => $choices[ (string) $id ] ?? (string) $id;
		// The value under the student's key, or under the solution's key.
		$pick = static function ( string $given_key, string $solution_key, $fallback ) use ( $answer, $solution ) {
			$key = $solution ? $solution_key : $given_key;
			return $answer[ $key ] ?? $fallback;
		};
		$text = match ( $question->type->value ) {
			'true_false' => self::boolean( $pick( 'value', 'correct', null ) ),
			'single_choice' => $name( $pick( 'choice', 'correct', '' ) ),
			'multiple_choice' => implode( ', ', array_map( $name, (array) $pick( 'choices', 'correct', array() ) ) ),
			'short_answer' => $solution ? implode( ' / ', array_map( 'strval', (array) ( $answer['accepted'] ?? array() ) ) ) : (string) ( $answer['text'] ?? '' ),
			'open_ended' => (string) $pick( 'text', 'model', '' ),
			'matching', 'image_matching' => self::pairs( $question, $answer, $solution ),
			'ordering' => implode( ' → ', array_map( $name, $solution ? array_keys( $choices ) : (array) ( $answer['order'] ?? array() ) ) ),
			'fill_blanks' => self::map( (array) ( $answer['blanks'] ?? array() ) ),
			'image_answering' => self::map( (array) ( $answer['answers'] ?? array() ), $choices ),
			default => (string) wp_json_encode( $answer ),
		};

		/**
		 * Filter an answer shown to graders.
		 *
		 * @since 0.4.0
		 * @param string               $text     Text.
		 * @param Question             $question Question.
		 * @param array<string, mixed> $answer   Answer.
		 * @param bool                 $solution Whether it is the solution.
		 */
		$text = (string) apply_filters( 'publms_format_answer', $text, $question, $answer, $solution );
		return '' === trim( $text ) ? __( '(no answer)', 'wpinterface-lms' ) : $text;
	}

	/**
	 * True, False or nothing.
	 *
	 * @param mixed $value Value.
	 */
	private static function boolean( $value ): string {
		if ( null === $value || '' === $value ) {
			return '';
		}
		return in_array( $value, array( true, 1, '1', 'true' ), true ) ? __( 'True', 'wpinterface-lms' ) : __( 'False', 'wpinterface-lms' );
	}

	/**
	 * "France: Paris, Italy: Rome" for matching questions.
	 *
	 * @param Question             $question Question.
	 * @param array<string, mixed> $answer   Answer or solution.
	 * @param bool                 $solution Whether it is the solution.
	 */
	private static function pairs( Question $question, array $answer, bool $solution ): string {
		$given  = (array) ( $answer['pairs'] ?? array() );
		$pairs  = (array) ( $question->options['pairs'] ?? array() );
		$rights = array();
		foreach ( $pairs as $pair ) {
			$rights[ MatchingGrader::key( $question, (string) $pair['id'] ) ] = (string) $pair['right'];
		}
		$out = array();
		foreach ( $pairs as $pair ) {
			$right = $solution ? (string) $pair['right'] : ( $rights[ (string) ( $given[ $pair['id'] ] ?? '' ) ] ?? '' );
			$out[] = (string) $pair['left'] . ': ' . ( '' === $right ? '-' : $right );
		}
		return implode( ', ', $out );
	}

	/**
	 * "a: x, b: y" from a map, with optional labels for the keys.
	 *
	 * @param array<string|int, mixed> $map    Map.
	 * @param array<string, string>    $labels Key labels.
	 */
	private static function map( array $map, array $labels = array() ): string {
		$out = array();
		foreach ( $map as $key => $value ) {
			$out[] = ( $labels[ (string) $key ] ?? (string) $key ) . ': ' . ( is_array( $value ) ? implode( ' / ', array_map( 'strval', $value ) ) : (string) $value );
		}
		return implode( ', ', $out );
	}
}
