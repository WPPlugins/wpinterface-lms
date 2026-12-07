<?php
/**
 * The plugin's status checks.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

use PublicLMS\Core\Edition\Edition;
use PublicLMS\Core\Install\Schema;
use PublicLMS\Core\Install\Upgrader;

defined( 'ABSPATH' ) || exit;

/**
 * What the Status screen, `wp publms status` and the /status route report: edition, database,
 * roles, pages, scheduling and stores. Pro adds the license through the publms_status_checks
 * filter. Nothing here contacts another server.
 */
final class StatusReport {

	public const GOOD     = 'good';
	public const WARNING  = 'warning';
	public const CRITICAL = 'critical';

	/**
	 * Constructor.
	 *
	 * @param Edition  $edition  Running edition.
	 * @param Schema   $schema   Table schema.
	 * @param Upgrader $upgrader Database versioning.
	 * @param Pages    $pages    The plugin's pages.
	 */
	public function __construct(
		private readonly Edition $edition,
		private readonly Schema $schema,
		private readonly Upgrader $upgrader,
		private readonly Pages $pages
	) {
	}

	/**
	 * Every check.
	 *
	 * @return list<array{id: string, label: string, status: string, message: string, action: array{label: string, url: string}|null}>
	 */
	public function checks(): array {
		$checks = array(
			$this->edition_check(),
			$this->database_check(),
			$this->roles_check(),
			$this->pages_check(),
			$this->cron_check(),
			$this->stores_check(),
			$this->private_files_check(),
			$this->overrides_check(),
		);

		/**
		 * Filter the status checks. Pro adds the license.
		 *
		 * @since 0.1.0
		 * @param list<array{id: string, label: string, status: string, message: string, action: array{label: string, url: string}|null}> $checks Checks.
		 */
		$checks = apply_filters( 'publms_status_checks', $checks );
		return array_values( array_filter( (array) $checks, 'is_array' ) );
	}

	/**
	 * The worst status among the checks.
	 */
	public function overall(): string {
		$worst = self::GOOD;
		foreach ( $this->checks() as $check ) {
			if ( self::CRITICAL === $check['status'] ) {
				return self::CRITICAL;
			}
			if ( self::WARNING === $check['status'] ) {
				$worst = self::WARNING;
			}
		}
		return $worst;
	}

	/**
	 * Edition and version.
	 *
	 * @return array{id: string, label: string, status: string, message: string, action: null}
	 */
	private function edition_check(): array {
		return array(
			'id'      => 'edition',
			'label'   => __( 'Edition', 'wpinterface-lms' ),
			'status'  => self::GOOD,
			'message' => sprintf( '%s %s', Edition::PRO === $this->edition->name() ? 'Pro' : 'Free', PUBLMS_VERSION ),
			'action'  => null,
		);
	}

	/**
	 * Tables and database version.
	 *
	 * @return array{id: string, label: string, status: string, message: string, action: null}
	 */
	private function database_check(): array {
		$missing = array();
		foreach ( $this->schema->tables_for( $this->edition->name() ) as $name ) {
			if ( ! $this->schema->exists( $name ) ) {
				$missing[] = $name;
			}
		}
		if ( array() !== $missing ) {
			return array(
				'id'      => 'database',
				'label'   => __( 'Database', 'wpinterface-lms' ),
				'status'  => self::CRITICAL,
				/* translators: %s: table names. */
				'message' => sprintf( __( 'Missing tables: %s. Deactivate and activate the plugin to create them.', 'wpinterface-lms' ), implode( ', ', $missing ) ),
				'action'  => null,
			);
		}
		if ( $this->upgrader->needs_upgrade() ) {
			return array(
				'id'      => 'database',
				'label'   => __( 'Database', 'wpinterface-lms' ),
				'status'  => self::WARNING,
				'message' => __( 'An upgrade is pending; it runs on the next request.', 'wpinterface-lms' ),
				'action'  => null,
			);
		}
		return array(
			'id'      => 'database',
			'label'   => __( 'Database', 'wpinterface-lms' ),
			'status'  => self::GOOD,
			/* translators: %d: database schema version. */
			'message' => sprintf( __( 'Schema version %d, every table present.', 'wpinterface-lms' ), $this->upgrader->installed_version() ),
			'action'  => null,
		);
	}

