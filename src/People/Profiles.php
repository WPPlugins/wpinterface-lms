<?php
/**
 * Public profiles.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\People;

use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Settings\Options;
use PublicLMS\Frontend\Blocks;
use PublicLMS\Frontend\TemplateLoader;

defined( 'ABSPATH' ) || exit;

/**
 * Plan P4: /people/{nicename}/ shows a person's public profile when the site turns profiles on
 * (general.public_profiles). Instructors with a published course are public; students only when
 * they choose to be. Anyone else's address answers 404, so profiles cannot be used to list users.
 */
final class Profiles {

	public const QUERY_VAR   = 'publms_profile';
	public const PUBLIC_META = '_publms_public_profile';
	public const TEMPLATE    = 'publms-profile';

	/**
	 * The user being shown, once resolved.
	 *
	 * @var \WP_User|null
	 */
	private ?\WP_User $current = null;

	/**
	 * Constructor.
	 *
	 * @param Options        $options   Settings.
	 * @param TemplateLoader $templates Templates.
	 */
	public function __construct(
		private readonly Options $options,
		private readonly TemplateLoader $templates
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		add_action( 'init', array( $this, 'rewrite' ) );
		add_action( 'init', array( $this, 'register_block_template' ), 20 );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'resolve' ), 4 );
		add_filter( 'template_include', array( $this, 'template' ), 60 );
		add_filter( 'document_title_parts', array( $this, 'title' ) );
	}

	/**
	 * The rewrite rule.
	 */
	public function rewrite(): void {
		add_rewrite_rule( '^' . self::base() . '/([^/]+)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/**
	 * The path segment, "people" by default.
	 */
	public static function base(): string {
		/**
		 * Filter the profiles' path segment.
		 *
		 * @since 0.4.0
		 * @param string $base Base, "people" by default.
		 */
		$base = sanitize_title( (string) apply_filters( 'publms_profile_base', 'people' ) );
		return '' === $base ? 'people' : $base;
	}

	/**
	 * Add the query variable.
	 *
	 * @param list<string> $vars Variables.
	 * @return list<string>
	 */
	public function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Whether profiles are on.
	 */
	public function enabled(): bool {
		return (bool) $this->options->get( 'general', 'public_profiles' );
	}

	/**
	 * Whether a user's profile is public.
	 *
	 * @param int $user_id User.
	 */
	public function is_public( int $user_id ): bool {
		if ( ! $this->enabled() || $user_id <= 0 ) {
			return false;
		}
		if ( user_can( $user_id, Capabilities::TEACH ) && count_user_posts( $user_id, 'publms_course', true ) > 0 ) {
			return true;
		}
		return (bool) get_user_meta( $user_id, self::PUBLIC_META, true );
	}

	/**
	 * The profile address of a user, or '' when the profile is not public.
	 *
	 * @param int $user_id User.
	 */
	public function url( int $user_id ): string {
		if ( ! $this->is_public( $user_id ) ) {
			return '';
		}
		$user = get_userdata( $user_id );
		if ( false === $user ) {
			return '';
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return add_query_arg( self::QUERY_VAR, $user->user_nicename, home_url( '/' ) );
		}
		return home_url( user_trailingslashit( self::base() . '/' . $user->user_nicename ) );
	}

	/**
	 * Find the user of a profile request; answer 404 when it is not public.
	 */
	public function resolve(): void {
		$slug = (string) get_query_var( self::QUERY_VAR );
		if ( '' === $slug ) {
			return;
		}
		$user = get_user_by( 'slug', sanitize_title( $slug ) );
		if ( false === $user || ! $this->is_public( (int) $user->ID ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}
		$this->current = $user;
		status_header( 200 );
	}

	/**
	 * The user shown by the current request.
	 */
	public function current(): ?\WP_User {
		return $this->current;
	}

	/**
	 * Register the block template for block themes.
	 */
	public function register_block_template(): void {
		if ( ! function_exists( 'register_block_template' ) || ! wp_is_block_theme() ) {
			return;
		}
		register_block_template(
			Blocks::NAMESPACE . '//' . self::TEMPLATE,
			array(
				'title'       => __( 'Public profile', 'wpinterface-lms' ),
				'description' => __( 'An instructor\'s or student\'s public profile.', 'wpinterface-lms' ),
				'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:group {"tagName":"main","align":"full","className":"publms-shell publms-profile-page","layout":{"type":"default"}} -->
<main class="wp-block-group alignfull publms-shell publms-profile-page">
<!-- wp:' . Blocks::NAMESPACE . '/profile {"align":"full"} /-->
</main>
<!-- /wp:group -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
			)
		);
	}

	/**
	 * Use the profile template.
	 *
	 * @param string $template Template.
	 */
	public function template( string $template ): string {
		if ( null === $this->current ) {
			return $template;
		}
		if ( wp_is_block_theme() && function_exists( 'locate_block_template' ) ) {
			return locate_block_template( $template, self::TEMPLATE, array( self::TEMPLATE ) );
		}
		$path = $this->templates->locate( 'profile' );
		return '' === $path ? $template : $path;
	}

	/**
	 * The page title.
	 *
	 * @param array<string, string> $parts Title parts.
	 * @return array<string, string>
	 */
	public function title( array $parts ): array {
		if ( null !== $this->current ) {
			$parts['title'] = (string) $this->current->display_name;
		}
		return $parts;
	}
}
