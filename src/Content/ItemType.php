<?php
/**
 * Curriculum item types.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content;

use PublicLMS\Core\Terms;

defined( 'ABSPATH' ) || exit;

/**
 * What a section contains: a lesson, a quiz or an assignment. The value is the short name the
 * REST API, the builder and the progress table use; post_type() maps it to the post type.
 */
enum ItemType: string {
	case Lesson     = 'lesson';
	case Quiz       = 'quiz';
	case Assignment = 'assignment';

	/**
	 * The post type that stores this item.
	 */
	public function post_type(): string {
		return match ( $this ) {
			self::Lesson => PostTypes::LESSON,
			self::Quiz => PostTypes::QUIZ,
			self::Assignment => PostTypes::ASSIGNMENT,
		};
	}

	/**
	 * The item type of a post type, or null.
	 *
	 * @param string $post_type Post type.
	 */
	public static function from_post_type( string $post_type ): ?self {
		foreach ( self::cases() as $case ) {
			if ( $case->post_type() === $post_type ) {
				return $case;
			}
		}
		return null;
	}

	/**
	 * The item type of a short name, or null.
	 *
	 * @param mixed $value Short name.
	 */
	public static function from_value( $value ): ?self {
		return is_string( $value ) ? self::tryFrom( $value ) : null;
	}

	/**
	 * Translated singular label. Call on or after init.
	 */
	public function label(): string {
		return match ( $this ) {
			self::Lesson => Terms::label( Terms::LESSON ),
			self::Quiz => __( 'Quiz', 'wpinterface-lms' ),
			self::Assignment => __( 'Assignment', 'wpinterface-lms' ),
		};
	}
}
