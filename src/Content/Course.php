<?php
/**
 * A course.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Read model of a course post: what lists, the builder and the REST API need, in one object.
 */
final class Course {

	/**
	 * Constructor.
	 *
	 * @param int                  $id       Post id.
	 * @param string               $title    Title.
	 * @param string               $slug     Slug.
	 * @param string               $status   Post status.
	 * @param string               $excerpt  Excerpt.
	 * @param int                  $author   Author user id.
	 * @param int                  $image_id Featured image id.
	 * @param string               $modified Last modified (GMT, MySQL format).
	 * @param int                  $version  Curriculum version.
	 * @param array<string, mixed> $settings Settings (Meta::COURSE_SETTINGS).
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $title,
		public readonly string $slug,
		public readonly string $status,
		public readonly string $excerpt,
		public readonly int $author,
		public readonly int $image_id,
		public readonly string $modified,
		public readonly int $version,
		public readonly array $settings
	) {
	}

	/**
	 * Build from a post.
	 *
	 * @param \WP_Post $post Course post.
	 */
	public static function from_post( \WP_Post $post ): self {
		return new self(
			(int) $post->ID,
			(string) $post->post_title,
			(string) $post->post_name,
			(string) $post->post_status,
			(string) $post->post_excerpt,
			(int) $post->post_author,
			(int) get_post_thumbnail_id( $post ),
			'0000-00-00 00:00:00' === $post->post_modified_gmt ? get_gmt_from_date( (string) $post->post_modified ) : (string) $post->post_modified_gmt,
			max( 1, (int) get_post_meta( $post->ID, Meta::CURRICULUM_VERSION, true ) ),
			Meta::settings( (int) $post->ID )
		);
	}

	/**
	 * As the REST API and the builder see it.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'        => $this->id,
			'title'     => $this->title,
			'slug'      => $this->slug,
			'status'    => $this->status,
			'excerpt'   => $this->excerpt,
			'author'    => $this->author,
			'image_id'  => $this->image_id,
			'image_url' => $this->image_id > 0 ? (string) wp_get_attachment_image_url( $this->image_id, 'medium' ) : '',
			'modified'  => $this->modified,
			'version'   => $this->version,
			'settings'  => $this->settings,
			'link'      => (string) get_permalink( $this->id ),
			'edit_link' => (string) get_edit_post_link( $this->id, 'raw' ),
		);
	}
}
