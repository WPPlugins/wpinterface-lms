<?php
/**
 * Abilities API registrations.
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
 * Registers the plugin's abilities with WordPress's Abilities API (6.9+), so agents, WP-CLI and
 * the MCP adapter can drive the LMS (plan Section 4.8, D4). Phase 0 registers the status
 * ability; content and enrollment abilities join in their phases through the
 * publms_register_abilities action. On a WordPress without the API nothing happens.
 */
final class Abilities {

	public const CATEGORY = 'wpinterface-lms';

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
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register' ) );
	}

	/**
	 * The plugin's ability category.
	 */
	public function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'WPInterface LMS', 'wpinterface-lms' ),
				'description' => __( 'Courses, enrollment, progress and reports.', 'wpinterface-lms' ),
			)
		);
	}

	/**
	 * Register the abilities.
	 */
	public function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		wp_register_ability(
			self::CATEGORY . '/status',
			array(
				'label'               => __( 'LMS status', 'wpinterface-lms' ),
				'description'         => __( 'Report the edition, database, roles, pages and feature availability of WPInterface LMS.', 'wpinterface-lms' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array( 'type' => 'object' ),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'version'  => array( 'type' => 'string' ),
						'edition'  => array( 'type' => 'string' ),
						'overall'  => array( 'type' => 'string' ),
						'checks'   => array( 'type' => 'array' ),
						'features' => array( 'type' => 'object' ),
					),
				),
				'execute_callback'    => fn(): array => array(
					'version'  => PUBLMS_VERSION,
					'edition'  => $this->features->edition(),
					'overall'  => $this->report->overall(),
					'checks'   => $this->report->checks(),
					'features' => $this->features->report(),
				),
				'permission_callback' => static fn(): bool => current_user_can( Capabilities::MANAGE_LMS ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'idempotent'  => true,
						'destructive' => false,
					),
					'show_in_rest' => true,
				),
			)
		);

		/**
		 * Fires when the plugin registers its abilities, so modules add theirs.
		 *
		 * @since 0.1.0
		 * @param string $category The plugin's ability category.
		 */
		do_action( 'publms_register_abilities', self::CATEGORY );
	}
}
