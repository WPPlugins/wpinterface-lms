<?php
/**
 * Template tags for themes.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'publms_get_template' ) ) {
	/**
	 * Load a template part, letting the theme override it from its wpinterface-lms/ folder.
	 *
	 * @param string               $name Template name without .php, e.g. "course/price".
	 * @param array<string, mixed> $args Variables the template receives.
	 */
	function publms_get_template( string $name, array $args = array() ): void {
		$plugin = \PublicLMS\Plugin::instance();
		if ( null === $plugin || ! $plugin->container()->has( \PublicLMS\Frontend\TemplateLoader::class ) ) {
			return;
		}
		$plugin->container()->get( \PublicLMS\Frontend\TemplateLoader::class )->render( $name, $args );
	}
}

if ( ! function_exists( 'publms_page_url' ) ) {
	/**
	 * URL of one of the plugin's pages (dashboard, instructor, verify), or '' when it is missing.
	 *
	 * @param string $key Page key.
	 */
	function publms_page_url( string $key ): string {
		$plugin = \PublicLMS\Plugin::instance();
		if ( null === $plugin || ! $plugin->container()->has( \PublicLMS\Core\Pages::class ) ) {
			return '';
		}
		return $plugin->container()->get( \PublicLMS\Core\Pages::class )->url( $key );
	}
}
