<?php
/**
 * Emails the site writes itself, sent when something happens.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Emails;

use PublicLMS\Commerce\Orders\Order;
use PublicLMS\Commerce\Orders\OrderRepository;
use PublicLMS\Commerce\Store;
use PublicLMS\Content\Taxonomies;
use PublicLMS\Learning\Assignments\Submission;
use PublicLMS\Learning\Enrollment;
use PublicLMS\Learning\Quiz\Attempt;

defined( 'ABSPATH' ) || exit;

/**
 * Adoption plan R8. Besides the built-in emails, administrators add their own on LMS → Emails:
 * when it is sent (an event), for which course or category (optional), to whom (the student,
 * the course's instructors, the site's administrator or an address), and its wording with the
 * event's placeholders. They are kept in one option and sent after the built-in emails through
 * the same mailer, layout and "publms_email" filter.
 */
final class CustomEmails {

	public const OPTION = 'publms_custom_emails';
	public const MAX    = 50;

	/**
	 * Constructor.
	 *
	 * @param Mailer          $mailer Mailer.
	 * @param OrderRepository $orders Orders.
	 * @param Store           $store  Store (money formats).
	 */
	public function __construct(
		private readonly Mailer $mailer,
		private readonly OrderRepository $orders,
		private readonly Store $store
	) {
	}

	/**
	 * Attach a listener per event, after the built-in emails.
	 */
	public function hooks(): void {
		add_action( 'publms_enrolled', fn( $e ) => $this->enrollment_event( 'enrolled', $e ), 20 );
		add_action( 'publms_course_completed', fn( $e ) => $this->enrollment_event( 'completed', $e ), 20 );
		add_action( 'publms_enrollment_cancelled', fn( $e ) => $this->enrollment_event( 'cancelled', $e ), 20 );
		add_action(
			'publms_certificate_issued',
			function ( $certificate ): void {
				if ( is_array( $certificate ) ) {
					$this->fire(
						'certificate',
						array(
							'user'        => (int) ( $certificate['user_id'] ?? 0 ),
							'course'      => (int) ( $certificate['course_id'] ?? 0 ),
							'certificate' => (string) ( $certificate['url'] ?? '' ),
						)
					);
				}
			},
			20
		);
		add_action(
			'publms_assignment_submitted',
			function ( $submission ): void {
				if ( $submission instanceof Submission ) {
					$this->fire(
						'submitted',
						array(
							'user'   => $submission->user_id,
							'course' => $submission->course_id,
							'item'   => get_the_title( $submission->assignment_id ),
						)
					);
				}
			},
			20
		);
		add_action(
			'publms_assignment_graded',
			function ( $submission, $passed = false ): void {
				if ( $submission instanceof Submission ) {
					$this->fire(
						'graded',
						array(
							'user'   => $submission->user_id,
							'course' => $submission->course_id,
							'item'   => get_the_title( $submission->assignment_id ),
							'result' => $passed ? __( 'passed', 'wpinterface-lms' ) : __( 'not passed yet', 'wpinterface-lms' ),
						)
					);
				}
			},
			20,
			2
		);
		add_action(
			'publms_attempt_graded',
			function ( $attempt ): void {
				if ( $attempt instanceof Attempt ) {
					$this->fire(
						'graded',
						array(
							'user'   => $attempt->user_id,
							'course' => $attempt->course_id,
							'item'   => get_the_title( $attempt->quiz_id ),
							'result' => $attempt->passed ? __( 'passed', 'wpinterface-lms' ) : __( 'not passed yet', 'wpinterface-lms' ),
						)
					);
				}
			},
			20
		);
		add_action(
			'publms_order_completed',
			function ( $order ): void {
				if ( $order instanceof Order ) {
					$courses = array_values( array_unique( array_filter( array_map( static fn( array $item ): int => (int) $item['course_id'], $this->orders->items( $order->id ) ) ) ) );
					$this->fire(
						'order',
						array(
							'user'    => $order->user_id,
							'course'  => $courses[0] ?? 0,
							'courses' => $courses,
							'number'  => $order->number(),
							'total'   => $this->store->format( $order->total, $order->currency ),
						)
					);
				}
			},
			20
		);
	}

