<?php
/**
 * Matching .
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Definition: options {pairs: [{id, left, right, image_id}], partial: bool}. Students see the
 * lefts in order and the rights shuffled under keys that do not reveal the pairing; they
 * submit {pairs: {leftId: rightKey}}. Image matching is the same with an image on the left.
 */
class MatchingGrader implements Grader {

	/**
	 * {@inheritDoc}
	 */
	public function type(): QuestionType {
		return QuestionType::Matching;
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_definition( array $options, array $answer ) {
		unset( $answer );
		$pairs = array();
		$seen  = array();
		foreach ( (array) ( $options['pairs'] ?? array() ) as $pair ) {
			if ( ! is_array( $pair ) ) {
				continue;
			}
			$id = Choices::id( (string) ( $pair['id'] ?? '' ) );
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				$id = 'p' . ( count( $pairs ) + 1 );
			}
			$seen[ $id ] = true;
			$left        = sanitize_text_field( (string) ( $pair['left'] ?? '' ) );
			$right       = sanitize_text_field( (string) ( $pair['right'] ?? '' ) );
			$image_id    = max( 0, (int) ( $pair['image_id'] ?? 0 ) );
			if ( '' === $right || ( '' === $left && 0 === $image_id ) ) {
				continue;
			}
			$pairs[] = array(
				'id'       => $id,
				'left'     => $left,
				'right'    => $right,
				'image_id' => $image_id,
			);
		}//end foreach
		if ( count( $pairs ) < 2 ) {
			return new \WP_Error( 'publms_question_pairs', __( 'Matching needs at least two pairs.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		return array(
			'options' => array(
				'pairs'   => $pairs,
				'partial' => TrueFalseGrader::bool( $options['partial'] ?? true ),
			),
			'answer'  => array(),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function public_options( Question $question ): array {
		$lefts  = array();
		$rights = array();
		foreach ( (array) ( $question->options['pairs'] ?? array() ) as $pair ) {
			$lefts[]  = array(
				'id'        => $pair['id'],
				'text'      => $pair['left'],
				'image_url' => $pair['image_id'] > 0 ? (string) wp_get_attachment_image_url( (int) $pair['image_id'], 'medium' ) : '',
			);
			$rights[] = array(
				'key'  => self::key( $question, (string) $pair['id'] ),
				'text' => $pair['right'],
			);
		}
		shuffle( $rights );
		return array(
			'lefts'  => $lefts,
			'rights' => $rights,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_answer( $submitted ): array {
		$raw   = is_array( $submitted ) ? ( $submitted['pairs'] ?? array() ) : array();
		$pairs = array();
		foreach ( (array) $raw as $left => $key ) {
			$pairs[ Choices::id( (string) $left ) ] = substr( (string) preg_replace( '/[^a-f0-9]/', '', (string) $key ), 0, 12 );
		}
		return array( 'pairs' => $pairs );
	}

	/**
	 * {@inheritDoc}
	 */
	public function grade( Question $question, array $answer ): GradeResult {
		$pairs = (array) ( $question->options['pairs'] ?? array() );
		if ( array() === $pairs ) {
			return GradeResult::wrong( $question->points );
		}
		$right = 0;
		foreach ( $pairs as $pair ) {
			if ( ( $answer['pairs'][ $pair['id'] ] ?? '' ) === self::key( $question, (string) $pair['id'] ) ) {
				++$right;
			}
		}
		if ( ! ( $question->options['partial'] ?? true ) ) {
			return count( $pairs ) === $right ? GradeResult::right( $question->points ) : GradeResult::wrong( $question->points );
		}
		return GradeResult::partial( $right / count( $pairs ), $question->points );
	}

	/**
	 * The key a right-hand side is shown under: stable per question and pair, but not derivable
	 * from the pair id by a student. Questions created in one session share a salt from the
	 * site, so keys survive a question's edits.
	 *
	 * @param Question $question Question.
	 * @param string   $pair_id  Pair id.
	 */
	public static function key( Question $question, string $pair_id ): string {
		return substr( hash_hmac( 'sha256', $question->id . ':' . $pair_id, wp_salt( 'auth' ) ), 0, 12 );
	}
}
