<?php
/**
 * Plugin Name:          WPInterface LMS – eLearning, Course Builder, Quizzes & Certificates
 * Plugin URI:           https://wpinterface.com/plugins/wpinterface-lms/
 * Description:          A complete learning management system for WordPress: a modern course builder, block-editor lessons, quizzes, assignments, enrollment, progress, certificates and a distraction-free learning area.
 * Version:              1.0.2
 * Author:               WPInterface
 * Author URI:           https://wpinterface.com/
 * Requires at least:    6.9
 * Requires PHP:         8.1
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          wpinterface-lms
 * Domain Path:          /languages
 * WC requires at least: 10.0
 * WC tested up to:      11.2
 *
 * @package PublicLMS
 */

defined( 'ABSPATH' ) || exit;

// Free and Pro share data and class names, so only one copy runs, and Pro wins. WordPress
// loads the free edition first (its folder sorts first), so it steps aside while Pro is active.
$publms_pro_basename = 'wpinterface-lms-pro/wpinterface-lms-pro.php';
if (
	! is_readable( __DIR__ . '/src/Pro/bootstrap.php' )
	&& in_array( $publms_pro_basename, array_merge( (array) get_option( 'active_plugins', array() ), array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) ), true )
	&& is_readable( WP_PLUGIN_DIR . '/' . $publms_pro_basename )
) {
	add_action(
		'admin_notices',
		static function () {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			// On the Plugins screen only, where the free edition can be deactivated.
			if ( ! current_user_can( 'activate_plugins' ) || null === $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) {
				return;
			}
			echo '<div class="notice notice-info"><p>';
			esc_html_e( 'WPInterface LMS Pro is active, so the free edition of WPInterface LMS is paused. Pro includes everything it does; you can deactivate and delete the free edition.', 'wpinterface-lms' );
			echo '</p></div>';
		}
	);
	return;
}

// Pro is being activated while the free edition runs: switch it off, so Pro runs from the next request.
if (
	defined( 'PUBLMS_PLUGIN_FILE' )
	&& is_readable( __DIR__ . '/src/Pro/bootstrap.php' )
	&& ! is_readable( dirname( PUBLMS_PLUGIN_FILE ) . '/src/Pro/bootstrap.php' )
) {
	register_activation_hook(
		__FILE__,
		static function () {
			$lite = plugin_basename( PUBLMS_PLUGIN_FILE );
			deactivate_plugins( $lite, true, is_multisite() && is_plugin_active_for_network( $lite ) );
			update_option( 'publms_replaced_lite', 1, false );
		}
	);
	return;
}

if ( defined( 'PUBLMS_PLUGIN_FILE' ) ) {
	add_action(
		'admin_notices',
		static function () {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! current_user_can( 'activate_plugins' ) || null === $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) {
				return;
			}
			echo '<div class="notice notice-warning"><p>';
			esc_html_e( 'Two copies of WPInterface LMS are active. Only one runs at a time, so please deactivate the one you no longer need.', 'wpinterface-lms' );
			echo '</p></div>';
		}
	);
	return;
}

define( 'PUBLMS_VERSION', '1.0.2' );
define( 'PUBLMS_PLUGIN_FILE', __FILE__ );
define( 'PUBLMS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PUBLMS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PUBLMS_MIN_PHP', '8.1' );
define( 'PUBLMS_MIN_WP', '6.9' );
// Stores are optional: the WooCommerce and Easy Digital Downloads bridges switch on from these versions.
define( 'PUBLMS_MIN_WC', '10.0' );
define( 'PUBLMS_MIN_EDD', '3.3' );

// Stop before loading any PHP 8.1 syntax on an older runtime.
if ( version_compare( PHP_VERSION, PUBLMS_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>';
			printf(
				/* translators: 1: required PHP version, 2: current PHP version. */
				esc_html__( 'WPInterface LMS needs PHP %1$s or newer. This site runs PHP %2$s.', 'wpinterface-lms' ),
				esc_html( PUBLMS_MIN_PHP ),
				esc_html( PHP_VERSION )
			);
			echo '</p></div>';
		}
	);
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
\PublicLMS\Autoloader::register( 'PublicLMS\\', __DIR__ . '/src/' );
require_once __DIR__ . '/src/functions.php';

// The Pro edition registers itself here. Free builds ship without this file.
if ( is_readable( __DIR__ . '/src/Pro/bootstrap.php' ) ) {
	require_once __DIR__ . '/src/Pro/bootstrap.php';
}

// Development-only tooling (seeding, fixtures). Release builds ship without this folder.
if ( is_readable( __DIR__ . '/dev/bootstrap.php' ) ) {
	require_once __DIR__ . '/dev/bootstrap.php';
}

register_activation_hook( __FILE__, array( \PublicLMS\Core\Install\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \PublicLMS\Core\Install\Installer::class, 'deactivate' ) );

add_action( 'before_woocommerce_init', array( \PublicLMS\Core\Compatibility::class, 'declare_woocommerce_features' ) );
add_action( 'plugins_loaded', array( \PublicLMS\Plugin::class, 'boot' ), 20 );
