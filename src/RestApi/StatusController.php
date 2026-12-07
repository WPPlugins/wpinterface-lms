<?php
/**
 * /wp-json/wpinterface-lms/v1/status.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\RestApi;

use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\StatusReport;

defined( 'ABSPATH' ) || exit;

/**
 * The status checks and the feature report, for the admin app and the Abilities API.
 */
final class StatusController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param StatusReport $report   Status checks.
	 * @param Features     $features Feature availability.
	 */
	public function __construct(
		private readonly StatusReport $report,
		private readonly Features $features
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/status',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get' ),
					'permission_callback' => self::requires( Capabilities::MANAGE_LMS ),
				),
				'schema' => array( $this, 'schema' ),
			)
		);
	}

	/**
	 * GET /status.
	 */
	public function get(): \WP_REST_Response {
		return self::private_response( $this->data() );
	}

	/**
	 * The report as data.
	 *
	 * @return array{version: string, edition: string, overall: string, checks: list<array<string, mixed>>, features: array<string, array<string, mixed>>}
	 */
	public function data(): array {
		return array(
			'version'  => PUBLMS_VERSION,
			'edition'  => $this->features->edition(),
			'overall'  => $this->report->overall(),
			'checks'   => $this->report->checks(),
			'features' => $this->features->report(),
		);
	}

	/**
	 * The status resource's JSON schema.
	 *
	 * @return array<string, mixed>
	 */
	public function schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'publms-status',
			'type'       => 'object',
			'properties' => array(
				'version'  => array( 'type' => 'string' ),
				'edition'  => array(
					'type' => 'string',
					'enum' => array( 'lite', 'pro' ),
				),
				'overall'  => array(
					'type' => 'string',
					'enum' => array( StatusReport::GOOD, StatusReport::WARNING, StatusReport::CRITICAL ),
				),
				'checks'   => array( 'type' => 'array' ),
				'features' => array( 'type' => 'object' ),
			),
		);
	}
}
