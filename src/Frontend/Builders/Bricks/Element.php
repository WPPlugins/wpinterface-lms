<?php
/**
 * A Bricks element for a block.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend\Builders\Bricks;

use PublicLMS\Frontend\Builders\Widgets;
use PublicLMS\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Bricks makes elements from their class, so each block has a small subclass (elements.php) that
 * only sets $name ("publms-{block}"). Toggles are Yes/No selects because Bricks drops an
 * unticked checkbox, which would bring back a default that is on.
 */
abstract class Element extends \Bricks\Element {

	/**
	 * Bricks category.
	 *
	 * @var string
	 */
	public $category = 'public lms';

	/**
	 * Icon.
	 *
	 * @var string
	 */
	public $icon = 'ti-book';

	/**
	 * Block name.
	 */
	protected function block(): string {
		return substr( (string) $this->name, strlen( 'publms-' ) );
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
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return esc_html( (string) $this->widget()['label'] );
	}

	/**
	 * Keywords for the element search.
	 *
	 * @return list<string>
	 */
	public function get_keywords() {
		return array( 'lms', 'course', 'learning' );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	public function set_controls() {
		foreach ( $this->widget()['controls'] as $key => $control ) {
			$args = array(
				'tab'   => 'content',
				'label' => esc_html( (string) $control['label'] ),
			);
			switch ( $control['type'] ) {
				case 'toggle':
					$args += array(
						'type'    => 'select',
						'options' => array(
							'true'  => esc_html__( 'Yes', 'wpinterface-lms' ),
							'false' => esc_html__( 'No', 'wpinterface-lms' ),
						),
						'default' => $control['default'] ? 'true' : 'false',
					);
					break;
				case 'number':
					$args += array(
						'type'    => 'number',
						'min'     => (int) ( $control['min'] ?? 0 ),
						'max'     => (int) ( $control['max'] ?? PHP_INT_MAX ),
						'default' => (int) $control['default'],
					);
					break;
				default:
					$args += array(
						'type'    => 'select',
						'options' => array_map( 'esc_html', Widgets::options( $control ) ),
						'default' => (string) $control['default'],
					);
			}//end switch
			$this->controls[ $key ] = $args;
		}//end foreach
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	public function render() {
		$editing = ( function_exists( 'bricks_is_builder' ) && bricks_is_builder() ) || ( function_exists( 'bricks_is_builder_call' ) && bricks_is_builder_call() );
		$widgets = Plugin::instance()?->container()->get( Widgets::class );
		$html    = $widgets instanceof Widgets ? $widgets->render( $this->block(), (array) $this->settings, $editing ) : '';
		echo wp_kses( '<div ' . $this->render_attributes( '_root' ) . '>' . $html . '</div>', \PublicLMS\Frontend\Kses::html() );
	}
}
