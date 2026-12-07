<?php
/**
 * The published posts of a small post type, without a query per page.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Some post types are few and are checked on every course page: subscription plans and bundles
 * (Pro) decide what the enroll card offers. Their published ids are kept in an autoloaded option,
 * which WordPress has already loaded, and forgotten whenever a post of that type changes, so a
 * course page asks the database only for the posts themselves, in one primed batch, and only
 * when there are any.
 */
final class PublishedIds {

	private const PREFIX = 'publms_published_';
	private const MAX    = 200;

	/**
	 * Tracked post types.
	 *
	 * @var array<string, true>
	 */
	private static array $types = array();

	/**
	 * Track a post type: its stored ids are forgotten when one of its posts changes.
	 *
	 * @param string $post_type Post type.
	 */
	public static function track( string $post_type ): void {
		if ( array() === self::$types ) {
			add_action( 'clean_post_cache', array( self::class, 'forget' ), 10, 2 );
		}
		self::$types[ $post_type ] = true;
	}

	/**
	 * The published ids of a tracked post type, in order, with their posts and meta loaded.
	 *
	 * @param string $post_type Post type.
	 * @param string $orderby   Order, as for WP_Query (for example "menu_order title").
	 * @return list<int>
	 */
	public static function get( string $post_type, string $orderby ): array {
		$name = self::PREFIX . $post_type;
		$ids  = get_option( $name, null );
		if ( ! is_array( $ids ) ) {
			$ids = array_map(
				'intval',
				get_posts(
					array(
						'post_type'      => $post_type,
						'post_status'    => 'publish',
						'posts_per_page' => self::MAX, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Small post types; ids only.
						'orderby'        => $orderby,
						'order'          => 'ASC',
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				)
			);
			update_option( $name, $ids, true );
		}
		$ids = array_values( array_map( 'intval', $ids ) );
		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}
		return $ids;
	}

	/**
	 * Forget a type's ids when one of its posts is saved, trashed or deleted.
	 *
	 * @param int           $post_id Post id.
	 * @param \WP_Post|null $post    Post.
	 */
	public static function forget( $post_id, $post = null ): void {
		$type = $post instanceof \WP_Post ? $post->post_type : (string) get_post_type( (int) $post_id );
		if ( isset( self::$types[ $type ] ) ) {
			delete_option( self::PREFIX . $type );
		}
	}
}
