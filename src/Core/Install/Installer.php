<?php
/**
 * Activation and deactivation.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Install;

use PublicLMS\Core\Logger;
use PublicLMS\Core\Maintenance;
use PublicLMS\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Runs from the activation hooks, where the container has not booted.
 */
final class Installer {

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::install_site();
				restore_current_blog();
			}
			return;
		}
		self::install_site();
	}

	/**
	 * Install on the current site.
	 */
	public static function install_site(): void {
		$logger = new Logger( static fn(): bool => false );
		( new Upgrader( new Schema(), Plugin::edition()->name(), $logger ) )->run();
	}

	/**
	 * Install on a site created after network activation. Hooked to wp_initialize_site.
	 *
	 * @param \WP_Site $site New site.
	 */
	public static function on_new_site( \WP_Site $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( PUBLMS_PLUGIN_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::install_site();
		restore_current_blog();
	}

	/**
	 * A deleted site's tables, so WordPress drops ours with its own. Hooked to wpmu_drop_tables.
	 *
	 * @param mixed $tables  Tables WordPress drops.
	 * @param mixed $site_id Site being deleted.
	 * @return array<int|string, string>
	 */
	public static function site_tables( $tables, $site_id = 0 ): array {
		global $wpdb;
		$tables = is_array( $tables ) ? $tables : array();
		$prefix = $wpdb->get_blog_prefix( (int) $site_id );
		foreach ( array_keys( ( new Schema() )->definitions() ) as $name ) {
			$tables[ 'publms_' . $name ] = $prefix . 'publms_' . $name;
		}
		return $tables;
	}

	/**
	 * Deactivation hook: stop scheduled events. Data stays until uninstall.
	 *
	 * Events are left alone while another copy (free or Pro) stays active, because both
	 * editions share them; maintenance re-books them on init.
	 *
	 * @param bool $network_wide Whether the plugin is being network-deactivated.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		$current = plugin_basename( PUBLMS_PLUGIN_FILE );

		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::unschedule_unless_shared( $current );
				restore_current_blog();
			}
			return;
		}
		self::unschedule_unless_shared( $current );
	}

	/**
	 * Clear this plugin's scheduled events on the current site, unless another copy is active.
	 *
	 * @param string $current Basename of the copy being deactivated.
	 */
	private static function unschedule_unless_shared( string $current ): void {
		if ( array() !== PluginCopies::others_active( $current ) ) {
			return;
		}
		Maintenance::unschedule_all();
	}
}
