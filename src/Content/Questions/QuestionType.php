<?php
/**
 * Question types.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Questions;

defined( 'ABSPATH' ) || exit;

/**
 * Every question type the catalogue knows (plan B10 and B11). Which ones a site may use is
 * answered by the GraderRegistry, which the Pro edition extends.
 */
enum QuestionType: string {
	case TrueFalse      = 'true_false';
	case SingleChoice   = 'single_choice';
	case MultipleChoice = 'multiple_choice';
	case ShortAnswer    = 'short_answer';
	case OpenEnded      = 'open_ended';
	case Matching       = 'matching';
	case ImageMatching  = 'image_matching';
	case Ordering       = 'ordering';
	case FillBlanks     = 'fill_blanks';
	case ImageAnswering = 'image_answering';

	/**
	 * The free edition's types (plan B10).
	 *
	 * @return list<self>
	 */
	public static function basic(): array {
		return array( self::TrueFalse, self::SingleChoice, self::MultipleChoice, self::ShortAnswer, self::OpenEnded );
	}

	/**
	 * Pro's types (plan B11).
	 *
	 * @return list<self>
	 */
	public static function advanced(): array {
		return array( self::Matching, self::ImageMatching, self::Ordering, self::FillBlanks, self::ImageAnswering );
	}

	/**
	 * The type of a value, or null.
	 *
	 * @param mixed $value Value.
	 */
	public static function from_value( $value ): ?self {
		return is_string( $value ) ? self::tryFrom( $value ) : null;
	}

	/**
	 * Translated label. Call on or after init.
	 */
	public function label(): string {
		return match ( $this ) {
			self::TrueFalse => __( 'True or false', 'wpinterface-lms' ),
			self::SingleChoice => __( 'Single choice', 'wpinterface-lms' ),
			self::MultipleChoice => __( 'Multiple choice', 'wpinterface-lms' ),
			self::ShortAnswer => __( 'Short answer', 'wpinterface-lms' ),
			self::OpenEnded => __( 'Open ended', 'wpinterface-lms' ),
			self::Matching => __( 'Matching', 'wpinterface-lms' ),
			self::ImageMatching => __( 'Image matching', 'wpinterface-lms' ),
			self::Ordering => __( 'Ordering', 'wpinterface-lms' ),
			self::FillBlanks => __( 'Fill in the blanks', 'wpinterface-lms' ),
			self::ImageAnswering => __( 'Image answering', 'wpinterface-lms' ),
		};
	}
}
