<?php
/**
 * Built scripts and styles.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues an entry from build/ with the dependencies and version wp-scripts wrote into its
 * .asset.php file. A missing build (a source checkout before `npm run build`) enqueues nothing.
 */
final class Scripts {

	/**
	 * The dependencies and version wp-scripts wrote for build/<entry>.js, or null when the entry
	 * is not built. The path is assembled at run time: build/ is not in the repository, so a fixed
	 * path would fail static analysis in CI.
	 *
	 * @param string $entry Entry name such as "admin/app".
	 * @return array{dependencies?: list<string>, version?: string}|null
	 */
	public static function asset( string $entry ): ?array {
		if ( 1 !== preg_match( '#^[a-z0-9-]+(/[a-z0-9-]+)*$#', $entry ) ) {
			return null;
		}
		$file = PUBLMS_PLUGIN_DIR . 'build/' . $entry . '.asset.php';
		if ( ! is_readable( $file ) || ! is_readable( PUBLMS_PLUGIN_DIR . 'build/' . $entry . '.js' ) ) {
			return null;
		}
		$meta = require $file;
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * Script handle for an entry.
	 *
	 * @param string $entry Entry name.
	 */
	public static function handle( string $entry ): string {
		return 'publms-' . str_replace( '/', '-', $entry );
	}

	/**
	 * Enqueue build/<entry>.js.
	 *
	 * @param string       $entry Entry name such as "admin/app".
	 * @param list<string> $after Handles that must load first, besides the build's own dependencies.
	 * @return bool Whether the script was enqueued.
	 */
	public static function enqueue( string $entry, array $after = array() ): bool {
		$meta = self::asset( $entry );
		if ( null === $meta ) {
			return false;
		}
		$handle = self::handle( $entry );
		wp_enqueue_script( $handle, PUBLMS_PLUGIN_URL . 'build/' . $entry . '.js', array_merge( (array) ( $meta['dependencies'] ?? array() ), $after ), (string) ( $meta['version'] ?? PUBLMS_VERSION ), true );
		wp_set_script_translations( $handle, 'wpinterface-lms', PUBLMS_PLUGIN_DIR . 'languages' );
		return true;
	}

	/**
	 * Enqueue build/<entry>.css (wp-scripts writes a stylesheet next to an entry that imports one).
	 *
	 * @param string       $entry Entry name.
	 * @param list<string> $after Style handles that must load first.
	 * @return bool Whether the stylesheet was enqueued.
	 */
	public static function enqueue_style( string $entry, array $after = array() ): bool {
		if ( 1 !== preg_match( '#^[a-z0-9-]+(/[a-z0-9-]+)*$#', $entry ) ) {
			return false;
		}
		$file = PUBLMS_PLUGIN_DIR . 'build/' . $entry . '.css';
		if ( ! is_readable( $file ) ) {
			return false;
		}
		$meta = self::asset( $entry );
		wp_enqueue_style( self::handle( $entry ), PUBLMS_PLUGIN_URL . 'build/' . $entry . '.css', $after, (string) ( $meta['version'] ?? PUBLMS_VERSION ) );
		return true;
	}

	/**
	 * Register build/<entry>.css without enqueueing it, so blocks can name it as their style.
	 *
	 * @param string $entry Entry name.
	 * @return bool Whether the stylesheet was registered.
	 */
	public static function register_style( string $entry ): bool {
		if ( 1 !== preg_match( '#^[a-z0-9-]+(/[a-z0-9-]+)*$#', $entry ) || ! is_readable( PUBLMS_PLUGIN_DIR . 'build/' . $entry . '.css' ) ) {
			return false;
		}
		$meta = self::asset( $entry );
		return wp_register_style( self::handle( $entry ), PUBLMS_PLUGIN_URL . 'build/' . $entry . '.css', array(), (string) ( $meta['version'] ?? PUBLMS_VERSION ) );
	}

	/**
	 * Register build/<entry>.js as a script module (the Interactivity API stores). Its
	 * .asset.php lists module dependencies such as @wordpress/interactivity.
	 *
	 * @param string $entry Entry name.
	 * @param string $id    Module id.
	 * @return bool Whether the module was registered.
	 */
	public static function register_module( string $entry, string $id ): bool {
		$meta = self::asset( $entry );
		if ( null === $meta || ! function_exists( 'wp_register_script_module' ) ) {
			return false;
		}
		$deps = array();
		foreach ( (array) ( $meta['dependencies'] ?? array() ) as $dep ) {
			$deps[] = is_array( $dep ) ? $dep : array(
				'id'     => (string) $dep,
				'import' => 'static',
			);
		}
		wp_register_script_module( $id, PUBLMS_PLUGIN_URL . 'build/' . $entry . '.js', $deps, (string) ( $meta['version'] ?? PUBLMS_VERSION ) );
		return true;
	}
}
