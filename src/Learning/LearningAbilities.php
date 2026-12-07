<?php
/**
 * Learning abilities.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities API registrations for enrollment (plan D4): enroll a user, list a course's
 * students, and read a student's progress. Each checks the same rights as the REST routes.
 */
final class LearningAbilities {

	/**
	 * Constructor.
	 *
	 * @param EnrollmentService    $service     Enrollment.
	 * @param EnrollmentRepository $enrollments Enrollments.
	 * @param ProgressService      $progress    Progress.
	 */
	public function __construct(
		private readonly EnrollmentService $service,
		private readonly EnrollmentRepository $enrollments,
		private readonly ProgressService $progress
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'publms_register_abilities', array( $this, 'register' ) );
	}

	/**
	 * Whether the current user may manage a course's students.
	 *
	 * @param mixed $input Input with a course.
	 */
	public static function may_manage( $input ): bool {
		$course = is_array( $input ) ? (int) ( $input['course'] ?? 0 ) : 0;
		return PostTypes::COURSE === get_post_type( $course ) && ( current_user_can( Capabilities::ENROLL_OTHERS ) || current_user_can( 'edit_post', $course ) );
	}

	/**
	 * Whether the current user may read a student's progress in a course: their own only when
	 * they are enrolled in it, anyone's when they manage the course's students.
	 *
	 * @param mixed $input Input with a course and an optional user.
	 */
	public function may_read_progress( $input ): bool {
		if ( self::may_manage( $input ) ) {
			return true;
		}
		$input  = is_array( $input ) ? $input : array();
		$course = (int) ( $input['course'] ?? 0 );
		$user   = (int) ( $input['user'] ?? 0 );
		$me     = get_current_user_id();
		if ( $me <= 0 || ( $user > 0 && $user !== $me ) || PostTypes::COURSE !== get_post_type( $course ) ) {
			return false;
		}
		return null !== $this->enrollments->find( $me, $course );
	}

	/**
	 * Register the abilities.
	 *
	 * @param string $category The plugin's ability category.
	 */
	public function register( string $category ): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$enrollment_schema = array(
			'type'       => 'object',
			'properties' => array(
				'id'       => array( 'type' => 'integer' ),
				'user'     => array( 'type' => 'integer' ),
				'course'   => array( 'type' => 'integer' ),
				'status'   => array( 'type' => 'string' ),
				'progress' => array( 'type' => 'integer' ),
			),
		);
		$shape             = static fn( Enrollment $e ): array => array(
			'id'       => $e->id,
			'user'     => $e->user_id,
			'course'   => $e->course_id,
			'status'   => $e->status,
			'progress' => $e->progress,
		);

		wp_register_ability(
			$category . '/enroll-user',
			array(
				'label'               => __( 'Enroll a user in a course', 'wpinterface-lms' ),
				'description'         => __( 'Enroll a user, by id or email, in a course. Respects the course\'s student limit.', 'wpinterface-lms' ),
				'category'            => $category,
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'course' ),
					'properties' => array(
						'course' => array( 'type' => 'integer' ),
						'user'   => array( 'type' => 'integer' ),
						'email'  => array( 'type' => 'string' ),
					),
				),
				'output_schema'       => $enrollment_schema,
				'execute_callback'    => function ( $input ) use ( $shape ) {
					$input   = is_array( $input ) ? $input : array();
					$user_id = (int) ( $input['user'] ?? 0 );
					if ( $user_id <= 0 && ! empty( $input['email'] ) ) {
						$user    = get_user_by( 'email', sanitize_email( (string) $input['email'] ) );
						$user_id = false === $user ? 0 : (int) $user->ID;
					}
					$result = $this->service->enroll( $user_id, (int) ( $input['course'] ?? 0 ), EnrollmentService::SOURCE_MANUAL );
					return is_wp_error( $result ) ? $result : $shape( $result );
				},
				'permission_callback' => array( self::class, 'may_manage' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'idempotent'  => true,
						'destructive' => false,
					),
					'show_in_rest' => true,
				),
			)
		);
		wp_register_ability(
			$category . '/list-enrollments',
			array(
				'label'               => __( 'List a course\'s students', 'wpinterface-lms' ),
				'description'         => __( 'List the enrollments of a course with their status and progress.', 'wpinterface-lms' ),
				'category'            => $category,
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'course' ),
					'properties' => array(
						'course'   => array( 'type' => 'integer' ),
						'status'   => array( 'type' => 'string' ),
						'page'     => array( 'type' => 'integer' ),
						'per_page' => array( 'type' => 'integer' ),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'total' => array( 'type' => 'integer' ),
						'items' => array(
							'type'  => 'array',
							'items' => $enrollment_schema,
						),
					),
				),
				'execute_callback'    => function ( $input ) use ( $shape ): array {
					$input  = is_array( $input ) ? $input : array();
					$result = $this->enrollments->query(
						(int) ( $input['course'] ?? 0 ),
						sanitize_key( (string) ( $input['status'] ?? '' ) ),
						max( 1, (int) ( $input['page'] ?? 1 ) ),
						min( 100, max( 1, (int) ( $input['per_page'] ?? 20 ) ) )
					);
					return array(
						'total' => $result['total'],
						'items' => array_map( $shape, $result['items'] ),
					);
				},
				'permission_callback' => array( self::class, 'may_manage' ),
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
		wp_register_ability(
			$category . '/get-progress',
			array(
				'label'               => __( 'Get course progress', 'wpinterface-lms' ),
				'description'         => __( 'A student\'s progress through a course: percentage, the next item and each item\'s status. Without a user, the current user.', 'wpinterface-lms' ),
				'category'            => $category,
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'course' ),
					'properties' => array(
						'course' => array( 'type' => 'integer' ),
						'user'   => array( 'type' => 'integer' ),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'percent' => array( 'type' => 'integer' ),
						'done'    => array( 'type' => 'integer' ),
						'total'   => array( 'type' => 'integer' ),
						'next'    => array( 'type' => 'integer' ),
						'items'   => array( 'type' => 'array' ),
					),
				),
				'execute_callback'    => function ( $input ): array {
					$input  = is_array( $input ) ? $input : array();
					$course = (int) ( $input['course'] ?? 0 );
					$user   = (int) ( $input['user'] ?? 0 );
					$user   = $user > 0 ? $user : get_current_user_id();
					return $this->progress->summary( $this->enrollments->find( $user, $course ), $course );
				},
				'permission_callback' => array( $this, 'may_read_progress' ),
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
	}
}
