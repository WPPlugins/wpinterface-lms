<?php
/**
 * An Elementor widget for a block.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend\Builders\Elementor;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use PublicLMS\Core\Scripts;
use PublicLMS\Frontend\Builders\Widgets;
use PublicLMS\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * One class serves every block: the block's name travels in the widget's default arguments,
 * which Elementor hands to every instance it makes of a registered widget type.
 */
final class Widget extends Widget_Base {

	public const CATEGORY = 'wpinterface-lms';

	/**
	 * Elementor icons by our icon names.
	 */
	private const ICONS = array(
		'grid'     => 'eicon-posts-grid',
		'filter'   => 'eicon-filter',
		'header'   => 'eicon-header',
		'button'   => 'eicon-button',
		'list'     => 'eicon-bullet-list',
		'progress' => 'eicon-skill-bar',
		'info'     => 'eicon-info-circle-o',
		'check'    => 'eicon-check-circle-o',
		'help'     => 'eicon-help-o',
		'people'   => 'eicon-person',
		'star'     => 'eicon-rating',
		'person'   => 'eicon-user-circle-o',
		'award'    => 'eicon-check-circle',
		'lock'     => 'eicon-lock-user',
		'cart'     => 'eicon-cart',
	);

	/**
	 * Block name.
	 *
	 * @var string
	 */
	private string $block = '';

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>      $data Element data.
	 * @param array<string, mixed>|null $args Arguments; publms_block names the block.
	 */
	public function __construct( $data = array(), $args = null ) {
		$this->block = (string) ( $args['publms_block'] ?? '' );
		parent::__construct( $data, $args );
	}

	/**
	 * The widget's description.
	 *
	 * @return array<string, mixed>
	 */
	private function widget(): array {
		return Widgets::all()[ $this->block ] ?? array(
			'label'       => $this->block,
			'description' => '',
			'icon'        => 'grid',
			'course'      => false,
			'controls'    => array(),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_name() {
		return 'publms-' . $this->block;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_title() {
		return (string) $this->widget()['label'];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_icon() {
		return self::ICONS[ (string) $this->widget()['icon'] ] ?? 'eicon-posts-grid';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return list<string>
	 */
	public function get_categories() {
		return array( self::CATEGORY );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return list<string>
	 */
	public function get_keywords() {
		return array( 'lms', 'course', 'learning', str_replace( '-', ' ', $this->block ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return list<string>
	 */
	public function get_style_depends(): array {
		return array( Scripts::handle( 'frontend/main' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return list<string>
	 */
	public function get_script_depends(): array {
		return array( Scripts::handle( 'frontend/main' ) );
	}

	/**
	 * What a widget shows depends on who is looking, so Elementor must not cache its output.
	 */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function register_controls() {
		$widget = $this->widget();
		$this->start_controls_section(
			'publms_content',
			array(
				'label' => (string) $widget['label'],
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_control(
			'publms_about',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html( (string) $widget['description'] ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		foreach ( $widget['controls'] as $key => $control ) {
			$args = array( 'label' => $control['label'] );
			switch ( $control['type'] ) {
				case 'toggle':
					$args += array(
						'type'         => Controls_Manager::SWITCHER,
						'return_value' => 'yes',
						'default'      => $control['default'] ? 'yes' : '',
					);
					break;
				case 'number':
					$args += array(
						'type'    => Controls_Manager::NUMBER,
						'default' => (int) $control['default'],
						'min'     => (int) ( $control['min'] ?? 0 ),
						'max'     => (int) ( $control['max'] ?? PHP_INT_MAX ),
					);
					break;
				default:
					$args += array(
						'type'    => Controls_Manager::SELECT,
						'default' => (string) $control['default'],
						'options' => Widgets::options( $control ),
					);
			}//end switch
			$this->add_control( $key, $args );
		}//end foreach
		$this->end_controls_section();
	}

	/**
	 * {@inheritDoc}
	 */
	protected function render() {
		$editing = isset( \Elementor\Plugin::$instance->editor ) && \Elementor\Plugin::$instance->editor->is_edit_mode();
		$widgets = Plugin::instance()?->container()->get( Widgets::class );
		if ( $widgets instanceof Widgets ) {
			echo wp_kses( $widgets->render( $this->block, (array) $this->get_settings_for_display(), $editing ), \PublicLMS\Frontend\Kses::html() );
		}
	}
}
