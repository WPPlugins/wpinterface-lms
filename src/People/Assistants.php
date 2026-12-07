<?php
/**
 * Teaching assistants.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\People;

use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Adoption plan R10. A teaching assistant (the publms_assist capability, given to the "Teaching
 * assistant" role) works in the courses of the instructors they are linked to: they see those
 * courses' students and enrollments, grade, and edit the content, but cannot publish, delete or
 * start a course of their own. An administrator links an assistant to instructors on the
 * assistant's user profile. Nothing else about roles changes; Pro's co-instructors are separate.
 */
final class Assistants {

	public const META = '_publms_assists';

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_filter( 'publms_staff_courses', array( self::class, 'staff_courses' ), 10, 2 );
		add_filter( 'map_meta_cap', array( self::class, 'map_cap' ), 10, 4 );
		add_action( 'show_user_profile', array( self::class, 'profile_fields' ) );
		add_action( 'edit_user_profile', array( self::class, 'profile_fields' ) );
		add_action( 'personal_options_update', array( self::class, 'save_profile' ) );
		add_action( 'edit_user_profile_update', array( self::class, 'save_profile' ) );
	}

	/**
	 * Whether a user is an assistant and nothing more: they assist, and do not teach or manage.
	 *
	 * @param int $user_id User.
	 */
	public static function only( int $user_id ): bool {
		return $user_id > 0 && user_can( $user_id, Capabilities::ASSIST ) && ! user_can( $user_id, Capabilities::TEACH ) && ! user_can( $user_id, Capabilities::MANAGE_COURSES );
	}

	/**
	 * The instructors an assistant works for.
	 *
	 * @param int $user_id Assistant.
	 * @return list<int>
	 */
	public static function instructors( int $user_id ): array {
		if ( ! user_can( $user_id, Capabilities::ASSIST ) ) {
			return array();
		}
		$ids = get_user_meta( $user_id, self::META, true );
		return array_values( array_unique( array_filter( array_map( 'intval', is_array( $ids ) ? $ids : array() ) ) ) );
	}

	/**
	 * The courses an assistant works in: those their instructors wrote.
	 *
	 * @param int $user_id Assistant.
	 * @return list<int>
	 */
	public static function courses( int $user_id ): array {
		$instructors = self::instructors( $user_id );
		if ( array() === $instructors ) {
			return array();
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => PostTypes::COURSE,
					'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'author__in'     => $instructors,
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			)
		);
	}

	/**
	 * Staff scope: an assistant's courses join the courses they manage. Hooked on
	 * publms_staff_courses.
	 *
	 * @param mixed $ids     Courses so far.
	 * @param int   $user_id User.
	 * @return list<int>
	 */
	public static function staff_courses( $ids, $user_id ): array {
		return array_values( array_unique( array_merge( array_map( 'intval', (array) $ids ), self::courses( (int) $user_id ) ) ) );
	}

	/**
	 * Editing and reading a course, or one of its sections or items, that an assistant works in:
	 * the rights over "others' courses" become rights over their own. Publishing and deleting are
	 * never mapped. Hooked on map_meta_cap.
	 *
	 * @param mixed  $caps    Required primitive capabilities.
	 * @param string $cap     Capability asked for.
	 * @param int    $user_id User.
	 * @param mixed  $args    The post id first.
	 * @return array<string>
	 */
	public static function map_cap( $caps, $cap, $user_id, $args ): array {
		$caps = (array) $caps;
		if ( ! in_array( $cap, array( 'edit_post', 'read_post' ), true ) || ! isset( $args[0] ) || ! user_can( (int) $user_id, Capabilities::ASSIST ) ) {
			return $caps;
		}
		$others = array( 'edit_others_publms_courses', 'edit_private_publms_courses', 'read_private_publms_courses' );
		if ( array() === array_intersect( $caps, $others ) ) {
			return $caps;
		}
		$course = self::course_of( (int) $args[0] );
		if ( 0 === $course || ! in_array( (int) get_post_field( 'post_author', $course ), self::instructors( (int) $user_id ), true ) ) {
			return $caps;
		}
		$mapped = array();
		foreach ( $caps as $required ) {
			$mapped[] = in_array( $required, $others, true ) ? ( 'read_post' === $cap ? 'read' : 'edit_publms_courses' ) : $required;
		}
		return array_values( array_unique( $mapped ) );
	}

	/**
	 * The course a post belongs to (itself for a course), or 0.
	 *
	 * @param int $post_id Post.
	 */
	private static function course_of( int $post_id ): int {
		$type = get_post_type( $post_id );
		if ( PostTypes::COURSE === $type ) {
			return $post_id;
		}
		if ( in_array( $type, array_merge( PostTypes::items(), array( PostTypes::SECTION ) ), true ) ) {
			return (int) get_post_meta( $post_id, Meta::COURSE_ID, true );
		}
		return 0;
	}

	/**
	 * On an assistant's profile, for people who may change roles: the instructors they assist.
	 *
	 * @param \WP_User $user The profile's user.
	 */
	public static function profile_fields( $user ): void {
		if ( ! $user instanceof \WP_User || ! user_can( $user, Capabilities::ASSIST ) || ! current_user_can( 'promote_user', $user->ID ) ) {
			return;
		}
		$chosen      = self::instructors( $user->ID );
		$instructors = get_users(
			array(
				'capability' => Capabilities::TEACH,
				'orderby'    => 'display_name',
				'number'     => 500,
				'fields'     => array( 'ID', 'display_name' ),
			)
		);
		?>
		<h2><?php esc_html_e( 'Teaching assistant', 'wpinterface-lms' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Works for', 'wpinterface-lms' ); ?></th>
				<td>
					<?php wp_nonce_field( 'publms_assists_' . $user->ID, '_publms_assists_nonce' ); ?>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Instructors this assistant works for', 'wpinterface-lms' ); ?></legend>
						<?php foreach ( $instructors as $instructor ) : ?>
							<label style="display:block">
								<input type="checkbox" name="publms_assists[]" value="<?php echo esc_attr( (string) $instructor->ID ); ?>" <?php checked( in_array( (int) $instructor->ID, $chosen, true ) ); ?>>
								<?php echo esc_html( (string) $instructor->display_name ); ?>
							</label>
						<?php endforeach; ?>
						<?php if ( array() === $instructors ) : ?>
							<p><?php esc_html_e( 'There are no instructors yet.', 'wpinterface-lms' ); ?></p>
						<?php endif; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'The assistant grades, sees students and edits content in these instructors’ courses. They cannot publish or delete.', 'wpinterface-lms' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save the instructors an assistant works for.
	 *
	 * @param int $user_id The profile's user.
	 */
	public static function save_profile( $user_id ): void {
		$user_id = (int) $user_id;
		if ( ! isset( $_POST['_publms_assists_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_publms_assists_nonce'] ) ), 'publms_assists_' . $user_id ) || ! current_user_can( 'promote_user', $user_id ) ) {
			return;
		}
		$ids = isset( $_POST['publms_assists'] ) && is_array( $_POST['publms_assists'] ) ? array_map( 'absint', wp_unslash( $_POST['publms_assists'] ) ) : array();
		self::link( $user_id, $ids );
	}

	/**
	 * Link an assistant to instructors (only people who teach count).
	 *
	 * @param int       $user_id     Assistant.
	 * @param list<int> $instructors Instructors.
	 */
	public static function link( int $user_id, array $instructors ): void {
		$instructors = array_values( array_unique( array_filter( $instructors, static fn( int $id ): bool => $id > 0 && $id !== $user_id && Roles::is_instructor( $id ) ) ) );
		if ( array() === $instructors ) {
			delete_user_meta( $user_id, self::META );
			return;
		}
		update_user_meta( $user_id, self::META, $instructors );
	}
}
