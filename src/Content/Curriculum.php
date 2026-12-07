<?php
/**
 * The curriculum of a course.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Sections and their items, in order. The source of truth is the posts (section and item
 * posts carry _publms_course_id, _publms_section_id and menu_order); every change rebuilds
 * the materialised copy in the course's _publms_curriculum meta, which the learning area and
 * the course page read in one query, and bumps _publms_curriculum_version, which the builder
 * sends back so two people editing at once never overwrite each other (plan Section 5.4).
 */
final class Curriculum {

	/**
	 * While true, save_post hooks do not record a change: the builder's own operations call
	 * changed() once at the end.
	 *
	 * @var bool
	 */
	public static bool $silent = false;

	/**
	 * Run a callback with the save hooks quiet.
	 *
	 * @template T
	 * @param callable(): T $callback Callback.
	 * @return T
	 */
	public static function quietly( callable $callback ) {
		$was          = self::$silent;
		self::$silent = true;
		try {
			return $callback();
		} finally {
			self::$silent = $was;
		}
	}

	/**
	 * The tree, from the posts.
	 *
	 * @param int $course_id Course id.
	 * @return array{version: int, sections: list<array{id: int, title: string, items: list<array{id: int, type: string, title: string, status: string, preview: bool, order: int, url: string}>}>, links: string}
	 */
	public function tree( int $course_id ): array {
		$query = new \WP_Query(
			array(
				'post_type'      => array( PostTypes::SECTION, PostTypes::LESSON, PostTypes::QUIZ, PostTypes::ASSIGNMENT ),
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'meta_key'       => Meta::COURSE_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One query per course.
				'meta_value'     => $course_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				'no_found_rows'  => true,
			)
		);
		$posts = array_filter( $query->posts, static fn( $post ): bool => $post instanceof \WP_Post );
		update_postmeta_cache( array_map( static fn( \WP_Post $post ): int => (int) $post->ID, $posts ) );

		$sections = array();
		$items    = array();
		foreach ( $posts as $post ) {
			if ( PostTypes::SECTION === $post->post_type ) {
				$sections[ (int) $post->ID ] = array(
					'id'    => (int) $post->ID,
					'title' => (string) $post->post_title,
					'order' => (int) $post->menu_order,
					'items' => array(),
				);
				continue;
			}
			$type = ItemType::from_post_type( (string) $post->post_type );
			if ( null === $type ) {
				continue;
			}
			$section_id             = (int) get_post_meta( $post->ID, Meta::SECTION_ID, true );
			$items[ $section_id ][] = array(
				'id'      => (int) $post->ID,
				'type'    => $type->value,
				'title'   => (string) $post->post_title,
				'status'  => (string) $post->post_status,
				'preview' => (bool) get_post_meta( $post->ID, Meta::PREVIEW, true ),
				'order'   => (int) $post->menu_order,
				'url'     => (string) get_permalink( $post ),
				// A lesson's length, shown in the course's curriculum (0: not given).
				'minutes' => ItemType::Lesson === $type ? (int) ( Meta::settings( (int) $post->ID )['duration_minutes'] ?? 0 ) : 0,
			);
		}//end foreach
		foreach ( $sections as $id => $section ) {
			$sections[ $id ]['items'] = $items[ $id ] ?? array();
		}
		// Items whose section is gone (deleted outside the builder) go to a trailing section so
		// nothing disappears; saving the curriculum adopts them.
		if ( isset( $items[0] ) || array() !== array_diff_key( $items, $sections, array( 0 => true ) ) ) {
			$orphans = array();
			foreach ( $items as $section_id => $list ) {
				if ( ! isset( $sections[ $section_id ] ) ) {
					$orphans = array_merge( $orphans, $list );
				}
			}
			if ( array() !== $orphans ) {
				$sections[0] = array(
					'id'    => 0,
					'title' => __( 'Unsorted', 'wpinterface-lms' ),
					'order' => PHP_INT_MAX,
					'items' => $orphans,
				);
			}
		}
		usort( $sections, static fn( array $a, array $b ): int => $a['order'] <=> $b['order'] ?: $a['id'] <=> $b['id'] );
		foreach ( $sections as &$section ) {
			unset( $section['order'] );
		}
		unset( $section );

		return array(
			'version'  => $this->version( $course_id ),
			'links'    => self::links(),
			'sections' => $sections,
		);
	}

