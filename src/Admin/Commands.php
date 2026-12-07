<?php
/**
 * The plugin's commands in WordPress's command palette.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin;

use PublicLMS\Content\PostTypes;
use PublicLMS\Core\Scripts;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Plan R14: "Add new course", an "Open course: …" search (assets/src/admin/commands) and,
 * where WordPress does not list the admin menu itself, "Go to …" commands for the LMS screens
 * the current user may open. WordPress loads the palette on every admin screen since 6.9
 * (wp_enqueue_command_palette_assets) with a "Go to: LMS > …" command for every menu entry,
 * so the plugin's own "Go to" commands would only repeat them there. The script is added only
 * where the palette is loaded, so nothing changes where it is not.
 *
 * The list comes from the LMS menu, so screens other modules add (Pro's, through
 * publms_manage_screens) get a command with the label their module gave them.
 */
final class Commands {

	public const ENTRY = 'admin/commands';

	/**
	 * Constructor.
	 *
	 * @param Menu $menu The LMS menu.
	 */
	public function __construct( private readonly Menu $menu ) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		// After WordPress enqueued the palette (priority 10).
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	/**
	 * Add the commands script where the palette is loaded and the user has commands.
	 */
	public function enqueue(): void {
		if ( is_network_admin() || is_user_admin() || ! wp_script_is( 'wp-commands', 'enqueued' ) ) {
			return;
		}
		$data = self::boot_data( $this->menu->pages(), get_current_user_id(), self::core_lists_menu() );
		if ( array() === $data['commands'] && null === $data['courses'] ) {
			return;
		}
		if ( ! Scripts::enqueue( self::ENTRY, array( 'wp-commands' ) ) ) {
			return;
		}
		wp_add_inline_script(
			Scripts::handle( self::ENTRY ),
			'window.publmsCommands=' . (string) wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';',
			'before'
		);
	}

	/**
	 * Whether WordPress's palette lists the admin menu itself ("Go to: LMS > Students").
	 */
	public static function core_lists_menu(): bool {
		return function_exists( 'wp_enqueue_command_palette_assets' );
	}

	/**
	 * What the script needs: "Add new course", a command for every LMS screen in the menu the
	 * user may open (unless WordPress lists the menu already), and where to search courses
	 * (null when the user may not edit courses).
	 *
	 * @param list<AdminPage> $pages     The menu's pages.
	 * @param int             $user_id   User.
	 * @param bool            $core_menu Whether WordPress's palette lists the menu entries.
	 * @return array{commands: list<array{name: string, label: string, url: string}>, courses: array{path: string, builderUrl: string}|null}
	 */
	public static function boot_data( array $pages, int $user_id, bool $core_menu = false ): array {
		$commands = array();
		foreach ( $pages as $page ) {
			if ( $page->hidden || ! user_can( $user_id, $page->capability ) ) {
				continue;
			}
			if ( $core_menu && ! self::adds_course( $page ) ) {
				// WordPress has "Go to: LMS > …" for it.
				continue;
			}
			$command = self::command( $page );
			if ( null !== $command ) {
				$commands[] = $command;
			}
		}

		/**
		 * Filters the commands the LMS adds to WordPress's command palette. Each command opens a
		 * URL. Check the user's capabilities before adding one.
		 *
		 * @since 1.0.0
		 * @param list<array{name: string, label: string, url: string}> $commands Commands, in menu order.
		 * @param int                                                   $user_id  User the palette is for.
		 */
		$filtered = (array) apply_filters( 'publms_admin_commands', $commands, $user_id );
		$commands = array();
		foreach ( $filtered as $command ) {
			if ( is_array( $command ) && isset( $command['name'], $command['label'], $command['url'] ) && '' !== (string) $command['label'] ) {
				$commands[] = array(
					'name'  => (string) $command['name'],
					'label' => (string) $command['label'],
					'url'   => esc_url_raw( (string) $command['url'] ),
				);
			}
		}

		return array(
			'commands' => $commands,
			'courses'  => user_can( $user_id, 'edit_publms_courses' ) ? array(
				'path'       => '/' . RestController::NAMESPACE . '/courses',
				'builderUrl' => Menu::url( BuilderPage::SLUG ),
			) : null,
		);
	}

	/**
	 * The command that opens a page.
	 *
	 * @param AdminPage $page Page.
	 * @return array{name: string, label: string, url: string}|null
	 */
	private static function command( AdminPage $page ): ?array {
		$url = $page->existing ? admin_url( $page->slug ) : Menu::url( $page->slug );
		if ( self::adds_course( $page ) ) {
			return array(
				'name'  => 'publms/add-course',
				'label' => __( 'Add new course', 'wpinterface-lms' ),
				'url'   => $url,
			);
		}
		if ( $page->existing && str_starts_with( $page->slug, 'edit-tags.php?taxonomy=publms_category' ) ) {
			return array(
				'name'  => 'publms/go-categories',
				'label' => __( 'Go to Course categories', 'wpinterface-lms' ),
				'url'   => $url,
			);
		}
		$label = self::plain( $page->menu_title );
		if ( '' === $label ) {
			return null;
		}
		return array(
			'name'  => 'publms/go-' . self::key( $page ),
			/* translators: %s: name of an LMS screen, such as "Students". */
			'label' => sprintf( __( 'Go to %s', 'wpinterface-lms' ), $label ),
			'url'   => $url,
		);
	}

	/**
	 * Whether the page is "Add New Course", which keeps its own command: an action, worded as
	 * one, rather than a place to go.
	 *
	 * @param AdminPage $page Page.
	 */
	private static function adds_course( AdminPage $page ): bool {
		return $page->existing && str_starts_with( $page->slug, 'post-new.php?post_type=' . PostTypes::COURSE );
	}

	/**
	 * Short id of a page for its command name: "students" for publms-students.
	 *
	 * @param AdminPage $page Page.
	 */
	private static function key( AdminPage $page ): string {
		if ( Menu::SLUG === $page->slug ) {
			// The menu's own slug is the Courses screen.
			return 'courses';
		}
		$slug = $page->existing ? (string) preg_replace( '/[^a-z0-9]+/i', '-', $page->slug ) : (string) preg_replace( '/^publms-/', '', $page->slug );
		return sanitize_key( $slug );
	}

	/**
	 * A menu label without the counts some entries carry ("Grading <span …>3</span>").
	 *
	 * @param string $label Menu label.
	 */
	private static function plain( string $label ): string {
		$label = (string) preg_replace( '#<span\b[^>]*>.*</span>#is', '', $label );
		return trim( html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES, 'UTF-8' ) );
	}
}
