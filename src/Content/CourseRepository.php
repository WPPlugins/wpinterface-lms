<?php
/**
 * Courses.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Finds, lists, creates and updates courses. Content (the description) stays with WordPress's
 * own editor and REST route; this handles what the LMS adds.
 */
final class CourseRepository {

	/**
	 * A course, or null.
	 *
	 * @param int $id Post id.
	 */
	public function find( int $id ): ?Course {
		$post = get_post( $id );
		if ( null === $post || PostTypes::COURSE !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		return Course::from_post( $post );
	}

	/**
	 * Courses matching a query.
	 *
	 * @param array<string, mixed> $args search, status, author, category, level, page, per_page, orderby, order, ids.
	 * @return array{items: list<Course>, total: int}
	 */
	public function query( array $args ): array {
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$query    = array(
			'post_type'      => PostTypes::COURSE,
			'post_status'    => $args['status'] ?? array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => $per_page,
			'paged'          => max( 1, (int) ( $args['page'] ?? 1 ) ),
			'orderby'        => in_array( $args['orderby'] ?? '', array( 'title', 'date', 'modified', 'author' ), true ) ? $args['orderby'] : 'modified',
			'order'          => 'asc' === strtolower( (string) ( $args['order'] ?? 'desc' ) ) ? 'ASC' : 'DESC',
			'no_found_rows'  => false,
		);
		if ( ! empty( $args['search'] ) ) {
			$query['s'] = (string) $args['search'];
		}
		if ( ! empty( $args['author'] ) ) {
			$query['author'] = (int) $args['author'];
		}
		if ( ! empty( $args['ids'] ) && is_array( $args['ids'] ) ) {
			$query['post__in'] = array_map( 'intval', $args['ids'] );
		}
		$tax = array();
		foreach ( array(
			'category' => Taxonomies::CATEGORY,
			'level'    => Taxonomies::LEVEL,
			'tag'      => Taxonomies::TAG,
		) as $key => $taxonomy ) {
			if ( ! empty( $args[ $key ] ) ) {
				$tax[] = array(
					'taxonomy' => $taxonomy,
					'field'    => is_numeric( $args[ $key ] ) ? 'term_id' : 'slug',
					'terms'    => $args[ $key ],
				);
			}
		}
		if ( array() !== $tax ) {
			$query['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filtering a list screen.
		}

		$wp_query = new \WP_Query( $query );
		$items    = array();
		foreach ( $wp_query->posts as $post ) {
			if ( $post instanceof \WP_Post ) {
				$items[] = Course::from_post( $post );
			}
		}
		return array(
			'items' => $items,
			'total' => (int) $wp_query->found_posts,
		);
	}

	/**
	 * Create a course.
	 *
	 * @param array<string, mixed> $data title, status, excerpt, content, author, settings, categories, level, tags.
	 * @return Course|\WP_Error
	 */
	public function create( array $data ) {
		$title = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
		if ( '' === $title ) {
			return new \WP_Error( 'publms_title_required', __( 'A course needs a title.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$id = wp_insert_post(
			array(
				'post_type'    => PostTypes::COURSE,
				'post_title'   => $title,
				'post_status'  => $this->status( (string) ( $data['status'] ?? 'draft' ) ),
				'post_excerpt' => sanitize_textarea_field( (string) ( $data['excerpt'] ?? '' ) ),
				'post_content' => isset( $data['content'] ) ? wp_kses_post( (string) $data['content'] ) : '',
				'post_author'  => (int) ( $data['author'] ?? get_current_user_id() ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$id = (int) $id;
		update_post_meta( $id, Meta::CURRICULUM_VERSION, 1 );
		$this->apply( $id, $data );
		$course = $this->find( $id );

		/**
		 * Fires after a course is created.
		 *
		 * @since 0.2.0
		 * @param Course $course The course.
		 */
		do_action( 'publms_course_created', $course );
		return $course;
	}

	/**
	 * Update a course's fields, settings and terms. Null fields are left alone.
	 *
	 * @param int                  $id   Post id.
	 * @param array<string, mixed> $data As create().
	 * @return Course|\WP_Error
	 */
	public function update( int $id, array $data ) {
		$course = $this->find( $id );
		if ( null === $course ) {
			return new \WP_Error( 'publms_not_found', __( 'Course not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$post = array( 'ID' => $id );
		if ( isset( $data['title'] ) ) {
			$title = sanitize_text_field( (string) $data['title'] );
			if ( '' === $title ) {
				return new \WP_Error( 'publms_title_required', __( 'A course needs a title.', 'wpinterface-lms' ), array( 'status' => 400 ) );
			}
			$post['post_title'] = $title;
		}
		if ( isset( $data['status'] ) ) {
			$post['post_status'] = $this->status( (string) $data['status'] );
		}
		if ( isset( $data['excerpt'] ) ) {
			$post['post_excerpt'] = sanitize_textarea_field( (string) $data['excerpt'] );
		}
		if ( isset( $data['content'] ) ) {
			$post['post_content'] = wp_kses_post( (string) $data['content'] );
		}
		if ( isset( $data['author'] ) ) {
			$post['post_author'] = (int) $data['author'];
		}
		if ( count( $post ) > 1 ) {
			$result = wp_update_post( $post, true );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		$this->apply( $id, $data );
		$course = $this->find( $id );

		/**
		 * Fires after a course is updated.
		 *
		 * @since 0.2.0
		 * @param Course $course The course.
		 */
		do_action( 'publms_course_updated', $course );
		return $course;
	}

	/**
	 * Trash a course and its curriculum (sections, lessons, quizzes, assignments), or delete
	 * them for good.
	 *
	 * @param int  $id    Post id.
	 * @param bool $force Delete permanently.
	 */
	public function delete( int $id, bool $force = false ): bool {
		if ( null === $this->find( $id ) && ! ( $force && PostTypes::COURSE === get_post_type( $id ) ) ) {
			return false;
		}
		foreach ( $this->children( $id ) as $child ) {
			$force ? wp_delete_post( $child, true ) : wp_trash_post( $child );
		}
		$result = $force ? wp_delete_post( $id, true ) : wp_trash_post( $id );

		/**
		 * Fires after a course is trashed or deleted.
		 *
		 * @since 0.2.0
		 * @param int  $id    Course id.
		 * @param bool $force Whether it was deleted permanently.
		 */
		do_action( 'publms_course_deleted', $id, $force );
		return false !== $result && null !== $result;
	}

	/**
	 * Ids of every section and item of a course, any status.
	 *
	 * @param int $course_id Course id.
	 * @return list<int>
	 */
	public function children( int $course_id ): array {
		$query = new \WP_Query(
			array(
				'post_type'      => array( PostTypes::SECTION, PostTypes::LESSON, PostTypes::QUIZ, PostTypes::ASSIGNMENT ),
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => Meta::COURSE_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed by WordPress; one query per course.
				'meta_value'     => $course_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				'no_found_rows'  => true,
			)
		);
		return array_map( 'intval', $query->posts );
	}

	/**
	 * Counts per status, for the list screen.
	 *
	 * @return array<string, int>
	 */
	public function counts(): array {
		$counts = (array) wp_count_posts( PostTypes::COURSE );
		$out    = array();
		foreach ( array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ) as $status ) {
			$out[ $status ] = (int) ( $counts[ $status ] ?? 0 );
		}
		return $out;
	}

	/**
	 * Save settings and terms from a data array.
	 *
	 * @param int                  $id   Post id.
	 * @param array<string, mixed> $data Data.
	 */
	private function apply( int $id, array $data ): void {
		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			Meta::save_settings( $id, $data['settings'] );
		}
		foreach ( array(
			'categories' => Taxonomies::CATEGORY,
			'level'      => Taxonomies::LEVEL,
			'tags'       => Taxonomies::TAG,
		) as $key => $taxonomy ) {
			if ( ! isset( $data[ $key ] ) ) {
				continue;
			}
			$terms = is_array( $data[ $key ] ) ? $data[ $key ] : array( $data[ $key ] );
			$terms = array_values( array_filter( array_map( static fn( $term ) => is_numeric( $term ) ? (int) $term : sanitize_text_field( (string) $term ), $terms ) ) );
			wp_set_object_terms( $id, $terms, $taxonomy );
		}
	}

	/**
	 * A valid status.
	 *
	 * @param string $status Status.
	 */
	private function status( string $status ): string {
		return in_array( $status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) ? $status : 'draft';
	}
}
