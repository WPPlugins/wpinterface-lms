<?php
/**
 * The content bank.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content\Library;

use PublicLMS\Content\Curriculum;
use PublicLMS\Content\ItemType;
use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Content\Questions\QuestionRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Reusable lessons, quizzes and assignments (plan B9): items that belong to no course
 * (_publms_course_id 0) and carry _publms_bank. Adding one to a course copies it, so each
 * course keeps its own text and progress; saving a course item to the bank copies it back.
 */
final class ContentBank {

	public const META = '_publms_bank';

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
	 * Bank items.
	 *
	 * @param string $search Search text.
	 * @return list<array{id: int, type: string, title: string, modified: string}>
	 */
	public function all( string $search = '' ): array {
		$query = new \WP_Query(
			array(
				'post_type'      => PostTypes::items(),
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- The bank is small and listed once in the builder.
				'orderby'        => 'title',
				'order'          => 'ASC',
				's'              => $search,
				'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bank lookups only.
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				'no_found_rows'  => true,
			)
		);
		$items = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$type = ItemType::from_post_type( (string) $post->post_type );
			if ( null === $type ) {
				continue;
			}
			$items[] = array(
				'id'       => (int) $post->ID,
				'type'     => $type->value,
				'title'    => (string) $post->post_title,
				'modified' => (string) $post->post_modified_gmt,
			);
		}
		return $items;
	}

	/**
	 * Copy a course item into the bank.
	 *
	 * @param int $item_id Item id.
	 * @return int|\WP_Error The bank copy.
	 */
	public function save( int $item_id ) {
		$post = get_post( $item_id );
		if ( null === $post || null === ItemType::from_post_type( (string) $post->post_type ) ) {
			return new \WP_Error( 'publms_not_found', __( 'Item not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$copy = $this->copy( $post, 0, 0, array( self::META => 1 ) );
		return $copy;
	}

	/**
	 * Copy a bank item into a course section.
	 *
	 * @param int      $bank_item_id Bank item id.
	 * @param int      $course_id    Course id.
	 * @param int      $section_id   Section id.
	 * @param int|null $position     Position; null appends.
	 * @return int|\WP_Error The course copy.
	 */
	public function insert( int $bank_item_id, int $course_id, int $section_id, ?int $position = null ) {
		$post = get_post( $bank_item_id );
		if ( null === $post || ! get_post_meta( $bank_item_id, self::META, true ) ) {
			return new \WP_Error( 'publms_not_found', __( 'Bank item not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		if ( $section_id > 0 && (int) get_post_meta( $section_id, Meta::COURSE_ID, true ) !== $course_id ) {
			return new \WP_Error( 'publms_section_mismatch', __( 'That section belongs to another course.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$copy = $this->copy( $post, $course_id, $section_id, array() );
		if ( is_wp_error( $copy ) ) {
			return $copy;
		}
		$type = ItemType::from_post_type( (string) $post->post_type ) ?? ItemType::Lesson;
		unset( $type, $position );
		$this->curriculum->changed( $course_id );
		return $copy;
	}

	/**
	 * Copy an item post with its settings, meta and questions.
	 *
	 * @param \WP_Post             $post       Source.
	 * @param int                  $course_id  Target course (0 for the bank).
	 * @param int                  $section_id Target section (0 for the bank).
	 * @param array<string, mixed> $meta       Extra meta.
	 * @return int|\WP_Error
	 */
	private function copy( \WP_Post $post, int $course_id, int $section_id, array $meta ) {
		$id = Curriculum::quietly(
			static fn() => wp_insert_post(
				array(
					'post_type'    => $post->post_type,
					'post_title'   => $post->post_title,
					'post_content' => $post->post_content,
					'post_excerpt' => $post->post_excerpt,
					'post_status'  => 'publish',
					'post_author'  => get_current_user_id(),
					'post_parent'  => $course_id,
					'menu_order'   => PHP_INT_MAX >> 1,
					'meta_input'   => array_merge(
						array(
							Meta::COURSE_ID  => $course_id,
							Meta::SECTION_ID => $section_id,
							Meta::PREVIEW    => (bool) get_post_meta( $post->ID, Meta::PREVIEW, true ),
						),
						$meta
					),
				),
				true
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$id  = (int) $id;
		$key = Meta::settings_key( (string) $post->post_type );
		if ( '' !== $key ) {
			$settings = get_post_meta( $post->ID, $key, true );
			if ( is_array( $settings ) ) {
				update_post_meta( $id, $key, $settings );
			}
		}
		if ( 0 === $course_id ) {
			delete_post_meta( $id, Meta::SECTION_ID );
		}
		if ( PostTypes::QUIZ === $post->post_type ) {
			$this->questions->copy_quiz( (int) $post->ID, $id );
		}
		return $id;
	}
}
