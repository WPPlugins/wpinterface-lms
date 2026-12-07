<?php
/**
 * Blocks and shortcodes.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend;

use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Scripts;

defined( 'ABSPATH' ) || exit;

/**
 * The plan's L7 blocks and their L8 shortcodes. Every block is dynamic: render.php calls
 * Blocks::render(), which asks BlockData for what to show and renders
 * templates/blocks/{name}.php (overridable by themes). Shortcodes and classic-theme templates
 * call the same method, so the ways of showing a course can never drift apart.
 */
final class Blocks {

	public const NAMESPACE = 'wpinterface-lms';

	/**
	 * Blocks and the attributes their shortcodes accept, with defaults.
	 */
	public const BLOCKS = array(
		'course-grid'          => array(
			'perPage'      => 0,
			'orderby'      => 'date',
			'category'     => '',
			'level'        => '',
			'inheritQuery' => false,
			'toolbar'      => true,
		),
		'course-filters'       => array(),
		'course-hero'          => array( 'courseId' => 0 ),
		'course-outcomes'      => array( 'courseId' => 0 ),
		'course-faq'           => array( 'courseId' => 0 ),
		'enroll-button'        => array(
			'courseId' => 0,
			'includes' => true,
		),
		'course-curriculum'    => array( 'courseId' => 0 ),
		'course-progress'      => array( 'courseId' => 0 ),
		'course-meta'          => array( 'courseId' => 0 ),
		'course-instructors'   => array( 'courseId' => 0 ),
		'course-reviews'       => array(
			'courseId' => 0,
			'perPage'  => 10,
		),
		'student-dashboard'    => array(),
		'instructor-dashboard' => array(),
		'certificate-verify'   => array(),
		'login'                => array(),
		'profile'              => array( 'userId' => 0 ),
		'checkout'             => array(),
	);

	/**
	 * Shortcodes that mirror blocks, when their name differs from publms_{block}.
	 */
	private const SHORTCODE_ALIASES = array(
		'publms_dashboard'            => 'student-dashboard',
		'publms_verify_certificate'   => 'certificate-verify',
		'publms_instructor_dashboard' => 'instructor-dashboard',
		'publms_courses'              => 'course-grid',
		'publms_course_search'        => 'course-filters',
	);

	/**
	 * Constructor.
	 *
	 * @param TemplateLoader $templates Templates.
	 * @param BlockData      $data      What each block shows.
	 */
	public function __construct(
		private readonly TemplateLoader $templates,
		private readonly BlockData $data
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
		add_filter( 'block_categories_all', array( $this, 'category' ) );
	}

	/**
	 * Register the built blocks and every shortcode.
	 */
	public function register(): void {
		$dir = PUBLMS_PLUGIN_DIR . 'build/blocks/';
		self::register_view_script();
		Scripts::register_style( 'frontend/main' );
		$editor = Scripts::asset( 'blocks/editor' );
		if ( null !== $editor ) {
			wp_register_script( 'publms-blocks-editor', PUBLMS_PLUGIN_URL . 'build/blocks/editor.js', (array) ( $editor['dependencies'] ?? array() ), (string) ( $editor['version'] ?? PUBLMS_VERSION ), true );
			wp_set_script_translations( 'publms-blocks-editor', 'wpinterface-lms', PUBLMS_PLUGIN_DIR . 'languages' );
		}
		foreach ( array_keys( self::BLOCKS ) as $name ) {
			if ( is_readable( $dir . $name . '/block.json' ) ) {
				register_block_type(
					$dir . $name,
					array(
						'editor_script_handles' => null !== $editor ? array( 'publms-blocks-editor' ) : array(),
						'style_handles'         => array( Scripts::handle( 'frontend/main' ) ),
						'view_script_handles'   => array( Scripts::handle( 'frontend/main' ) ),
					)
				);
			}
			add_shortcode( 'publms_' . str_replace( '-', '_', $name ), fn( $atts ): string => $this->shortcode( $name, $atts ) );
		}
		foreach ( self::SHORTCODE_ALIASES as $tag => $name ) {
			add_shortcode( $tag, fn( $atts ): string => $this->shortcode( $name, $atts ) );
		}
	}

