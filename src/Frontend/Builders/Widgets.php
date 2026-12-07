<?php
/**
 * The blocks as page-builder widgets.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend\Builders;

use PublicLMS\Content\PostTypes;
use PublicLMS\Content\Taxonomies;
use PublicLMS\Core\Terms;
use PublicLMS\Frontend\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Plan D5: one description of every block (its label, what it shows and its settings) that the
 * Elementor, Bricks and Divi adapters turn into their own widgets. A widget renders through the
 * block's own template, so a page looks the same whichever editor built it.
 *
 * Setting types: course (a course, or the current one), number, toggle, select (with options),
 * category and level (terms).
 */
final class Widgets {

	/**
	 * Constructor.
	 *
	 * @param Blocks $blocks Blocks.
	 */
	public function __construct( private readonly Blocks $blocks ) {
	}

	/**
	 * Every widget, keyed by block name.
	 *
	 * @return array<string, array{label: string, description: string, icon: string, course: bool, controls: array<string, array{type: string, label: string, default: mixed, options?: array<string, string>, min?: int, max?: int}>}>
	 */
	public static function all(): array {
		$course  = static fn(): array => array(
			'courseId' => array(
				'type'    => 'course',
				'label'   => Terms::label( Terms::COURSE ),
				'default' => 0,
			),
		);
		$widgets = array(
			'course-grid'          => array(
				'label'       => __( 'Course grid', 'wpinterface-lms' ),
				'description' => __( 'Courses as cards, from a query or the archive’s filters.', 'wpinterface-lms' ),
				'icon'        => 'grid',
				'controls'    => array(
					'perPage'      => array(
						'type'    => 'number',
						'label'   => __( 'Courses per page (0: the site’s setting)', 'wpinterface-lms' ),
						'default' => 0,
						'min'     => 0,
						'max'     => 48,
					),
					'orderby'      => array(
						'type'    => 'select',
						'label'   => __( 'Order', 'wpinterface-lms' ),
						'default' => 'date',
						'options' => array(
							'date'    => __( 'Newest', 'wpinterface-lms' ),
							'title'   => __( 'Title', 'wpinterface-lms' ),
							'popular' => __( 'Most students', 'wpinterface-lms' ),
							'rating'  => __( 'Highest rated', 'wpinterface-lms' ),
						),
					),
					'category'     => array(
						'type'    => 'category',
						'label'   => __( 'Category', 'wpinterface-lms' ),
						'default' => '',
					),
					'level'        => array(
						'type'    => 'level',
						'label'   => __( 'Level', 'wpinterface-lms' ),
						'default' => '',
					),
					'inheritQuery' => array(
						'type'    => 'toggle',
						'label'   => __( 'Follow the catalogue’s search and filters', 'wpinterface-lms' ),
						'default' => false,
					),
					'toolbar'      => array(
						'type'    => 'toggle',
						'label'   => __( 'Show the result count and sorting', 'wpinterface-lms' ),
						'default' => true,
					),
				),
			),
			'course-filters'       => array(
				'label'       => __( 'Course filters', 'wpinterface-lms' ),
				'description' => __( 'Search, category, level and rating filters for the course catalogue.', 'wpinterface-lms' ),
				'icon'        => 'filter',
				'controls'    => array(),
			),
			'course-hero'          => array(
				'label'       => __( 'Course header', 'wpinterface-lms' ),
				'description' => __( 'The top of a course page: category, title, summary, rating, instructor and picture or intro video.', 'wpinterface-lms' ),
				'icon'        => 'header',
				'controls'    => $course(),
			),
			'enroll-button'        => array(
				'label'       => __( 'Enroll card', 'wpinterface-lms' ),
				'description' => __( 'Enroll, continue learning or view the certificate, with what the course includes.', 'wpinterface-lms' ),
				'icon'        => 'button',
				'controls'    => $course() + array(
					'includes' => array(
						'type'    => 'toggle',
						'label'   => __( 'Show what the course includes', 'wpinterface-lms' ),
						'default' => true,
					),
				),
			),
			'course-curriculum'    => array(
				'label'       => __( 'Course curriculum', 'wpinterface-lms' ),
				'description' => __( 'The sections and lessons of a course, with free previews and the student’s progress.', 'wpinterface-lms' ),
				'icon'        => 'list',
				'controls'    => $course(),
			),
			'course-progress'      => array(
				'label'       => __( 'Course progress', 'wpinterface-lms' ),
				'description' => __( 'The student’s progress through the course. Hidden for visitors who are not enrolled.', 'wpinterface-lms' ),
				'icon'        => 'progress',
				'controls'    => $course(),
			),
			'course-meta'          => array(
				'label'       => __( 'Course details', 'wpinterface-lms' ),
				'description' => __( 'Rating, students, content, length, level and last update of a course.', 'wpinterface-lms' ),
				'icon'        => 'info',
				'controls'    => $course(),
			),
			'course-outcomes'      => array(
				'label'       => __( 'Course outcomes', 'wpinterface-lms' ),
				'description' => __( 'What students will learn, what they need first, and who the course is for.', 'wpinterface-lms' ),
				'icon'        => 'check',
				'controls'    => $course(),
			),
			'course-faq'           => array(
				'label'       => __( 'Course FAQ', 'wpinterface-lms' ),
				'description' => __( 'Questions and answers about a course, from its settings.', 'wpinterface-lms' ),
				'icon'        => 'help',
				'controls'    => $course(),
			),
			'course-instructors'   => array(
				'label'       => __( 'Course instructors', 'wpinterface-lms' ),
				'description' => __( 'The people who teach the course.', 'wpinterface-lms' ),
				'icon'        => 'people',
				'controls'    => $course(),
			),
			'course-reviews'       => array(
				'label'       => __( 'Course reviews', 'wpinterface-lms' ),
				'description' => __( 'Ratings and reviews of a course, with the review form for its students.', 'wpinterface-lms' ),
				'icon'        => 'star',
				'controls'    => $course() + array(
					'perPage' => array(
						'type'    => 'number',
						'label'   => __( 'Reviews per page', 'wpinterface-lms' ),
						'default' => 10,
						'min'     => 1,
						'max'     => 50,
					),
				),
			),
			'student-dashboard'    => array(
				'label'       => __( 'Student dashboard', 'wpinterface-lms' ),
				'description' => __( 'A student’s courses in progress, completed courses and certificates.', 'wpinterface-lms' ),
				'icon'        => 'person',
				'controls'    => array(),
			),
			'instructor-dashboard' => array(
				'label'       => __( 'Instructor dashboard', 'wpinterface-lms' ),
				'description' => __( 'An instructor’s courses with their students and the work waiting for a grade.', 'wpinterface-lms' ),
				'icon'        => 'person',
				'controls'    => array(),
			),
			'certificate-verify'   => array(
				'label'       => __( 'Certificate verification', 'wpinterface-lms' ),
				'description' => __( 'Checks a certificate code and shows the certificate when it is real.', 'wpinterface-lms' ),
				'icon'        => 'award',
				'controls'    => array(),
			),
			'login'                => array(
				'label'       => __( 'Login form', 'wpinterface-lms' ),
				'description' => __( 'A login form for students, with links to reset a password and to register.', 'wpinterface-lms' ),
				'icon'        => 'lock',
				'controls'    => array(),
			),
			'profile'              => array(
				'label'       => __( 'Public profile', 'wpinterface-lms' ),
				'description' => __( 'A person’s public profile: who they are, the courses they teach and, if they choose, the courses they finished.', 'wpinterface-lms' ),
				'icon'        => 'person',
				'controls'    => array(
					'userId' => array(
						'type'    => 'number',
						'label'   => __( 'User ID (0: from the address)', 'wpinterface-lms' ),
						'default' => 0,
						'min'     => 0,
						'max'     => PHP_INT_MAX,
					),
				),
			),
			'checkout'             => array(
				'label'       => __( 'Course checkout', 'wpinterface-lms' ),
				'description' => __( 'The cart, checkout and order receipt for paid courses, on one page.', 'wpinterface-lms' ),
				'icon'        => 'cart',
				'controls'    => array(),
			),
		);
		foreach ( $widgets as $name => $widget ) {
			$widgets[ $name ]['course'] = isset( $widget['controls']['courseId'] );
		}
		/**
		 * Filters the blocks offered as Elementor, Bricks and Divi widgets.
		 *
		 * @param array<string, array<string, mixed>> $widgets Widgets keyed by block name.
		 */
		return (array) apply_filters( 'publms_builder_widgets', array_intersect_key( $widgets, Blocks::BLOCKS ) );
	}

