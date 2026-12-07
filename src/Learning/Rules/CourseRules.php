<?php
/**
 * Course rules.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Rules;

use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Learning\AccessDecision;
use PublicLMS\Learning\Enrollment;
use PublicLMS\Learning\EnrollmentRepository;
use PublicLMS\Learning\ProgressService;

defined( 'ABSPATH' ) || exit;

/**
 * Plan E4, E5 and E6 (ADR 0002): content drip, prerequisites, access length and the enrollment
 * window. Item rules narrow AccessPolicy's answer through publms_access_decision, so every place
 * that asks AccessPolicy gets them; joining rules are asked by free enrollment and checkout.
 */
final class CourseRules {

	/**
	 * Constructor.
	 *
	 * @param EnrollmentRepository $enrollments Enrollments.
	 * @param ProgressService      $progress    Progress.
	 */
	public function __construct(
		private readonly EnrollmentRepository $enrollments,
		private readonly ProgressService $progress
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_filter( 'publms_access_decision', array( $this, 'item_decision' ), 10, 4 );
		// After checkout turns "paid" into "buy" (priority 10).
		add_filter( 'publms_block_data', array( $this, 'enroll_card' ), 20, 2 );
	}

	/**
	 * The enroll card: unmet prerequisites, a closed or closing enrollment window, and how long
	 * access lasts.
	 *
	 * @param array<string, mixed>|null $data Card data.
	 * @param string                    $name Block.
	 * @return array<string, mixed>|null
	 */
	public function enroll_card( $data, string $name ) {
		if ( 'enroll-button' !== $name || ! is_array( $data ) ) {
			return $data;
		}
		$course  = (int) ( $data['course_id'] ?? 0 );
		$user    = get_current_user_id();
		$joining = in_array( $data['state'] ?? '', array( 'enroll', 'login', 'buy', 'paid', 'store' ), true );
		$until   = $this->enroll_until( $course );
		$days    = (int) ( Meta::settings( $course )['access_days'] ?? 0 );

		$data['prerequisites'] = array();
		$data['launch']        = '';
		$soon                  = $this->coming_soon( $course );
		if ( $joining && null !== $soon ) {
			$data['state']  = 'coming_soon';
			$data['launch'] = $soon;
		} elseif ( $joining ) {
			if ( null !== $until && time() > $until ) {
				$data['state'] = 'closed';
			} else {
				$missing = $this->unmet_prerequisites( $user, $course );
				if ( array() !== $missing ) {
					$data['state']         = 'prerequisites';
					$data['prerequisites'] = array_map(
						static fn( int $id ): array => array(
							'title' => get_the_title( $id ),
							'url'   => (string) get_permalink( $id ),
						),
						$missing
					);
				}
			}
		}
		/* translators: %s: date. */
		$data['closes'] = $joining && null !== $until && time() <= $until ? sprintf( __( 'Enrollment closes on %s.', 'wpinterface-lms' ), wp_date( (string) get_option( 'date_format' ), $until ) ) : '';
		$data['access'] = $days > 0
			/* translators: %s: number of days. */
			? sprintf( _n( '%s day of access', '%s days of access', $days, 'wpinterface-lms' ), number_format_i18n( $days ) )
			: __( 'Lifetime access', 'wpinterface-lms' );
		$enrollment      = $data['enrollment'] ?? null;
		$data['expires'] = $enrollment instanceof Enrollment && null !== $enrollment->expires_at && $enrollment->grants_access()
			/* translators: %s: date. */
			? sprintf( __( 'Your access ends on %s.', 'wpinterface-lms' ), wp_date( (string) get_option( 'date_format' ), (int) strtotime( $enrollment->expires_at . ' UTC' ) ) )
			: '';
		return $data;
	}

	/**
	 * Narrow an enrolled student's access to an item: unmet prerequisites, then drip.
	 *
	 * @param AccessDecision $decision  Decision so far.
	 * @param int            $user_id   User.
	 * @param int            $item_id   Item.
	 * @param int            $course_id Course.
	 */
	public function item_decision( $decision, $user_id, $item_id, $course_id ): AccessDecision {
		if ( ! $decision instanceof AccessDecision || ! $decision->granted || AccessDecision::ENROLLED !== $decision->reason ) {
			return $decision;
		}
		$missing = $this->unmet_prerequisites( (int) $user_id, (int) $course_id );
		if ( array() !== $missing ) {
			return AccessDecision::deny( AccessDecision::PREREQUISITES, array( 'courses' => $missing ) );
		}
		$enrollment = $this->enrollments->find( (int) $user_id, (int) $course_id );
		return null === $enrollment ? $decision : $this->drip_decision( $decision, $enrollment, (int) $item_id );
	}

	/**
	 * Apply the course's drip to an item.
	 *
	 * @param AccessDecision $decision   Decision so far.
	 * @param Enrollment     $enrollment Enrollment.
	 * @param int            $item_id    Item.
	 */
	public function drip_decision( AccessDecision $decision, Enrollment $enrollment, int $item_id ): AccessDecision {
		$mode = (string) ( Meta::settings( $enrollment->course_id )['drip'] ?? Drip::NONE );
		if ( Drip::SEQUENTIAL === $mode ) {
			$ordered   = array_map( static fn( array $i ): int => $i['id'], $this->progress->required_items( $enrollment->course_id ) );
			$completed = array();
			foreach ( $this->progress->statuses( $enrollment ) as $id => $status ) {
				$completed[ $id ] = ProgressService::COMPLETED === $status;
			}
			$blocking = Drip::blocking_item( $ordered, $completed, $item_id );
			return $blocking > 0 ? AccessDecision::deny( AccessDecision::SEQUENCE, array( 'item' => $blocking ) ) : $decision;
		}
		if ( Drip::SCHEDULE === $mode ) {
			$unlock = $this->unlock_time( $enrollment, $item_id );
			if ( null !== $unlock && $unlock > time() ) {
				return AccessDecision::deny( AccessDecision::DRIP, array( 'unlock' => $unlock ) );
			}
		}
		return $decision;
	}

