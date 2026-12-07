<?php
/**
 * Compatibility declarations.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Tells WooCommerce which of its features the plugin supports. Hooked to before_woocommerce_init
 * from the main file, so it runs even when WooCommerce boots before this plugin.
 */
final class Compatibility {

	/**
	 * The plugin reads orders through WooCommerce's API only, so HPOS and the block checkout work.
	 */
	public static function declare_woocommerce_features(): void {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			return;
		}
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PUBLMS_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PUBLMS_PLUGIN_FILE, true );
	}
}
