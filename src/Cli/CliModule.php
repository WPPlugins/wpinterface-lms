<?php
/**
 * WP-CLI commands.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Cli;

use PublicLMS\Container\Container;
use PublicLMS\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `wp publms`: status, settings and pages. Content, enrollment and reports commands
 * join in their phases through the publms_cli_commands action.
 */
final class CliModule implements Module {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'cli';
	}

	/**
	 * Feature from the catalogue that gates this module.
	 */
	public function feature(): string {
		return 'cli';
	}

	/**
	 * Define services.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		unset( $container );
	}

	/**
	 * Attach hooks.
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( \WP_CLI::class ) ) {
			return;
		}
		\WP_CLI::add_command( 'publms status', new StatusCommand( $container ) );
		\WP_CLI::add_command( 'publms settings', new SettingsCommand( $container ) );
		\WP_CLI::add_command( 'publms pages', new PagesCommand( $container ) );

		// Modules boot in order and this one boots before Pro's, so modules' commands are
		// collected once every module has booted.
		add_action(
			'publms_loaded',
			static function () use ( $container ): void {
				/**
				 * Fires when the plugin registers its WP-CLI commands, so modules add theirs.
				 *
				 * @since 0.1.0
				 * @param Container $container Service container.
				 */
				do_action( 'publms_cli_commands', $container );
			}
		);
	}
}