	/**
	 * Register the front-end script so blocks can name it as their view script.
	 */
	public static function register_view_script(): void {
		$meta = Scripts::asset( 'frontend/main' );
		if ( null !== $meta && ! wp_script_is( Scripts::handle( 'frontend/main' ), 'registered' ) ) {
			wp_register_script(
				Scripts::handle( 'frontend/main' ),
				PUBLMS_PLUGIN_URL . 'build/frontend/main.js',
				(array) ( $meta['dependencies'] ?? array() ),
				(string) ( $meta['version'] ?? PUBLMS_VERSION ),
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
	}

	/**
	 * The plugin's block category.
	 *
	 * @param list<array<string, mixed>> $categories Categories.
	 * @return list<array<string, mixed>>
	 */
	public function category( array $categories ): array {
		$categories[] = array(
			'slug'  => self::NAMESPACE,
			'title' => __( 'WPInterface LMS', 'wpinterface-lms' ),
		);
		return $categories;
	}

	/**
	 * A shortcode: the block's output with attributes in snake or camel case.
	 *
	 * @param string $name Block.
	 * @param mixed  $atts Attributes.
	 */
	public function shortcode( string $name, $atts ): string {
		$attributes = array();
		foreach ( is_array( $atts ) ? $atts : array() as $key => $value ) {
			$camel                = lcfirst( str_replace( ' ', '', ucwords( str_replace( array( '_', '-' ), ' ', (string) $key ) ) ) );
			$attributes[ $camel ] = $value;
		}
		Scripts::enqueue_style( 'frontend/main' );
		self::register_view_script();
		wp_enqueue_script( Scripts::handle( 'frontend/main' ) );
		return $this->render( $name, $attributes );
	}

	/**
	 * Render a block.
	 *
	 * @param string               $name       Block name without namespace.
	 * @param array<string, mixed> $attributes Attributes.
	 * @param \WP_Block|null       $block      Block instance, when rendering a block.
	 */
	public function render( string $name, array $attributes = array(), ?\WP_Block $block = null ): string {
		if ( ! isset( self::BLOCKS[ $name ] ) ) {
			return '';
		}
		$attributes = self::normalise( $name, $attributes );
		if ( array_key_exists( 'courseId', $attributes ) && $attributes['courseId'] <= 0 ) {
			$attributes['courseId'] = self::course_from_context( $block );
			if ( $attributes['courseId'] <= 0 ) {
				return '';
			}
		}
		// A course that is not published shows only to someone who may read it (its editors).
		if ( isset( $attributes['courseId'] ) && (int) $attributes['courseId'] > 0 && 'publish' !== get_post_status( (int) $attributes['courseId'] ) && ! current_user_can( 'read_post', (int) $attributes['courseId'] ) ) {
			return '';
		}
		$args = $this->data->for_block( $name, $attributes );
		if ( null === $args ) {
			return '';
		}
		$args['attributes'] = $attributes;
		$html               = $this->templates->capture( 'blocks/' . $name, $args );
		if ( '' === trim( $html ) ) {
			return '';
		}
		$class   = 'publms-block publms-' . $name;
		$wrapper = null !== $block && null !== \WP_Block_Supports::$block_to_render ? get_block_wrapper_attributes( array( 'class' => $class ) ) : 'class="' . esc_attr( $class ) . '"';
		return '<div ' . $wrapper . '>' . $html . '</div>';
	}

	/**
	 * Attributes cast to the types of their defaults.
	 *
	 * @param string               $name       Block.
	 * @param array<string, mixed> $attributes Attributes.
	 * @return array<string, mixed>
	 */
	private static function normalise( string $name, array $attributes ): array {
		$out = array();
		foreach ( self::BLOCKS[ $name ] as $key => $default ) {
			$value       = $attributes[ $key ] ?? $default;
			$out[ $key ] = match ( true ) {
				is_bool( $default ) => filter_var( $value, FILTER_VALIDATE_BOOLEAN ),
				is_int( $default ) => (int) $value,
				default => sanitize_text_field( (string) $value ),
			};
		}
		return $out;
	}

	/**
	 * The course a block is about: the block's context, the current post, or the course of
	 * the current item.
	 *
	 * @param \WP_Block|null $block Block.
	 */
	private static function course_from_context( ?\WP_Block $block ): int {
		$id = null !== $block ? (int) ( $block->context['postId'] ?? 0 ) : 0;
		$id = $id > 0 ? $id : (int) get_the_ID();
		if ( PostTypes::COURSE === get_post_type( $id ) ) {
			return $id;
		}
		$course = (int) get_post_meta( $id, Meta::COURSE_ID, true );
		return PostTypes::COURSE === get_post_type( $course ) ? $course : 0;
	}
}