	/**
	 * The events an email can follow, with the placeholders each one fills.
	 *
	 * @return array<string, array{label: string, placeholders: array<string, string>}>
	 */
	public static function events(): array {
		$base   = array(
			'name'    => __( 'Recipient’s name', 'wpinterface-lms' ),
			'student' => __( 'Student’s name', 'wpinterface-lms' ),
			'email'   => __( 'Student’s email address', 'wpinterface-lms' ),
			'course'  => __( 'Course title', 'wpinterface-lms' ),
			'url'     => __( 'Course link', 'wpinterface-lms' ),
			'site'    => __( 'Site name', 'wpinterface-lms' ),
		);
		$events = array(
			'enrolled'    => array(
				'label'        => __( 'A student enrolls', 'wpinterface-lms' ),
				'placeholders' => $base,
			),
			'completed'   => array(
				'label'        => __( 'A student completes a course', 'wpinterface-lms' ),
				'placeholders' => $base,
			),
			'cancelled'   => array(
				'label'        => __( 'An enrollment is cancelled', 'wpinterface-lms' ),
				'placeholders' => $base,
			),
			'certificate' => array(
				'label'        => __( 'A certificate is issued', 'wpinterface-lms' ),
				'placeholders' => $base + array( 'certificate' => __( 'Certificate link', 'wpinterface-lms' ) ),
			),
			'submitted'   => array(
				'label'        => __( 'A student hands in an assignment', 'wpinterface-lms' ),
				'placeholders' => $base + array( 'item' => __( 'Assignment', 'wpinterface-lms' ) ),
			),
			'graded'      => array(
				'label'        => __( 'An assignment or quiz is graded', 'wpinterface-lms' ),
				'placeholders' => $base + array(
					'item'   => __( 'Assignment or quiz', 'wpinterface-lms' ),
					'result' => __( 'Passed or not', 'wpinterface-lms' ),
				),
			),
			'order'       => array(
				'label'        => __( 'An order is paid', 'wpinterface-lms' ),
				'placeholders' => $base + array(
					'number' => __( 'Order number', 'wpinterface-lms' ),
					'total'  => __( 'Total', 'wpinterface-lms' ),
				),
			),
		);

		/**
		 * Filters the events custom emails can follow. An added event also needs a listener that
		 * calls CustomEmails::fire().
		 *
		 * @since 1.0.0
		 * @param array<string, array{label: string, placeholders: array<string, string>}> $events Events.
		 */
		return (array) apply_filters( 'publms_custom_email_events', $events );
	}

	/**
	 * Who an email can go to.
	 *
	 * @return array<string, string>
	 */
	public static function recipients(): array {
		return array(
			'student'    => __( 'The student', 'wpinterface-lms' ),
			'instructor' => __( 'The course’s instructors', 'wpinterface-lms' ),
			'admin'      => __( 'The site’s administration email address', 'wpinterface-lms' ),
			'address'    => __( 'An email address', 'wpinterface-lms' ),
		);
	}

