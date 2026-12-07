<?php
/**
 * Who may publish a course.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Content;

use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Settings\Field;
use PublicLMS\Core\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Instructors keep WordPress's publish capability for the course post type, because lessons,
 * quizzes and assignments share it and must be publishable from the editor. Whether their
 * courses go live straight away is a separate decision: with "Review instructors' courses" on
 * (the default), only people who manage courses may publish a course. The editor turns an
 * instructor's publish into "pending review"; the REST API refuses it.
 */
final class PublishingPolicy {

	/**
	 * Whether instructors' courses need review (general.instructor_review).
	 */
	public static function review_required(): bool {
		$settings = get_option( Options::OPTION, array() );
		if ( ! is_array( $settings ) || ! isset( $settings['general'] ) || ! is_array( $settings['general'] ) || ! array_key_exists( 'instructor_review', $settings['general'] ) ) {
			return true;
		}
		return Field::parse_bool( $settings['general']['instructor_review'] );
	}

	/**
	 * Whether a user may publish courses.
	 *
	 * @param int $user_id User id; 0 for the current user.
	 */
	public static function may_publish( int $user_id = 0 ): bool {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		if ( ! user_can( $user_id, 'publish_publms_courses' ) ) {
			return false;
		}
		return ! self::review_required() || user_can( $user_id, Capabilities::MANAGE_COURSES );
	}

	/**
	 * Attach hooks.
	 */
	public static function hooks(): void {
		add_filter( 'wp_insert_post_data', array( self::class, 'hold_for_review' ), 10, 2 );
		add_filter( 'rest_prepare_' . PostTypes::COURSE, array( self::class, 'editor_links' ), 10, 2 );
	}

	/**
	 * The block editor offers "Publish" when the post's REST answer carries the
	 * wp:action-publish link. For a course that would only be held for review, drop the link, so
	 * the editor says "Submit for review" and tells the instructor the course is pending, as it
	 * is. Hooked on rest_prepare_publms_course.
	 *
	 * @param mixed $response REST response.
	 * @param mixed $post     The course.
	 * @return mixed
	 */
	public static function editor_links( $response, $post ) {
		if ( ! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post ) {
			return $response;
		}
		if ( in_array( $post->post_status, array( 'publish', 'future' ), true ) || self::may_publish() ) {
			return $response;
		}
		$response->remove_link( 'https://api.w.org/action-publish' );
		return $response;
	}

	/**
	 * Turn a course an instructor publishes into a course pending review. Hooked to
	 * wp_insert_post_data, so the editor, quick edit and every other path agree.
	 *
	 * @param array<string, mixed> $data    Post data about to be saved.
	 * @param array<string, mixed> $postarr Raw post array.
	 * @return array<string, mixed>
	 */
	public static function hold_for_review( array $data, array $postarr ): array {
		if ( PostTypes::COURSE !== ( $data['post_type'] ?? '' ) || ! in_array( $data['post_status'] ?? '', array( 'publish', 'future' ), true ) ) {
			return $data;
		}
		// Review is for going live. A course already approved stays published while its
		// instructor edits it (the builder saves the course on every curriculum change).
		$id = (int) ( $postarr['ID'] ?? 0 );
		if ( $id > 0 && in_array( get_post_status( $id ), array( 'publish', 'future' ), true ) ) {
			return $data;
		}
		// Cron and CLI runs (scheduled publishing, imports) act for the site.
		if ( 0 === get_current_user_id() || self::may_publish() ) {
			return $data;
		}
		$data['post_status'] = 'pending';
		return $data;
	}
}