	/**
	 * Choices for a select-like setting: courses, categories or levels, or the setting's own.
	 *
	 * @param array<string, mixed> $control Setting.
	 * @return array<int|string, string> Value => label.
	 */
	public static function options( array $control ): array {
		switch ( $control['type'] ) {
			case 'course':
				$options = array( '0' => __( 'The current course', 'wpinterface-lms' ) );
				$ids     = get_posts(
					array(
						'post_type'      => PostTypes::COURSE,
						'post_status'    => array( 'publish', 'private', 'future' ),
						'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- A picker in the page builder; ids only.
						'orderby'        => 'title',
						'order'          => 'ASC',
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				);
				foreach ( $ids as $id ) {
					$options[ (string) $id ] = get_the_title( (int) $id );
				}
				return $options;
			case 'category':
			case 'level':
				$options = array( '' => __( 'Any', 'wpinterface-lms' ) );
				$terms   = get_terms(
					array(
						'taxonomy'   => 'category' === $control['type'] ? Taxonomies::CATEGORY : Taxonomies::LEVEL,
						'hide_empty' => false,
					)
				);
				foreach ( is_array( $terms ) ? $terms : array() as $term ) {
					$options[ $term->slug ] = $term->name;
				}
				return $options;
			default:
				return (array) ( $control['options'] ?? array() );
		}//end switch
	}

	/**
	 * A widget's HTML from a builder's saved settings. Toggles arrive as "yes", "on", "1" or true
	 * depending on the builder; the block normalises them.
	 *
	 * @param string               $name     Block name.
	 * @param array<string, mixed> $settings Settings by our keys.
	 * @param bool                 $editing  Whether the builder's editor is drawing it.
	 */
	public function render( string $name, array $settings, bool $editing = false ): string {
		$widget = self::all()[ $name ] ?? null;
		if ( null === $widget ) {
			return '';
		}
		$attributes = array();
		foreach ( $widget['controls'] as $key => $control ) {
			$value = $settings[ $key ] ?? $control['default'];
			if ( 'toggle' === $control['type'] ) {
				$value = in_array( $value, array( true, 1, '1', 'yes', 'on', 'true' ), true ) ? 'true' : 'false';
			}
			$attributes[ $key ] = is_scalar( $value ) ? (string) $value : '';
		}
		$html = $this->blocks->shortcode( $name, $attributes );
		if ( '' === $html && $editing ) {
			return self::placeholder( $widget );
		}
		return $html;
	}

	/**
	 * What the editor shows for a widget with nothing to show yet.
	 *
	 * @param array<string, mixed> $widget Widget.
	 */
	public static function placeholder( array $widget ): string {
		$text = $widget['course']
			? __( 'Choose a course in this widget’s settings, or use it on a course page or course template.', 'wpinterface-lms' )
			: __( 'Nothing to show here for you right now. Visitors see this when it applies to them.', 'wpinterface-lms' );
		return '<div class="publms-builder-placeholder" style="padding:16px;border:1px dashed currentColor;opacity:.7"><strong>' . esc_html( (string) $widget['label'] ) . '</strong><br>' . esc_html( $text ) . '</div>';
	}
}
