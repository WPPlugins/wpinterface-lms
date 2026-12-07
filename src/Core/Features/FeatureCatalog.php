<?php
/**
 * The single source of truth for the free / Pro split.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Features;

defined( 'ABSPATH' ) || exit;

/**
 * Every feature from docs/DEVELOPMENT-PLAN.md Section 4, with its tier. The boundary (plan
 * Section 3.3, revised 2026-11-09): the free edition holds what an individual needs, Pro what
 * organizations need (teams, scale, compliance, identity, AI, integrations). Selling follows
 * Tutor LMS's model: native checkout with Offline, Stripe and PayPal is free; subscriptions,
 * memberships, bundles, gifting and other gateways are Pro.
 *
 * "plan" is the row id in the plan's feature tables; "release" is the target release.
 */
final class FeatureCatalog {

	public const LITE = 'lite';
	public const PRO  = 'pro';

	/**
	 * Pro features only the top license plan unlocks (plan Section 3.3: white label, which
	 * includes terminology, I11). The license's plan is read from its EDD price id
	 * (LicenseProvider::top_plan()).
	 */
	public const TOP_PLAN = array( 'white_label' );

	/**
	 * All features.
	 *
	 * @return array<string, array{tier: string, plan: string, release: string}>
	 */
	public static function all(): array {
		$features = array(
			// 4.1 Content model and builder.
			'courses'                 => array( self::LITE, 'B1', '1.0' ),
			'sections'                => array( self::LITE, 'B2', '1.0' ),
			'lessons'                 => array( self::LITE, 'B3', '1.0' ),
			'quizzes'                 => array( self::LITE, 'B4', '1.0' ),
			'assignments'             => array( self::LITE, 'B5', '1.0' ),
			'builder'                 => array( self::LITE, 'B6', '1.0' ),
			'course_settings'         => array( self::LITE, 'B7', '1.0' ),
			'course_duplicate'        => array( self::LITE, 'B8', '1.0' ),
			'course_import_export'    => array( self::LITE, 'B8', '1.0' ),
			'content_bank'            => array( self::LITE, 'B9', '1.0' ),
			'question_types_basic'    => array( self::LITE, 'B10', '1.0' ),
			'question_types_advanced' => array( self::LITE, 'B11', '1.0' ),
			'question_banks'          => array( self::LITE, 'B12', '1.0' ),
			'ai_generation'           => array( self::PRO, 'B13', '1.0' ),
			'lesson_extras'           => array( self::LITE, 'B14', '1.0' ),

			// 4.2 Enrollment, access and progress.
			'enrollment'              => array( self::LITE, 'E1', '1.0' ),
			'progress'                => array( self::LITE, 'E2', '1.0' ),
			'store_enrollment'        => array( self::LITE, 'E3', '1.0' ),
			'content_drip'            => array( self::LITE, 'E4', '1.0' ),
			'prerequisites'           => array( self::LITE, 'E5', '1.0' ),
			'course_expiry'           => array( self::LITE, 'E6', '1.0' ),
			'bulk_enrollment'         => array( self::PRO, 'E7', '1.0' ),
			'groups'                  => array( self::PRO, 'E8', '1.0' ),
			'watch_time_rules'        => array( self::PRO, 'E9', '1.0' ),

			// 4.3 Learning experience.
			'learning_area'           => array( self::LITE, 'L1', '1.0' ),
			'quiz_attempts'           => array( self::LITE, 'L2', '1.0' ),
			'submissions'             => array( self::LITE, 'L3', '1.0' ),
			'qa'                      => array( self::LITE, 'L4', '1.0' ),
			'reviews'                 => array( self::LITE, 'L5', '1.0' ),
			'archive'                 => array( self::LITE, 'L6', '1.0' ),
			'blocks'                  => array( self::LITE, 'L7', '1.0' ),
			'shortcodes'              => array( self::LITE, 'L8', '1.0' ),
			'learning_extras'         => array( self::LITE, 'L9', '1.0' ),
			'live_lessons_link'       => array( self::LITE, 'L10', '1.0' ),
			'live_lessons'            => array( self::PRO, 'L10', '1.0' ),

			// 4.4 People.
			'roles'                   => array( self::LITE, 'P1', '1.0' ),
			'student_dashboard'       => array( self::LITE, 'P2', '1.0' ),
			'instructor_dashboard'    => array( self::LITE, 'P3', '1.0' ),
			'profiles'                => array( self::LITE, 'P4', '1.0' ),
			'multiple_instructors'    => array( self::PRO, 'P5', '1.0' ),
			'revenue_sharing'         => array( self::PRO, 'P6', '1.0' ),
			'gradebook'               => array( self::PRO, 'P7', '1.0' ),
			'auth_extras'             => array( self::PRO, 'P8', '1.0' ),

			// 4.5 Certificates.
			'certificates'            => array( self::LITE, 'C1', '1.0' ),
			'certificate_designer'    => array( self::LITE, 'C2', '1.0' ),
			'certificate_compliance'  => array( self::PRO, 'C3', '1.0' ),

			// 4.6 Commerce.
			'woocommerce_bridge'      => array( self::LITE, 'M1', '1.0' ),
			'edd_bridge'              => array( self::LITE, 'M2', '1.0' ),
			'checkout'                => array( self::LITE, 'M3', '1.0' ),
			'coupons'                 => array( self::LITE, 'M4', '1.0' ),
			'subscriptions'           => array( self::PRO, 'M5', '1.0' ),
			'bundles'                 => array( self::PRO, 'M6', '1.0' ),
			'multi_currency'          => array( self::PRO, 'M7', '1.0' ),
			'b2b_invoicing'           => array( self::PRO, 'M8', '1.0' ),
			'extra_gateways'          => array( self::PRO, 'M9', '1.0' ),

			// 4.7 Communication and growth.
			'emails'                  => array( self::LITE, 'G1', '1.0' ),
			'email_editor'            => array( self::LITE, 'G2', '1.0' ),
			'marketing_integrations'  => array( self::PRO, 'G3', '1.0' ),
			'webhooks'                => array( self::PRO, 'G4', '1.0' ),
			'analytics'               => array( self::PRO, 'G5', '1.0' ),
			'ai_tutor'                => array( self::PRO, 'G6', '1.0' ),
			'migration'               => array( self::LITE, 'G7', '1.0' ),

			// 4.8 Administration and developer platform.
			'setup_wizard'            => array( self::LITE, 'A1', '1.0' ),
			'admin_screens'           => array( self::LITE, 'A2', '1.0' ),
			'settings'                => array( self::LITE, 'A3', '1.0' ),
			'tools'                   => array( self::LITE, 'A4', '1.0' ),
			'privacy'                 => array( self::LITE, 'A5', '1.0' ),
			'white_label'             => array( self::PRO, 'A6', '1.0' ),
			'network_settings'        => array( self::PRO, 'A6', '1.0' ),
			'capability_editor'       => array( self::PRO, 'A6', '1.0' ),
			'rest_api'                => array( self::LITE, 'D1', '1.0' ),
			'hooks_templates'         => array( self::LITE, 'D2', '1.0' ),
			'cli'                     => array( self::LITE, 'D3', '1.0' ),
			'abilities'               => array( self::LITE, 'D4', '1.0' ),
			'page_builder_widgets'    => array( self::LITE, 'D5', '1.0' ),
		);

		$catalog = array();
		foreach ( $features as $id => $row ) {
			$catalog[ $id ] = array(
				'tier'    => $row[0],
				'plan'    => $row[1],
				'release' => $row[2],
			);
		}
		return $catalog;
	}

	/**
	 * Ids of every feature in a tier.
	 *
	 * @param string $tier LITE or PRO.
	 * @return list<string>
	 */
	public static function ids( string $tier ): array {
		$ids = array();
		foreach ( self::all() as $id => $row ) {
			if ( $row['tier'] === $tier ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}
}
