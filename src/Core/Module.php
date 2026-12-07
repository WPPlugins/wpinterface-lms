<?php
/**
 * Module contract.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

use PublicLMS\Container\Container;

defined( 'ABSPATH' ) || exit;

/**
 * A self-contained slice of the plugin: it defines services, then attaches hooks.
 */
interface Module {

	/**
	 * Unique module id.
	 */
	public function id(): string;

	/**
	 * Feature id from the catalogue that gates this module, or null when it always loads.
	 */
	public function feature(): ?string;

	/**
	 * Define services. Must not attach hooks or read options.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void;

	/**
	 * Attach hooks. Runs after every available module has registered.
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void;
}
