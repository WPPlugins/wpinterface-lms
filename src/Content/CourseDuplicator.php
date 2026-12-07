<?php
/**
 * Course duplication.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content;

use PublicLMS\Content\Questions\QuestionRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Copies a course with its sections, items, settings, terms and questions into a new draft
 * (plan B8). Enrollments and progress are never copied.
 */
final class CourseDuplicator {

	/**
	 * Constructor.
	 *
	 * @param Curriculum         $curriculum Curriculum.
	 * @param QuestionRepository $questions  Questions.
	 */
	public function __construct(
		private readonly Curriculum $curriculum,
		private readonly QuestionRepository $questions
	) {
	}

	/**
	 * Duplicate a course.
	 *
	 * @param int    $course_id Course id.
	 * @param string $title     Title of the copy; '' appends "(Copy)".
	 * @return int|\WP_Error Id of the copy.
	 */
	public function duplicate( int $course_id, string $title = '' ) {
		$source = get_post( $course_id );
		if ( null === $source || PostTypes::COURSE !== $source->post_type ) {
			return new \WP_Error( 'publms_not_found', __( 'Course not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$title = sanitize_text_field( $title );
		if ( '' === $title ) {
			/* translators: %s: course title. */
			$title = sprintf( __( '%s (Copy)', 'wpinterface-lms' ), $source->post_title );
		}
		$copy_id = $this->copy_post(
			$source,
			array(
				'post_title'  => $title,
				'post_status' => 'draft',
				'post_name'   => '',
			)
		);
		if ( is_wp_error( $copy_id ) ) {
			return $copy_id;
		}
		update_post_meta( $copy_id, Meta::DUPLICATED_FROM, $course_id );
		update_post_meta( $copy_id, Meta::CURRICULUM_VERSION, 1 );
		delete_post_meta( $copy_id, Meta::CURRICULUM );

		foreach ( $this->curriculum->tree( $course_id )['sections'] as $section ) {
			$section_copy = 0;
			if ( $section['id'] > 0 ) {
				$section_post = get_post( $section['id'] );
				if ( null !== $section_post ) {
					$result = $this->copy_post( $section_post, array( 'post_parent' => $copy_id ), array( Meta::COURSE_ID => $copy_id ) );
					if ( ! is_wp_error( $result ) ) {
						$section_copy = $result;
					}
				}
			}
			foreach ( $section['items'] as $item ) {
				$item_post = get_post( $item['id'] );
				if ( null === $item_post ) {
					continue;
				}
				$item_copy = $this->copy_post(
					$item_post,
					array( 'post_parent' => $copy_id ),
					array(
						Meta::COURSE_ID  => $copy_id,
						Meta::SECTION_ID => $section_copy,
					)
				);
				if ( is_wp_error( $item_copy ) ) {
					continue;
				}
				if ( PostTypes::QUIZ === $item_post->post_type ) {
					$this->questions->copy_quiz( (int) $item_post->ID, $item_copy );
				}
			}
		}//end foreach
		$this->curriculum->rebuild( $copy_id );

		/**
		 * Fires after a course is duplicated.
		 *
		 * @since 0.2.0
		 * @param int $copy_id   The copy.
		 * @param int $course_id The source.
		 */
		do_action( 'publms_course_duplicated', $copy_id, $course_id );
		return $copy_id;
	}

	/**
	 * Copy a post with its meta (except the curriculum copies) and terms.
	 *
	 * @param \WP_Post             $post     Source.
	 * @param array<string, mixed> $override Post fields to change.
	 * @param array<string, mixed> $meta     Meta to set on the copy.
	 * @return int|\WP_Error
	 */
	private function copy_post( \WP_Post $post, array $override, array $meta = array() ) {
		$data = array_merge(
			array(
				'post_type'    => $post->post_type,
				'post_title'   => $post->post_title,
				'post_content' => $post->post_content,
				'post_excerpt' => $post->post_excerpt,
				'post_status'  => $post->post_status,
				'menu_order'   => $post->menu_order,
				'post_author'  => get_current_user_id() > 0 ? get_current_user_id() : (int) $post->post_author,
				'post_parent'  => $post->post_parent,
			),
			$override
		);
		$id   = wp_insert_post( $data, true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$id   = (int) $id;
		$skip = array( Meta::CURRICULUM, Meta::CURRICULUM_VERSION, Meta::DUPLICATED_FROM, '_edit_lock', '_edit_last' );
		foreach ( array_keys( (array) get_post_meta( $post->ID ) ) as $key ) {
			if ( in_array( $key, $skip, true ) || isset( $meta[ $key ] ) ) {
				continue;
			}
			foreach ( (array) get_post_meta( $post->ID, (string) $key, false ) as $value ) {
				add_post_meta( $id, (string) $key, $value );
			}
		}
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( is_array( $terms ) && array() !== $terms ) {
				wp_set_object_terms( $id, array_map( 'intval', $terms ), $taxonomy );
			}
		}
		return $id;
	}
}