	/**
	 * Every custom email.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return array_values( array_filter( array_map( array( self::class, 'clean' ), is_array( $stored ) ? $stored : array() ), static fn( $row ): bool => is_array( $row ) && '' !== $row['id'] ) );
	}

	/**
	 * Add or replace an email.
	 *
	 * @param array<string, mixed> $input Fields.
	 * @param string               $id    Existing id ('' for new).
	 * @return array<string, mixed>|\WP_Error The saved email.
	 */
	public static function save( array $input, string $id = '' ) {
		$all = self::all();
		if ( '' === $id && count( $all ) >= self::MAX ) {
			/* translators: %d: number of emails. */
			return new \WP_Error( 'publms_custom_email_limit', sprintf( __( 'A site can have up to %d emails of its own.', 'wpinterface-lms' ), self::MAX ), array( 'status' => 400 ) );
		}
		$row = self::clean( array( 'id' => '' !== $id ? $id : 'c' . bin2hex( random_bytes( 4 ) ) ) + $input );
		if ( '' === $row['subject'] ) {
			return new \WP_Error( 'publms_custom_email_subject', __( 'Give the email a subject.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		if ( 'address' === $row['to'] && ! is_email( $row['address'] ) ) {
			return new \WP_Error( 'publms_custom_email_address', __( 'Enter the email address to send to.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$found = false;
		foreach ( $all as $i => $existing ) {
			if ( $existing['id'] === $row['id'] ) {
				$all[ $i ] = $row;
				$found     = true;
			}
		}
		if ( '' !== $id && ! $found ) {
			return new \WP_Error( 'publms_not_found', __( 'That email does not exist.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		if ( ! $found ) {
			$all[] = $row;
		}
		update_option( self::OPTION, $all, false );
		return $row;
	}

	/**
	 * Delete an email.
	 *
	 * @param string $id Id.
	 */
	public static function delete( string $id ): bool {
		$all  = self::all();
		$keep = array_values( array_filter( $all, static fn( array $row ): bool => $row['id'] !== $id ) );
		if ( count( $keep ) === count( $all ) ) {
			return false;
		}
		update_option( self::OPTION, $keep, false );
		return true;
	}

	/**
	 * One stored email, cleaned; null when it is not one.
	 *
	 * @param mixed $row Stored row.
	 * @return array<string, mixed>|null
	 */
	public static function clean( $row ): ?array {
		if ( ! is_array( $row ) ) {
			return null;
		}
		$event = sanitize_key( (string) ( $row['event'] ?? '' ) );
		$to    = sanitize_key( (string) ( $row['to'] ?? '' ) );
		$id    = (string) ( $row['id'] ?? '' );
		return array(
			'id'       => 1 === preg_match( '/^c[a-f0-9]{8}\z/', $id ) ? $id : '',
			'enabled'  => ! empty( $row['enabled'] ),
			'name'     => mb_substr( sanitize_text_field( (string) ( $row['name'] ?? '' ) ), 0, 100 ),
			'event'    => isset( self::events()[ $event ] ) ? $event : 'enrolled',
			'course'   => absint( $row['course'] ?? 0 ),
			'category' => absint( $row['category'] ?? 0 ),
			'to'       => isset( self::recipients()[ $to ] ) ? $to : 'student',
			'address'  => sanitize_email( (string) ( $row['address'] ?? '' ) ),
			'subject'  => mb_substr( sanitize_text_field( (string) ( $row['subject'] ?? '' ) ), 0, 200 ),
			'heading'  => mb_substr( sanitize_text_field( (string) ( $row['heading'] ?? '' ) ), 0, 200 ),
			'body'     => mb_substr( sanitize_textarea_field( (string) ( $row['body'] ?? '' ) ), 0, 5000 ),
			'button'   => mb_substr( sanitize_text_field( (string) ( $row['button'] ?? '' ) ), 0, 60 ),
		);
	}

	/**
	 * Send the emails that follow an event.
	 *
	 * @param string               $event   Event key.
	 * @param array<string, mixed> $context user and course ids, plus the event's own values.
	 * @return int Emails sent.
	 */
	public function fire( string $event, array $context ): int {
		$sent    = 0;
		$user_id = (int) ( $context['user'] ?? 0 );
		$course  = (int) ( $context['course'] ?? 0 );
		$courses = array_map( 'intval', (array) ( $context['courses'] ?? array( $course ) ) );
		foreach ( self::all() as $email ) {
			if ( ! $email['enabled'] || $email['event'] !== $event ) {
				continue;
			}
			if ( $email['course'] > 0 && ! in_array( (int) $email['course'], $courses, true ) ) {
				continue;
			}
			if ( $email['category'] > 0 && ! self::in_category( $courses, (int) $email['category'] ) ) {
				continue;
			}
			$student = get_userdata( $user_id );
			$vars    = array(
				'student' => false === $student ? '' : $student->display_name,
				'email'   => false === $student ? '' : $student->user_email,
				'course'  => $course > 0 ? get_the_title( $course ) : '',
				'url'     => $course > 0 ? (string) get_permalink( $course ) : home_url( '/' ),
				'site'    => get_bloginfo( 'name' ),
			);
			foreach ( $context as $key => $value ) {
				if ( is_scalar( $value ) && ! in_array( $key, array( 'user', 'course' ), true ) ) {
					$vars[ $key ] = (string) $value;
				}
			}
			foreach ( $this->addresses( $email, $user_id, $course ) as $address => $name ) {
				if ( $this->mailer->send_custom( (string) $address, $email, array( 'name' => $name ) + $vars, $email['id'] ) ) {
					++$sent;
				}
			}
		}//end foreach
		return $sent;
	}

	/**
	 * Recipients of an email: address => name.
	 *
	 * @param array<string, mixed> $email   Email.
	 * @param int                  $user_id Student.
	 * @param int                  $course  Course.
	 * @return array<string, string>
	 */
	private function addresses( array $email, int $user_id, int $course ): array {
		$out = array();
		switch ( $email['to'] ) {
			case 'student':
				$user = get_userdata( $user_id );
				if ( false !== $user ) {
					$out[ $user->user_email ] = $user->display_name;
				}
				break;
			case 'instructor':
				if ( $course > 0 ) {
					/** This filter is documented in src/Frontend/BlockData.php */
					$ids = (array) apply_filters( 'publms_course_instructors', array( (int) get_post_field( 'post_author', $course ) ), $course );
					foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
						$user = get_userdata( $id );
						if ( false !== $user ) {
							$out[ $user->user_email ] = $user->display_name;
						}
					}
				}
				break;
			case 'admin':
				$out[ (string) get_option( 'admin_email' ) ] = '';
				break;
			default:
				$out[ (string) $email['address'] ] = '';
		}//end switch
		return array_filter( $out, static fn( $name, $address ): bool => '' !== (string) $address && false !== is_email( (string) $address ), ARRAY_FILTER_USE_BOTH );
	}

	/**
	 * Whether any of the courses is in a category.
	 *
	 * @param list<int> $courses  Courses.
	 * @param int       $category Term.
	 */
	private static function in_category( array $courses, int $category ): bool {
		foreach ( $courses as $course ) {
			if ( $course > 0 && has_term( $category, Taxonomies::CATEGORY, $course ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * An enrollment event.
	 *
	 * @param string $event      Event.
	 * @param mixed  $enrollment Enrollment.
	 */
	private function enrollment_event( string $event, $enrollment ): void {
		if ( $enrollment instanceof Enrollment ) {
			$this->fire( $event, $this->from_enrollment( $enrollment ) );
		}
	}

	/**
	 * The event's details from an enrollment.
	 *
	 * @param Enrollment $enrollment Enrollment.
	 * @return array{user: int, course: int}
	 */
	private function from_enrollment( Enrollment $enrollment ): array {
		return array(
			'user'   => $enrollment->user_id,
			'course' => $enrollment->course_id,
		);
	}

	/**
	 * Sample details of an event, for previews and test emails.
	 *
	 * @param string $event Event.
	 * @return array<string, string>
	 */
	public static function sample( string $event ): array {
		$sample = EmailTemplates::sample();
		$vars   = array();
		foreach ( array_keys( self::events()[ $event ]['placeholders'] ?? array() ) as $key ) {
			$vars[ $key ] = match ( $key ) {
				'student' => __( 'Alex Morgan', 'wpinterface-lms' ),
				'email'   => 'alex@example.com',
				'result'  => __( 'passed', 'wpinterface-lms' ),
				default   => (string) ( $sample[ $key ] ?? '' ),
			};
		}
		return $vars;
	}
}
