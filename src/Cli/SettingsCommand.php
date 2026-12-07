<?php
/**
 * WP-CLI: wp publms settings.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Cli;

use PublicLMS\Container\Container;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Core\Settings\SettingsRegistry;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Read and write the plugin's settings.
 */
final class SettingsCommand {

	/**
	 * Constructor.
	 *
	 * @param Container $container Service container.
	 */
	public function __construct( private readonly Container $container ) {
	}

	/**
	 * List every setting with its value.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table (default), json, csv or yaml.
	 *
	 * ## EXAMPLES
	 *
	 *     wp publms settings list
	 *
	 * @subcommand list
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function list_( array $args, array $assoc_args ): void {
		unset( $args );
		$rows = array();
		foreach ( $this->registry()->sections() as $section_id => $section ) {
			foreach ( $section->fields as $field_id => $field ) {
				$value  = $this->options()->get( $section_id, $field_id );
				$rows[] = array(
					'setting' => $section_id . '.' . $field_id,
					'type'    => $field->type,
					'value'   => $field->secret ? '********' : self::display( $value ),
				);
			}
		}
		WP_CLI\Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, array( 'setting', 'type', 'value' ) );
	}

	/**
	 * Get one setting.
	 *
	 * ## OPTIONS
	 *
	 * <setting>
	 * : section.field
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function get( array $args, array $assoc_args ): void {
		unset( $assoc_args );
		[ $section, $field ] = $this->split( (string) ( $args[0] ?? '' ) );
		$schema              = $this->registry()->field( $section, $field );
		if ( null === $schema ) {
			WP_CLI::error( sprintf( 'Unknown setting %s.%s.', $section, $field ) );
		}
		WP_CLI::line( self::display( $this->options()->get( $section, $field ) ) );
	}

	/**
	 * Set one setting.
	 *
	 * ## OPTIONS
	 *
	 * <setting>
	 * : section.field
	 *
	 * <value>
	 * : The value. Lists take comma-separated values; booleans take 1/0, true/false, yes/no.
	 *
	 * ## EXAMPLES
	 *
	 *     wp publms settings set general.courses_per_page 24
	 *     wp publms settings set learning.complete_mode automatic
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function set( array $args, array $assoc_args ): void {
		unset( $assoc_args );
		[ $section, $field ] = $this->split( (string) ( $args[0] ?? '' ) );
		$schema              = $this->registry()->field( $section, $field );
		if ( null === $schema ) {
			WP_CLI::error( sprintf( 'Unknown setting %s.%s.', $section, $field ) );
		}
		$raw   = (string) ( $args[1] ?? '' );
		$value = in_array( $schema->type, array( 'textlist', 'multiselect' ), true ) ? array_map( 'trim', explode( ',', $raw ) ) : $raw;
		$saved = $this->options()->set( $section, $field, $value );
		WP_CLI::success( sprintf( '%s.%s = %s', $section, $field, self::display( $saved ) ) );
	}

	/**
	 * Restore every default.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function reset( array $args, array $assoc_args ): void {
		unset( $args );
		WP_CLI::confirm( 'Restore every setting to its default?', $assoc_args );
		$this->options()->reset();
		WP_CLI::success( 'Settings reset.' );
	}

	/**
	 * Export the settings as JSON (secrets left out).
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function export( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );
		WP_CLI::line( $this->options()->export() );
	}

	/**
	 * Import settings from a JSON file produced by export.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the JSON file.
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function import( array $args, array $assoc_args ): void {
		unset( $assoc_args );
		$file = (string) ( $args[0] ?? '' );
		if ( '' === $file || ! is_readable( $file ) ) {
			WP_CLI::error( 'File not found.' );
		}
		try {
			$this->options()->import( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file given on the command line.
		} catch ( \InvalidArgumentException $e ) {
			WP_CLI::error( $e->getMessage() );
		}
		WP_CLI::success( 'Settings imported.' );
	}

	/**
	 * A value as the command line shows it: booleans as true/false, lists as JSON.
	 *
	 * @param mixed $value Value.
	 */
	private static function display( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		if ( is_scalar( $value ) || null === $value ) {
			return (string) $value;
		}
		return (string) wp_json_encode( $value );
	}

	/**
	 * Split "section.field".
	 *
	 * @param string $setting Setting name.
	 * @return array{0: string, 1: string}
	 */
	private function split( string $setting ): array {
		$parts = explode( '.', $setting, 2 );
		return array( (string) ( $parts[0] ?? '' ), (string) ( $parts[1] ?? '' ) );
	}

	/**
	 * Settings.
	 */
	private function options(): Options {
		return $this->container->get( Options::class );
	}

	/**
	 * Schema.
	 */
	private function registry(): SettingsRegistry {
		return $this->container->get( SettingsRegistry::class );
	}
}