	/**
	 * When a scheduled item opens for an enrollment, or null when it has no schedule.
	 *
	 * @param Enrollment $enrollment Enrollment.
	 * @param int        $item_id    Item.
	 */
	public function unlock_time( Enrollment $enrollment, int $item_id ): ?int {
		$settings = Meta::settings( $item_id );

		/**
		 * Filters the moment "days after enrolling" counts from (adoption plan R6). Pro returns a
		 * cohort's start date for its members, so a late joiner sees week two on the cohort's
		 * date. Return the GMT time as "Y-m-d H:i:s".
		 *
		 * @since 1.0.0
		 * @param string     $anchor     The enrollment's start, GMT.
		 * @param Enrollment $enrollment The enrollment.
		 * @param int        $item_id    The item.
		 */
		$anchor = (string) apply_filters( 'publms_drip_anchor', $enrollment->enrolled_at, $enrollment, $item_id );
		return Drip::unlock_time( (string) ( $settings['unlock_date'] ?? '' ), (int) ( $settings['unlock_days'] ?? 0 ), $anchor, wp_timezone() );
	}

	/**
	 * Courses a user must complete before this one, still not completed.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 * @return list<int>
	 */
	public function unmet_prerequisites( int $user_id, int $course_id ): array {
		$missing = array();
		foreach ( (array) ( Meta::settings( $course_id )['prerequisites'] ?? array() ) as $required ) {
			$required = (int) $required;
			if ( $required === $course_id || PostTypes::COURSE !== get_post_type( $required ) || 'trash' === get_post_status( $required ) ) {
				continue;
			}
			$done = $user_id > 0 ? $this->enrollments->find( $user_id, $required ) : null;
			if ( null === $done || ( Enrollment::COMPLETED !== $done->status && null === $done->completed_at ) ) {
				$missing[] = $required;
			}
		}
		return $missing;
	}

	/**
	 * Whether a user may start a course now (free enrollment, or adding it to the cart): the
	 * prerequisites are done and enrollment has not closed.
	 *
	 * @param int $user_id   User (0 for a visitor).
	 * @param int $course_id Course.
	 * @return true|\WP_Error
	 */
	public function can_join( int $user_id, int $course_id ) {
		if ( null !== $this->coming_soon( $course_id ) ) {
			return new \WP_Error( 'publms_coming_soon', __( 'This course is not open yet.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		if ( $this->enrollment_closed( $course_id ) ) {
			return new \WP_Error( 'publms_enroll_closed', __( 'Enrollment in this course has closed.', 'wpinterface-lms' ), array( 'status' => 403 ) );
		}
		// A visitor has completed nothing yet: a course with prerequisites needs them signed in.
		$missing = $this->unmet_prerequisites( $user_id, $course_id );
		if ( array() !== $missing ) {
			return new \WP_Error(
				'publms_prerequisites',
				/* translators: %s: course titles. */
				sprintf( __( 'Complete these courses first: %s.', 'wpinterface-lms' ), self::titles( $missing ) ),
				array(
					'status'  => 403,
					'courses' => $missing,
				)
			);
		}
		return true;
	}

	/**
	 * When a "coming soon" course opens: null when it is open, '' when no date is set, or the
	 * launch date for people. A launch date that has arrived opens the course by itself.
	 *
	 * @param int $course_id Course.
	 */
	public function coming_soon( int $course_id ): ?string {
		$settings = Meta::settings( $course_id );
		if ( empty( $settings['coming_soon'] ) ) {
			return null;
		}
		$date = (string) ( $settings['launch_date'] ?? '' );
		if ( '' === $date ) {
			return '';
		}
		$start = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		if ( false === $start || time() >= $start->getTimestamp() ) {
			return null;
		}
		return wp_date( (string) get_option( 'date_format' ), $start->getTimestamp() );
	}

	/**
	 * Whether the course's last day to enroll has passed (site time).
	 *
	 * @param int $course_id Course.
	 */
	public function enrollment_closed( int $course_id ): bool {
		$until = $this->enroll_until( $course_id );
		return null !== $until && time() > $until;
	}

	/**
	 * The end of the last day to enroll, as a timestamp, or null.
	 *
	 * @param int $course_id Course.
	 */
	public function enroll_until( int $course_id ): ?int {
		$date = (string) ( Meta::settings( $course_id )['enroll_until'] ?? '' );
		if ( '' === $date ) {
			return null;
		}
		$end = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $date . ' 23:59:59', wp_timezone() );
		return false === $end ? null : $end->getTimestamp();
	}

	/**
	 * The GMT end of access for an enrollment starting now, or null for lifetime access.
	 *
	 * @param int $course_id Course.
	 */
	public function expiry_for( int $course_id ): ?string {
		$days = (int) ( Meta::settings( $course_id )['access_days'] ?? 0 );
		return $days > 0 ? gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ) : null;
	}

	/**
	 * Course titles joined for a sentence.
	 *
	 * @param list<int> $ids Courses.
	 */
	public static function titles( array $ids ): string {
		return implode( ', ', array_map( static fn( int $id ): string => '“' . get_the_title( $id ) . '”', $ids ) );
	}
}
