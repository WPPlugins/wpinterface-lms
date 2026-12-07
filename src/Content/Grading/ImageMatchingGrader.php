<?php
/**
 * Image matching .
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Grading;

use PublicLMS\Content\Questions\QuestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Matching with an image on the left of each pair (pairs need an image_id).
 */
final class ImageMatchingGrader extends MatchingGrader {

	/**
	 * {@inheritDoc}
	 */
	public function type(): QuestionType {
		return QuestionType::ImageMatching;
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize_definition( array $options, array $answer ) {
		$definition = parent::sanitize_definition( $options, $answer );
		if ( is_wp_error( $definition ) ) {
			return $definition;
		}
		foreach ( $definition['options']['pairs'] as $pair ) {
			if ( 0 === (int) $pair['image_id'] ) {
				return new \WP_Error( 'publms_question_images', __( 'Every pair needs an image.', 'wpinterface-lms' ), array( 'status' => 400 ) );
			}
		}
		return $definition;
	}
}
