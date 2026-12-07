<?php
/**
 * Settings schema registry.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Modules register their sections here. The same schema drives storage, the admin app,
 * REST, WP-CLI and settings import/export.
 */
final class SettingsRegistry {

	/**
	 * Sections keyed by id.
	 *
	 * @var array<string, Section>
	 */
	private array $sections = array();

	/**
	 * Add a section.
	 *
	 * @param Section $section Section.
	 *
	 * @throws \InvalidArgumentException When the id is already registered.
	 */
	public function add( Section $section ): void {
		if ( isset( $this->sections[ $section->id ] ) ) {
			throw new \InvalidArgumentException( esc_html( sprintf( 'Settings section %s is already registered.', $section->id ) ) );
		}
		$this->sections[ $section->id ] = $section;
	}

	/**
	 * Add fields to a registered section (an edition or extension adding its own settings).
	 *
	 * @param string      $section Section id.
	 * @param list<Field> $fields  Fields.
	 *
	 * @throws \InvalidArgumentException When the section is unknown or a field id repeats.
	 */
	public function extend( string $section, array $fields ): void {
		$current = $this->sections[ $section ] ?? null;
		if ( null === $current ) {
			throw new \InvalidArgumentException( esc_html( sprintf( 'Settings section %s is not registered.', $section ) ) );
		}
		$this->sections[ $section ] = new Section( $section, array_merge( array_values( $current->fields ), $fields ), $current->feature );
	}

	/**
	 * All sections.
	 *
	 * @return array<string, Section>
	 */
	public function sections(): array {
		return $this->sections;
	}

	/**
	 * One field, or null.
	 *
	 * @param string $section Section id.
	 * @param string $field   Field id.
	 */
	public function field( string $section, string $field ): ?Field {
		return $this->sections[ $section ]->fields[ $field ] ?? null;
	}

	/**
	 * Default values.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function defaults(): array {
		$defaults = array();
		foreach ( $this->sections as $section_id => $section ) {
			foreach ( $section->fields as $field_id => $field ) {
				$defaults[ $section_id ][ $field_id ] = $field->default_value;
			}
		}
		return $defaults;
	}

	/**
	 * Sanitize a full or partial settings array against the schema.
	 *
	 * Unknown sections and fields are dropped. Missing fields keep the value from $base,
	 * or their default when $base has none.
	 *
	 * @param array<mixed>                        $input Raw input keyed by section then field.
	 * @param array<string, array<string, mixed>> $base  Current values to merge onto.
	 * @return array<string, array<string, mixed>>
	 */
	public function sanitize( array $input, array $base = array() ): array {
		$clean = array();
		foreach ( $this->sections as $section_id => $section ) {
			$raw_section = isset( $input[ $section_id ] ) && is_array( $input[ $section_id ] ) ? $input[ $section_id ] : array();
			foreach ( $section->fields as $field_id => $field ) {
				if ( array_key_exists( $field_id, $raw_section ) ) {
					$clean[ $section_id ][ $field_id ] = $field->sanitize( $raw_section[ $field_id ] );
				} elseif ( isset( $base[ $section_id ] ) && array_key_exists( $field_id, $base[ $section_id ] ) ) {
					$clean[ $section_id ][ $field_id ] = $base[ $section_id ][ $field_id ];
				} else {
					$clean[ $section_id ][ $field_id ] = $field->default_value;
				}
			}
		}
		return $clean;
	}
}
