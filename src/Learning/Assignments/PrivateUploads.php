<?php
/**
 * The private uploads folder.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Assignments;

defined( 'ABSPATH' ) || exit;

/**
 * Students' files live in uploads/wpinterface-lms/private/YYYY/MM, out of the
 * media library, with an .htaccess that refuses every request and an empty index.php. On nginx
 * the folder must be denied in the server config (documented in the readme and the status
 * screen); the files are named with a random prefix either way, so their URLs cannot be guessed.
 * Downloads go through a signed REST link that checks permission every time.
 */
final class PrivateUploads {

	public const DIR = 'wpinterface-lms/private';

	/**
	 * The folder before the plugin was renamed (1.0.0). The upgrade moves it to DIR; where the move
	 * failed (permissions), the files stay readable here.
	 */
	public const LEGACY_DIR = 'public-learning-management-system/private';

	/** Transient holding the last answer of exposed(): 'open' or 'closed'. */
	public const PROBE = 'publms_private_probe';

	/**
	 * The folder under uploads: DIR, or LEGACY_DIR while files are still there and DIR is not.
	 */
	public static function folder(): string {
		$basedir = trailingslashit( (string) wp_upload_dir( null, false )['basedir'] );
		return ! is_dir( $basedir . self::DIR ) && is_dir( $basedir . self::LEGACY_DIR ) ? self::LEGACY_DIR : self::DIR;
	}

	/**
	 * Move the folder from where builds before the 1.0.0 rename kept it. Run by the upgrade.
	 *
	 * @return bool Whether the files are now in DIR (true when there was nothing to move).
	 */
	public static function move_legacy(): bool {
		$basedir = trailingslashit( (string) wp_upload_dir( null, false )['basedir'] );
		$old     = $basedir . dirname( self::LEGACY_DIR );
		$new     = $basedir . dirname( self::DIR );
		if ( ! is_dir( $old ) || is_dir( $new ) ) {
			return ! is_dir( $basedir . self::LEGACY_DIR ) || is_dir( $basedir . self::DIR );
		}
		global $wp_filesystem;
		require_once ABSPATH . 'wp-admin/includes/file.php';
		// A host that needs credentials for file changes keeps the old folder; folder() still finds it.
		if ( 'direct' !== get_filesystem_method( array(), $basedir ) || ! WP_Filesystem() || ! $wp_filesystem instanceof \WP_Filesystem_Base ) {
			return false;
		}
		return (bool) $wp_filesystem->move( $old, $new );
	}

	/**
	 * The folder's absolute path, created and protected on first use.
	 */
	public static function base(): string {
		$uploads = wp_upload_dir( null, false );
		$base    = trailingslashit( (string) $uploads['basedir'] ) . self::folder();
		if ( ! is_dir( $base ) ) {
			wp_mkdir_p( $base );
		}
		self::protect( $base );
		return $base;
	}

