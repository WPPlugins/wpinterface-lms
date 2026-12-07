<?php
/**
 * A group of settings.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings section, stored as one key of the publms_settings option.
 */
final class Section {

	/**
	 * Section id.
	 *
	 * @readonly
	 * @var string
	 */
	public string $id;

	/**
	 * Fields keyed by id.
	 *
	 * @readonly
	 * @var array<string, Field>
	 */
	public array $fields;

	/**
	 * Feature id gating the whole section.
	 *
	 * @readonly
	 * @var string|null
	 */
	public ?string $feature;

	/**
	 * Constructor.
	 *
	 * @param string      $id      Section id.
	 * @param list<Field> $fields  Fields.
	 * @param string|null $feature Feature id gating the whole section.
	 *
	 * @throws \InvalidArgumentException When the id is invalid or a field id repeats.
	 */
	public function __construct( string $id, array $fields, ?string $feature = null ) {
		if ( ! preg_match( '/^[a-z][a-z0-9_]*$/', $id ) ) {
			throw new \InvalidArgumentException( esc_html( sprintf( 'Invalid settings section id %s.', $id ) ) );
		}
		$keyed = array();
		foreach ( $fields as $field ) {
			if ( isset( $keyed[ $field->id ] ) ) {
				throw new \InvalidArgumentException( esc_html( sprintf( 'Duplicate field %s in section %s.', $field->id, $id ) ) );
			}
			$keyed[ $field->id ] = $field;
		}

		$this->id      = $id;
		$this->fields  = $keyed;
		$this->feature = $feature;
	}
}
