<?php
/**
 * A Divi module for a block.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend\Builders\Divi;

use PublicLMS\Frontend\Builders\Widgets;
use PublicLMS\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Divi modules are shortcodes, whose attribute names WordPress lower-cases, so settings use
 * snake_case names (course_id) that the block reads back as camelCase. Each block has a small
 * subclass (modules.php) that sets $slug ("publms_{block}"). The visual builder draws the module
 * from the server (vb_support "partial").
 */
abstract class Module extends \ET_Builder_Module {

	/**
	 * Visual builder support.
	 *
	 * @var string
	 */
	public $vb_support = 'partial';

	/**
	 * Block name.
	 */
	protected function block(): string {
		return str_replace( '_', '-', substr( (string) $this->slug, strlen( 'publms_' ) ) );
	}

	/**
	 * A setting's attribute name.
	 *
	 * @param string $key Our key.
	 */
	private static function field( string $key ): string {
		return strtolower( (string) preg_replace( '/([a-z])([A-Z])/', '$1_$2', $key ) );
	}

	/**
	 * The widget's description.
	 *
	 * @return array<string, mixed>
	 */
	private function widget(): array {
		return Widgets::all()[ $this->block() ] ?? array(
			'label'    => $this->block(),
			'course'   => false,
			'controls' => array(),
		);
	}

	/**
	 * Set up.
	 *
	 * @return void
	 */
	public function init() {
		$this->name                   = (string) $this->widget()['label'];
		$this->settings_modal_toggles = array(
			'general' => array(
				'toggles' => array(
					'main_content' => esc_html__( 'Content', 'wpinterface-lms' ),
				),
			),
		);
	}

	/**
	 * Fields.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_fields() {
		$fields = array();
		foreach ( $this->widget()['controls'] as $key => $control ) {
			$field = array(
				'label'           => esc_html( (string) $control['label'] ),
				'option_category' => 'basic_option',
				'toggle_slug'     => 'main_content',
			);
			switch ( $control['type'] ) {
				case 'toggle':
					$field += array(
						'type'    => 'yes_no_button',
						'options' => array(
							'on'  => esc_html__( 'Yes', 'wpinterface-lms' ),
							'off' => esc_html__( 'No', 'wpinterface-lms' ),
						),
						'default' => $control['default'] ? 'on' : 'off',
					);
					break;
				case 'number':
					$field += array(
						'type'    => 'text',
						'default' => (string) $control['default'],
					);
					break;
				default:
					$field += array(
						'type'    => 'select',
						'options' => array_map( 'esc_html', Widgets::options( $control ) ),
						'default' => (string) $control['default'],
					);
			}//end switch
			$fields[ self::field( $key ) ] = $field;
		}//end foreach
		return $fields;
	}

	/**
	 * Render.
	 *
	 * @param array<string, mixed> $attrs       Attributes.
	 * @param string|null          $content     Content.
	 * @param string               $render_slug Slug.
	 * @return string
	 */
	public function render( $attrs, $content, $render_slug ) {
		unset( $attrs, $content, $render_slug );
		$settings = array();
		foreach ( array_keys( $this->widget()['controls'] ) as $key ) {
			if ( isset( $this->props[ self::field( $key ) ] ) ) {
				$settings[ $key ] = $this->props[ self::field( $key ) ];
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only reads which builder request this is.
		$ajax    = wp_doing_ajax() && isset( $_POST['action'] ) && 'et_fb_ajax_render_shortcode' === sanitize_key( wp_unslash( $_POST['action'] ) );
		$editing = $ajax || ( function_exists( 'et_core_is_fb_enabled' ) && et_core_is_fb_enabled() );
		$widgets = Plugin::instance()?->container()->get( Widgets::class );
		return $widgets instanceof Widgets ? $widgets->render( $this->block(), $settings, $editing ) : '';
	}
}
