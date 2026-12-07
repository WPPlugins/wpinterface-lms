<?php
/**
 * Full-width page templates in block and classic themes.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend;

use PublicLMS\Content\PostTypes;
use PublicLMS\Content\Taxonomies;
use PublicLMS\Core\Pages;
use PublicLMS\Core\Scripts;

defined( 'ABSPATH' ) || exit;

/**
 * Plan Section 5.6 and L6, and docs/design/learning-area.md: every page of the plugin uses the
 * full width of the screen, with fluid gutters, whatever the theme's content width.
 *
 * - Block themes get block templates (single course, catalogue, course taxonomies, and
 *   "WPInterface LMS page" for the plugin's own pages), editable in the Site Editor; a saved
 *   template wins over ours.
 * - Classic themes get PHP templates that keep the theme's header and footer and break out of
 *   its content container. Themes can override them in wpinterface-lms/.
 */
final class CourseTemplates {

	public const APP_TEMPLATE = 'publms-app';

	/**
	 * Constructor.
	 *
	 * @param TemplateLoader $templates Templates.
	 * @param Pages          $pages     The plugin's pages.
	 */
	public function __construct(
		private readonly TemplateLoader $templates,
		private readonly Pages $pages
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'init', array( $this, 'register_block_templates' ), 20 );
		add_filter( 'page_template_hierarchy', array( $this, 'page_hierarchy' ) );
		add_filter( 'template_include', array( $this, 'classic_template' ), 50 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Register the block templates (WordPress 6.7+).
	 */
	public function register_block_templates(): void {
		if ( ! function_exists( 'register_block_template' ) || ! wp_is_block_theme() ) {
			return;
		}
		$catalog   = self::catalog_markup();
		$templates = array(
			'single-' . PostTypes::COURSE      => array(
				'title'       => __( 'Single course', 'wpinterface-lms' ),
				'description' => __( 'A full-width course page: header, what you will learn, description, curriculum, instructor and reviews, with the enroll card beside them.', 'wpinterface-lms' ),
				'content'     => self::single_markup(),
			),
			'archive-' . PostTypes::COURSE     => array(
				'title'       => __( 'Course catalogue', 'wpinterface-lms' ),
				'description' => __( 'All courses, full width, with filters beside them.', 'wpinterface-lms' ),
				'content'     => $catalog,
			),
			'taxonomy-' . Taxonomies::CATEGORY => array(
				'title'       => __( 'Course category', 'wpinterface-lms' ),
				'description' => __( 'The courses in one category.', 'wpinterface-lms' ),
				'content'     => $catalog,
			),
			'taxonomy-' . Taxonomies::LEVEL    => array(
				'title'       => __( 'Course level', 'wpinterface-lms' ),
				'description' => __( 'The courses of one level.', 'wpinterface-lms' ),
				'content'     => $catalog,
			),
			self::APP_TEMPLATE                 => array(
				'title'       => __( 'WPInterface LMS page', 'wpinterface-lms' ),
				'description' => __( 'A full-width page for the student and instructor dashboards and certificate verification.', 'wpinterface-lms' ),
				'content'     => self::app_markup(),
				'post_types'  => array( 'page' ),
			),
		);
		foreach ( $templates as $slug => $template ) {
			register_block_template( Blocks::NAMESPACE . '//' . $slug, $template );
		}
	}

	/**
	 * The single course template.
	 */
	public static function single_markup(): string {
		$ns    = Blocks::NAMESPACE;
		$about = esc_html__( 'About this course', 'wpinterface-lms' );
		return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:group {"tagName":"main","align":"full","className":"publms-shell publms-course-page","layout":{"type":"default"}} -->
<main class="wp-block-group alignfull publms-shell publms-course-page">
<!-- wp:' . $ns . '/course-hero {"align":"full"} /-->
<!-- wp:group {"align":"full","className":"publms-course-page__body","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull publms-course-page__body">
<!-- wp:group {"className":"publms-course-page__main","layout":{"type":"default"}} -->
<div class="wp-block-group publms-course-page__main">
<!-- wp:' . $ns . '/course-outcomes /-->
<!-- wp:group {"className":"publms-block publms-course-description","layout":{"type":"default"}} -->
<div class="wp-block-group publms-block publms-course-description">
<!-- wp:heading {"className":"publms-block__title"} -->
<h2 class="wp-block-heading publms-block__title">' . $about . '</h2>
<!-- /wp:heading -->
<!-- wp:post-content {"layout":{"type":"default"}} /-->
</div>
<!-- /wp:group -->
<!-- wp:' . $ns . '/course-curriculum /-->
<!-- wp:' . $ns . '/course-faq /-->
<!-- wp:' . $ns . '/course-instructors /-->
<!-- wp:' . $ns . '/course-reviews /-->
</div>
<!-- /wp:group -->
<!-- wp:group {"tagName":"aside","className":"publms-course-page__aside","layout":{"type":"default"}} -->
<aside class="wp-block-group publms-course-page__aside">
<!-- wp:' . $ns . '/enroll-button /-->
</aside>
<!-- /wp:group -->
</div>
<!-- /wp:group -->
</main>
<!-- /wp:group -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	}

	/**
	 * The catalogue and taxonomy template.
	 */
	public static function catalog_markup(): string {
		$ns = Blocks::NAMESPACE;
		return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:group {"tagName":"main","align":"full","className":"publms-shell publms-catalog","layout":{"type":"default"}} -->
<main class="wp-block-group alignfull publms-shell publms-catalog">
<!-- wp:group {"align":"full","className":"publms-catalog__head","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull publms-catalog__head">
<!-- wp:query-title {"type":"archive","showPrefix":false} /-->
<!-- wp:term-description /-->
</div>
<!-- /wp:group -->
<!-- wp:group {"align":"full","className":"publms-catalog__body","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull publms-catalog__body">
<!-- wp:' . $ns . '/course-filters /-->
<!-- wp:' . $ns . '/course-grid {"inheritQuery":true} /-->
</div>
<!-- /wp:group -->
</main>
<!-- /wp:group -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	}

	/**
	 * The plugin's pages.
	 */
	public static function app_markup(): string {
		return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:group {"tagName":"main","align":"full","className":"publms-shell publms-app-page","layout":{"type":"default"}} -->
<main class="wp-block-group alignfull publms-shell publms-app-page">
<!-- wp:post-title {"level":1,"className":"publms-app-page__title"} /-->
<!-- wp:post-content {"layout":{"type":"default"}} /-->
</main>
<!-- /wp:group -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	}

	/**
	 * Block themes: the plugin's pages use the "WPInterface LMS page" template unless a page has a
	 * template of its own chosen.
	 *
	 * @param list<string> $templates Template slugs, most specific first.
	 * @return list<string>
	 */
	public function page_hierarchy( array $templates ): array {
		$id = (int) get_queried_object_id();
		if ( $id <= 0 || ! $this->pages->is_plugin_page( $id ) || '' !== (string) get_page_template_slug( $id ) ) {
			return $templates;
		}
		array_unshift( $templates, self::APP_TEMPLATE );
		return $templates;
	}

	/**
	 * Classic themes: the plugin's full-width templates.
	 *
	 * @param string $template Template.
	 */
	public function classic_template( string $template ): string {
		if ( wp_is_block_theme() ) {
			return $template;
		}
		$name = '';
		if ( is_singular( PostTypes::COURSE ) ) {
			$name = 'single-course';
		} elseif ( self::is_archive() ) {
			$name = 'archive-course';
		} elseif ( is_page() && $this->pages->is_plugin_page( (int) get_queried_object_id() ) && '' === (string) get_page_template_slug( (int) get_queried_object_id() ) ) {
			$name = 'page-app';
		}
		$path = '' === $name ? '' : $this->templates->locate( $name );
		return '' === $path ? $template : $path;
	}

	/**
	 * Whether the request is the course archive or a course taxonomy.
	 */
	public static function is_archive(): bool {
		return is_post_type_archive( PostTypes::COURSE ) || is_tax( array( Taxonomies::CATEGORY, Taxonomies::LEVEL, Taxonomies::TAG ) );
	}

	/**
	 * Whether the request is one of the plugin's full-width views.
	 */
	public function is_plugin_view(): bool {
		return is_singular( PostTypes::COURSE ) || self::is_archive() || ( is_page() && $this->pages->is_plugin_page( (int) get_queried_object_id() ) ) || '' !== (string) get_query_var( 'publms_profile' );
	}

	/**
	 * Styles and the small front-end script on the plugin's views.
	 */
	public function enqueue(): void {
		if ( $this->is_plugin_view() ) {
			Scripts::enqueue_style( 'frontend/main' );
			Blocks::register_view_script();
			wp_enqueue_script( Scripts::handle( 'frontend/main' ) );
		}
	}

	/**
	 * Classes for the plugin's views.
	 *
	 * @param list<string> $classes Classes.
	 * @return list<string>
	 */
	public function body_class( array $classes ): array {
		if ( ! $this->is_plugin_view() ) {
			return $classes;
		}
		$classes[] = 'publms-fullwidth';
		$classes[] = wp_is_block_theme() ? 'publms-block-theme' : 'publms-classic-theme';
		if ( is_singular( PostTypes::COURSE ) ) {
			$classes[] = 'publms-course';
		} elseif ( self::is_archive() ) {
			$classes[] = 'publms-courses';
		}
		return $classes;
	}
}
