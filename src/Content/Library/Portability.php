<?php
/**
 * Course export and import.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Library;

use PublicLMS\Content\CourseRepository;
use PublicLMS\Content\Curriculum;
use PublicLMS\Content\ItemType;
use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Content\Questions\Question;
use PublicLMS\Content\Questions\QuestionRepository;
use PublicLMS\Content\Taxonomies;

defined( 'ABSPATH' ) || exit;

/**
 * A course as one JSON document (plan B8): its fields, settings, terms, sections, items with
 * their content and settings, and quiz questions. Media is referenced by URL and left in place;
 * enrollments and progress are never exported.
 */
final class Portability {

	public const FORMAT = 'wpinterface-lms/course';

	/** The format name of exports made before the plugin was renamed (1.0.0); still imported. */
	public const LEGACY_FORMAT = 'public-learning-management-system/course';
	public const VERSION       = 1;

	/**
	 * Constructor.
	 *
	 * @param CourseRepository   $courses    Courses.
	 * @param Curriculum         $curriculum Curriculum.
	 * @param QuestionRepository $questions  Questions.
	 */
	public function __construct(
		private readonly CourseRepository $courses,
		private readonly Curriculum $curriculum,
		private readonly QuestionRepository $questions
	) {
	}

	/**
	 * Export a course.
	 *
	 * @param int $course_id Course id.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function export( int $course_id ) {
		$course = $this->courses->find( $course_id );
		$post   = get_post( $course_id );
		if ( null === $course || null === $post ) {
			return new \WP_Error( 'publms_not_found', __( 'Course not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$terms = array();
		foreach ( Taxonomies::all() as $taxonomy ) {
			$names              = wp_get_object_terms( $course_id, $taxonomy, array( 'fields' => 'names' ) );
			$terms[ $taxonomy ] = is_array( $names ) ? array_map( 'strval', $names ) : array();
		}
		$sections = array();
		foreach ( $this->curriculum->tree( $course_id )['sections'] as $section ) {
			$items = array();
			foreach ( $section['items'] as $item ) {
				$item_post = get_post( $item['id'] );
				if ( null === $item_post ) {
					continue;
				}
				$entry = array(
					'type'     => $item['type'],
					'title'    => (string) $item_post->post_title,
					'content'  => (string) $item_post->post_content,
					'status'   => (string) $item_post->post_status,
					'preview'  => (bool) $item['preview'],
					'settings' => Meta::settings( (int) $item_post->ID ),
				);
				if ( 'quiz' === $item['type'] ) {
					$entry['questions'] = array_map(
						static function ( Question $q ): array {
							$data = $q->to_array();
							unset( $data['id'], $data['quiz_id'], $data['bank_id'] );
							return $data;
						},
						$this->questions->for_quiz( (int) $item_post->ID )
					);
				}
				$items[] = $entry;
			}//end foreach
			$sections[] = array(
				'title' => (string) $section['title'],
				'items' => $items,
			);
		}//end foreach
		return array(
			'format'   => self::FORMAT,
			'version'  => self::VERSION,
			'exported' => gmdate( 'c' ),
			'plugin'   => PUBLMS_VERSION,
			'course'   => array(
				'title'     => $course->title,
				'excerpt'   => $course->excerpt,
				'content'   => (string) $post->post_content,
				'status'    => $course->status,
				'settings'  => $course->settings,
				'terms'     => $terms,
				'image_url' => $course->image_id > 0 ? (string) wp_get_attachment_image_url( $course->image_id, 'full' ) : '',
			),
			'sections' => $sections,
		);
	}

	/**
	 * Import a course document as a new draft.
	 *
	 * @param array<mixed> $data Document.
	 * @return int|\WP_Error New course id.
	 */
	public function import( array $data ) {
		if ( ! in_array( $data['format'] ?? '', array( self::FORMAT, self::LEGACY_FORMAT ), true ) || ! is_array( $data['course'] ?? null ) ) {
			return new \WP_Error( 'publms_import_format', __( 'This is not a WPInterface LMS course export.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$source = $data['course'];
		$terms  = array();
		foreach ( Taxonomies::all() as $taxonomy ) {
			$terms[ $taxonomy ] = array_map( 'strval', (array) ( $source['terms'][ $taxonomy ] ?? array() ) );
		}
		$course = $this->courses->create(
			array(
				'title'      => (string) ( $source['title'] ?? __( 'Imported course', 'wpinterface-lms' ) ),
				'excerpt'    => (string) ( $source['excerpt'] ?? '' ),
				'content'    => (string) ( $source['content'] ?? '' ),
				'status'     => 'draft',
				'settings'   => (array) ( $source['settings'] ?? array() ),
				'categories' => $terms[ Taxonomies::CATEGORY ],
				'level'      => $terms[ Taxonomies::LEVEL ],
				'tags'       => $terms[ Taxonomies::TAG ],
			)
		);
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		foreach ( (array) ( $data['sections'] ?? array() ) as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			$section_id = $this->curriculum->create_section( $course->id, (string) ( $section['title'] ?? '' ) );
			if ( is_wp_error( $section_id ) ) {
				continue;
			}
			foreach ( (array) ( $section['items'] ?? array() ) as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$type    = ItemType::from_value( $item['type'] ?? '' ) ?? ItemType::Lesson;
				$item_id = $this->curriculum->create_item(
					$course->id,
					$section_id,
					$type,
					(string) ( $item['title'] ?? '' ),
					null,
					array(
						'content'  => (string) ( $item['content'] ?? '' ),
						'status'   => (string) ( $item['status'] ?? 'publish' ),
						'preview'  => ! empty( $item['preview'] ),
						'settings' => (array) ( $item['settings'] ?? array() ),
					)
				);
				if ( is_wp_error( $item_id ) || ItemType::Quiz !== $type ) {
					continue;
				}
				foreach ( (array) ( $item['questions'] ?? array() ) as $question ) {
					if ( is_array( $question ) ) {
						$this->questions->create( $item_id, $question );
					}
				}
			}//end foreach
		}//end foreach
		$this->curriculum->rebuild( $course->id );
		return $course->id;
	}

	/**
	 * Whether a post type is importable content.
	 *
	 * @param string $type Post type.
	 */
	public static function is_item_type( string $type ): bool {
		return in_array( $type, PostTypes::items(), true );
	}
}
