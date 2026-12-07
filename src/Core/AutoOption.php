<?php
/**
 * Options read on every request.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress loads autoloaded options in one query, but asks the database again on every request
 * for an option that does not exist. Options the plugin reads on every page are therefore stored
 * (autoloaded) the first time they are found missing, so later pages read them from memory.
 */
final class AutoOption {

	/**
	 * An option's value, storing the default as an autoloaded option when it is missing.
	 *
	 * @param string $name    Option name.
	 * @param mixed  $fallback Value to store and return when missing.
	 * @return mixed
	 */
	public static function get( string $name, $fallback ) {
		$value = get_option( $name, null );
		if ( null === $value ) {
			add_option( $name, $fallback, '', true );
			return $fallback;
		}
		return $value;
	}
}
