<?php
/**
 * Migration routes.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Migration;

use PublicLMS\Core\Capabilities;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Everything here needs publms_manage_lms.
 *
 * - GET /migration: the plugins found on this site, the job's progress and the last preview
 * - POST /migration/start { source }
 * - POST /migration/preview { source, restart }: one step of a dry run (R9) that writes nothing;
 *   repeat until its status is no longer "running"
 * - POST /migration/cancel
 */
final class MigrationController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param Migrator $migrator Migrator.
	 */
	public function __construct( private readonly Migrator $migrator ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$manage = self::requires( Capabilities::MANAGE_LMS );
		register_rest_route(
			self::NAMESPACE,
			'/migration',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => fn() => self::private_response(
					array(
						'sources' => $this->migrator->detected(),
						'job'     => $this->migrator->poll(),
						'preview' => $this->migrator->last_preview(),
					)
				),
				'permission_callback' => $manage,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/migration/start',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => function ( \WP_REST_Request $request ) {
					$job = $this->migrator->start( (string) $request['source'] );
					return is_wp_error( $job ) ? $job : self::private_response( array( 'job' => $job ) );
				},
				'permission_callback' => $manage,
				'args'                => array(
					'source' => array(
						'type'              => 'string',
						'required'          => true,
						'pattern'           => '^[a-z0-9-]+$',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/migration/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => function ( \WP_REST_Request $request ) {
					$preview = $this->migrator->preview( (string) $request['source'], (bool) $request['restart'] );
					return is_wp_error( $preview ) ? $preview : self::private_response( array( 'preview' => $preview ) );
				},
				'permission_callback' => $manage,
				'args'                => array(
					'source'  => array(
						'type'              => 'string',
						'required'          => true,
						'pattern'           => '^[a-z0-9-]+$',
						'sanitize_callback' => 'sanitize_key',
					),
					'restart' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/migration/cancel',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn() => self::private_response( array( 'job' => $this->migrator->cancel() ) ),
				'permission_callback' => $manage,
			)
		);
	}
}
