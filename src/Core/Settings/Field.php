<?php
/**
 * One setting.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Schema for one stored value. Labels live in the admin app, so this stays translation-free
 * and safe to build before `init`.
 */
final class Field {

	/**
	 * Field id, unique within its section.
	 *
	 * @readonly
	 * @var string
	 */
	public string $id;

	/**
	 * Value type, one of the FieldType constants.
	 *
	 * @readonly
	 * @var string
	 */
	public string $type;

	/**
	 * Default value, already valid for the type.
	 *
	 * @readonly
	 * @var mixed
	 */
	public $default_value;

	/**
	 * Allowed values for select types (value => label key).
	 *
	 * @readonly
	 * @var array<string|int, string>
	 */
	public array $options;

	/**
	 * Minimum for numeric types.
	 *
	 * @readonly
	 * @var float|null
	 */
	public ?float $min;

	/**
	 * Maximum for numeric types.
	 *
	 * @readonly
	 * @var float|null
	 */
	public ?float $max;

	/**
	 * Feature id that must be available for the field to apply.
	 *
	 * @readonly
	 * @var string|null
	 */
	public ?string $feature;

	/**
	 * Extra sanitizer run after the type sanitizer.
	 *
	 * @readonly
	 * @var (\Closure(mixed): mixed)|null
	 */
	public ?\Closure $sanitize;

	/**
	 * Whether the value is a credential (API secret). Secrets are left out of settings
	 * exports and masked in listings.
	 *
	 * @readonly
	 * @var bool
	 */
	public bool $secret;

	/**
	 * Constructor.
	 *
	 * @param string                        $id            Field id.
	 * @param string                        $type          One of the FieldType constants.
	 * @param mixed                         $default_value Default value.
	 * @param array<string|int, string>     $options       Allowed values for select types.
	 * @param float|null                    $min           Minimum for numeric types.
	 * @param float|null                    $max           Maximum for numeric types.
	 * @param string|null                   $feature       Feature id gating the field.
	 * @param (\Closure(mixed): mixed)|null $sanitize      Extra sanitizer.
	 * @param bool                          $secret        Whether the value is a credential.
	 *
	 * @throws \InvalidArgumentException When the id is not snake_case or the type is unknown.
	 */
	public function __construct(
		string $id,
		string $type,
		$default_value,
		array $options = array(),
		?float $min = null,
		?float $max = null,
		?string $feature = null,
		?\Closure $sanitize = null,
		bool $secret = false
	) {
		if ( ! preg_match( '/^[a-z][a-z0-9_]*$/', $id ) ) {
			throw new \InvalidArgumentException( esc_html( sprintf( 'Invalid setting field id %s.', $id ) ) );
		}
		if ( ! in_array( $type, FieldType::all(), true ) ) {
			throw new \InvalidArgumentException( esc_html( sprintf( 'Unknown setting type %s for field %s.', $type, $id ) ) );
		}

		$this->id            = $id;
		$this->type          = $type;
		$this->default_value = $default_value;
		$this->options       = $options;
		$this->min           = $min;
		$this->max           = $max;
		$this->feature       = $feature;
		$this->sanitize      = $sanitize;
		$this->secret        = $secret;
	}

	/**
	 * Sanitize a raw value. Invalid values fall back to the default.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed Clean value.
	 */
	public function sanitize( $value ) {
		$clean = $this->sanitize_type( $value );
		return null === $this->sanitize ? $clean : ( $this->sanitize )( $clean );
	}

