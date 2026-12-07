<?php
/**
 * PHP templates with theme overrides.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Finds a template in the theme's wpinterface-lms/ folder, then in the
 * plugin's templates/ folder (Pro's in templates/pro/). Each template carries an @version
 * header so outdated overrides can be reported (plan Section 5.6).
 */
final class TemplateLoader {

	public const THEME_DIR = 'wpinterface-lms';

	/**
	 * Path of a template, or '' when none exists.
	 *
	 * @param string $name Template name without .php, e.g. "course/price".
	 */
	public function locate( string $name ): string {
		$name = (string) preg_replace( '#[^a-z0-9/_-]#', '', strtolower( $name ) );
		if ( '' === $name || str_contains( $name, '..' ) ) {
			return '';
		}
		$file  = $name . '.php';
		$theme = locate_template( array( self::THEME_DIR . '/' . $file ) );
		if ( '' !== $theme ) {
			$path = $theme;
		} else {
			$path = '';
			foreach ( array( PUBLMS_PLUGIN_DIR . 'templates/', PUBLMS_PLUGIN_DIR . 'templates/pro/' ) as $dir ) {
				if ( is_readable( $dir . $file ) ) {
					$path = $dir . $file;
					break;
				}
			}
		}

		/**
		 * Filter the path of a template.
		 *
		 * @since 0.1.0
		 * @param string $path Path, or '' when none was found.
		 * @param string $name Template name.
		 */
		return (string) apply_filters( 'publms_template_path', $path, $name );
	}

	/**
	 * Render a template with variables.
	 *
	 * @param string               $name Template name.
	 * @param array<string, mixed> $args Variables the template receives (as $args and extracted-free locals).
	 */
	public function render( string $name, array $args = array() ): void {
		$path = $this->locate( $name );
		if ( '' === $path ) {
			return;
		}
		/**
		 * Filter the variables a template receives.
		 *
		 * @since 0.1.0
		 * @param array<string, mixed> $args Variables.
		 * @param string               $name Template name.
		 */
		$args = (array) apply_filters( 'publms_template_args', $args, $name );
		load_template( $path, false, $args );
	}

	/**
	 * Render a template to a string.
	 *
	 * @param string               $name Template name.
	 * @param array<string, mixed> $args Variables.
	 */
	public function capture( string $name, array $args = array() ): string {
		ob_start();
		$this->render( $name, $args );
		return (string) ob_get_clean();
	}

	/**
	 * The @version header of a template file, or '' when it has none.
	 *
	 * @param string $path File path.
	 */
	public static function version( string $path ): string {
		// Templates write "@version 1.0.0" in their docblock; get_file_data() only reads
		// "Name: value" headers, so the first 8 KB are searched directly.
		$head = is_readable( $path ) ? (string) file_get_contents( $path, false, null, 0, 8192 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local template's header.
		return 1 === preg_match( '/^[ \t\/*#]*@version:?[ \t]+([0-9][0-9A-Za-z.\-]*)/m', $head, $m ) ? $m[1] : '';
	}
}
