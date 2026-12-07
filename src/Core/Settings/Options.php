<?php
/**
 * Stored settings.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Settings;

use PublicLMS\Core\AutoOption;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the publms_settings option through the schema.
 */
final class Options {

	public const OPTION = 'publms_settings';

	/**
	 * Resolved values for this request.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private ?array $values = null;

	/**
	 * Schema.
	 *
	 * @var SettingsRegistry
	 */
	private SettingsRegistry $registry;

	/**
	 * Constructor.
	 *
	 * @param SettingsRegistry $registry Schema.
	 */
	public function __construct( SettingsRegistry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * One value. Falls back to the default; null when the field is unknown.
	 *
	 * @param string $section Section id.
	 * @param string $field   Field id.
	 * @return mixed
	 */
	public function get( string $section, string $field ) {
		$values = $this->all();
		$schema = $this->registry->field( $section, $field );
		if ( isset( $values[ $section ] ) && array_key_exists( $field, $values[ $section ] ) ) {
			// Credentials are stored encrypted (KeyCipher) and read in plain text.
			return null !== $schema && $schema->secret && is_string( $values[ $section ][ $field ] ) ? KeyCipher::decrypt( $values[ $section ][ $field ] ) : $values[ $section ][ $field ];
		}
		return null === $schema ? null : $schema->default_value;
	}

	/**
	 * Every value, defaults filled in.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function all(): array {
		if ( null === $this->values ) {
			$stored = AutoOption::get( self::OPTION, array() );
			$stored = is_array( $stored ) ? $stored : array();

			/**
			 * Filter the stored settings before they are read, e.g. so a network uses the main
			 * site's values for some sections (Pro).
			 *
			 * @since 0.8.0
			 * @param array<mixed> $stored Stored option.
			 */
			$stored = (array) apply_filters( 'publms_stored_settings', $stored );
			// Stored values are re-sanitized: the option may have been written outside this class.
			$this->values = $this->registry->sanitize( $this->known_values( $stored ) );
		}
		return $this->values;
	}

	/**
	 * Update some values. Unchanged fields are kept.
	 *
	 * @param array<mixed> $input Raw values keyed by section then field.
	 * @return array<string, array<string, mixed>> Saved values.
	 */
	public function update( array $input ): array {
		$values = $this->registry->sanitize( $input, $this->all() );
		$this->save( $values );
		return $values;
	}

	/**
	 * Update one value.
	 *
	 * @param string $section Section id.
	 * @param string $field   Field id.
	 * @param mixed  $value   Raw value.
	 * @return mixed Saved value.
	 *
	 * @throws \InvalidArgumentException When the field is unknown.
	 */
	public function set( string $section, string $field, $value ) {
		if ( null === $this->registry->field( $section, $field ) ) {
			throw new \InvalidArgumentException( esc_html( sprintf( 'Unknown setting %s.%s.', $section, $field ) ) );
		}
		return $this->update( array( $section => array( $field => $value ) ) )[ $section ][ $field ];
	}

	/**
	 * Restore every default.
	 */
	public function reset(): void {
		$this->save( $this->registry->defaults() );
	}

	/**
	 * Export as JSON. Secrets (API keys) are left out; importing keeps the site's own.
	 */
	public function export(): string {
		$settings = $this->all();
		foreach ( $this->registry->sections() as $section_id => $section ) {
			foreach ( $section->fields as $field_id => $field ) {
				if ( $field->secret ) {
					unset( $settings[ $section_id ][ $field_id ] );
				}
			}
		}
		return (string) wp_json_encode(
			array(
				'plugin'   => 'wpinterface-lms',
				'version'  => defined( 'PUBLMS_VERSION' ) ? PUBLMS_VERSION : '',
				'settings' => $settings,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * Import from JSON produced by export(). Values pass through the schema.
	 *
	 * @param string $json Exported settings.
	 * @return array<string, array<string, mixed>> Saved values.
	 *
	 * @throws \InvalidArgumentException When the JSON is not a settings export.
	 */
	public function import( string $json ): array {
		$data = json_decode( $json, true );
		// Exports made before the plugin was renamed (1.0.0) say public-learning-management-system.
		if ( ! is_array( $data ) || ! in_array( $data['plugin'] ?? '', array( 'wpinterface-lms', 'public-learning-management-system' ), true ) || ! is_array( $data['settings'] ?? null ) ) {
			throw new \InvalidArgumentException( 'This is not a WPInterface LMS settings export.' );
		}
		return $this->update( $data['settings'] );
	}

	/**
	 * Forget the request cache, so the next read comes from the database (after another process,
	 * a test rollback or a direct update_option() changed the option).
	 */
	public function refresh(): void {
		$this->values = null;
	}

	/**
	 * Persist values and refresh the request cache.
	 *
	 * @param array<string, array<string, mixed>> $values Clean values.
	 */
	private function save( array $values ): void {
		// Keep what this edition does not register (Pro's settings while the free edition runs),
		// so switching editions loses nothing.
		$stored = get_option( self::OPTION, array() );
		$kept   = $values;
		foreach ( is_array( $stored ) ? $stored : array() as $section_id => $fields ) {
			if ( ! is_array( $fields ) ) {
				continue;
			}
			foreach ( $fields as $field_id => $value ) {
				if ( null === $this->registry->field( (string) $section_id, (string) $field_id ) ) {
					$kept[ $section_id ][ $field_id ] = $value;
				}
			}
		}
		update_option( self::OPTION, $kept, true );
		$this->values = $values;

		/**
		 * Fires after settings are saved.
		 *
		 * @since 0.1.0
		 * @param array<string, array<string, mixed>> $values Saved values.
		 */
		do_action( 'publms_settings_saved', $values );
	}

	/**
	 * Keep only stored values whose section and field still exist.
	 *
	 * @param array<mixed> $stored Stored option.
	 * @return array<string, array<string, mixed>>
	 */
	private function known_values( array $stored ): array {
		$known = array();
		foreach ( $this->registry->sections() as $section_id => $section ) {
			if ( ! isset( $stored[ $section_id ] ) || ! is_array( $stored[ $section_id ] ) ) {
				continue;
			}
			foreach ( $section->fields as $field_id => $field ) {
				if ( array_key_exists( $field_id, $stored[ $section_id ] ) ) {
					$known[ $section_id ][ $field_id ] = $stored[ $section_id ][ $field_id ];
				}
			}
		}
		return $known;
	}
}