	/**
	 * What item links depend on besides the items themselves: the site address, the permalink
	 * structure and the item types' URL bases. The stored tree keeps its links only while this
	 * stays the same.
	 */
	public static function links(): string {
		$bases = array();
		foreach ( PostTypes::items() as $type ) {
			$object  = get_post_type_object( $type );
			$bases[] = null !== $object && is_array( $object->rewrite ) ? (string) ( $object->rewrite['slug'] ?? '' ) : '';
		}
		// The tree's format is part of the key: a stored tree from before a format change (2:
		// lessons' minutes, 1.0.0) is rebuilt once.
		return md5( home_url( '/' ) . '|' . (string) get_option( 'permalink_structure' ) . '|' . implode( ',', $bases ) . '|2' );
	}

	/**
	 * The materialised tree (one meta read), rebuilt when missing.
	 *
	 * @param int $course_id Course id.
	 * @return array{version: int, sections: list<array<string, mixed>>}
	 */
	public function cached( int $course_id ): array {
		$cached = get_post_meta( $course_id, Meta::CURRICULUM, true );
		if ( is_array( $cached ) && isset( $cached['version'], $cached['sections'] ) && (int) $cached['version'] === $this->version( $course_id ) && self::links() === ( $cached['links'] ?? '' ) ) {
			return $cached;
		}
		return $this->rebuild( $course_id );
	}

	/**
	 * Rebuild the materialised tree.
	 *
	 * @param int $course_id Course id.
	 * @return array{version: int, sections: list<array<string, mixed>>}
	 */
	public function rebuild( int $course_id ): array {
		$tree = $this->tree( $course_id );
		update_post_meta( $course_id, Meta::CURRICULUM, $tree );
		return $tree;
	}

	/**
	 * Current version (1 for a course that never changed).
	 *
	 * @param int $course_id Course id.
	 */
	public function version( int $course_id ): int {
		return max( 1, (int) get_post_meta( $course_id, Meta::CURRICULUM_VERSION, true ) );
	}

	/**
	 * Record a change: bump the version, rebuild the copy, touch the course's modified date.
	 *
	 * @param int $course_id Course id.
	 * @return int New version.
	 */
	public function changed( int $course_id ): int {
		$version = $this->version( $course_id ) + 1;
		update_post_meta( $course_id, Meta::CURRICULUM_VERSION, $version );
		$this->rebuild( $course_id );
		self::quietly(
			static fn() => wp_update_post(
				array(
					'ID'                => $course_id,
					'post_modified'     => current_time( 'mysql' ),
					'post_modified_gmt' => current_time( 'mysql', true ),
				)
			)
		);

		/**
		 * Fires after a course's curriculum changed.
		 *
		 * @since 0.2.0
		 * @param int $course_id Course id.
		 * @param int $version   New curriculum version.
		 */
		do_action( 'publms_curriculum_changed', $course_id, $version );
		return $version;
	}

	/**
	 * Whether a version the builder holds is current.
	 *
	 * @param int $course_id Course id.
	 * @param int $version   Version the client holds (0 skips the check).
	 */
	public function is_current( int $course_id, int $version ): bool {
		return 0 === $version || $version === $this->version( $course_id );
	}

