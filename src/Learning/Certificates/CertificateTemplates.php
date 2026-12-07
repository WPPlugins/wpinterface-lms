<?php
/**
 * Saved certificate designs.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Certificates;

use PublicLMS\Content\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Designs are a private post type (name in the title, layout in meta) so they travel with
 * WordPress exports and backups. A course names its design in its settings; without one it uses
 * the Classic preset. Changing a course's design changes how its certificates look; what they
 * say (names, dates, code) was fixed when they were issued.
 */
final class CertificateTemplates {

	public const POST_TYPE = 'publms_certificate';
	public const META      = '_publms_layout';

	/**
	 * Register the post type. Hooked to init.
	 */
	public function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Certificate designs', 'wpinterface-lms' ),
					'singular_name' => __( 'Certificate design', 'wpinterface-lms' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'rewrite'         => false,
				'query_var'       => false,
				'can_export'      => true,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
			)
		);
	}

	/**
	 * Every saved design.
	 *
	 * @return list<array{id: int, name: string, layout: array<string, mixed>, modified: string}>
	 */
	public function all(): array {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		return array_map( array( $this, 'shape' ), $posts );
	}

	/**
	 * One design, or null.
	 *
	 * @param int $id Id.
	 * @return array{id: int, name: string, layout: array<string, mixed>, modified: string}|null
	 */
	public function get( int $id ): ?array {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post instanceof \WP_Post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status ? $this->shape( $post ) : null;
	}

	/**
	 * Create or update a design.
	 *
	 * @param int    $id     Design, or 0 for a new one.
	 * @param string $name   Name.
	 * @param mixed  $layout Layout.
	 * @return int|\WP_Error Id.
	 */
	public function save( int $id, string $name, $layout ) {
		$name = mb_substr( sanitize_text_field( $name ), 0, 200 );
		if ( '' === $name ) {
			return new \WP_Error( 'publms_name', __( 'Give the design a name.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		if ( $id > 0 && null === $this->get( $id ) ) {
			return new \WP_Error( 'publms_not_found', __( 'Design not found.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$saved = wp_insert_post(
			array(
				'ID'          => $id,
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $name,
			),
			true
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		update_post_meta( (int) $saved, self::META, CertificateLayout::clean( $layout ) );
		return (int) $saved;
	}

	/**
	 * Delete a design. Courses that used it fall back to the Classic preset.
	 *
	 * @param int $id Id.
	 */
	public function delete( int $id ): bool {
		return null !== $this->get( $id ) && false !== wp_delete_post( $id, true );
	}

	/**
	 * The design a course's certificates use.
	 *
	 * @param int $course_id Course.
	 * @return array<string, mixed> Layout.
	 */
	public function for_course( int $course_id ): array {
		$chosen = $this->get( (int) ( Meta::settings( $course_id )['certificate_template'] ?? 0 ) );
		return null !== $chosen ? $chosen['layout'] : CertificateLayout::presets()['classic']['layout'];
	}

	/**
	 * A design for callers.
	 *
	 * @param \WP_Post $post Post.
	 * @return array{id: int, name: string, layout: array<string, mixed>, modified: string}
	 */
	private function shape( \WP_Post $post ): array {
		return array(
			'id'       => $post->ID,
			'name'     => $post->post_title,
			'layout'   => CertificateLayout::clean( get_post_meta( $post->ID, self::META, true ) ),
			'modified' => (string) $post->post_modified_gmt,
		);
	}
}
