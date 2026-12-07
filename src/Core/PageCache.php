<?php
/**
 * Page caches.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Plan Section 5.12: course, catalogue and lesson-preview pages stay cacheable, because what
 * they show a visitor is the same for every visitor; pages made for one person (the learning
 * area, checkout, the dashboards, and any page while a visitor holds a cart) are kept out of
 * page caches. One call covers the constant WP Rocket, W3 Total Cache and most caches read,
 * LiteSpeed Cache's control hook, the standard no-cache headers, and Cloudflare APO's header.
 */
final class PageCache {

	/**
	 * Blocks whose output belongs to one person.
	 */
	private const PRIVATE_BLOCKS = array( 'student-dashboard', 'instructor-dashboard', 'checkout' );

	/**
	 * Shortcodes that render those blocks.
	 */
	private const PRIVATE_SHORTCODES = array( 'publms_student_dashboard', 'publms_dashboard', 'publms_instructor_dashboard', 'publms_checkout' );

	/**
	 * Why this response is not cached; '' while it may be.
	 *
	 * @var string
	 */
	private static string $reason = '';

	/**
	 * Constructor.
	 *
	 * @param Pages $pages The plugin's pages.
	 */
	public function __construct( private readonly Pages $pages ) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'template_redirect', array( $this, 'check' ), 1 );
		add_filter( 'rocket_cache_reject_cookies', array( self::class, 'cookies' ) );
	}

	/**
	 * Keep this response out of page caches.
	 *
	 * @param string $reason Why, for the cache plugin's debug header.
	 */
	public static function exclude( string $reason ): void {
		if ( '' !== self::$reason ) {
			return;
		}
		self::$reason = $reason;
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The constant page caches read.
		}
		do_action( 'litespeed_control_set_nocache', 'WPInterface LMS: ' . $reason ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's hook.
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'cf-edge-cache: no-cache' );
		}
	}

	/**
	 * Why this response is kept out of caches, or ''.
	 */
	public static function reason(): string {
		return self::$reason;
	}

	/**
	 * Cookies that mean a visitor's pages are their own: WP Rocket skips its cache for them.
	 *
	 * @param mixed $cookies Cookie names.
	 * @return list<string>
	 */
	public static function cookies( $cookies ): array {
		$cookies = array_values( array_map( 'strval', (array) $cookies ) );
		/**
		 * Filters the cookies that make a visitor's pages personal (kept out of page caches).
		 *
		 * @param list<string> $names Cookie names.
		 */
		foreach ( (array) apply_filters( 'publms_private_cookies', array() ) as $name ) {
			if ( ! in_array( (string) $name, $cookies, true ) ) {
				$cookies[] = (string) $name;
			}
		}
		return $cookies;
	}

	/**
	 * Before the page is drawn: exclude the plugin's personal pages, pages that hold a personal
	 * block, and every page for a visitor with a personal cookie.
	 */
	public function check(): void {
		foreach ( self::cookies( array() ) as $name ) {
			if ( ! empty( $_COOKIE[ $name ] ) ) {
				self::exclude( 'cookie ' . $name );
				return;
			}
		}
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		foreach ( array( Pages::DASHBOARD, Pages::INSTRUCTOR, Pages::CHECKOUT ) as $key ) {
			if ( $this->pages->id( $key ) === (int) $post->ID ) {
				self::exclude( $key . ' page' );
				return;
			}
		}
		if ( self::is_private_content( (string) $post->post_content ) ) {
			self::exclude( 'personal block' );
		}
	}

	/**
	 * Whether content holds a block or shortcode made for one person.
	 *
	 * @param string $content Post content.
	 */
	public static function is_private_content( string $content ): bool {
		foreach ( self::PRIVATE_BLOCKS as $block ) {
			if ( has_block( 'wpinterface-lms/' . $block, $content ) ) {
				return true;
			}
		}
		foreach ( self::PRIVATE_SHORTCODES as $tag ) {
			if ( has_shortcode( $content, $tag ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Forget the state (tests).
	 */
	public static function reset(): void {
		self::$reason = '';
	}
}
