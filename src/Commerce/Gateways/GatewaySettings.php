<?php
/**
 * Gateway settings.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Gateways;

defined( 'ABSPATH' ) || exit;

/**
 * Each gateway's settings, in an option of their own that is never autoloaded or exported
 * (ADR 0001, decision 8). Secret fields are write-only: the admin sees whether one is set and
 * its last four characters, never the value.
 */
final class GatewaySettings {

	public const OPTION = 'publms_gateways';

	/**
	 * One value.
	 *
	 * @param string $gateway Gateway.
	 * @param string $key     Field.
	 * @param mixed  $fallback Value when unset.
	 * @return mixed
	 */
	public function get( string $gateway, string $key, $fallback = '' ) {
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		return $all[ $gateway ][ $key ] ?? $fallback;
	}

	/**
	 * Save values for a gateway from its fields. Secrets change only when a new value is given;
	 * null clears one.
	 *
	 * @param PaymentGateway       $gateway Gateway.
	 * @param array<string, mixed> $input   Values.
	 */
	public function save( PaymentGateway $gateway, array $input ): void {
		$all     = get_option( self::OPTION, array() );
		$all     = is_array( $all ) ? $all : array();
		$current = (array) ( $all[ $gateway->id() ] ?? array() );
		foreach ( $gateway->fields() as $field ) {
			$id = $field['id'];
			if ( ! array_key_exists( $id, $input ) ) {
				continue;
			}
			$value = $input[ $id ];
			switch ( $field['type'] ) {
				case 'toggle':
					$current[ $id ] = in_array( $value, array( true, 1, '1', 'true' ), true );
					break;
				case 'select':
					$current[ $id ] = is_string( $value ) && isset( ( $field['choices'] ?? array() )[ $value ] ) ? $value : ( $field['default'] ?? '' );
					break;
				case 'textarea':
					$current[ $id ] = is_scalar( $value ) ? wp_kses_post( (string) $value ) : '';
					break;
				case 'secret':
					if ( null === $value ) {
						unset( $current[ $id ] );
					} elseif ( is_string( $value ) && '' !== trim( $value ) ) {
						$current[ $id ] = trim( sanitize_text_field( $value ) );
					}
					break;
				default:
					$current[ $id ] = is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';
			}
		}//end foreach
		$all[ $gateway->id() ] = $current;
		update_option( self::OPTION, $all, false );
	}

	/**
	 * A gateway's settings for the admin: values, with secrets replaced by whether they are set.
	 *
	 * @param PaymentGateway $gateway Gateway.
	 * @return list<array<string, mixed>>
	 */
	public function describe( PaymentGateway $gateway ): array {
		$out = array();
		foreach ( $gateway->fields() as $field ) {
			$value = $this->get( $gateway->id(), $field['id'], $field['default'] ?? ( 'toggle' === $field['type'] ? false : '' ) );
			if ( 'secret' === $field['type'] ) {
				$set   = is_string( $value ) && '' !== $value;
				$value = array(
					'set'  => $set,
					'hint' => $set ? '…' . substr( (string) $value, -4 ) : '',
				);
			}
			$out[] = $field + array( 'value' => $value );
		}
		return $out;
	}
}
