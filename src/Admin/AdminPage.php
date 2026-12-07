<?php
/**
 * One screen in the LMS menu.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * A page modules add to the LMS menu. Hidden pages have a URL but no menu entry. An "existing"
 * page points at a WordPress screen (edit.php?post_type=…) instead of rendering itself.
 */
final class AdminPage {

	/**
	 * Page slug (the `page` query argument), or the existing screen's URL.
	 *
	 * @readonly
	 * @var string
	 */
	public string $slug;

	/**
	 * Browser title.
	 *
	 * @readonly
	 * @var string
	 */
	public string $title;

	/**
	 * Menu label.
	 *
	 * @readonly
	 * @var string
	 */
	public string $menu_title;

	/**
	 * Capability needed to open the page.
	 *
	 * @readonly
	 * @var string
	 */
	public string $capability;

	/**
	 * Order in the submenu, lowest first.
	 *
	 * @readonly
	 * @var int
	 */
	public int $position;

	/**
	 * Renders the page.
	 *
	 * @readonly
	 * @var callable
	 */
	public $render;

	/**
	 * Runs on the page's load-{hook} action, before output (assets, redirects, help tabs).
	 *
	 * @readonly
	 * @var callable|null
	 */
	public $load;

	/**
	 * Whether the page is left out of the menu.
	 *
	 * @readonly
	 * @var bool
	 */
	public bool $hidden;

	/**
	 * Whether the slug is an existing WordPress screen.
	 *
	 * @readonly
	 * @var bool
	 */
	public bool $existing;

	/**
	 * Constructor.
	 *
	 * @param string        $slug       Page slug.
	 * @param string        $title      Browser title.
	 * @param string        $menu_title Menu label.
	 * @param string        $capability Capability.
	 * @param int           $position   Order in the submenu.
	 * @param callable      $render     Renders the page.
	 * @param callable|null $load       Runs before output.
	 * @param bool          $hidden     Whether the page is left out of the menu.
	 * @param bool          $existing   Whether the slug is an existing WordPress screen.
	 */
	public function __construct( string $slug, string $title, string $menu_title, string $capability, int $position, callable $render, ?callable $load = null, bool $hidden = false, bool $existing = false ) {
		$this->slug       = $slug;
		$this->title      = $title;
		$this->menu_title = $menu_title;
		$this->capability = $capability;
		$this->position   = $position;
		$this->render     = $render;
		$this->load       = $load;
		$this->hidden     = $hidden;
		$this->existing   = $existing;
	}

	/**
	 * A menu entry for an existing WordPress screen.
	 *
	 * @param string $url        Screen URL relative to wp-admin, e.g. "edit.php?post_type=publms_course".
	 * @param string $title      Label.
	 * @param string $capability Capability.
	 * @param int    $position   Order in the submenu.
	 */
	public static function existing( string $url, string $title, string $capability, int $position ): self {
		return new self( $url, $title, $title, $capability, $position, '__return_null', null, false, true );
	}
}
