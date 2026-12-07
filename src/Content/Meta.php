<?php
/**
 * Post meta keys and their defaults.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Every meta key the content model writes, with the shape of each settings blob. Settings are
 * stored as one JSON-like array per post (one meta row, one query) and sanitized through
 * schema() so nothing unexpected reaches the database or the REST API.
 */
final class Meta {

	// Course.
	public const COURSE_ID           = '_publms_course_id';
	public const SECTION_ID          = '_publms_section_id';
	public const PREVIEW             = '_publms_preview';
	public const CURRICULUM          = '_publms_curriculum';
	public const CURRICULUM_VERSION  = '_publms_curriculum_version';
	public const COURSE_SETTINGS     = '_publms_course_settings';
	public const LESSON_SETTINGS     = '_publms_lesson_settings';
	public const QUIZ_SETTINGS       = '_publms_quiz_settings';
	public const ASSIGNMENT_SETTINGS = '_publms_assignment_settings';
	public const DUPLICATED_FROM     = '_publms_duplicated_from';

	/**
	 * Settings schema per post type: field => [type, default, choices|min|max].
	 *
	 * @return array<string, array<string, array{type: string, default: mixed, choices?: list<string>, min?: int|float, max?: int|float}>>
	 */
	public static function schema(): array {
		$schema = array(
			PostTypes::COURSE     => array(
				'enrollment_mode'      => array(
					'type'    => 'choice',
					'default' => 'free',
					'choices' => array( 'free', 'paid', 'manual', 'closed', 'store' ),
				),
				// Paid courses (ADR 0001): decimal strings in the store's currency.
				'price'                => array(
					'type'    => 'decimal',
					'default' => '',
				),
				'sale_price'           => array(
					'type'    => 'decimal',
					'default' => '',
				),
				// The WooCommerce product or Easy Digital Downloads download that sells the course.
				'product_id'           => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => PHP_INT_MAX,
				),
				// Course rules (ADR 0002): drip mode, courses to complete first, days of access
				// (0: lifetime) and the last day to enroll (site time; '' for none).
				'drip'                 => array(
					'type'    => 'choice',
					'default' => 'none',
					'choices' => array( 'none', 'sequential', 'schedule' ),
				),
				'prerequisites'        => array(
					'type'    => 'ids',
					'default' => array(),
				),
				'access_days'          => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => 36500,
				),
				'enroll_until'         => array(
					'type'    => 'date',
					'default' => '',
				),
				// Plan B14: questions and answers on the course page, and a course announced before
				// it opens (enrollment waits for the launch date, or until "coming soon" is off).
				'faq'                  => array(
					'type'    => 'faq',
					'default' => array(),
				),
				'coming_soon'          => array(
					'type'    => 'bool',
					'default' => false,
				),
				'launch_date'          => array(
					'type'    => 'date',
					'default' => '',
				),
				'duration_minutes'     => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => 100000,
				),
				'max_students'         => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => 1000000,
				),
				'certificate'          => array(
					'type'    => 'bool',
					'default' => true,
				),
				// The certificate design (plan C2); 0 for the Classic design.
				'certificate_template' => array(
					'type'    => 'certificate',
					'default' => 0,
				),
				'intro_video'          => array(
					'type'    => 'url',
					'default' => '',
				),
				'requirements'         => array(
					'type'    => 'text',
					'default' => '',
				),
				'outcomes'             => array(
					'type'    => 'text',
					'default' => '',
				),
				'audience'             => array(
					'type'    => 'text',
					'default' => '',
				),
			),
			PostTypes::LESSON     => array(
				// Scheduled drip (ADR 0002): a site-time date and/or days after enrollment.
				'unlock_date'      => array(
					'type'    => 'datetime',
					'default' => '',
				),
				'unlock_days'      => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => 3650,
				),
				// Adoption plan R2 (1.0.0): what the lesson plays or shows above its text. Lessons
				// from before keep "video", which shows the video settings below as it always did.
				'media_type'       => array(
					'type'    => 'choice',
					'default' => 'video',
					'choices' => array( 'video', 'audio', 'document' ),
				),
				'video_source'     => array(
					'type'    => 'choice',
					'default' => 'none',
					'choices' => array( 'none', 'embed', 'youtube', 'vimeo', 'self' ),
				),
				'video_url'        => array(
					'type'    => 'url',
					'default' => '',
				),
				'video_id'         => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => PHP_INT_MAX,
				),
				'audio_id'         => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => PHP_INT_MAX,
				),
				'audio_url'        => array(
					'type'    => 'url',
					'default' => '',
				),
				'document_id'      => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => PHP_INT_MAX,
				),
				'transcript'       => array(
					'type'    => 'text',
					'default' => '',
				),
				'transcript_id'    => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => PHP_INT_MAX,
				),
				'duration_minutes' => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => 100000,
				),
				'attachment_id'    => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => PHP_INT_MAX,
				),
				// Plan B14 and L10: files to download, and a live session (meeting link, start in site
				// time, length in minutes).
				'attachments'      => array(
					'type'    => 'media',
					'default' => array(),
				),
				// ADR 0010: "course" protects the files of lessons in courses that are not free.
				'download_access'  => array(
					'type'    => 'choice',
					'default' => 'course',
					'choices' => array( 'course', 'signed', 'open' ),
				),
				'live_url'         => array(
					'type'    => 'url',
					'default' => '',
				),
				'live_start'       => array(
					'type'    => 'datetime',
					'default' => '',
				),
				'live_minutes'     => array(
					'type'    => 'int',
					'default' => 60,
					'min'     => 5,
					'max'     => 1440,
				),
			),
			PostTypes::QUIZ       => array(
				// Scheduled drip (ADR 0002): a site-time date and/or days after enrollment.
				'unlock_date'      => array(
					'type'    => 'datetime',
					'default' => '',
				),
				'unlock_days'      => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => 3650,
				),
				'attempts_allowed' => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => 1000,
				),
				'time_limit'       => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => 100000,
				),
				'passing_grade'    => array(
					'type'    => 'int',
					'default' => 70,
					'min'     => 0,
					'max'     => 100,
				),
				'randomize'        => array(
					'type'    => 'bool',
					'default' => false,
				),
				'questions_shown'  => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => 1000,
				),
				'feedback'         => array(
					'type'    => 'choice',
					'default' => 'after_submit',
					// "after_each" (until 1.0.0) behaved as after_submit; stored values fall back to it.
					'choices' => array( 'after_submit', 'never' ),
				),
				'show_answers'     => array(
					'type'    => 'bool',
					'default' => true,
				),
			),
			PostTypes::ASSIGNMENT => array(
				// Scheduled drip (ADR 0002): a site-time date and/or days after enrollment.
				'unlock_date'    => array(
					'type'    => 'datetime',
					'default' => '',
				),
				'unlock_days'    => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => 3650,
				),
				'due_days'       => array(
					'type'    => 'int',
					'default' => 0,
					'min'     => 0,
					'max'     => 3650,
				),
				'max_points'     => array(
					'type'    => 'int',
					'default' => 100,
					'min'     => 1,
					'max'     => 100000,
				),
				'passing_points' => array(
					'type'    => 'int',
					'default' => 50,
					'min'     => 0,
					'max'     => 100000,
				),
				'allow_text'     => array(
					'type'    => 'bool',
					'default' => true,
				),
				'allow_files'    => array(
					'type'    => 'bool',
					'default' => true,
				),
				'max_files'      => array(
					'type'    => 'int',
					'default' => 1,
					'min'     => 0,
					'max'     => 20,
				),
				'max_file_mb'    => array(
					'type'    => 'int',
					'default' => 10,
					'min'     => 1,
					'max'     => 1024,
				),
				'file_types'     => array(
					'type'    => 'text',
					'default' => 'pdf,doc,docx,zip,jpg,png',
				),
				'allow_resubmit' => array(
					'type'    => 'bool',
					'default' => false,
				),
			),
		);

		/**
		 * Filter the settings schema of the content types. Pro adds drip, prerequisites and more.
		 *
		 * @since 0.2.0
		 * @param array<string, array<string, array<string, mixed>>> $schema Schema by post type.
		 */
		return (array) apply_filters( 'publms_content_settings_schema', $schema );
	}

	/**
	 * The meta key that stores a post type's settings.
	 *
	 * @param string $post_type Post type.
	 */
	public static function settings_key( string $post_type ): string {
		return match ( $post_type ) {
			PostTypes::COURSE => self::COURSE_SETTINGS,
			PostTypes::LESSON => self::LESSON_SETTINGS,
			PostTypes::QUIZ => self::QUIZ_SETTINGS,
			PostTypes::ASSIGNMENT => self::ASSIGNMENT_SETTINGS,
			default => '',
		};
	}

	/**
	 * Default settings of a post type.
	 *
	 * @param string $post_type Post type.
	 * @return array<string, mixed>
	 */
	public static function defaults( string $post_type ): array {
		$defaults = array();
		foreach ( self::schema()[ $post_type ] ?? array() as $field => $rule ) {
			$defaults[ $field ] = $rule['default'];
		}
		return $defaults;
	}

	/**
	 * Sanitize settings against the schema; unknown fields are dropped, missing ones keep $base
	 * or the default.
	 *
	 * @param string               $post_type Post type.
	 * @param array<mixed>         $input     Raw settings.
	 * @param array<string, mixed> $base      Current settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize( string $post_type, array $input, array $base = array() ): array {
		$clean = array();
		foreach ( self::schema()[ $post_type ] ?? array() as $field => $rule ) {
			if ( array_key_exists( $field, $input ) ) {
				$clean[ $field ] = self::sanitize_value( $rule, $input[ $field ] );
			} elseif ( array_key_exists( $field, $base ) ) {
				$clean[ $field ] = self::sanitize_value( $rule, $base[ $field ] );
			} else {
				$clean[ $field ] = $rule['default'];
			}
		}
		return $clean;
	}

	/**
	 * Read a post's settings, defaults filled in.
	 *
	 * @param int $post_id Post id.
	 * @return array<string, mixed>
	 */
	public static function settings( int $post_id ): array {
		$post_type = (string) get_post_type( $post_id );
		$key       = self::settings_key( $post_type );
		if ( '' === $key ) {
			return array();
		}
		$stored = get_post_meta( $post_id, $key, true );
		return self::sanitize( $post_type, is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Save settings (merged onto the stored ones).
	 *
	 * @param int          $post_id Post id.
	 * @param array<mixed> $input   Raw settings.
	 * @return array<string, mixed> Saved settings.
	 */
	public static function save_settings( int $post_id, array $input ): array {
		$post_type = (string) get_post_type( $post_id );
		$key       = self::settings_key( $post_type );
		if ( '' === $key ) {
			return array();
		}
		$clean = self::sanitize( $post_type, $input, self::settings( $post_id ) );
		update_post_meta( $post_id, $key, $clean );
		return $clean;
	}

	/**
	 * One value through its rule.
	 *
	 * @param array{type: string, default: mixed, choices?: list<string>, min?: int|float, max?: int|float} $rule  Rule.
	 * @param mixed                                                                                         $value Raw value.
	 * @return mixed
	 */
	private static function sanitize_value( array $rule, $value ) {
		switch ( $rule['type'] ) {
			case 'bool':
				return in_array( $value, array( true, 1, '1', 'true', 'yes', 'on' ), true );
			case 'int':
				$int = is_numeric( $value ) ? (int) $value : (int) $rule['default'];
				return max( (int) ( $rule['min'] ?? PHP_INT_MIN ), min( (int) ( $rule['max'] ?? PHP_INT_MAX ), $int ) );
			case 'choice':
				return is_string( $value ) && in_array( $value, $rule['choices'] ?? array(), true ) ? $value : $rule['default'];
			case 'url':
				return is_string( $value ) ? esc_url_raw( trim( $value ) ) : '';
			case 'certificate':
				$id = absint( $value );
				return $id > 0 && 'publms_certificate' === get_post_type( $id ) ? $id : 0;
			case 'media':
				$ids = is_array( $value ) ? $value : ( is_string( $value ) ? explode( ',', $value ) : array() );
				return array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ), static fn( int $id ): bool => 'attachment' === get_post_type( $id ) ) ) ), 0, 30 );
			case 'faq':
				$pairs = array();
				foreach ( is_array( $value ) ? $value : array() as $pair ) {
					$question = is_array( $pair ) ? sanitize_text_field( (string) ( $pair['question'] ?? '' ) ) : '';
					$answer   = is_array( $pair ) ? wp_kses_post( (string) ( $pair['answer'] ?? '' ) ) : '';
					if ( '' !== $question ) {
						$pairs[] = array(
							'question' => mb_substr( $question, 0, 300 ),
							'answer'   => mb_substr( $answer, 0, 5000 ),
						);
					}
				}
				return array_slice( $pairs, 0, 50 );
			case 'ids':
				$ids = is_array( $value ) ? $value : ( is_string( $value ) ? explode( ',', $value ) : array() );
				return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
			case 'date':
				$value = is_string( $value ) ? trim( $value ) : '';
				return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}\z/', $value ) && false !== \DateTimeImmutable::createFromFormat( '!Y-m-d', $value ) ? $value : '';
			case 'datetime':
				$value = is_string( $value ) ? str_replace( 'T', ' ', trim( $value ) ) : '';
				$value = substr( $value, 0, 16 );
				return 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}\z/', $value ) && false !== \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $value ) ? $value : '';
			case 'decimal':
				$value = is_scalar( $value ) ? trim( str_replace( ',', '.', (string) $value ) ) : '';
				return 1 === preg_match( '/^\d{1,12}(?:\.\d{1,4})?\z/', $value ) ? $value : '';
			case 'text':
			default:
				return is_string( $value ) ? sanitize_textarea_field( $value ) : '';
		}//end switch
	}
}
