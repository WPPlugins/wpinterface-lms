<?php
/**
 * The plugin's taxonomies.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Course categories (hierarchical), tags and levels (beginner, intermediate, advanced; a flat
 * taxonomy so sites can add their own).
 */
final class Taxonomies {

	public const CATEGORY = 'publms_category';
	public const TAG      = 'publms_tag';
	public const LEVEL    = 'publms_level';

	/**
	 * Every taxonomy.
	 *
	 * @return list<string>
	 */
	public static function all(): array {
		return array( self::CATEGORY, self::TAG, self::LEVEL );
	}

	/**
	 * Register the taxonomies. Hooked to init, after the post types.
	 */
	public function register(): void {
		$manage = 'publms_manage_courses';

		register_taxonomy(
			self::CATEGORY,
			array( PostTypes::COURSE ),
			array(
				'labels'            => array(
					'name'          => __( 'Course Categories', 'wpinterface-lms' ),
					'singular_name' => __( 'Course Category', 'wpinterface-lms' ),
					'menu_name'     => __( 'Categories', 'wpinterface-lms' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rest_base'         => 'publms-categories',
				'rewrite'           => array(
					'slug'         => 'course-category',
					'with_front'   => false,
					'hierarchical' => true,
				),
				'capabilities'      => array(
					'manage_terms' => $manage,
					'edit_terms'   => $manage,
					'delete_terms' => $manage,
					'assign_terms' => 'edit_publms_courses',
				),
			)
		);

		register_taxonomy(
			self::TAG,
			array( PostTypes::COURSE ),
			array(
				'labels'            => array(
					'name'          => __( 'Course Tags', 'wpinterface-lms' ),
					'singular_name' => __( 'Course Tag', 'wpinterface-lms' ),
					'menu_name'     => __( 'Tags', 'wpinterface-lms' ),
				),
				'hierarchical'      => false,
				'public'            => true,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rest_base'         => 'publms-tags',
				'rewrite'           => array(
					'slug'       => 'course-tag',
					'with_front' => false,
				),
				'capabilities'      => array(
					'manage_terms' => $manage,
					'edit_terms'   => $manage,
					'delete_terms' => $manage,
					'assign_terms' => 'edit_publms_courses',
				),
			)
		);

		register_taxonomy(
			self::LEVEL,
			array( PostTypes::COURSE ),
			array(
				'labels'            => array(
					'name'          => __( 'Levels', 'wpinterface-lms' ),
					'singular_name' => __( 'Level', 'wpinterface-lms' ),
					'menu_name'     => __( 'Levels', 'wpinterface-lms' ),
				),
				'hierarchical'      => false,
				'public'            => true,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rest_base'         => 'publms-levels',
				'rewrite'           => array(
					'slug'       => 'course-level',
					'with_front' => false,
				),
				'capabilities'      => array(
					'manage_terms' => $manage,
					'edit_terms'   => $manage,
					'delete_terms' => $manage,
					'assign_terms' => 'edit_publms_courses',
				),
			)
		);
	}

	/**
	 * Create the default levels when none exist. Runs from the setup wizard and `wp publms pages create`.
	 *
	 * @return int Terms created.
	 */
	public static function create_default_levels(): int {
		$created = 0;
		// Only on a site with no levels yet, so a level the owner deleted is not brought back.
		$existing = wp_count_terms(
			array(
				'taxonomy'   => self::LEVEL,
				'hide_empty' => false,
			)
		);
		if ( ! is_wp_error( $existing ) && (int) $existing > 0 ) {
			return 0;
		}
		foreach ( array(
			'beginner'     => __( 'Beginner', 'wpinterface-lms' ),
			'intermediate' => __( 'Intermediate', 'wpinterface-lms' ),
			'advanced'     => __( 'Advanced', 'wpinterface-lms' ),
		) as $slug => $name ) {
			if ( ! term_exists( $slug, self::LEVEL ) ) {
				$term = wp_insert_term( $name, self::LEVEL, array( 'slug' => $slug ) );
				if ( ! is_wp_error( $term ) ) {
					++$created;
				}
			}
		}
		return $created;
	}
}
