<?php
/**
 * /wp-json/wpinterface-lms/v1/settings.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\RestApi;

use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\Settings\KeyCipher;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Core\Settings\SettingsRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's settings for the admin app: values with their schema (type, choices, bounds),
 * and partial updates. Administrators only (publms_manage_lms); secret fields are write-only:
 * they are stored encrypted and only whether one is saved is ever sent.
 */
final class SettingsController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param Options          $options  Settings.
	 * @param SettingsRegistry $registry Settings schema.
	 * @param Features         $features Feature availability.
	 */
	public function __construct(
		private readonly Options $options,
		private readonly SettingsRegistry $registry,
		private readonly Features $features
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get' ),
					'permission_callback' => self::requires( Capabilities::MANAGE_LMS ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => self::requires( Capabilities::MANAGE_LMS ),
					'args'                => array(
						'values' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
				'schema' => array( $this, 'schema' ),
			)
		);
	}

	/**
	 * GET /settings.
	 */
	public function get(): \WP_REST_Response {
		return $this->response();
	}

	/**
	 * PUT or PATCH /settings with { values: { section: { field: value } } }. Unknown, locked and
	 * secret fields are ignored; the rest is sanitized by the schema.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function update( \WP_REST_Request $request ): \WP_REST_Response {
		$input = array();
		foreach ( (array) $request['values'] as $section_id => $fields ) {
			$section = $this->registry->sections()[ (string) $section_id ] ?? null;
			if ( null === $section || ! is_array( $fields ) || ( null !== $section->feature && ! $this->features->is_available( $section->feature ) ) || self::managed( (string) $section_id ) ) {
				continue;
			}
			foreach ( $fields as $field_id => $value ) {
				$field = $section->fields[ (string) $field_id ] ?? null;
				if ( null === $field || ( null !== $field->feature && ! $this->features->is_available( $field->feature ) ) ) {
					continue;
				}
				if ( $field->secret ) {
					// Write-only: a new value is encrypted, null removes it, '' keeps what is saved.
					if ( null === $value ) {
						$input[ (string) $section_id ][ (string) $field_id ] = '';
					} elseif ( is_string( $value ) && '' !== trim( $value ) ) {
						$input[ (string) $section_id ][ (string) $field_id ] = KeyCipher::encrypt( trim( sanitize_text_field( $value ) ) );
					}
					continue;
				}
				$input[ (string) $section_id ][ (string) $field_id ] = $value;
			}
		}//end foreach
		if ( array() !== $input ) {
			$this->options->update( $input );
		}
		return $this->response();
	}

	/**
	 * Whether a section is set for this site from elsewhere (a network administrator) and
	 * cannot be changed here.
	 *
	 * @param string $section Section id.
	 */
	public static function managed( string $section ): bool {
		/**
		 * Filter whether a settings section is managed elsewhere and read-only on this site.
		 *
		 * @since 0.8.0
		 * @param bool   $managed Whether it is managed elsewhere.
		 * @param string $section Section id.
		 */
		return (bool) apply_filters( 'publms_settings_section_managed', false, $section );
	}

	/**
	 * Values and their schema.
	 */
	private function response(): \WP_REST_Response {
		$values = $this->options->all();
		$fields = array();
		foreach ( $this->registry->sections() as $section_id => $section ) {
			foreach ( $section->fields as $field_id => $field ) {
				// The free edition shows only what it can do: settings of Pro features are left out.
				if ( ( null !== $section->feature && $this->features->is_locked( $section->feature ) ) || ( null !== $field->feature && $this->features->is_locked( $field->feature ) ) ) {
					unset( $values[ $section_id ][ $field_id ] );
					continue;
				}
				$set = false;
				if ( $field->secret ) {
					$set = '' !== (string) ( $values[ $section_id ][ $field_id ] ?? '' );
					unset( $values[ $section_id ][ $field_id ] );
				}
				$fields[ $section_id ][ $field_id ] = array(
					'type'      => $field->secret ? 'secret' : $field->type,
					'set'       => $set,
					'default'   => $field->default_value,
					'choices'   => array() === $field->options ? null : array_map( 'strval', array_keys( $field->options ) ),
					'min'       => $field->min,
					'max'       => $field->max,
					'feature'   => $field->feature ?? $section->feature,
					'locked'    => ( null !== $section->feature && $this->features->is_locked( $section->feature ) )
						|| ( null !== $field->feature && $this->features->is_locked( $field->feature ) ),
					'available' => ( null === $section->feature || $this->features->is_available( $section->feature ) )
						&& ( null === $field->feature || $this->features->is_available( $field->feature ) ),
					'managed'   => self::managed( (string) $section_id ),
				);
			}//end foreach
		}//end foreach
		return self::private_response(
			array(
				'values' => $values,
				'fields' => $fields,
			)
		);
	}

	/**
	 * The settings resource's JSON schema.
	 *
	 * @return array<string, mixed>
	 */
	public function schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'publms-settings',
			'type'       => 'object',
			'properties' => array(
				'values' => array(
					'type'        => 'object',
					'description' => 'Values by section, then field.',
				),
				'fields' => array(
					'type'        => 'object',
					'description' => 'Each field\'s type, default, choices, bounds and availability, by section.',
					'readonly'    => true,
				),
			),
		);
	}
}
