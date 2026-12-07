<?php
/**
 * Becoming an instructor.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\People;

use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Roles;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Learning\Emails\Mailer;

defined( 'ABSPATH' ) || exit;

/**
 * Plan P3: when the site allows it (general.instructor_registration), any logged-in user may
 * apply to teach; a manager approves (the instructor role is added) or declines with a note.
 * Both outcomes, and new applications, are emailed.
 */
final class InstructorService {

	public const STATUS_META      = '_publms_instructor_status';
	public const APPLICATION_META = '_publms_instructor_application';

	public const PENDING  = 'pending';
	public const APPROVED = 'approved';
	public const DECLINED = 'declined';

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 * @param Mailer  $mailer  Emails.
	 */
	public function __construct(
		private readonly Options $options,
		private readonly Mailer $mailer
	) {
	}

	/**
	 * Whether the site accepts applications.
	 */
	public function open(): bool {
		return (bool) $this->options->get( 'general', 'instructor_registration' );
	}

	/**
	 * A user's standing: instructor, pending, declined or none.
	 *
	 * @param int $user_id User.
	 */
	public function status( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '';
		}
		if ( user_can( $user_id, Capabilities::TEACH ) ) {
			return self::APPROVED;
		}
		return (string) get_user_meta( $user_id, self::STATUS_META, true );
	}

	/**
	 * Apply to teach.
	 *
	 * @param int    $user_id User.
	 * @param string $message Why, and what they would teach.
	 * @return true|\WP_Error
	 */
	public function apply( int $user_id, string $message ) {
		if ( $user_id <= 0 ) {
			return new \WP_Error( 'publms_logged_out', __( 'Log in to apply.', 'wpinterface-lms' ), array( 'status' => 401 ) );
		}
		if ( ! $this->open() ) {
			return new \WP_Error( 'publms_closed', __( 'This site does not take instructor applications.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		$status = $this->status( $user_id );
		if ( self::APPROVED === $status ) {
			return new \WP_Error( 'publms_already_instructor', __( 'You are already an instructor.', 'wpinterface-lms' ), array( 'status' => 409 ) );
		}
		if ( self::PENDING === $status ) {
			return new \WP_Error( 'publms_already_applied', __( 'Your application is waiting for a decision.', 'wpinterface-lms' ), array( 'status' => 409 ) );
		}
		$message = trim( sanitize_textarea_field( $message ) );
		if ( '' === $message ) {
			return new \WP_Error( 'publms_empty', __( 'Tell us what you would like to teach.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		update_user_meta( $user_id, self::STATUS_META, self::PENDING );
		update_user_meta(
			$user_id,
			self::APPLICATION_META,
			array(
				'message'    => mb_substr( $message, 0, 5000 ),
				'applied_at' => current_time( 'mysql', true ),
			)
		);
		$this->notify_managers( $user_id );

		/**
		 * Fires when someone applies to teach.
		 *
		 * @since 0.4.0
		 * @param int $user_id Applicant.
		 */
		do_action( 'publms_instructor_applied', $user_id );
		return true;
	}

	/**
	 * Approve an applicant (or promote any user): add the instructor role.
	 *
	 * @param int $user_id User.
	 * @param int $by      Manager.
	 * @return true|\WP_Error
	 */
	public function approve( int $user_id, int $by ) {
		$user = get_userdata( $user_id );
		if ( false === $user ) {
			return new \WP_Error( 'publms_no_user', __( 'That user does not exist.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$user->add_role( Roles::INSTRUCTOR );
		update_user_meta( $user_id, self::STATUS_META, self::APPROVED );
		$this->decided( $user_id, $by, '' );
		$this->mailer->send(
			'instructor',
			$user_id,
			/* translators: %s: site name. */
			sprintf( __( 'You can now teach on %s', 'wpinterface-lms' ), get_bloginfo( 'name' ) ),
			array(
				'approved' => true,
				'note'     => '',
				'url'      => admin_url( 'post-new.php?post_type=publms_course' ),
			)
		);

		/**
		 * Fires when a user becomes an instructor.
		 *
		 * @since 0.4.0
		 * @param int $user_id User.
		 * @param int $by      Manager.
		 */
		do_action( 'publms_instructor_approved', $user_id, $by );
		return true;
	}

	/**
	 * Decline an application with an optional note to the applicant.
	 *
	 * @param int    $user_id User.
	 * @param int    $by      Manager.
	 * @param string $note    Note.
	 * @return true|\WP_Error
	 */
	public function decline( int $user_id, int $by, string $note = '' ) {
		if ( self::PENDING !== $this->status( $user_id ) ) {
			return new \WP_Error( 'publms_not_pending', __( 'There is no application to decline.', 'wpinterface-lms' ), array( 'status' => 409 ) );
		}
		update_user_meta( $user_id, self::STATUS_META, self::DECLINED );
		$note = sanitize_textarea_field( $note );
		$this->decided( $user_id, $by, $note );
		$this->mailer->send(
			'instructor',
			$user_id,
			/* translators: %s: site name. */
			sprintf( __( 'Your application to teach on %s', 'wpinterface-lms' ), get_bloginfo( 'name' ) ),
			array(
				'approved' => false,
				'note'     => $note,
				'url'      => home_url( '/' ),
			)
		);

		/**
		 * Fires when an application to teach is declined.
		 *
		 * @since 0.4.0
		 * @param int $user_id User.
		 * @param int $by      Manager.
		 */
		do_action( 'publms_instructor_declined', $user_id, $by );
		return true;
	}

	/**
	 * Remove the instructor role (courses stay; they keep their author).
	 *
	 * @param int $user_id User.
	 */
	public function revoke( int $user_id ): void {
		$user = get_userdata( $user_id );
		if ( false !== $user ) {
			$user->remove_role( Roles::INSTRUCTOR );
			delete_user_meta( $user_id, self::STATUS_META );
		}
	}

	/**
	 * Applicants and instructors.
	 *
	 * @param string $status pending, approved, declined or '' for all three.
	 * @param string $search Search words.
	 * @param int    $page   Page.
	 * @param int    $per    Rows per page.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function list( string $status, string $search, int $page, int $per ): array {
		$args = array(
			'number'  => $per,
			'paged'   => $page,
			'orderby' => 'registered',
			'order'   => 'DESC',
		);
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}
		if ( self::APPROVED === $status ) {
			// Everyone who teaches: the instructor role, or the capability given another way.
			$args['capability'] = Capabilities::TEACH;
		} elseif ( '' !== $status ) {
			$args['meta_key']   = self::STATUS_META; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Applicant lists are short.
			$args['meta_value'] = $status; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
		} else {
			// Applicants, and everyone who teaches, including people given the role on the
			// Users screen who never applied.
			$args['include'] = $this->listed_ids();
		}
		$query = new \WP_User_Query( $args );
		$items = array();
		foreach ( (array) $query->get_results() as $user ) {
			if ( $user instanceof \WP_User ) {
				$items[] = $this->shape( $user );
			}
		}
		return array(
			'items' => $items,
			'total' => (int) $query->get_total(),
		);
	}

	/**
	 * Everyone the unfiltered list shows: applicants (any decision) and everyone who teaches.
	 *
	 * @return list<int> User ids; [0] when there is no one, so the query finds no one.
	 */
	private function listed_ids(): array {
		$teachers   = get_users(
			array(
				'capability' => Capabilities::TEACH,
				'fields'     => 'ID',
			)
		);
		$applicants = get_users(
			array(
				'meta_key' => self::STATUS_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Applicant lists are short.
				'fields'   => 'ID',
			)
		);
		$ids        = array_values( array_unique( array_map( 'intval', array_merge( $teachers, $applicants ) ) ) );
		return array() === $ids ? array( 0 ) : $ids;
	}

	/**
	 * Applications waiting for a decision.
	 */
	public function pending_count(): int {
		return $this->list( self::PENDING, '', 1, 1 )['total'];
	}

	/**
	 * One person as the staff screens show them.
	 *
	 * @param \WP_User $user User.
	 * @return array<string, mixed>
	 */
	public function shape( \WP_User $user ): array {
		$application = get_user_meta( $user->ID, self::APPLICATION_META, true );
		$application = is_array( $application ) ? $application : array();
		return array(
			'id'         => (int) $user->ID,
			'name'       => (string) $user->display_name,
			'email'      => (string) $user->user_email,
			'avatar'     => (string) get_avatar_url( $user->ID, array( 'size' => 48 ) ),
			'status'     => $this->status( (int) $user->ID ),
			'message'    => (string) ( $application['message'] ?? '' ),
			'applied_at' => (string) ( $application['applied_at'] ?? '' ),
			'note'       => (string) ( $application['note'] ?? '' ),
			'courses'    => (int) count_user_posts( (int) $user->ID, 'publms_course', true ),
			'registered' => (string) $user->user_registered,
		);
	}

	/**
	 * Record a decision on the application.
	 *
	 * @param int    $user_id User.
	 * @param int    $by      Manager.
	 * @param string $note    Note.
	 */
	private function decided( int $user_id, int $by, string $note ): void {
		$application = get_user_meta( $user_id, self::APPLICATION_META, true );
		$application = is_array( $application ) ? $application : array();
		update_user_meta(
			$user_id,
			self::APPLICATION_META,
			array(
				'decided_by' => $by,
				'decided_at' => current_time( 'mysql', true ),
				'note'       => $note,
			) + $application
		);
	}

	/**
	 * Tell the people who manage the LMS about a new application.
	 *
	 * @param int $user_id Applicant.
	 */
	private function notify_managers( int $user_id ): void {
		$applicant = get_userdata( $user_id );
		$managers  = get_users(
			array(
				'capability' => Capabilities::MANAGE_LMS,
				'fields'     => 'ID',
				'number'     => 20,
			)
		);
		foreach ( $managers as $manager ) {
			$this->mailer->send(
				'instructor',
				(int) $manager,
				/* translators: %s: applicant's name. */
				sprintf( __( '%s applied to teach', 'wpinterface-lms' ), false === $applicant ? '' : $applicant->display_name ),
				array(
					'applicant' => false === $applicant ? '' : $applicant->display_name,
					'note'      => (string) ( get_user_meta( $user_id, self::APPLICATION_META, true )['message'] ?? '' ),
					'url'       => admin_url( 'admin.php?page=publms-instructors' ),
				)
			);
		}
	}
}