	/**
	 * Write the deny rules and the empty index, once.
	 *
	 * @param string $dir Folder.
	 */
	public static function protect( string $dir ): void {
		$htaccess = $dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing a protective rule file once; WP_Filesystem may need credentials here.
			file_put_contents( $htaccess, "# WPInterface LMS: students' files are served through a signed link only.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n" );
		}
		$index = $dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- As above.
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}
	}

	/**
	 * Whether files in the private folder can be fetched straight from the web server, which
	 * happens on nginx without the deny rule. The free edition makes no HTTP requests (plan
	 * Decision 10), so it goes by the server's name: nginx ignores .htaccess. Pro asks the
	 * server itself through publms_private_files_exposed; a definite answer is kept for twelve
	 * hours.
	 *
	 * @param bool $probe False to answer from the cache or the server's name only.
	 */
	public static function exposed( bool $probe = true ): bool {
		$cached = get_transient( self::PROBE );
		if ( in_array( $cached, array( 'open', 'closed' ), true ) ) {
			return 'open' === $cached;
		}
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( (string) $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
		$guess  = str_contains( $server, 'nginx' );
		if ( ! $probe ) {
			return $guess;
		}

		/**
		 * Filter whether files in the private folder can be fetched directly. Return true or
		 * false when known (the answer is kept for twelve hours), or null to go by the server's
		 * name. Pro answers by requesting a test file from the folder.
		 *
		 * @since 1.0.0
		 * @param bool|null $exposed The answer; null when unknown.
		 * @param string    $folder  The folder's path on disk.
		 * @param string    $url     The folder's address.
		 */
		$answer = apply_filters( 'publms_private_files_exposed', null, self::base(), trailingslashit( (string) wp_upload_dir( null, false )['baseurl'] ) . self::folder() );
		if ( ! is_bool( $answer ) ) {
			return $guess;
		}
		set_transient( self::PROBE, $answer ? 'open' : 'closed', 12 * HOUR_IN_SECONDS );
		return $answer;
	}

	/**
	 * One uploaded file's fields, sanitized as they are read: the name as a file name, the
	 * browser's type as a MIME type (only a hint; store() replaces it with WordPress's checked
	 * type), the temporary path as a path, and the error and size as integers.
	 *
	 * @param array<string, mixed> $file One entry of $_FILES.
	 * @return array{name: string, type: string, tmp_name: string, error: int, size: int}
	 */
	public static function clean( array $file ): array {
		return array(
			'name'     => sanitize_file_name( is_scalar( $file['name'] ?? null ) ? (string) $file['name'] : '' ),
			'type'     => sanitize_mime_type( is_scalar( $file['type'] ?? null ) ? (string) $file['type'] : '' ),
			'tmp_name' => is_scalar( $file['tmp_name'] ?? null ) ? (string) $file['tmp_name'] : '',
			'error'    => is_numeric( $file['error'] ?? null ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE,
			'size'     => is_numeric( $file['size'] ?? null ) ? absint( $file['size'] ) : 0,
		);
	}

	/**
	 * Store an uploaded file.
	 *
	 * @param array<string, mixed> $file          One entry of $_FILES (name, type, tmp_name, error, size).
	 * @param list<string>         $extensions    Allowed extensions (lower case).
	 * @param int                  $max_bytes     Size limit.
	 * @param bool                 $from_request  True for a real upload (is_uploaded_file is checked); false for tests and CLI.
	 * @return array{name: string, file: string, size: int, type: string}|\WP_Error
	 */
	public static function store( array $file, array $extensions, int $max_bytes, bool $from_request = true ) {
		$file = self::clean( $file );
		$name = $file['name'];
		if ( UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || '' === $name ) {
			return new \WP_Error( 'publms_upload', __( 'The file did not upload.', 'wpinterface-lms' ), array( 'status' => 400 ) );
		}
		$size = (int) ( $file['size'] ?? 0 );
		if ( $size <= 0 || $size > $max_bytes ) {
			/* translators: %s: size such as "10 MB". */
			return new \WP_Error( 'publms_upload_size', sprintf( __( 'Files may be up to %s.', 'wpinterface-lms' ), size_format( $max_bytes ) ), array( 'status' => 400 ) );
		}
		// WordPress's own check of name and content against its allowed types, narrowed to the
		// assignment's extensions.
		$allowed = array();
		foreach ( get_allowed_mime_types() as $exts => $mime ) {
			foreach ( explode( '|', $exts ) as $ext ) {
				if ( in_array( $ext, $extensions, true ) ) {
					$allowed[ $exts ] = $mime;
				}
			}
		}
		$check = wp_check_filetype_and_ext( (string) $file['tmp_name'], $name, $allowed );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
			/* translators: %s: comma-separated extensions. */
			return new \WP_Error( 'publms_upload_type', sprintf( __( 'Allowed file types: %s.', 'wpinterface-lms' ), implode( ', ', $extensions ) ), array( 'status' => 400 ) );
		}
		$sub = gmdate( 'Y/m' );
		$dir = self::base() . '/' . $sub;
		// Read outside the filter below: folder() calls wp_upload_dir(), which runs that filter.
		$folder = self::folder();
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$to_private = static function ( array $uploads ) use ( $dir, $sub, $folder ): array {
			$uploads['path']   = $dir;
			$uploads['subdir'] = '/' . $folder . '/' . $sub;
			$uploads['url']    = '';
			return $uploads;
		};
		add_filter( 'upload_dir', $to_private );
		$overrides = array(
			'test_form'                => false,
			'test_type'                => true,
			'mimes'                    => $allowed,
			// A random prefix: the stored name cannot be guessed from the uploaded one.
			'unique_filename_callback' => static fn( string $directory, string $filename, string $ext ): string => wp_generate_password( 20, false ) . '-' . sanitize_file_name( pathinfo( $filename, PATHINFO_FILENAME ) ) . $ext,
		);
		// WordPress's checked type replaces the one the browser sent.
		$file['name'] = $name;
		$file['type'] = (string) $check['type'];
		$result       = $from_request ? wp_handle_upload( $file, $overrides ) : wp_handle_sideload( $file, $overrides );
		remove_filter( 'upload_dir', $to_private );
		if ( isset( $result['error'] ) || empty( $result['file'] ) ) {
			return new \WP_Error( 'publms_upload', (string) ( $result['error'] ?? __( 'The file could not be saved.', 'wpinterface-lms' ) ), array( 'status' => 400 ) );
		}
		$stored = basename( (string) $result['file'] );
		return array(
			'name' => $name,
			'file' => $sub . '/' . $stored,
			'size' => $size,
			'type' => (string) $check['type'],
		);
	}

	/**
	 * Absolute path of a stored file, or '' when it escapes the folder or is gone.
	 *
	 * @param string $relative Relative path from store().
	 */
	public static function path( string $relative ): string {
		$base = realpath( self::base() );
		$path = realpath( self::base() . '/' . ltrim( $relative, '/' ) );
		if ( false === $base || false === $path || ! str_starts_with( $path, $base . DIRECTORY_SEPARATOR ) || ! is_file( $path ) ) {
			return '';
		}
		return $path;
	}

	/**
	 * Delete stored files.
	 *
	 * @param list<array{file: string}> $files Files.
	 */
	public static function delete( array $files ): void {
		foreach ( $files as $file ) {
			$path = self::path( (string) ( $file['file'] ?? '' ) );
			if ( '' !== $path ) {
				wp_delete_file( $path );
			}
		}
	}
}
