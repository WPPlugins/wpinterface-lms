<?php
/**
 * Keeps locked content out of WordPress's own outputs.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Lessons, quizzes and assignments are in the core REST API (the block editor needs them) and
 * can appear in oEmbed and excerpts. The learning area decides access for its own pages; this
 * class applies the same AccessPolicy everywhere else, so a locked lesson's text cannot be read
 * through /wp/v2/publms-lessons, an embed or an excerpt.
 */
final class ContentGuard {

	/**
	 * Constructor.
	 *
	 * @param AccessPolicy $access Access.
	 */
	public function __construct( private readonly AccessPolicy $access ) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		foreach ( PostTypes::items() as $type ) {
			add_filter( 'rest_prepare_' . $type, array( $this, 'rest' ), 10, 2 );
		}
		// Sections and items of a course that is not published stay out of REST and the sitemap.
		foreach ( array_merge( PostTypes::items(), array( PostTypes::SECTION ) ) as $type ) {
			add_filter( 'rest_' . $type . '_query', array( $this, 'rest_query' ) );
		}
		add_filter( 'rest_request_before_callbacks', array( $this, 'rest_hidden' ), 10, 3 );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'sitemap_query' ), 10, 2 );
		add_filter( 'the_content', array( $this, 'content' ), 1 );
		add_filter( 'get_the_excerpt', array( $this, 'excerpt' ), 1, 2 );
		add_filter( 'oembed_response_data', array( $this, 'embed' ), 10, 2 );
	}

	/**
	 * Whether the current user may read an item's content.
	 *
	 * @param int $post_id Item.
	 */
	public function may_read( int $post_id ): bool {
		if ( ! in_array( get_post_type( $post_id ), PostTypes::items(), true ) ) {
			return true;
		}
		if ( current_user_can( 'edit_post', $post_id ) ) {
			return true;
		}
		return $this->access->can_access_item( get_current_user_id(), $post_id )->granted;
	}

	/**
	 * Courses that are not published (drafts, pending, scheduled, private).
	 *
	 * @param bool $for_user Leave out the ones the current user may edit.
	 * @return list<int>
	 */
	private static function unpublished_courses( bool $for_user ): array {
		$ids = get_posts(
			array(
				'post_type'      => PostTypes::COURSE,
				'post_status'    => array( 'draft', 'pending', 'private', 'future' ),
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);
		$ids = array_map( 'intval', $ids );
		if ( $for_user ) {
			$ids = array_filter( $ids, static fn( int $id ): bool => ! current_user_can( 'edit_post', $id ) );
		}
		return array_values( $ids );
	}

	/**
	 * Whether a section or item belongs to a course the current user may not see yet.
	 *
	 * @param int $post_id Section or item.
	 */
	public static function hidden( int $post_id ): bool {
		$course = (int) get_post_meta( $post_id, Meta::COURSE_ID, true );
		if ( $course <= 0 ) {
			$course = (int) wp_get_post_parent_id( $post_id );
		}
		return $course > 0 && 'publish' !== get_post_status( $course ) && ! current_user_can( 'edit_post', $course );
	}

	/**
	 * Core REST lists of sections and items leave out those of unpublished courses.
	 *
	 * @param mixed $args Query args.
	 * @return mixed The args.
	 */
	public function rest_query( $args ) {
		if ( ! is_array( $args ) ) {
			return $args;
		}
		$hidden = self::unpublished_courses( true );
		if ( array() !== $hidden ) {
			$args['post_parent__not_in'] = array_merge( (array) ( $args['post_parent__not_in'] ?? array() ), $hidden );
		}
		return $args;
	}

	/**
	 * A section or item of an unpublished course is not found over core REST
	 * (/wp/v2/publms-lessons/{id} and the like), before the route runs.
	 *
	 * @param mixed            $response Response so far.
	 * @param mixed            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed The response, or a 404 error.
	 */
	public function rest_hidden( $response, $handler, $request ) {
		if ( null !== $response || ! $request instanceof \WP_REST_Request ) {
			return $response;
		}
		$bases = array();
		foreach ( array_merge( PostTypes::items(), array( PostTypes::SECTION ) ) as $type ) {
			$object = get_post_type_object( $type );
			if ( null !== $object && is_string( $object->rest_base ) && '' !== $object->rest_base ) {
				$bases[] = preg_quote( $object->rest_base, '#' );
			}
		}
		if ( array() === $bases || 1 !== preg_match( '#^/wp/v2/(?:' . implode( '|', $bases ) . ')/(\d+)(?:/|\z)#', $request->get_route(), $match ) ) {
			return $response;
		}
		if ( self::hidden( (int) $match[1] ) ) {
			return new \WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		return $response;
	}

	/**
	 * The sitemap lists no sections or items of unpublished courses.
	 *
	 * @param mixed  $args      Query args.
	 * @param string $post_type Post type.
	 * @return mixed The args.
	 */
	public function sitemap_query( $args, $post_type = '' ) {
		if ( ! is_array( $args ) || ! in_array( $post_type, array_merge( PostTypes::items(), array( PostTypes::SECTION ) ), true ) ) {
			return $args;
		}
		$hidden = self::unpublished_courses( false );
		if ( array() !== $hidden ) {
			$args['post_parent__not_in'] = array_merge( (array) ( $args['post_parent__not_in'] ?? array() ), $hidden );
		}
		return $args;
	}

	/**
	 * Core REST responses: no content or excerpt without access.
	 *
	 * @param mixed $response Response.
	 * @param mixed $post     Item.
	 * @return mixed The response, without content when locked.
	 */
	public function rest( $response, $post ) {
		if ( ! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post || $this->may_read( (int) $post->ID ) ) {
			return $response;
		}
		$data = $response->get_data();
		foreach ( array( 'content', 'excerpt' ) as $field ) {
			if ( isset( $data[ $field ] ) && is_array( $data[ $field ] ) ) {
				$data[ $field ] = array(
					'rendered'  => '',
					'protected' => true,
				);
			}
		}
		// Registered meta is readable by anyone who can read the post; an item's settings hold its
		// video and meeting addresses and its downloads, which belong to those who may open it.
		$key = Meta::settings_key( (string) $post->post_type );
		if ( isset( $data['meta'] ) && is_array( $data['meta'] ) && '' !== $key ) {
			unset( $data['meta'][ $key ] );
		}
		$response->set_data( $data );
		return $response;
	}

	/**
	 * The content filter, for themes or plugins that print an item outside the learning area.
	 *
	 * @param mixed $content Content.
	 * @return mixed The content, or '' when locked.
	 */
	public function content( $content ) {
		$id = (int) get_the_ID();
		return $id > 0 && ! $this->may_read( $id ) ? '' : $content;
	}

	/**
	 * Excerpts of locked items are empty.
	 *
	 * @param mixed $excerpt Excerpt.
	 * @param mixed $post    Post.
	 * @return mixed The excerpt, or '' when locked.
	 */
	public function excerpt( $excerpt, $post = null ) {
		return $post instanceof \WP_Post && ! $this->may_read( (int) $post->ID ) ? '' : $excerpt;
	}

	/**
	 * Embeds of locked items carry only the title.
	 *
	 * @param mixed $data Response data.
	 * @param mixed $post Post.
	 * @return mixed The data, without the embed HTML when locked.
	 */
	public function embed( $data, $post ) {
		if ( is_array( $data ) && $post instanceof \WP_Post && ! $this->may_read( (int) $post->ID ) ) {
			unset( $data['html'] );
		}
		return $data;
	}
}