	/**
	 * Create a section at the end (or at a position).
	 *
	 * @param int      $course_id Course id.
	 * @param string   $title     Title.
	 * @param int|null $position  0-based position; null appends.
	 * @return int|\WP_Error Section id.
	 */
	public function create_section( int $course_id, string $title, ?int $position = null ) {
		$title = sanitize_text_field( $title );
		$id    = self::quietly(
			static fn() => wp_insert_post(
				array(
					'post_type'   => PostTypes::SECTION,
					'post_status' => 'publish',
					'post_title'  => '' === $title ? __( 'New section', 'wpinterface-lms' ) : $title,
					'post_parent' => $course_id,
					'post_author' => get_current_user_id(),
					'menu_order'  => PHP_INT_MAX >> 1,
					'meta_input'  => array( Meta::COURSE_ID => $course_id ),
				),
				true
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$this->place_section( $course_id, (int) $id, $position );
		$this->changed( $course_id );
		return (int) $id;
	}

	/**
	 * Create an item in a section.
	 *
	 * @param int                  $course_id  Course id.
	 * @param int                  $section_id Section id.
	 * @param ItemType             $type       Item type.
	 * @param string               $title      Title.
	 * @param int|null             $position   0-based position in the section; null appends.
	 * @param array<string, mixed> $extra      content, status, preview, settings.
	 * @return int|\WP_Error Item id.
	 */
	public function create_item( int $course_id, int $section_id, ItemType $type, string $title, ?int $position = null, array $extra = array() ) {
		if ( $section_id > 0 && (int) get_post_meta( $section_id, Meta::COURSE_ID, true ) !== $course_id ) {
			return new \WP_Error( 'publms_section_mismatch', __( 'That section belongs to another course.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$title = sanitize_text_field( $title );
		$id    = self::quietly(
			static fn() => wp_insert_post(
				array(
					'post_type'    => $type->post_type(),
					'post_status'  => in_array( $extra['status'] ?? '', array( 'publish', 'draft' ), true ) ? $extra['status'] : 'publish',
					'post_title'   => '' === $title ? $type->label() : $title,
					'post_content' => isset( $extra['content'] ) ? self::content( (string) $extra['content'] ) : '',
					'post_parent'  => $course_id,
					'post_author'  => get_current_user_id(),
					'menu_order'   => PHP_INT_MAX >> 1,
					'meta_input'   => array(
						Meta::COURSE_ID  => $course_id,
						Meta::SECTION_ID => $section_id,
						Meta::PREVIEW    => ! empty( $extra['preview'] ),
					),
				),
				true
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( isset( $extra['settings'] ) && is_array( $extra['settings'] ) ) {
			Meta::save_settings( (int) $id, $extra['settings'] );
		}
		$this->place_item( $course_id, $section_id, (int) $id, $position );
		$this->changed( $course_id );
		return (int) $id;
	}

	/**
	 * Update an item's or section's title, status, preview flag and settings.
	 *
	 * @param int                  $course_id Course id.
	 * @param int                  $post_id   Section or item id.
	 * @param array<string, mixed> $data      title, status, preview, content, settings.
	 * @return true|\WP_Error
	 */
	public function update_post( int $course_id, int $post_id, array $data ) {
		if ( ! $this->belongs( $course_id, $post_id ) ) {
			return new \WP_Error( 'publms_not_found', __( 'Not part of this course.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$post = array( 'ID' => $post_id );
		if ( isset( $data['title'] ) ) {
			$post['post_title'] = sanitize_text_field( (string) $data['title'] );
		}
		if ( isset( $data['status'] ) && in_array( $data['status'], array( 'publish', 'draft' ), true ) ) {
			$post['post_status'] = $data['status'];
		}
		if ( isset( $data['content'] ) ) {
			$post['post_content'] = self::content( (string) $data['content'] );
		}
		if ( count( $post ) > 1 ) {
			$result = self::quietly( static fn() => wp_update_post( $post, true ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		if ( isset( $data['preview'] ) ) {
			update_post_meta( $post_id, Meta::PREVIEW, ! empty( $data['preview'] ) );
		}
		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			Meta::save_settings( $post_id, $data['settings'] );
		}
		$this->changed( $course_id );
		return true;
	}

	/**
	 * Remove a section (its items move to the previous section, or are trashed with it) or an
	 * item (trashed).
	 *
	 * @param int  $course_id   Course id.
	 * @param int  $post_id     Section or item id.
	 * @param bool $with_items  For a section: trash its items too instead of moving them.
	 * @return true|\WP_Error
	 */
	public function remove( int $course_id, int $post_id, bool $with_items = false ) {
		if ( ! $this->belongs( $course_id, $post_id ) ) {
			return new \WP_Error( 'publms_not_found', __( 'Not part of this course.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		if ( PostTypes::SECTION === get_post_type( $post_id ) ) {
			$tree     = $this->tree( $course_id );
			$previous = 0;
			$items    = array();
			foreach ( $tree['sections'] as $section ) {
				if ( $section['id'] === $post_id ) {
					$items = $section['items'];
					break;
				}
				$previous = $section['id'];
			}
			self::quietly(
				static function () use ( $items, $with_items, $previous, $post_id ): void {
					foreach ( $items as $item ) {
						if ( $with_items || 0 === $previous ) {
							wp_trash_post( $item['id'] );
						} else {
							update_post_meta( $item['id'], Meta::SECTION_ID, $previous );
						}
					}
					wp_delete_post( $post_id, true );
				}
			);
		} else {
			self::quietly( static fn() => wp_trash_post( $post_id ) );
		}//end if
		$this->changed( $course_id );
		return true;
	}

	/**
	 * Apply an order sent by the builder: sections in order, each with its items in order.
	 * Items may move between sections. Posts not in the order keep their place.
	 *
	 * @param int                                     $course_id Course id.
	 * @param list<array{id: int, items?: list<int>}> $order     Sections with item ids.
	 * @return true|\WP_Error
	 */
	public function reorder( int $course_id, array $order ) {
		$known = array_fill_keys( $this->ids( $course_id ), true );
		$s     = 0;
		foreach ( $order as $section ) {
			$section_id = (int) ( $section['id'] ?? 0 );
			if ( $section_id > 0 ) {
				if ( ! isset( $known[ $section_id ] ) || PostTypes::SECTION !== get_post_type( $section_id ) ) {
					return new \WP_Error( 'publms_bad_order', __( 'The order names a section that is not in this course.', 'wpinterface-lms' ), array( 'status' => 400 ) );
				}
				$this->set_order( $section_id, ++$s );
			}
			$i = 0;
			foreach ( (array) ( $section['items'] ?? array() ) as $item_id ) {
				$item_id = (int) $item_id;
				if ( ! isset( $known[ $item_id ] ) || null === ItemType::from_post_type( (string) get_post_type( $item_id ) ) ) {
					return new \WP_Error( 'publms_bad_order', __( 'The order names an item that is not in this course.', 'wpinterface-lms' ), array( 'status' => 400 ) );
				}
				if ( (int) get_post_meta( $item_id, Meta::SECTION_ID, true ) !== $section_id ) {
					update_post_meta( $item_id, Meta::SECTION_ID, $section_id );
				}
				$this->set_order( $item_id, ++$i );
			}
		}
		$this->changed( $course_id );
		return true;
	}

	/**
	 * Whether a post is a section or item of the course.
	 *
	 * @param int $course_id Course id.
	 * @param int $post_id   Post id.
	 */
	public function belongs( int $course_id, int $post_id ): bool {
		$type = get_post_type( $post_id );
		return is_string( $type )
			&& ( PostTypes::SECTION === $type || null !== ItemType::from_post_type( $type ) )
			&& (int) get_post_meta( $post_id, Meta::COURSE_ID, true ) === $course_id
			&& 'trash' !== get_post_status( $post_id );
	}

	/**
	 * Lesson HTML as WordPress would keep it for the current user: unchanged for those allowed
	 * unfiltered HTML (embeds survive an import or a migration), filtered for everyone else.
	 *
	 * @param string $html HTML.
	 */
	private static function content( string $html ): string {
		return current_user_can( 'unfiltered_html' ) ? $html : wp_kses_post( $html );
	}

	/**
	 * Ids of every live section and item.
	 *
	 * @param int $course_id Course id.
	 * @return list<int>
	 */
	public function ids( int $course_id ): array {
		$ids = array();
		foreach ( $this->tree( $course_id )['sections'] as $section ) {
			if ( $section['id'] > 0 ) {
				$ids[] = $section['id'];
			}
			foreach ( $section['items'] as $item ) {
				$ids[] = $item['id'];
			}
		}
		return $ids;
	}

	/**
	 * Counts for lists and the course page.
	 *
	 * @param int $course_id Course id.
	 * @return array{sections: int, lessons: int, quizzes: int, assignments: int, items: int}
	 */
	public function counts( int $course_id ): array {
		$counts = array(
			'sections'    => 0,
			'lessons'     => 0,
			'quizzes'     => 0,
			'assignments' => 0,
			'items'       => 0,
		);
		foreach ( $this->cached( $course_id )['sections'] as $section ) {
			if ( (int) $section['id'] > 0 ) {
				++$counts['sections'];
			}
			foreach ( $section['items'] as $item ) {
				++$counts['items'];
				$key = $item['type'] . ( 'quiz' === $item['type'] ? 'zes' : 's' );
				if ( isset( $counts[ $key ] ) ) {
					++$counts[ $key ];
				}
			}
		}
		return $counts;
	}

	/**
	 * Put a section at a position among the course's sections.
	 *
	 * @param int      $course_id  Course id.
	 * @param int      $section_id Section id.
	 * @param int|null $position   0-based position; null appends.
	 */
	private function place_section( int $course_id, int $section_id, ?int $position ): void {
		$ids = array();
		foreach ( $this->tree( $course_id )['sections'] as $section ) {
			if ( $section['id'] > 0 && $section['id'] !== $section_id ) {
				$ids[] = $section['id'];
			}
		}
		array_splice( $ids, null === $position ? count( $ids ) : max( 0, min( count( $ids ), $position ) ), 0, array( $section_id ) );
		foreach ( $ids as $i => $id ) {
			$this->set_order( $id, $i + 1 );
		}
	}

	/**
	 * Put an item at a position in its section.
	 *
	 * @param int      $course_id  Course id.
	 * @param int      $section_id Section id.
	 * @param int      $item_id    Item id.
	 * @param int|null $position   0-based position; null appends.
	 */
	private function place_item( int $course_id, int $section_id, int $item_id, ?int $position ): void {
		$ids = array();
		foreach ( $this->tree( $course_id )['sections'] as $section ) {
			if ( $section['id'] !== $section_id ) {
				continue;
			}
			foreach ( $section['items'] as $item ) {
				if ( $item['id'] !== $item_id ) {
					$ids[] = $item['id'];
				}
			}
		}
		array_splice( $ids, null === $position ? count( $ids ) : max( 0, min( count( $ids ), $position ) ), 0, array( $item_id ) );
		foreach ( $ids as $i => $id ) {
			$this->set_order( $id, $i + 1 );
		}
	}

	/**
	 * Set menu_order without touching the modified date or firing save hooks.
	 *
	 * @param int $post_id Post id.
	 * @param int $order   Order.
	 */
	private function set_order( int $post_id, int $order ): void {
		global $wpdb;
		if ( (int) get_post_field( 'menu_order', $post_id ) === $order ) {
			return;
		}
		$wpdb->update( $wpdb->posts, array( 'menu_order' => $order ), array( 'ID' => $post_id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Order only; the cache is cleared right after.
		clean_post_cache( $post_id );
	}
}
