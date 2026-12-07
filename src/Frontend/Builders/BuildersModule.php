<?php
/**
 * Page-builder widgets.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend\Builders;

use PublicLMS\Container\Container;
use PublicLMS\Core\Module;
use PublicLMS\Frontend\Blocks;
use PublicLMS\Frontend\Builders\Elementor\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Plan D5: the blocks as Elementor widgets, Bricks elements and Divi modules. Each builder's
 * adapter loads only when that builder does.
 */
final class BuildersModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'builders';
	}

	/**
	 * Feature from the catalogue that gates this module.
	 */
	public function feature(): string {
		return 'page_builder_widgets';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register( Container $container ): void {
		$container->set( Widgets::class, static fn( Container $c ): Widgets => new Widgets( $c->get( Blocks::class ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot( Container $container ): void {
		unset( $container );
		add_action( 'elementor/elements/categories_registered', array( self::class, 'elementor_category' ) );
		add_action( 'elementor/widgets/register', array( self::class, 'elementor' ) );
		add_action( 'init', array( self::class, 'bricks' ), 11 );
		add_action( 'et_builder_ready', array( self::class, 'divi' ) );
	}

	/**
	 * The class for a block in a builder's namespace: course-grid → …\CourseGrid.
	 *
	 * @param string $space Namespace.
	 * @param string $name  Block.
	 */
	public static function class_for( string $space, string $name ): string {
		return __NAMESPACE__ . '\\' . $space . '\\' . str_replace( ' ', '', ucwords( str_replace( '-', ' ', $name ) ) );
	}

	/**
	 * Elementor's panel category.
	 *
	 * @param object $manager Elementor's elements manager.
	 */
	public static function elementor_category( $manager ): void {
		if ( method_exists( $manager, 'add_category' ) ) {
			$manager->add_category(
				Widget::CATEGORY,
				array(
					'title' => __( 'WPInterface LMS', 'wpinterface-lms' ),
					'icon'  => 'eicon-posts-grid',
				)
			);
		}
	}

	/**
	 * Elementor widgets.
	 *
	 * @param object $manager Elementor's widgets manager.
	 */
	public static function elementor( $manager ): void {
		if ( ! class_exists( '\Elementor\Widget_Base' ) || ! method_exists( $manager, 'register' ) ) {
			return;
		}
		foreach ( array_keys( Widgets::all() ) as $name ) {
			$manager->register( new Widget( array(), array( 'publms_block' => $name ) ) );
		}
	}

	/**
	 * Bricks elements.
	 */
	public static function bricks(): void {
		if ( ! class_exists( '\Bricks\Elements' ) || ! class_exists( '\Bricks\Element' ) ) {
			return;
		}
		$file = __DIR__ . '/Bricks/elements.php';
		require_once $file;
		foreach ( array_keys( Widgets::all() ) as $name ) {
			$class = self::class_for( 'Bricks', $name );
			if ( class_exists( $class ) ) {
				\Bricks\Elements::register_element( $file, 'publms-' . $name, $class );
			}
		}
	}

	/**
	 * Divi modules.
	 */
	public static function divi(): void {
		if ( ! class_exists( '\ET_Builder_Module' ) ) {
			return;
		}
		require_once __DIR__ . '/Divi/modules.php';
		foreach ( array_keys( Widgets::all() ) as $name ) {
			$class = self::class_for( 'Divi', $name );
			if ( class_exists( $class ) ) {
				new $class();
			}
		}
	}
}
