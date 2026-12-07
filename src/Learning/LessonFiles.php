<?php
/**
 * A lesson's downloads, behind signed links.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning;

use PublicLMS\Content\Meta;
use PublicLMS\Content\PostTypes;
use PublicLMS\Learning\Assignments\PrivateUploads;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Plan B14, ADR 0010. A protected lesson lists its files through links signed for one viewer,
 * which expire, and which are checked again against the viewer's access to the lesson when
 * used. A link copied to someone else stops working; one that leaks works only until it expires
 * and only while its owner may still open the lesson.
 *
 * - "course" (default): protected when the course is not free to join, unless the lesson
 *   is a free preview. Free courses and previews keep plain file addresses, as before.
 * - "signed": always protected.
 * - "open": plain file addresses.
 *
 * Protected uploads (ADR 0010, option C) never enter the Media Library: they are stored in the
 * plugin's private folder, listed in the lesson's own meta (not its settings, which the builder
 * writes freely), and only ever given through signed links, whatever the lesson's setting.
 */
final class LessonFiles {

	/**
	 * How long a link works.
	 */
	public const LINK_TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * Meta holding a lesson's protected uploads. Underscored and unregistered, so neither the
	 * builder's settings nor `wp/v2` can write it: only add_private() and remove_private() do.
	 */
	public const PRIVATE_META = '_publms_private_files';

	/**
	 * How a protected upload is given: a download, or the lesson's audio, PDF or transcript.
	 */
	public const USES = array( 'download', 'audio', 'document', 'transcript' );

	/**
	 * Marks a Media Library file a lesson uses, so the public media listing leaves it out.
	 */
	public const MEDIA_MARK = '_publms_lesson_media';

	/**
	 * Constructor.
	 *
	 * @param AccessPolicy $access Access rules.
	 */
	public function __construct( private readonly AccessPolicy $access ) {
	}

	/**
	 * Attach hooks: protected uploads go with their lesson, and a copied course gets copies.
	 */
	public function hooks(): void {
		add_action( 'before_delete_post', array( self::class, 'delete_lesson_files' ), 10, 2 );
		add_action( 'publms_course_duplicated', array( self::class, 'copy_course_files' ) );
		add_action( 'added_post_meta', array( self::class, 'mark_media' ), 10, 4 );
		add_action( 'updated_post_meta', array( self::class, 'mark_media' ), 10, 4 );
		add_filter( 'rest_attachment_query', array( self::class, 'hide_marked_media' ) );
	}

