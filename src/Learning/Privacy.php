<?php
/**
 * Personal data: export, erasure and deleted users.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

use PublicLMS\Core\Install\Schema;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Learning\Assignments\PrivateUploads;
use PublicLMS\Learning\Assignments\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Plugs the learning tables into Tools > Export and Erase Personal Data, and removes a user's
 * learning records when the user is deleted. Reviews and questions are comments, so WordPress's
 * own comment exporter and eraser handle them.
 */
final class Privacy {

	/**
	 * Tables keyed by user that are emptied for a user, in a safe order.
	 */
	private const USER_TABLES = array( 'progress', 'enrollments', 'activity', 'certificates', 'notifications', 'notes' );

	/**
	 * Constructor.
	 *
	 * @param EnrollmentRepository $enrollments Enrollments (for its cache).
	 * @param Options|null         $options     Settings (whether to keep certificates of deleted accounts).
	 */
	public function __construct( private readonly EnrollmentRepository $enrollments, private readonly ?Options $options = null ) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
		add_action(
			'deleted_user',
			function ( int $user_id ): void {
				$this->erase_user( $user_id, true );
			}
		);
		add_action( 'admin_init', array( $this, 'policy_text' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public function exporters( array $exporters ): array {
		$exporters['wpinterface-lms'] = array(
			'exporter_friendly_name' => __( 'WPInterface LMS learning records', 'wpinterface-lms' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public function erasers( array $erasers ): array {
		$erasers['wpinterface-lms'] = array(
			'eraser_friendly_name' => __( 'WPInterface LMS learning records', 'wpinterface-lms' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export a person's enrollments, quiz attempts, submissions and certificates in one page.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (unused: one page holds it all).
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array {
		unset( $page );
		$user = get_user_by( 'email', $email );
		if ( false === $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		global $wpdb;
		$user_id = (int) $user->ID;
		$data    = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables, read once for an export.
		foreach ( $this->enrollments->for_user( $user_id ) as $enrollment ) {
			$data[] = self::item(
				'publms-enrollments',
				__( 'Course enrollments', 'wpinterface-lms' ),
				'enrollment-' . $enrollment->id,
				array(
					__( 'Course', 'wpinterface-lms' )    => get_the_title( $enrollment->course_id ),
					__( 'Status', 'wpinterface-lms' )    => $enrollment->status,
					__( 'Progress', 'wpinterface-lms' )  => $enrollment->progress . '%',
					__( 'Enrolled', 'wpinterface-lms' )  => $enrollment->enrolled_at,
					__( 'Completed', 'wpinterface-lms' ) => (string) $enrollment->completed_at,
				)
			);
		}
		$attempts = $wpdb->get_results( $wpdb->prepare( 'SELECT id, quiz_id, status, score, max_score, passed, started_at, submitted_at FROM %i WHERE user_id = %d ORDER BY id', Schema::table( 'quiz_attempts' ), $user_id ), ARRAY_A );
		foreach ( is_array( $attempts ) ? $attempts : array() as $row ) {
			$data[] = self::item(
				'publms-quiz-attempts',
				__( 'Quiz attempts', 'wpinterface-lms' ),
				'attempt-' . $row['id'],
				array(
					__( 'Quiz', 'wpinterface-lms' )      => get_the_title( (int) $row['quiz_id'] ),
					__( 'Status', 'wpinterface-lms' )    => (string) $row['status'],
					__( 'Score', 'wpinterface-lms' )     => $row['score'] . ' / ' . $row['max_score'],
					__( 'Passed', 'wpinterface-lms' )    => (int) $row['passed'] ? __( 'Yes', 'wpinterface-lms' ) : __( 'No', 'wpinterface-lms' ),
					__( 'Started', 'wpinterface-lms' )   => (string) $row['started_at'],
					__( 'Submitted', 'wpinterface-lms' ) => (string) $row['submitted_at'],
				)
			);
		}
		$submissions = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id', Schema::table( 'submissions' ), $user_id ), ARRAY_A );
		foreach ( is_array( $submissions ) ? $submissions : array() as $row ) {
			$submission = Submission::from_row( $row );
			$data[]     = self::item(
				'publms-submissions',
				__( 'Assignment submissions', 'wpinterface-lms' ),
				'submission-' . $submission->id,
				array(
					__( 'Assignment', 'wpinterface-lms' ) => get_the_title( $submission->assignment_id ),
					__( 'Answer', 'wpinterface-lms' )     => $submission->content,
					__( 'Files', 'wpinterface-lms' )      => implode( ', ', array_map( static fn( array $f ): string => (string) $f['name'], $submission->attachments ) ),
					__( 'Submitted', 'wpinterface-lms' )  => $submission->submitted_at,
					__( 'Grade', 'wpinterface-lms' )      => null === $submission->grade ? '' : (string) $submission->grade,
					__( 'Feedback', 'wpinterface-lms' )   => $submission->feedback,
				)
			);
		}
		$certificates = $wpdb->get_results( $wpdb->prepare( 'SELECT id, course_id, code, issued_at FROM %i WHERE user_id = %d ORDER BY id', Schema::table( 'certificates' ), $user_id ), ARRAY_A );
		$notes        = $wpdb->get_results( $wpdb->prepare( 'SELECT id, item_id, content, bookmarked, updated_at FROM %i WHERE user_id = %d ORDER BY id', Schema::table( 'notes' ), $user_id ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		foreach ( is_array( $notes ) ? $notes : array() as $row ) {
			$data[] = self::item(
				'publms-notes',
				__( 'Notes and bookmarks', 'wpinterface-lms' ),
				'note-' . $row['id'],
				array(
					__( 'Item', 'wpinterface-lms' )       => get_the_title( (int) $row['item_id'] ),
					__( 'Note', 'wpinterface-lms' )       => (string) $row['content'],
					__( 'Bookmarked', 'wpinterface-lms' ) => $row['bookmarked'] ? __( 'Yes', 'wpinterface-lms' ) : __( 'No', 'wpinterface-lms' ),
					__( 'Updated', 'wpinterface-lms' )    => (string) $row['updated_at'],
				)
			);
		}
		foreach ( is_array( $certificates ) ? $certificates : array() as $row ) {
			$data[] = self::item(
				'publms-certificates',
				__( 'Certificates', 'wpinterface-lms' ),
				'certificate-' . $row['id'],
				array(
					__( 'Course', 'wpinterface-lms' ) => get_the_title( (int) $row['course_id'] ),
					__( 'Code', 'wpinterface-lms' )   => (string) $row['code'],
					__( 'Issued', 'wpinterface-lms' ) => (string) $row['issued_at'],
				)
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase a person's learning records.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (unused).
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public function erase( string $email, int $page = 1 ): array {
		unset( $page );
		$user    = get_user_by( 'email', $email );
		$removed = false === $user ? 0 : $this->erase_user( (int) $user->ID );
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Delete every learning record of a user, with their uploaded files.
	 *
	 * @param int  $user_id          User.
	 * @param bool $account_deleted The account was deleted (not a privacy request): certificates
	 *                              may be kept, as the Advanced settings say.
	 * @return int Rows removed.
	 */
	public function erase_user( int $user_id, bool $account_deleted = false ): int {
		global $wpdb;
		$removed = 0;
		$mine    = $this->enrollments->for_user( $user_id );
		$courses = array_map( static fn( Enrollment $e ): int => $e->course_id, $mine );
		foreach ( $mine as $enrollment ) {
			ProgressService::forget( $enrollment->id );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; caches are cleared below.
		$submissions = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d', Schema::table( 'submissions' ), $user_id ), ARRAY_A );
		foreach ( is_array( $submissions ) ? $submissions : array() as $row ) {
			PrivateUploads::delete( Submission::from_row( $row )->attachments );
		}
		$removed += (int) $wpdb->delete( Schema::table( 'submissions' ), array( 'user_id' => $user_id ), array( '%d' ) );
		$attempts = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE user_id = %d', Schema::table( 'quiz_attempts' ), $user_id ) );
		foreach ( array_map( 'intval', (array) $attempts ) as $attempt_id ) {
			$wpdb->delete( Schema::table( 'attempt_answers' ), array( 'attempt_id' => $attempt_id ), array( '%d' ) );
		}
		$removed += (int) $wpdb->delete( Schema::table( 'quiz_attempts' ), array( 'user_id' => $user_id ), array( '%d' ) );
		$keep     = $account_deleted && null !== $this->options && (bool) $this->options->get( 'advanced', 'keep_certificates_of_deleted_users' );
		foreach ( self::USER_TABLES as $table ) {
			if ( $keep && 'certificates' === $table ) {
				continue;
			}
			$removed += (int) $wpdb->delete( Schema::table( $table ), array( 'user_id' => $user_id ), array( '%d' ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		foreach ( $courses as $course_id ) {
			$this->enrollments->forget( $user_id, $course_id );
		}

		/**
		 * Fires after a user's learning records were erased.
		 *
		 * @since 0.3.0
		 * @param int $user_id User.
		 */
		do_action( 'publms_user_erased', $user_id );
		return $removed;
	}

	/**
	 * Suggested text for the site's privacy policy.
	 */
	public function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'WPInterface LMS', 'wpinterface-lms' ),
			'<p>' . esc_html__( 'When you enroll in a course we store your enrollment, your progress through it, your quiz answers and scores, the work you submit for assignments (including uploaded files, kept in a folder that is not public) and any certificate you earn. Course reviews and questions are stored as comments with your name. Instructors of a course can see the progress and work of its students. You can ask for an export or erasure of this data.', 'wpinterface-lms' ) . '</p>'
		);
	}

	/**
	 * One export item.
	 *
	 * @param string                $group_id    Group id.
	 * @param string                $group_label Group label.
	 * @param string                $item_id     Item id.
	 * @param array<string, string> $fields      Field name to value.
	 * @return array<string, mixed>
	 */
	private static function item( string $group_id, string $group_label, string $item_id, array $fields ): array {
		$data = array();
		foreach ( $fields as $name => $value ) {
			$data[] = array(
				'name'  => $name,
				'value' => $value,
			);
		}
		return array(
			'group_id'    => $group_id,
			'group_label' => $group_label,
			'item_id'     => $item_id,
			'data'        => $data,
		);
	}
}
