<?php
/**
 * The pages the plugin needs.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Pages the plugin renders into (plan Section 5.6): the student dashboard, the instructor
 * dashboard and certificate verification. Each is a page holding one block (with a shortcode
 * fallback), created by the setup wizard or `wp publms pages create`, and remembered in the
 * publms_pages option. The course archive is the post type's own archive.
 */
final class Pages {

	public const OPTION = 'publms_pages';

	public const DASHBOARD  = 'dashboard';
	public const INSTRUCTOR = 'instructor';
	public const VERIFY     = 'verify';
	public const CHECKOUT   = 'checkout';

	/**
	 * Every page: slug, default title and the block that fills it.
	 *
	 * @return array<string, array{title: string, slug: string, block: string, shortcode: string}>
	 */
	public static function definitions(): array {
		return array(
			self::DASHBOARD  => array(
				'title'     => __( 'My Learning', 'wpinterface-lms' ),
				'slug'      => 'my-learning',
				'block'     => 'wpinterface-lms/student-dashboard',
				'shortcode' => 'publms_dashboard',
			),
			self::INSTRUCTOR => array(
				'title'     => __( 'Instructor Dashboard', 'wpinterface-lms' ),
				'slug'      => 'instructor',
				'block'     => 'wpinterface-lms/instructor-dashboard',
				'shortcode' => 'publms_instructor_dashboard',
			),
			self::VERIFY     => array(
				'title'     => __( 'Verify Certificate', 'wpinterface-lms' ),
				'slug'      => 'verify-certificate',
				'block'     => 'wpinterface-lms/certificate-verify',
				'shortcode' => 'publms_verify_certificate',
			),
			// Cart, checkout and receipts in one page (ADR 0001). The slug avoids WooCommerce's.
			self::CHECKOUT   => array(
				'title'     => __( 'Checkout', 'wpinterface-lms' ),
				'slug'      => 'course-checkout',
				'block'     => 'wpinterface-lms/checkout',
				'shortcode' => 'publms_checkout',
			),
		);
	}

	/**
	 * Id of a page, or 0 when it is missing or no longer a published page.
	 *
	 * @param string $key One of the class constants.
	 */
	public function id( string $key ): int {
		$ids = AutoOption::get( self::OPTION, array() );
		$id  = is_array( $ids ) ? (int) ( $ids[ $key ] ?? 0 ) : 0;
		if ( $id <= 0 ) {
			return 0;
		}
		$post = get_post( $id );
		return null !== $post && 'page' === $post->post_type && 'trash' !== $post->post_status ? $id : 0;
	}

	/**
	 * URL of a page, or '' when it is missing.
	 *
	 * @param string $key One of the class constants.
	 */
	public function url( string $key ): string {
		$id = $this->id( $key );
		return $id > 0 ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Whether a post is one of the plugin's pages.
	 *
	 * @param int $post_id Post id.
	 */
	public function is_plugin_page( int $post_id ): bool {
		foreach ( array_keys( self::definitions() ) as $key ) {
			if ( $this->id( $key ) === $post_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Create the pages that are missing. Runs from the setup wizard and WP-CLI.
	 *
	 * @return array<string, int> Page ids by key, created or already there.
	 */
	public function create_missing(): array {
		$ids   = AutoOption::get( self::OPTION, array() );
		$ids   = is_array( $ids ) ? $ids : array();
		$saved = array();
		foreach ( self::definitions() as $key => $definition ) {
			$existing = $this->id( $key );
			if ( $existing > 0 ) {
				$saved[ $key ] = $existing;
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'post_title'     => $definition['title'],
					'post_name'      => $definition['slug'],
					'post_content'   => sprintf( '<!-- wp:%1$s /-->', $definition['block'] ),
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
				),
				true
			);
			if ( ! is_wp_error( $id ) && $id > 0 ) {
				update_post_meta( (int) $id, '_publms_page', $key );
				$saved[ $key ] = (int) $id;
			}
		}//end foreach
		update_option( self::OPTION, array_merge( $ids, $saved ), true );
		return $saved;
	}

	/**
	 * Point a key at an existing page.
	 *
	 * @param string $key     One of the class constants.
	 * @param int    $post_id Page id (0 to unset).
	 */
	public function assign( string $key, int $post_id ): void {
		$ids = AutoOption::get( self::OPTION, array() );
		$ids = is_array( $ids ) ? $ids : array();
		if ( $post_id > 0 ) {
			$ids[ $key ] = $post_id;
		} else {
			unset( $ids[ $key ] );
		}
		update_option( self::OPTION, $ids, true );
	}
}