	/**
	 * Files a lesson uses (its audio, PDF, transcript and downloads) are marked, so the public
	 * media listing can leave them out. Hooked on added_post_meta and updated_post_meta.
	 *
	 * @param int    $meta_id  Meta row.
	 * @param int    $post_id  Post.
	 * @param string $meta_key Key.
	 * @param mixed  $value    Value.
	 */
	public static function mark_media( $meta_id, $post_id, $meta_key, $value ): void {
		if ( Meta::LESSON_SETTINGS !== $meta_key || ! is_array( $value ) ) {
			return;
		}
		$ids = array_merge(
			array( (int) ( $value['audio_id'] ?? 0 ), (int) ( $value['document_id'] ?? 0 ), (int) ( $value['transcript_id'] ?? 0 ), (int) ( $value['attachment_id'] ?? 0 ) ),
			array_map( 'intval', (array) ( $value['attachments'] ?? array() ) )
		);
		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			if ( 'attachment' === get_post_type( $id ) && ! get_post_meta( $id, self::MEDIA_MARK, true ) ) {
				update_post_meta( $id, self::MEDIA_MARK, 1 );
			}
		}
	}

	/**
	 * The public media listing (wp/v2/media) leaves out files lessons use, for people who cannot
	 * upload: the files keep their address, but it is not handed out to anyone who asks.
	 * Hooked on rest_attachment_query.
	 *
	 * @param mixed $args Query arguments.
	 * @return mixed
	 */
	public static function hide_marked_media( $args ) {
		if ( ! is_array( $args ) || current_user_can( 'upload_files' ) ) {
			return $args;
		}
		$args['meta_query']   = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only for visitors listing media.
		$args['meta_query'][] = array(
			'key'     => self::MEDIA_MARK,
			'compare' => 'NOT EXISTS',
		);
		return $args;
	}

	/**
	 * Whether a file key names a protected upload ("p" and 16 hex characters).
	 *
	 * @param string $key Key.
	 */
	public static function is_private_key( string $key ): bool {
		return 1 === preg_match( '/^p[a-f0-9]{16}\z/', $key );
	}

	/**
	 * A lesson's protected uploads.
	 *
	 * @param int $lesson_id Lesson.
	 * @return list<array{id: string, name: string, file: string, size: int, type: string, use: string}>
	 */
	public static function private_files( int $lesson_id ): array {
		$stored = get_post_meta( $lesson_id, self::PRIVATE_META, true );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $row ) {
			if ( is_array( $row ) && self::is_private_key( (string) ( $row['id'] ?? '' ) ) ) {
				$use   = (string) ( $row['use'] ?? 'download' );
				$out[] = array(
					'id'   => (string) $row['id'],
					'name' => (string) ( $row['name'] ?? '' ),
					'file' => (string) ( $row['file'] ?? '' ),
					'size' => (int) ( $row['size'] ?? 0 ),
					'type' => (string) ( $row['type'] ?? '' ),
					'use'  => in_array( $use, self::USES, true ) ? $use : 'download',
				);
			}
		}
		return $out;
	}

	/**
	 * The protected upload a lesson shows as its audio, document or transcript, or null.
	 *
	 * @param int    $lesson_id Lesson.
	 * @param string $given_as  'audio', 'document' or 'transcript'.
	 * @return array{id: string, name: string, file: string, size: int, type: string, use: string}|null
	 */
	public static function private_for( int $lesson_id, string $given_as ): ?array {
		foreach ( self::private_files( $lesson_id ) as $row ) {
			if ( 'download' !== $given_as && $given_as === $row['use'] ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Choose how a protected upload is given (S1 of the demo QA): listed as a download, or shown
	 * in the lesson as its audio, its PDF or its transcript file. A lesson has one of each, so
	 * choosing a file for a use puts the file that had it back among the downloads.
	 *
	 * @param int    $lesson_id Lesson.
	 * @param string $key       Protected upload.
	 * @param string $given_as  One of USES.
	 * @return true|\WP_Error
	 */
	public static function set_use( int $lesson_id, string $key, string $given_as ) {
		$row = self::private_file( $lesson_id, $key );
		if ( null === $row ) {
			return new \WP_Error( 'publms_not_found', __( 'That file is not on this lesson.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( $given_as, self::USES, true ) ) {
			return new \WP_Error( 'publms_invalid', __( 'Choose how the file is shown.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		if ( 'audio' === $given_as && ! str_starts_with( $row['type'], 'audio/' ) ) {
			return new \WP_Error( 'publms_invalid', __( 'Only a sound file can be the lesson’s audio.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		if ( 'document' === $given_as && 'application/pdf' !== $row['type'] ) {
			return new \WP_Error( 'publms_invalid', __( 'Only a PDF can be shown as the lesson’s document.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$files = array();
		foreach ( self::private_files( $lesson_id ) as $file ) {
			if ( $file['id'] === $key ) {
				$file['use'] = $given_as;
			} elseif ( 'download' !== $given_as && $file['use'] === $given_as ) {
				$file['use'] = 'download';
			}
			$files[] = $file;
		}
		update_post_meta( $lesson_id, self::PRIVATE_META, $files );
		return true;
	}

	/**
	 * One protected upload of a lesson, or null.
	 *
	 * @param int    $lesson_id Lesson.
	 * @param string $key       Key.
	 * @return array{id: string, name: string, file: string, size: int, type: string, use: string}|null
	 */
	public static function private_file( int $lesson_id, string $key ): ?array {
		foreach ( self::private_files( $lesson_id ) as $row ) {
			if ( hash_equals( $row['id'], $key ) ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Store an upload in the private folder and add it to the lesson.
	 *
	 * @param int                  $lesson_id    Lesson.
	 * @param array<string, mixed> $upload       One entry of $_FILES.
	 * @param bool                 $from_request True for a real upload; false for tests and CLI.
	 * @return array{id: string, name: string, file: string, size: int, type: string, use: string}|\WP_Error
	 */
	public static function add_private( int $lesson_id, array $upload, bool $from_request = true ) {
		if ( PostTypes::LESSON !== get_post_type( $lesson_id ) ) {
			return new \WP_Error( 'publms_not_found', __( 'That lesson does not exist.', 'wpinterface-lms' ), array( 'status' => 404 ) );
		}
		$stored = PrivateUploads::store( $upload, self::extensions(), (int) wp_max_upload_size(), $from_request );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$row     = array(
			'id'  => 'p' . bin2hex( random_bytes( 8 ) ),
			'use' => 'download',
		) + $stored;
		$files   = self::private_files( $lesson_id );
		$files[] = $row;
		update_post_meta( $lesson_id, self::PRIVATE_META, $files );
		return $row;
	}

	/**
	 * Remove a protected upload from a lesson and delete the file.
	 *
	 * @param int    $lesson_id Lesson.
	 * @param string $key       Key.
	 */
	public static function remove_private( int $lesson_id, string $key ): bool {
		$files = self::private_files( $lesson_id );
		$keep  = array_values( array_filter( $files, static fn( array $row ): bool => $row['id'] !== $key ) );
		if ( count( $keep ) === count( $files ) ) {
			return false;
		}
		PrivateUploads::delete( array_values( array_filter( $files, static fn( array $row ): bool => $row['id'] === $key ) ) );
		if ( array() === $keep ) {
			delete_post_meta( $lesson_id, self::PRIVATE_META );
		} else {
			update_post_meta( $lesson_id, self::PRIVATE_META, $keep );
		}
		return true;
	}

	/**
	 * The file types a lesson may offer: what WordPress lets this user upload, without pages or
	 * scripts a browser could run.
	 *
	 * @return list<string>
	 */
	public static function extensions(): array {
		$out = array();
		foreach ( array_keys( get_allowed_mime_types() ) as $group ) {
			foreach ( explode( '|', (string) $group ) as $ext ) {
				if ( ! in_array( $ext, array( 'htm', 'html', 'shtml', 'xhtml', 'svg', 'svgz', 'js', 'mjs', 'php', 'phtml', 'swf', 'exe', 'xml' ), true ) ) {
					$out[] = strtolower( $ext );
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * A deleted lesson takes its protected uploads with it. Hooked on before_delete_post.
	 *
	 * @param int           $post_id Post.
	 * @param \WP_Post|null $post    Post.
	 */
	public static function delete_lesson_files( $post_id, $post = null ): void {
		if ( ( $post instanceof \WP_Post ? $post->post_type : get_post_type( (int) $post_id ) ) === PostTypes::LESSON ) {
			PrivateUploads::delete( self::private_files( (int) $post_id ) );
		}
	}

	/**
	 * A copied course copies its lessons' meta, which would point two lessons at one file:
	 * deleting either would break the other. Each copied lesson gets copies of the files.
	 *
	 * @param int $copy_id The new course.
	 */
	public static function copy_course_files( $copy_id ): void {
		$lessons = get_posts(
			array(
				'post_type'      => PostTypes::LESSON,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => Meta::COURSE_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Once per course copy.
				'meta_value'     => (string) (int) $copy_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			)
		);
		foreach ( $lessons as $lesson ) {
			$files = self::private_files( (int) $lesson );
			if ( array() === $files ) {
				continue;
			}
			$copies = array();
			foreach ( $files as $row ) {
				$path = PrivateUploads::path( $row['file'] );
				if ( '' === $path ) {
					continue;
				}
				$name = wp_generate_password( 20, false ) . '-' . preg_replace( '/^[A-Za-z0-9]{20}-/', '', wp_basename( $path ) );
				$to   = dirname( $path ) . '/' . $name;
				if ( copy( $path, $to ) ) {
					$copies[] = array(
						'id'   => 'p' . bin2hex( random_bytes( 8 ) ),
						'file' => dirname( $row['file'] ) . '/' . $name,
					) + $row;
				}
			}
			update_post_meta( (int) $lesson, self::PRIVATE_META, $copies );
		}//end foreach
	}

	/**
	 * A lesson's files: the list, plus the single attachment of older lessons.
	 *
	 * @param int $lesson_id Lesson.
	 * @return list<\WP_Post>
	 */
	public static function files( int $lesson_id ): array {
		$settings = Meta::settings( $lesson_id );
		$ids      = array_values( array_unique( array_filter( array_merge( array( (int) ( $settings['attachment_id'] ?? 0 ) ), array_map( 'intval', (array) ( $settings['attachments'] ?? array() ) ) ) ) ) );
		return array_values( array_filter( array_map( 'get_post', $ids ), static fn( $file ): bool => $file instanceof \WP_Post && 'attachment' === $file->post_type ) );
	}

	/**
	 * The lesson's audio, document and transcript file (adoption plan R2): Media Library files
	 * shown in the lesson rather than listed as downloads, given the same way as downloads.
	 *
	 * @param int $lesson_id Lesson.
	 * @return list<int>
	 */
	public static function media_ids( int $lesson_id ): array {
		$settings = Meta::settings( $lesson_id );
		return array_values( array_filter( array( (int) ( $settings['audio_id'] ?? 0 ), (int) ( $settings['document_id'] ?? 0 ), (int) ( $settings['transcript_id'] ?? 0 ) ) ) );
	}

	/**
	 * Whether a file is shown in the page (audio, a PDF) rather than downloaded.
	 *
	 * @param int        $lesson_id Lesson.
	 * @param int|string $file_id   Attachment, or a protected upload's key.
	 */
	public static function shown_inline( int $lesson_id, int|string $file_id ): bool {
		if ( is_string( $file_id ) && self::is_private_key( $file_id ) ) {
			$row = self::private_file( $lesson_id, $file_id );
			return null !== $row && in_array( $row['use'], array( 'audio', 'document' ), true );
		}
		$file_id  = (int) $file_id;
		$settings = Meta::settings( $lesson_id );
		return in_array( $file_id, array( (int) ( $settings['audio_id'] ?? 0 ), (int) ( $settings['document_id'] ?? 0 ) ), true ) && $file_id > 0;
	}

	/**
	 * Whether a lesson's files are served through signed links.
	 *
	 * @param int $lesson_id Lesson.
	 */
	public function is_protected( int $lesson_id ): bool {
		$mode = (string) ( Meta::settings( $lesson_id )['download_access'] ?? 'course' );
		if ( 'open' === $mode ) {
			$protected = false;
		} elseif ( 'signed' === $mode ) {
			$protected = true;
		} else {
			$course    = (int) get_post_meta( $lesson_id, Meta::COURSE_ID, true );
			$mode      = PostTypes::COURSE === get_post_type( $course ) ? (string) ( Meta::settings( $course )['enrollment_mode'] ?? 'free' ) : 'free';
			$protected = 'free' !== $mode && ! (bool) get_post_meta( $lesson_id, Meta::PREVIEW, true );
		}

		/**
		 * Filter whether a lesson's downloads go through signed links.
		 *
		 * @since 1.0.0
		 * @param bool $protected Whether they do.
		 * @param int  $lesson_id Lesson.
		 */
		return (bool) apply_filters( 'publms_protect_lesson_downloads', $protected, $lesson_id );
	}

	/**
	 * The address a viewer gets for a file: signed for them when the lesson is protected.
	 *
	 * @param int        $lesson_id Lesson.
	 * @param int|string $file_id   Attachment, or a protected upload's key (always signed).
	 * @param int        $viewer_id Viewer.
	 */
	public function url( int $lesson_id, int|string $file_id, int $viewer_id ): string {
		if ( ! self::is_private_key( (string) $file_id ) && ! $this->is_protected( $lesson_id ) ) {
			return (string) wp_get_attachment_url( (int) $file_id );
		}
		$expires = time() + self::LINK_TTL;
		return add_query_arg(
			array(
				'viewer'  => $viewer_id,
				'expires' => $expires,
				'sig'     => self::signature( $lesson_id, $file_id, $viewer_id, $expires ),
			),
			rest_url( RestController::NAMESPACE . '/lessons/' . $lesson_id . '/files/' . $file_id )
		);
	}

	/**
	 * Whether a link is valid: the signature matches, it has not expired, the file belongs to
	 * the lesson, and the viewer may still open the lesson.
	 *
	 * @param int        $lesson_id Lesson.
	 * @param int|string $file_id   Attachment, or a protected upload's key.
	 * @param int        $viewer_id Viewer from the link.
	 * @param int        $expires   Expiry from the link.
	 * @param string     $sig       Signature from the link.
	 */
	public function verify( int $lesson_id, int|string $file_id, int $viewer_id, int $expires, string $sig ): bool {
		if ( $expires < time() || ! hash_equals( self::signature( $lesson_id, $file_id, $viewer_id, $expires ), $sig ) ) {
			return false;
		}
		$belongs = self::is_private_key( (string) $file_id )
			? null !== self::private_file( $lesson_id, (string) $file_id )
			: in_array( (int) $file_id, array_merge( array_map( static fn( \WP_Post $file ): int => $file->ID, self::files( $lesson_id ) ), self::media_ids( $lesson_id ) ), true );
		if ( ! $belongs ) {
			return false;
		}
		return $this->access->can_access_item( $viewer_id, $lesson_id )->granted;
	}

	/**
	 * The HMAC of a link's fields with the site's own secret.
	 *
	 * @param int        $lesson_id Lesson.
	 * @param int|string $file_id   Attachment or protected upload key.
	 * @param int        $viewer_id Viewer.
	 * @param int        $expires   Expiry.
	 */
	private static function signature( int $lesson_id, int|string $file_id, int $viewer_id, int $expires ): string {
		return hash_hmac( 'sha256', implode( '|', array( 'lesson-file', $lesson_id, $file_id, $viewer_id, $expires ) ), wp_salt( 'auth' ) );
	}
}
