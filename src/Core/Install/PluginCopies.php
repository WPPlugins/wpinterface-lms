<?php
/**
 * Detects other installed copies of the plugin (Lite and Pro share data).
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Install;

defined( 'ABSPATH' ) || exit;

/**
 * Lite lives in wpinterface-lms/, Pro in wpinterface-lms-pro/. Builds before the 1.0.0 rename used
 * public-learning-management-system/ and public-learning-management-system-pro/; a copy left there
 * shares the same data, so it counts too. Before removing shared data or jobs, check that no
 * other copy is still active.
 */
final class PluginCopies {

	public const DIRECTORIES = array( 'wpinterface-lms', 'wpinterface-lms-pro', 'public-learning-management-system', 'public-learning-management-system-pro' );

	/**
	 * Whether a plugin basename belongs to this plugin (either edition).
	 *
	 * @param string $basename Basename such as "dir/file.php".
	 */
	public static function is_copy( string $basename ): bool {
		return in_array( dirname( $basename ), self::DIRECTORIES, true );
	}

	/**
	 * Other copies active on the current site, or network-wide on multisite.
	 *
	 * @param string $current Basename of the copy asking.
	 * @return list<string> Basenames.
	 */
	public static function others_active( string $current ): array {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		$others = array();
		foreach ( $active as $basename ) {
			if ( is_string( $basename ) && $basename !== $current && self::is_copy( $basename ) ) {
				$others[] = $basename;
			}
		}
		return array_values( array_unique( $others ) );
	}

	/**
	 * Other editions installed in the plugins folder, active or not.
	 *
	 * @param string $current Basename of the copy asking.
	 * @return list<string> Basenames.
	 */
	public static function others_installed( string $current ): array {
		$others = array();
		foreach ( self::DIRECTORIES as $directory ) {
			$basename = $directory . '/' . $directory . '.php';
			if ( dirname( $current ) !== $directory && is_readable( WP_PLUGIN_DIR . '/' . $basename ) ) {
				$others[] = $basename;
			}
		}
		return $others;
	}
}
