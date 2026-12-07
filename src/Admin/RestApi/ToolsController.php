<?php
/**
 * Tools, settings import and export, and the setup wizard.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin\RestApi;

use PublicLMS\Admin\Tools;
use PublicLMS\Content\Taxonomies;
use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Settings\Options;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Everything here needs publms_manage_lms.
 *
 * - POST /tools/recount (batched with offset), /tools/rebuild, /tools/caches, /tools/pages,
 *   /tools/sample
 * - GET /settings/export, POST /settings/import
 * - GET /setup, POST /setup (steps: pages, sample, settings, finish)
 */
final class ToolsController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param Tools   $tools   Tools.
	 * @param Options $options Settings.
	 */
	public function __construct(
		private readonly Tools $tools,
		private readonly Options $options
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$manage = self::requires( Capabilities::MANAGE_LMS );
		register_rest_route(
			self::NAMESPACE,
			'/tools/(?P<tool>recount|rebuild|caches|pages|sample)',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'run' ),
				'permission_callback' => $manage,
				'args'                => array(
					'offset' => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/export',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => fn() => self::private_response( json_decode( $this->options->export(), true ) ),
				'permission_callback' => $manage,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/import',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import' ),
				'permission_callback' => $manage,
				'args'                => array(
					'json' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/setup',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn() => self::private_response( $this->tools->setup_state() ),
					'permission_callback' => $manage,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'setup' ),
					'permission_callback' => $manage,
					'args'                => array(
						'step'   => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( 'pages', 'sample', 'settings', 'finish' ),
						),
						'values' => array(
							'type'    => 'object',
							'default' => array(),
						),
					),
				),
			)
		);
	}

	/**
	 * POST /tools/{tool}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function run( \WP_REST_Request $request ) {
		$tool = (string) $request['tool'];
		switch ( $tool ) {
			case 'recount':
				return self::private_response( $this->tools->recount( (int) $request['offset'] ) );
			case 'rebuild':
				return self::private_response( array( 'courses' => $this->tools->rebuild_curricula() ) );
			case 'caches':
				return self::private_response( array( 'courses' => $this->tools->clear_caches() ) );
			case 'pages':
				return self::private_response( array( 'pages' => $this->tools->create_pages() ) );
			default:
				$existed = $this->tools->existing_sample() > 0;
				$id      = $this->tools->sample_course();
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				return self::private_response(
					array(
						'course'  => $id,
						'url'     => (string) get_permalink( $id ),
						'edit'    => \PublicLMS\Admin\BuilderPage::url( $id ),
						// Whether it was there already (it is made once).
						'existed' => $existed,
					)
				);
		}//end switch
	}

	/**
	 * POST /settings/import.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function import( \WP_REST_Request $request ) {
		try {
			$this->options->import( (string) $request['json'] );
		} catch ( \InvalidArgumentException $e ) {
			return self::bad_request( 'import', __( 'This file is not a WPInterface LMS settings export.', 'wpinterface-lms' ) );
		}
		return self::private_response( array( 'values' => $this->options->all() ) );
	}

	/**
	 * POST /setup: one step of the wizard.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function setup( \WP_REST_Request $request ) {
		switch ( (string) $request['step'] ) {
			case 'pages':
				$this->tools->create_pages();
				Taxonomies::create_default_levels();
				break;
			case 'sample':
				$id = $this->tools->sample_course();
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				break;
			case 'settings':
				// Only the few choices the wizard offers; the rest stays on the Settings screen.
				$allowed = array(
					'learning' => array( 'complete_mode', 'allow_retake', 'reviews_moderation' ),
					'general'  => array( 'instructor_registration', 'instructor_review', 'public_profiles' ),
				);
				$input   = array();
				foreach ( (array) $request['values'] as $section => $fields ) {
					foreach ( (array) $fields as $field => $value ) {
						if ( in_array( (string) $field, $allowed[ (string) $section ] ?? array(), true ) ) {
							$input[ (string) $section ][ (string) $field ] = $value;
						}
					}
				}
				if ( array() !== $input ) {
					$this->options->update( $input );
				}
				break;
			default:
				// The pages step is skipped when every page exists, so the levels come here too.
				Taxonomies::create_default_levels();
				$this->tools->finish_setup();
				break;
		}//end switch
		return self::private_response( $this->tools->setup_state() );
	}
}
