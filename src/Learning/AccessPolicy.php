<?php
/**
 * Who may open what.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

use PublicLMS\Content\ItemType;
use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * The single place that decides access to course content (plan Section 5.9). Templates, blocks,
 * REST routes and the learning area all ask here.
 *
 * - People who may edit the course (its instructors, managers, administrators) see everything.
 * - Free-preview items are open to everyone once the course is published.
 * - Everyone else needs an enrollment that grants access.
 * - Pro narrows the answer through the publms_access_decision filter (drip, prerequisites).
 */
final class AccessPolicy {

	/**
	 * Constructor.
	 *
	 * @param EnrollmentRepository $enrollments Enrollments.
	 */
	public function __construct( private readonly EnrollmentRepository $enrollments ) {
	}

	/**
	 * Whether a user may edit (and so open everything in) a course.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	public function is_staff( int $user_id, int $course_id ): bool {
		return $user_id > 0 && user_can( $user_id, 'edit_post', $course_id );
	}

	/**
	 * May the user open a curriculum item?
	 *
	 * @param int $user_id User (0 for a visitor).
	 * @param int $item_id Lesson, quiz or assignment.
	 */
	public function can_access_item( int $user_id, int $item_id ): AccessDecision {
		$post = get_post( $item_id );
		$type = null === $post ? null : ItemType::from_post_type( (string) $post->post_type );
		if ( null === $post || null === $type ) {
			return AccessDecision::deny( AccessDecision::NOT_FOUND );
		}
		$course_id = (int) get_post_meta( $item_id, Meta::COURSE_ID, true );
		return $this->decide( $user_id, $item_id, $course_id, (string) $post->post_status, (bool) get_post_meta( $post->ID, Meta::PREVIEW, true ) );
	}

	/**
	 * The same decision for an item whose course, status and preview flag are already known (from
	 * the stored curriculum), without loading the item.
	 *
	 * @param int    $user_id   User.
	 * @param int    $item_id   Item.
	 * @param int    $course_id Course.
	 * @param string $status    Item's post status.
	 * @param bool   $preview   Whether the item is a free preview.
	 */
	public function decide( int $user_id, int $item_id, int $course_id, string $status, bool $preview ): AccessDecision {
		$decision = $this->decide_item( $user_id, $course_id, $status, $preview );

		/**
		 * Filter an access decision for an item. Pro refuses items not yet dripped or whose
		 * prerequisites are unmet; it should leave staff decisions alone.
		 *
		 * @since 0.3.0
		 * @param AccessDecision $decision  Decision.
		 * @param int            $user_id   User.
		 * @param int            $item_id   Item.
		 * @param int            $course_id Course.
		 */
		$filtered = apply_filters( 'publms_access_decision', $decision, $user_id, $item_id, $course_id );
		return $filtered instanceof AccessDecision ? $filtered : $decision;
	}

	/**
	 * May the user open the course's learning area at all (enrolled or staff)?
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	public function can_learn( int $user_id, int $course_id ): AccessDecision {
		if ( PostTypes::COURSE !== get_post_type( $course_id ) ) {
			return AccessDecision::deny( AccessDecision::NOT_FOUND );
		}
		if ( $this->is_staff( $user_id, $course_id ) ) {
			return AccessDecision::allow( AccessDecision::STAFF );
		}
		if ( 'publish' !== get_post_status( $course_id ) ) {
			return AccessDecision::deny( AccessDecision::UNPUBLISHED );
		}
		return $this->enrollment_decision( $user_id, $course_id );
	}

	/**
	 * The decision before filters.
	 *
	 * @param int    $user_id   User.
	 * @param int    $course_id Course.
	 * @param string $status    Item's post status.
	 * @param bool   $preview   Whether the item is a free preview.
	 */
	private function decide_item( int $user_id, int $course_id, string $status, bool $preview ): AccessDecision {
		if ( $course_id <= 0 || PostTypes::COURSE !== get_post_type( $course_id ) ) {
			return AccessDecision::deny( AccessDecision::NOT_FOUND );
		}
		if ( $this->is_staff( $user_id, $course_id ) ) {
			return AccessDecision::allow( AccessDecision::STAFF );
		}
		if ( 'publish' !== get_post_status( $course_id ) || 'publish' !== $status ) {
			return AccessDecision::deny( AccessDecision::UNPUBLISHED );
		}
		if ( $preview ) {
			return AccessDecision::allow( AccessDecision::PREVIEW );
		}
		return $this->enrollment_decision( $user_id, $course_id );
	}

	/**
	 * Granted when the user holds an enrollment that grants access.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 */
	private function enrollment_decision( int $user_id, int $course_id ): AccessDecision {
		if ( $user_id <= 0 ) {
			return AccessDecision::deny( AccessDecision::LOGGED_OUT );
		}
		$enrollment = $this->enrollments->find( $user_id, $course_id );
		if ( null === $enrollment || Enrollment::CANCELLED === $enrollment->status ) {
			return AccessDecision::deny( AccessDecision::NOT_ENROLLED );
		}
		if ( ! $enrollment->grants_access() ) {
			return AccessDecision::deny( AccessDecision::EXPIRED );
		}
		return AccessDecision::allow( AccessDecision::ENROLLED );
	}
}
