<?php
/**
 * The plugin's admin menu.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * A top-level "LMS" menu (plan Section 5.7). Modules add their screens as AdminPage objects;
 * the first one opens when the menu itself is clicked. Pages may also point at existing
 * WordPress screens (the post type lists).
 */
final class Menu {

	public const SLUG = 'publms';

	// Just below Comments (25) and above Appearance (60).
	private const POSITION = 58.6;

	/**
	 * Pages keyed by slug.
	 *
	 * @var array<string, AdminPage>
	 */
	private array $pages = array();

	/**
	 * Hook suffixes keyed by page slug, once registered.
	 *
	 * @var array<string, string>
	 */
	private array $hooks = array();

	/**
	 * Slugs of pages that have a URL but no menu entry.
	 *
	 * @var list<string>
	 */
	private array $hidden = array();

	/**
	 * Pages still to be built, in the order they were added.
	 *
	 * @var list<callable(): AdminPage>
	 */
	private array $deferred = array();

	/**
	 * Add a page. Call before admin_menu.
	 *
	 * @param AdminPage $page Page.
	 */
	public function add( AdminPage $page ): void {
		$this->pages[ $page->slug ] = $page;
	}

	/**
	 * Add a page that is built with the menu. Page titles are translated, and modules boot
	 * on plugins_loaded, where WordPress warns that translations load too early.
	 *
	 * @param callable(): AdminPage $build Builds the page.
	 */
	public function add_deferred( callable $build ): void {
		$this->deferred[] = $build;
	}

	/**
	 * Pages in menu order.
	 *
	 * @return list<AdminPage>
	 */
	public function pages(): array {
		foreach ( $this->deferred as $build ) {
			$this->add( $build() );
		}
		$this->deferred = array();

		$pages = array_values( $this->pages );
		usort(
			$pages,
			static function ( AdminPage $a, AdminPage $b ): int {
				return $a->position <=> $b->position;
			}
		);
		return $pages;
	}

	/**
	 * Hook suffix WordPress gave a page (for screen checks), or ''.
	 *
	 * @param string $slug Page slug.
	 */
	public function hook_suffix( string $slug ): string {
		return $this->hooks[ $slug ] ?? '';
	}

	/**
	 * Whether a screen is one of the plugin's pages.
	 *
	 * @param string $screen_id Screen id (the page's hook suffix).
	 */
	public function owns_screen( string $screen_id ): bool {
		return '' !== $screen_id && in_array( $screen_id, $this->hooks, true );
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'register' ), 9 );
	}

	/**
	 * Register the menu and its pages.
	 */
	public function register(): void {
		$pages = $this->pages();
		$first = $pages[0] ?? null;
		if ( null === $first ) {
			return;
		}

		/**
		 * Filter the label of the plugin's admin menu entry.
		 *
		 * @since 0.1.0
		 * @param string $label Menu label.
		 */
		$label = (string) apply_filters( 'publms_admin_menu_label', __( 'LMS', 'wpinterface-lms' ) );

		// The menu opens the first page. An existing screen (edit.php?post_type=…) is used as the
		// menu slug directly; WordPress then routes the top-level entry to it.
		$menu_slug = $first->existing ? $first->slug : self::SLUG;
		$render    = $first->existing ? '' : $first->render;
		add_menu_page(
			$first->title,
			$label,
			$first->capability,
			$menu_slug,
			$render,
			/**
			 * Filter the admin menu icon: a Dashicons class, an image URL or a data URI.
			 *
			 * @since 0.8.0
			 * @param string $icon Icon.
			 */
			(string) apply_filters( 'publms_admin_menu_icon', 'dashicons-welcome-learn-more' ),
			self::POSITION
		);
		$this->hooks[ self::SLUG ] = $menu_slug;

		foreach ( $pages as $page ) {
			if ( $page->existing ) {
				add_submenu_page( $menu_slug, $page->title, $page->menu_title, $page->capability, $page->slug );
				continue;
			}
			// Hidden pages are registered under the menu too, so WordPress knows their parent
			// and opens the menu on them; their entries are taken out before the menu renders.
			$hook = add_submenu_page( $menu_slug, $page->title, $page->menu_title, $page->capability, $page->slug, $page->render );
			if ( ! is_string( $hook ) ) {
				continue;
			}
			$this->hooks[ $page->slug ] = $hook;
			if ( null !== $page->load ) {
				add_action( 'load-' . $hook, $page->load );
			}
			if ( $page->hidden ) {
				$this->hidden[] = $page->slug;
			}
		}
		if ( array() !== $this->hidden ) {
			// Taken out once WordPress worked out the current page's title and parent, and
			// before anything lists the menu: the command palette reads it on
			// admin_enqueue_scripts (priority 10), the menu prints after admin_head.
			$remove = function () use ( $menu_slug ): void {
				foreach ( $this->hidden as $slug ) {
					remove_submenu_page( $menu_slug, $slug );
				}
			};
			add_action( 'admin_enqueue_scripts', $remove, 0 );
			add_action( 'admin_head', $remove );
		}
		// When the first page is an existing screen, WordPress adds a duplicate submenu entry
		// named after the menu; the explicit entry above covers it.
		if ( $first->existing ) {
			remove_submenu_page( $menu_slug, $menu_slug );
			add_submenu_page( $menu_slug, $first->title, $first->menu_title, $first->capability, $first->slug );
		}
	}

	/**
	 * URL of a page.
	 *
	 * @param string                    $slug Page slug.
	 * @param array<string, string|int> $args Query arguments.
	 */
	public static function url( string $slug = self::SLUG, array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $slug ) );
	}
}