	/**
	 * Roles exist.
	 *
	 * @return array{id: string, label: string, status: string, message: string, action: null}
	 */
	private function roles_check(): array {
		$missing = array_filter( Roles::all(), static fn( string $role ): bool => null === get_role( $role ) );
		return array(
			'id'      => 'roles',
			'label'   => __( 'Roles', 'wpinterface-lms' ),
			'status'  => array() === $missing ? self::GOOD : self::WARNING,
			'message' => array() === $missing
				? __( 'The plugin’s roles exist: Student, Instructor, LMS Manager, Teaching assistant and LMS Viewer.', 'wpinterface-lms' )
				/* translators: %s: role names. */
				: sprintf( __( 'Missing roles: %s.', 'wpinterface-lms' ), implode( ', ', $missing ) ),
			'action'  => null,
		);
	}

	/**
	 * Pages exist.
	 *
	 * @return array{id: string, label: string, status: string, message: string, action: null}
	 */
	private function pages_check(): array {
		$missing = array();
		foreach ( Pages::definitions() as $key => $definition ) {
			if ( 0 === $this->pages->id( $key ) ) {
				$missing[] = $definition['title'];
			}
		}
		return array(
			'id'      => 'pages',
			'label'   => __( 'Pages', 'wpinterface-lms' ),
			'status'  => array() === $missing ? self::GOOD : self::WARNING,
			'message' => array() === $missing
				? __( 'Every page is set.', 'wpinterface-lms' )
				/* translators: %s: page titles. */
				: sprintf( __( 'Not created yet: %s. The setup wizard or `wp publms pages create` makes them.', 'wpinterface-lms' ), implode( ', ', $missing ) ),
			'action'  => null,
		);
	}