	/**
	 * Apply the type's sanitizer.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	private function sanitize_type( $value ) {
		switch ( $this->type ) {
			case FieldType::BOOLEAN:
				return $this->to_bool( $value );
			case FieldType::INTEGER:
				return $this->clamp( is_numeric( $value ) ? (int) $value : $this->default_value );
			case FieldType::NUMBER:
				return $this->clamp( is_numeric( $value ) ? (float) $value : $this->default_value );
			case FieldType::TEXT:
				return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $this->default_value;
			case FieldType::TEXTAREA:
				return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : $this->default_value;
			case FieldType::EMAIL:
				return is_scalar( $value ) ? sanitize_email( (string) $value ) : $this->default_value;
			case FieldType::URL:
				return is_scalar( $value ) ? esc_url_raw( (string) $value ) : $this->default_value;
			case FieldType::COLOR:
				return is_scalar( $value ) ? (string) sanitize_hex_color( trim( (string) $value ) ) : $this->default_value;
			case FieldType::SELECT:
				return $this->allowed( $value ) ? $value : $this->default_value;
			case FieldType::MULTI_SELECT:
				return is_array( $value ) ? array_values( array_filter( $value, array( $this, 'allowed' ) ) ) : $this->default_value;
			case FieldType::TEXT_LIST:
				if ( ! is_array( $value ) ) {
					return $this->default_value;
				}
				$items = array_map(
					static function ( $item ): string {
						return is_scalar( $item ) ? sanitize_text_field( (string) $item ) : '';
					},
					$value
				);
				return array_values(
					array_filter(
						$items,
						static function ( string $item ): bool {
							return '' !== $item;
						}
					)
				);
		}//end switch
		return $this->default_value;
	}

	/**
	 * Interpret common boolean spellings: true, 1, "1", "true", "yes" and "on" are true.
	 *
	 * Shared with code that reads the stored option directly (e.g. the uninstaller).
	 *
	 * @param mixed $value Raw value.
	 */
	public static function parse_bool( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), array( '1', 'true', 'yes', 'on' ), true );
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return 0 != $value; // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- 0 and 0.0 are both false.
		}
		return false;
	}

	/**
	 * Whether a raw value is acceptable as-is, so callers can reject bad input instead of
	 * silently storing the default.
	 *
	 * @param mixed $value Raw value.
	 */
	public function is_valid( $value ): bool {
		switch ( $this->type ) {
			case FieldType::BOOLEAN:
				return is_bool( $value )
					|| ( is_int( $value ) && in_array( $value, array( 0, 1 ), true ) )
					|| ( is_string( $value ) && in_array( strtolower( trim( $value ) ), array( '1', '0', 'true', 'false', 'yes', 'no', 'on', 'off' ), true ) );
			case FieldType::INTEGER:
				return is_numeric( $value ) && 0.0 === fmod( (float) $value, 1.0 ) && $this->in_range( (float) $value );
			case FieldType::NUMBER:
				return is_numeric( $value ) && $this->in_range( (float) $value );
			case FieldType::TEXT:
			case FieldType::TEXTAREA:
				return is_scalar( $value );
			case FieldType::EMAIL:
				return is_string( $value ) && ( '' === $value || false !== filter_var( $value, FILTER_VALIDATE_EMAIL ) );
			case FieldType::URL:
				return is_string( $value ) && ( '' === $value || false !== filter_var( $value, FILTER_VALIDATE_URL ) );
			case FieldType::COLOR:
				return is_string( $value ) && ( '' === $value || 1 === preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', $value ) );
			case FieldType::SELECT:
				return $this->allowed( $value );
			case FieldType::MULTI_SELECT:
				return is_array( $value ) && count( $value ) === count( array_filter( $value, array( $this, 'allowed' ) ) );
			case FieldType::TEXT_LIST:
				return is_array( $value ) && count( $value ) === count( array_filter( $value, 'is_scalar' ) );
		}//end switch
		return false;
	}

	/**
	 * Interpret common boolean spellings.
	 *
	 * @param mixed $value Raw value.
	 */
	private function to_bool( $value ): bool {
		return self::parse_bool( $value );
	}

	/**
	 * Whether a number is within min/max.
	 *
	 * @param float $value Number.
	 */
	private function in_range( float $value ): bool {
		return ( null === $this->min || $value >= $this->min ) && ( null === $this->max || $value <= $this->max );
	}

	/**
	 * Keep numbers within min/max.
	 *
	 * @param mixed $value Number.
	 * @return mixed
	 */
	private function clamp( $value ) {
		if ( ! is_int( $value ) && ! is_float( $value ) ) {
			return $value;
		}
		if ( null !== $this->min && $value < $this->min ) {
			$value = FieldType::INTEGER === $this->type ? (int) $this->min : $this->min;
		}
		if ( null !== $this->max && $value > $this->max ) {
			$value = FieldType::INTEGER === $this->type ? (int) $this->max : $this->max;
		}
		return $value;
	}

	/**
	 * Whether a value is one of the allowed option keys.
	 *
	 * @param mixed $value Candidate.
	 */
	private function allowed( $value ): bool {
		return ( is_string( $value ) || is_int( $value ) ) && array_key_exists( $value, $this->options );
	}
}
