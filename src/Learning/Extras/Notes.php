<?php
/**
 * Notes and bookmarks.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Extras;

use PublicLMS\Content\Meta;
use PublicLMS\Core\Install\Schema;
use PublicLMS\Learning\AccessPolicy;

defined( 'ABSPATH' ) || exit;

/**
 * Plan L9: a student's private note on a lesson, quiz or assignment, and a bookmark to come back
 * to it. Only items the student may open can be noted.
 */
final class Notes {

	public const MAX_LENGTH = 20000;

	/**
	 * Notes read in this request, by "user:item".
	 *
	 * @var array<string, array{content: string, bookmarked: bool, updated_at: string}>
	 */
	private array $read = array();

	/**
	 * Constructor.
	 *
	 * @param AccessPolicy $access Access.
	 */
	public function __construct( private readonly AccessPolicy $access ) {
	}

	/**
	 * The note and bookmark of a user on an item.
	 *
	 * @param int $user_id User.
	 * @param int $item_id Item.
	 * @return array{content: string, bookmarked: bool, updated_at: string}
	 */
	public function get( int $user_id, int $item_id ): array {
		global $wpdb;
		$key = $user_id . ':' . $item_id;
		if ( isset( $this->read[ $key ] ) ) {
			return $this->read[ $key ];
		}
		$row                = $user_id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT content, bookmarked, updated_at FROM %i WHERE user_id = %d AND item_id = %d', Schema::table( 'notes' ), $user_id, $item_id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; unique key.
		$this->read[ $key ] = array(
			'content'    => is_array( $row ) ? (string) $row['content'] : '',
			'bookmarked' => is_array( $row ) && (bool) $row['bookmarked'],
			'updated_at' => is_array( $row ) ? (string) $row['updated_at'] : '',
		);
		return $this->read[ $key ];
	}

	/**
	 * Save a note (empty clears it).
	 *
	 * @param int    $user_id User.
	 * @param int    $item_id Item.
	 * @param string $content Note.
	 * @return true|\WP_Error
	 */
	public function save( int $user_id, int $item_id, string $content ) {
		$allowed = $this->allowed( $user_id, $item_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$content = mb_substr( sanitize_textarea_field( $content ), 0, self::MAX_LENGTH );
		$this->write( $user_id, $item_id, $content, null );
		return true;
	}

	/**
	 * Bookmark an item, or remove the bookmark.
	 *
	 * @param int  $user_id User.
	 * @param int  $item_id Item.
	 * @param bool $on      Bookmarked.
	 * @return true|\WP_Error
	 */
	public function bookmark( int $user_id, int $item_id, bool $on ) {
		$allowed = $this->allowed( $user_id, $item_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$this->write( $user_id, $item_id, null, $on );
		return true;
	}

	/**
	 * A user's notes and bookmarks, newest first.
	 *
	 * @param int $user_id User.
	 * @param int $limit   Most to return.
	 * @return list<array{item_id: int, course_id: int, content: string, bookmarked: bool, updated_at: string}>
	 */
	public function for_user( int $user_id, int $limit = 200 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT item_id, course_id, content, bookmarked, updated_at FROM %i WHERE user_id = %d AND ( bookmarked = 1 OR content <> '' ) ORDER BY updated_at DESC LIMIT %d", Schema::table( 'notes' ), $user_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'item_id'    => (int) $row['item_id'],
				'course_id'  => (int) $row['course_id'],
				'content'    => (string) $row['content'],
				'bookmarked' => (bool) $row['bookmarked'],
				'updated_at' => (string) $row['updated_at'],
			);
		}
		return $out;
	}

	/**
	 * Remove everything of a user (privacy eraser, account deletion).
	 *
	 * @param int $user_id User.
	 */
	public function forget_user( int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->delete( Schema::table( 'notes' ), array( 'user_id' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
	}

	/**
	 * Whether the user may note this item: signed in and able to open it.
	 *
	 * @param int $user_id User.
	 * @param int $item_id Item.
	 * @return true|\WP_Error
	 */
	private function allowed( int $user_id, int $item_id ) {
		if ( $user_id <= 0 ) {
			return new \WP_Error( 'publms_logged_out', __( 'Log in to save notes.', 'wpinterface-lms' ), array( 'status' => 401 ) );
		}
		$decision = $this->access->can_access_item( $user_id, $item_id );
		return $decision->granted ? true : new \WP_Error( 'publms_forbidden', $decision->message(), array( 'status' => 403 ) );
	}

	/**
	 * Insert or update the row, changing only what is given.
	 *
	 * @param int         $user_id    User.
	 * @param int         $item_id    Item.
	 * @param string|null $content    New note, or null to keep.
	 * @param bool|null   $bookmarked New bookmark, or null to keep.
	 */
	private function write( int $user_id, int $item_id, ?string $content, ?bool $bookmarked ): void {
		unset( $this->read[ $user_id . ':' . $item_id ] );
		global $wpdb;
		$course = (int) get_post_meta( $item_id, Meta::COURSE_ID, true );
		$now    = current_time( 'mysql', true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table; the unique key makes this an upsert.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i ( user_id, course_id, item_id, content, bookmarked, updated_at ) VALUES ( %d, %d, %d, %s, %d, %s ) ON DUPLICATE KEY UPDATE content = IF( %d = 1, VALUES(content), content ), bookmarked = IF( %d = 1, VALUES(bookmarked), bookmarked ), updated_at = VALUES(updated_at)',
				Schema::table( 'notes' ),
				$user_id,
				$course,
				$item_id,
				(string) $content,
				$bookmarked ? 1 : 0,
				$now,
				null === $content ? 0 : 1,
				null === $bookmarked ? 0 : 1
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}
}
