<?php
/**
 * The plugin's four nouns as standalone labels.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Course, lesson, student and instructor, where the word stands alone: a menu entry, a heading,
 * a column, a role or a post type's name. Sites may call them something else (Pro's white label
 * does, through the publms_term filter).
 *
 * Only standalone labels go through here. Sentences keep their own translated wording, because
 * a word swapped into a sentence breaks grammar in most languages.
 */
final class Terms {

	public const SINGULAR = 'singular';
	public const PLURAL   = 'plural';

	public const COURSE     = 'course';
	public const LESSON     = 'lesson';
	public const STUDENT    = 'student';
	public const INSTRUCTOR = 'instructor';

	/**
	 * Nouns that can be renamed.
	 *
	 * @return list<string>
	 */
	public static function nouns(): array {
		return array( self::COURSE, self::LESSON, self::STUDENT, self::INSTRUCTOR );
	}

	/**
	 * The plugin's own word, translated. Call on or after init.
	 *
	 * @param string $noun   One of the nouns.
	 * @param string $number SINGULAR or PLURAL.
	 * @return string The word, or '' for an unknown noun.
	 */
	public static function standard( string $noun, string $number = self::SINGULAR ): string {
		$plural = self::PLURAL === $number;
		return match ( $noun ) {
			self::COURSE => $plural ? __( 'Courses', 'wpinterface-lms' ) : __( 'Course', 'wpinterface-lms' ),
			self::LESSON => $plural ? __( 'Lessons', 'wpinterface-lms' ) : __( 'Lesson', 'wpinterface-lms' ),
			self::STUDENT => $plural ? __( 'Students', 'wpinterface-lms' ) : __( 'Student', 'wpinterface-lms' ),
			self::INSTRUCTOR => $plural ? __( 'Instructors', 'wpinterface-lms' ) : __( 'Instructor', 'wpinterface-lms' ),
			default => '',
		};
	}

	/**
	 * The site's word for a noun, for a standalone label. Call on or after init.
	 *
	 * @param string $noun   One of the nouns.
	 * @param string $number SINGULAR or PLURAL.
	 * @return string Plain text; escape it where it is printed.
	 */
	public static function label( string $noun, string $number = self::SINGULAR ): string {
		$standard = self::standard( $noun, $number );
		if ( '' === $standard ) {
			return '';
		}

		/**
		 * Filter the word used for one of the plugin's nouns where it stands alone as a label
		 * (menu entries, headings, table columns, role names, post type names). Words inside
		 * sentences do not pass through here.
		 *
		 * @since 1.0.0
		 * @param string $label  The plugin's translated word.
		 * @param string $noun   course, lesson, student or instructor.
		 * @param string $number singular or plural.
		 */
		$label = apply_filters( 'publms_term', $standard, $noun, self::PLURAL === $number ? self::PLURAL : self::SINGULAR );
		$label = is_string( $label ) ? trim( $label ) : '';
		return '' === $label ? $standard : $label;
	}

	/**
	 * Whether the site uses its own word for a noun.
	 *
	 * @param string $noun   One of the nouns.
	 * @param string $number SINGULAR or PLURAL.
	 */
	public static function renamed( string $noun, string $number = self::SINGULAR ): bool {
		return self::label( $noun, $number ) !== self::standard( $noun, $number );
	}
}
