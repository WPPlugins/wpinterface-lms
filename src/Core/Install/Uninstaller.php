<?php
/**
 * Data removal on uninstall.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Install;

use PublicLMS\Content\PostTypes;
use PublicLMS\Content\Taxonomies;
use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Maintenance;
use PublicLMS\Core\Roles;
use PublicLMS\Core\Settings\Field;
use PublicLMS\Core\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Removes plugin data when the site opted in: tables, courses and their curriculum (posts,
 * revisions and meta), terms, options, transients, post and user meta, roles, capabilities,
 * scheduled events and, once every site of a network opted in, network options and site
 * transients. Uploaded files under uploads/wpinterface-lms are left alone:
 * a plugin must not delete what people uploaded without seeing it listed.
 */
final class Uninstaller {

	// Meta keys the plugin writes on posts, terms and users all start with this.
	public const META_PREFIX = '_publms_';

	/**
	 * Whether the site asked for data removal on the current site.
	 *
	 * The option is read directly (the plugin is not booted during uninstall), so the
	 * value goes through the same boolean rules as the settings screen.
	 */
	public static function should_delete_data(): bool {
		$settings = get_option( Options::OPTION, array() );
		return is_array( $settings )
			&& isset( $settings['advanced'] )
			&& is_array( $settings['advanced'] )
			&& Field::parse_bool( $settings['advanced']['delete_data_on_uninstall'] ?? false );
	}

	/**
	 * Remove data on every site that opted in and has no other copy of the plugin active.
	 *
	 * @param string $uninstalling Basename of the copy being uninstalled.
	 * @return int Sites whose data was removed.
	 */
	public static function run( string $uninstalling ): int {
		// The other edition still installed, even switched off, will want the data, e.g. the
		// free edition deleted after upgrading to Pro.
		if ( array() !== PluginCopies::others_installed( $uninstalling ) ) {
			return 0;
		}

		if ( ! is_multisite() ) {
			if ( self::site_may_delete( $uninstalling ) ) {
				self::delete_site_data();
				self::delete_user_meta();
				return 1;
			}
			return 0;
		}

		$cleaned  = 0;
		$all_done = true;
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( (int) $site_id );
			if ( self::site_may_delete( $uninstalling ) ) {
				self::delete_site_data();
				++$cleaned;
			} else {
				$all_done = false;
			}
			restore_current_blog();
		}

		// User meta and network options are shared by the whole network: only clear them when
		// every site opted in.
		if ( $all_done ) {
			self::delete_user_meta();
			self::delete_network_data();
		}
		return $cleaned;
	}

	/**
	 * Whether the current site opted in and no other copy of the plugin is active on it.
	 *
	 * @param string $uninstalling Basename of the copy being uninstalled.
	 */
	public static function site_may_delete( string $uninstalling ): bool {
		return self::should_delete_data() && array() === PluginCopies::others_active( $uninstalling );
	}

	/**
	 * Remove the plugin's data on the current site.
	 */
	public static function delete_site_data(): void {
		global $wpdb;

		( new Schema() )->drop_all();
		Maintenance::unschedule_all();

		$like = $wpdb->esc_like( self::META_PREFIX ) . '%';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Bulk cleanup on uninstall; caches are flushed below.
		// Courses, sections, lessons, quizzes and assignments with their revisions and meta.
		$types        = PostTypes::all();
		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One placeholder per post type; tables through %i.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE pm FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE p.post_type IN ( {$placeholders} ) OR ( p.post_type = 'revision' AND p.post_parent IN ( SELECT id FROM ( SELECT ID AS id FROM %i WHERE post_type IN ( {$placeholders} ) ) AS content ) )",
				...array_merge( array( $wpdb->postmeta, $wpdb->posts ), $types, array( $wpdb->posts ), $types )
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM %i WHERE post_type = 'revision' AND post_parent IN ( SELECT id FROM ( SELECT ID AS id FROM %i WHERE post_type IN ( {$placeholders} ) ) AS content )",
				...array_merge( array( $wpdb->posts, $wpdb->posts ), $types )
			)
		);
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE post_type IN ( {$placeholders} )", ...array_merge( array( $wpdb->posts ), $types ) ) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		// Terms of the plugin's taxonomies.
		foreach ( Taxonomies::all() as $taxonomy ) {
			$term_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s', $wpdb->term_taxonomy, $taxonomy ) ) );
			if ( array() !== $term_ids ) {
				$in = implode( ', ', array_fill( 0, count( $term_ids ), '%d' ) );
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One placeholder per term id.
				$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE term_taxonomy_id IN ( SELECT term_taxonomy_id FROM %i WHERE term_id IN ( {$in} ) )", $wpdb->term_relationships, $wpdb->term_taxonomy, ...$term_ids ) );
				$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE term_id IN ( {$in} )", $wpdb->termmeta, ...$term_ids ) );
				$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE term_id IN ( {$in} )", $wpdb->term_taxonomy, ...$term_ids ) );
				$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE term_id IN ( {$in} )", $wpdb->terms, ...$term_ids ) );
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			}
		}

		// Meta on other posts (pages the plugin created, store products linked to courses).
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s OR meta_key LIKE %s', $wpdb->postmeta, $like, $wpdb->esc_like( 'publms_' ) . '%' ) );

		// Options, transients and (single site) site transients such as Pro's update cache.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s',
				$wpdb->options,
				$wpdb->esc_like( 'publms_' ) . '%',
				$wpdb->esc_like( '_transient_publms_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_publms_' ) . '%',
				$wpdb->esc_like( '_site_transient_publms_' ) . '%',
				$wpdb->esc_like( '_site_transient_timeout_publms_' ) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		Capabilities::remove();
		Roles::remove();
		wp_cache_flush();
	}

	/**
	 * Remove the plugin's network options and site transients (multisite): Pro's network
	 * license and its update cache, a site transient that lives with the network's options.
	 */
	public static function delete_network_data(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Bulk cleanup on uninstall; caches are flushed below.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE site_id = %d AND ( meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s )',
				$wpdb->sitemeta,
				get_current_network_id(),
				$wpdb->esc_like( 'publms_' ) . '%',
				$wpdb->esc_like( '_site_transient_publms_' ) . '%',
				$wpdb->esc_like( '_site_transient_timeout_publms_' ) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();
	}

	/**
	 * Remove the plugin's user meta (network-wide on multisite).
	 */
	public static function delete_user_meta(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Bulk cleanup on uninstall; the cache is flushed below.
		// Both prefixes: a few keys (marketing consent, payout details) have no leading underscore.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s OR meta_key LIKE %s', $wpdb->usermeta, $wpdb->esc_like( self::META_PREFIX ) . '%', $wpdb->esc_like( 'publms_' ) . '%' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();
	}
}