	/**
	 * Daily maintenance is booked.
	 *
	 * @return array{id: string, label: string, status: string, message: string, action: null}
	 */
	private function cron_check(): array {
		$next = wp_next_scheduled( Maintenance::HOOK );
		return array(
			'id'      => 'cron',
			'label'   => __( 'Scheduled tasks', 'wpinterface-lms' ),
			'status'  => false === $next ? self::WARNING : self::GOOD,
			'message' => false === $next
				? __( 'Daily maintenance is not scheduled; it is booked on the next request.', 'wpinterface-lms' )
				/* translators: %s: date and time. */
				: sprintf( __( 'Daily maintenance runs next at %s.', 'wpinterface-lms' ), (string) wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), (int) $next ) ),
			'action'  => null,
		);
	}

	/**
	 * Which stores are available for selling courses.
	 *
	 * @return array{id: string, label: string, status: string, message: string, action: null}
	 */
	private function stores_check(): array {
		$stores = Requirements::stores();
		$names  = array(
			Requirements::STORE_WOOCOMMERCE => 'WooCommerce',
			Requirements::STORE_EDD         => 'Easy Digital Downloads',
		);
		return array(
			'id'      => 'stores',
			'label'   => __( 'Stores', 'wpinterface-lms' ),
			'status'  => self::GOOD,
			'message' => array() === $stores
				? __( 'No store plugin active: courses are free or manually enrolled.', 'wpinterface-lms' )
				/* translators: %s: store plugin names. */
				: sprintf( __( 'Courses can be sold through %s.', 'wpinterface-lms' ), implode( ', ', array_map( static fn( string $store ): string => $names[ $store ] ?? $store, $stores ) ) ),
			'action'  => null,
		);
	}

	/**
	 * Students' private files: Apache and LiteSpeed obey the folder's .htaccess; nginx needs a
	 * rule in the server configuration.
	 *
	 * @return array{id: string, label: string, status: string, message: string, action: null}
	 */
	private function private_files_check(): array {
		$nginx  = \PublicLMS\Learning\Assignments\PrivateUploads::exposed();
		$folder = (string) wp_parse_url( trailingslashit( (string) wp_upload_dir( null, false )['baseurl'] ) . \PublicLMS\Learning\Assignments\PrivateUploads::folder() . '/', PHP_URL_PATH );
		return array(
			'id'      => 'private_files',
			'label'   => __( 'Private files', 'wpinterface-lms' ),
			'status'  => $nginx ? self::WARNING : self::GOOD,
			'message' => $nginx
				/* translators: %s: nginx configuration line. */
				? sprintf( __( 'Files in the private folder can be downloaded straight from the web server: this server (usually nginx) ignores the .htaccess file that keeps students’ uploads and protected lesson files private. Their names are random, so a file is exposed only if its address leaks. Add this to the site’s server block, then reload the server (or ask your host): %s', 'wpinterface-lms' ), 'location ^~ ' . $folder . ' { deny all; }' )
				: __( 'Students’ uploaded files are kept private by the folder’s .htaccess file. File names are random, and downloads go through signed links.', 'wpinterface-lms' ),
			'action'  => null,
		);
	}

	/**
	 * Theme copies of the plugin's templates that are older than the plugin's own: they may lack
	 * what newer versions show (plan Section 5.6).
	 *
	 * @return array{id: string, label: string, status: string, message: string, action: null}
	 */
	private function overrides_check(): array {
		$outdated = self::outdated_overrides();
		$count    = count( self::overrides() );
		return array(
			'id'      => 'template_overrides',
			'label'   => __( 'Template overrides', 'wpinterface-lms' ),
			'status'  => array() === $outdated ? self::GOOD : self::WARNING,
			'message' => array() !== $outdated
				/* translators: %s: list of template files with the theme's and the plugin's versions. */
				? sprintf( __( 'Your theme overrides templates that changed since: %s. Compare them with the plugin\'s copies in templates/ and update them.', 'wpinterface-lms' ), implode( ', ', $outdated ) )
				: ( 0 === $count
					? __( 'Your theme does not override any template.', 'wpinterface-lms' )
					/* translators: %d: number of templates. */
					: sprintf( _n( 'Your theme overrides %d template, and it is up to date.', 'Your theme overrides %d templates, and they are up to date.', $count, 'wpinterface-lms' ), $count ) ),
			'action'  => null,
		);
	}

	/**
	 * The theme's template overrides: relative name => path (child theme first).
	 *
	 * @return array<string, string>
	 */
	public static function overrides(): array {
		$found = array();
		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $theme ) {
			$dir = trailingslashit( $theme ) . \PublicLMS\Frontend\TemplateLoader::THEME_DIR;
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $files as $file ) {
				if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() ) {
					$name = ltrim( str_replace( '\\', '/', substr( $file->getPathname(), strlen( $dir ) ) ), '/' );
					if ( ! isset( $found[ $name ] ) ) {
						$found[ $name ] = $file->getPathname();
					}
				}
			}
		}
		return $found;
	}

	/**
	 * Overrides older than the plugin's template, as "name (theme version, plugin version)".
	 *
	 * @return list<string>
	 */
	public static function outdated_overrides(): array {
		$out = array();
		foreach ( self::overrides() as $name => $path ) {
			$own = '';
			foreach ( array( PUBLMS_PLUGIN_DIR . 'templates/', PUBLMS_PLUGIN_DIR . 'templates/pro/' ) as $dir ) {
				if ( is_readable( $dir . $name ) ) {
					$own = $dir . $name;
					break;
				}
			}
			if ( '' === $own ) {
				continue;
			}
			$theirs = \PublicLMS\Frontend\TemplateLoader::version( $path );
			$ours   = \PublicLMS\Frontend\TemplateLoader::version( $own );
			if ( '' !== $ours && ( '' === $theirs || version_compare( $theirs, $ours, '<' ) ) ) {
				$out[] = sprintf( '%s (%s, %s)', $name, '' === $theirs ? '?' : $theirs, $ours );
			}
		}
		return $out;
	}
}
