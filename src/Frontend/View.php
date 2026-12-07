<?php
/**
 * Small helpers for templates.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend;

use PublicLMS\Core\Terms;
use PublicLMS\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Formatting and rendering helpers the templates share, so overrides in themes stay short.
 * Every method returns escaped HTML or plain text, as its name says.
 */
final class View {

	/**
	 * Render a template (for templates that include parts).
	 *
	 * @param string               $name Template name.
	 * @param array<string, mixed> $args Variables.
	 */
	public static function part( string $name, array $args = array() ): void {
		$plugin = Plugin::instance();
		if ( null !== $plugin ) {
			$plugin->container()->get( TemplateLoader::class )->render( $name, $args );
		}
	}

	/**
	 * The blocks service.
	 */
	public static function blocks(): ?Blocks {
		$service = self::service( Blocks::class );
		return $service instanceof Blocks ? $service : null;
	}

	/**
	 * A service from the plugin's container, for templates that need more than they are given.
	 *
	 * @template T of object
	 * @param class-string<T> $id Service id.
	 * @return T|null
	 */
	public static function service( string $id ): ?object {
		$plugin = Plugin::instance();
		return null !== $plugin && $plugin->container()->has( $id ) ? $plugin->container()->get( $id ) : null;
	}

	/**
	 * "1 h 30 min" from minutes, or ''.
	 *
	 * @param int $minutes Minutes.
	 */
	public static function duration( int $minutes ): string {
		if ( $minutes <= 0 ) {
			return '';
		}
		$hours = intdiv( $minutes, 60 );
		$rest  = $minutes % 60;
		if ( 0 === $hours ) {
			/* translators: %d: minutes. */
			return sprintf( _n( '%d minute', '%d minutes', $rest, 'wpinterface-lms' ), $rest );
		}
		if ( 0 === $rest ) {
			/* translators: %d: hours. */
			return sprintf( _n( '%d hour', '%d hours', $hours, 'wpinterface-lms' ), $hours );
		}
		/* translators: 1: hours, 2: minutes. */
		return sprintf( __( '%1$d h %2$d min', 'wpinterface-lms' ), $hours, $rest );
	}

	/**
	 * Points as people write them: "1", "1.5", "0.25", without needless decimals.
	 *
	 * @param float $points Points.
	 */
	public static function points( float $points ): string {
		$points = round( $points, 2 );
		$places = 0;
		if ( abs( $points - round( $points ) ) >= 0.005 ) {
			$places = abs( $points * 10 - round( $points * 10 ) ) >= 0.05 ? 2 : 1;
		}
		return number_format_i18n( $points, $places );
	}

	/**
	 * Stars for a rating, with the number for screen readers. Escaped HTML.
	 *
	 * @param float $average Average from 0 to 5.
	 * @param int   $count   Reviews, or -1 to leave the count out.
	 */
	public static function stars( float $average, int $count = -1 ): string {
		$width = max( 0, min( 100, $average / 5 * 100 ) );
		/* translators: %s: average rating. */
		$label = sprintf( __( 'Rated %s out of 5', 'wpinterface-lms' ), number_format_i18n( $average, 1 ) );
		$html  = sprintf(
			'<span class="publms-stars" role="img" aria-label="%1$s"><span class="publms-stars__fill" style="--publms-fill:%2$s%%"></span></span>',
			esc_attr( $label ),
			esc_attr( (string) round( $width, 1 ) )
		);
		if ( $count >= 0 ) {
			$html .= sprintf(
				' <span class="publms-stars__count">%s</span>',
				/* translators: %s: number of reviews. */
				esc_html( sprintf( _n( '%s review', '%s reviews', $count, 'wpinterface-lms' ), number_format_i18n( $count ) ) )
			);
		}
		return $html;
	}

	/**
	 * The name of an item type.
	 *
	 * @param string $type lesson, quiz or assignment.
	 */
	public static function type_label( string $type ): string {
		return match ( $type ) {
			'quiz' => __( 'Quiz', 'wpinterface-lms' ),
			'assignment' => __( 'Assignment', 'wpinterface-lms' ),
			default => Terms::label( Terms::LESSON ),
		};
	}

	/**
	 * A small inline icon, hidden from assistive technology. Escaped HTML.
	 *
	 * @param string $name Icon name, e.g. check, lock, menu, play, file, clock, quiz, award.
	 */
	public static function icon( string $name ): string {
		$paths = array(
			'check'    => '<path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>',
			'lock'     => '<rect x="5.5" y="10.5" width="13" height="9" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8.5 10.5V8a3.5 3.5 0 017 0v2.5" fill="none" stroke="currentColor" stroke-width="1.8"/>',
			'menu'     => '<path d="M4 7h16M4 12h16M4 17h10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
			'close'    => '<path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
			'moon'     => '<path d="M19 14.5A7.5 7.5 0 019.5 5a7.5 7.5 0 109.5 9.5z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>',
			'play'     => '<path d="M8 5.5v13l10-6.5z" fill="currentColor"/>',
			'file'     => '<path d="M7 3.5h7l4 4v13H7z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M14 3.5v4h4" fill="none" stroke="currentColor" stroke-width="1.8"/>',
			'clock'    => '<circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 7.5V12l3 2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
			'level'    => '<path d="M5 19v-4M10 19v-8M15 19v-12M20 19V5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
			'award'    => '<circle cx="12" cy="9" r="5.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8.5 13.5L7 21l5-2.5 5 2.5-1.5-7.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>',
			'device'   => '<rect x="3.5" y="5" width="13" height="10" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M2 18h16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><rect x="17.5" y="9" width="4" height="10" rx="1" fill="none" stroke="currentColor" stroke-width="1.6"/>',
			'grid'     => '<path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>',
			'list'     => '<path d="M9 6h11M9 12h11M9 18h11" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="4.5" cy="6" r="1.5" fill="currentColor"/><circle cx="4.5" cy="12" r="1.5" fill="currentColor"/><circle cx="4.5" cy="18" r="1.5" fill="currentColor"/>',
			'filter'   => '<path d="M4 6h16M7 12h10M10 18h4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
			'home'     => '<path d="M4 11l8-6.5 8 6.5V20h-5.5v-5h-5v5H4z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>',
			'book'     => '<path d="M4 5.5A2.5 2.5 0 016.5 3H20v15H6.5A2.5 2.5 0 004 20.5zM4 20.5A2.5 2.5 0 006.5 23H20v-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>',
			'chart'    => '<path d="M4 20V4M4 20h16M8 16v-5M12 16V8M16 16v-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
			'user'     => '<circle cx="12" cy="8" r="4" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M4 21a8 8 0 0116 0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
			'logout'   => '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>',
			'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
			'bell'     => '<path d="M6 16.5V11a6 6 0 0112 0v5.5l1.5 2h-15z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M10 20.5a2 2 0 004 0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
			'bookmark' => '<path d="M7 3.5h10v17l-5-3.5-5 3.5z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>',
			'saved'    => '<path d="M7 3.5h10v17l-5-3.5-5 3.5z" fill="currentColor" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>',
			'video'    => '<rect x="3" y="6" width="13" height="12" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M16 10.5l5-3v9l-5-3z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>',
			'refresh'  => '<path d="M19 8.5A7.5 7.5 0 005.6 7M5 15.5A7.5 7.5 0 0018.4 17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M19 3.5v5h-5M5 20.5v-5h5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>',
			'receipt'  => '<path d="M6 3.5h12v17l-2-1.3-2 1.3-2-1.3-2 1.3-2-1.3-2 1.3z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M9 8.5h6M9 12h6M9 15.5h3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
			'quiz'     => '<circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M9.8 9.6a2.3 2.3 0 114 1.6c-.9.7-1.8 1.2-1.8 2.3M12 16.5h.01" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return '<svg class="publms-icon publms-icon--' . esc_attr( $name ) . '" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * A progress ring with the percentage in the middle. Escaped HTML.
	 *
	 * @param int $percent Percentage.
	 * @param int $size    Diameter in pixels.
	 */
	public static function ring( int $percent, int $size = 56 ): string {
		$percent = max( 0, min( 100, $percent ) );
		$length  = round( 2 * M_PI * 20, 2 );
		$offset  = round( $length * ( 1 - $percent / 100 ), 2 );
		return sprintf(
			'<span class="publms-ring%6$s" style="--size:%1$dpx" role="img" aria-label="%2$s"><svg viewBox="0 0 48 48" aria-hidden="true" focusable="false"><circle class="publms-ring__track" cx="24" cy="24" r="20"/><circle class="publms-ring__value" cx="24" cy="24" r="20" stroke-dasharray="%3$s" stroke-dashoffset="%4$s"/></svg><span class="publms-ring__text" aria-hidden="true">%5$s</span></span>',
			$size,
			/* translators: %s: percentage. */
			esc_attr( sprintf( __( '%s%% complete', 'wpinterface-lms' ), number_format_i18n( $percent ) ) ),
			esc_attr( (string) $length ),
			esc_attr( (string) $offset ),
			esc_html( number_format_i18n( $percent ) . '%' ),
			// "100%" has a digit more: a smaller size keeps it inside the ring.
			100 === $percent ? ' publms-ring--full' : ''
		);
	}

	/**
	 * Structured data (JSON-LD) queued by templates, printed once in the footer.
	 *
	 * @var list<array<string, mixed>>
	 */
	private static array $structured = array();

	/**
	 * Queue structured data for search engines; it is printed in the footer with
	 * wp_print_inline_script_tag(), outside any escaped block output.
	 *
	 * @param array<string, mixed> $data JSON-LD.
	 */
	public static function structured_data( array $data ): void {
		if ( array() === self::$structured ) {
			add_action( 'wp_footer', array( self::class, 'print_structured_data' ) );
		}
		self::$structured[] = $data;
	}

	/**
	 * Print the queued structured data.
	 */
	public static function print_structured_data(): void {
		foreach ( self::$structured as $data ) {
			wp_print_inline_script_tag( (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ), array( 'type' => 'application/ld+json' ) );
		}
		self::$structured = array();
	}

	/**
	 * A video embed through WordPress's oEmbed, cached for a day (an hour when the provider gave
	 * nothing), so a lesson or course page does not ask YouTube or Vimeo on every view.
	 *
	 * @param string $url Video address.
	 * @return string Embed HTML, or '' when there is none.
	 */
	public static function embed( string $url ): string {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url ) {
			return '';
		}
		$key    = 'publms_embed_' . md5( $url );
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['html'] ) ) {
			return (string) $cached['html'];
		}
		$html = (string) wp_oembed_get( $url );
		set_transient( $key, array( 'html' => $html ), '' === $html ? HOUR_IN_SECONDS : DAY_IN_SECONDS );
		return $html;
	}

	/**
	 * A date in the site's format from a GMT database date.
	 *
	 * @param string|null $gmt GMT date.
	 */
	public static function date( ?string $gmt ): string {
		if ( null === $gmt || '' === $gmt || str_starts_with( $gmt, '0000' ) ) {
			return '';
		}
		return (string) wp_date( (string) get_option( 'date_format' ), (int) strtotime( $gmt . ' UTC' ) );
	}

	/**
	 * Pagination links that keep the current query string. Escaped HTML.
	 *
	 * @param int    $page  Current page.
	 * @param int    $pages Pages.
	 * @param string $arg   Query argument.
	 */
	public static function pagination( int $page, int $pages, string $arg ): string {
		if ( $pages <= 1 ) {
			return '';
		}
		$links = paginate_links(
			array(
				'base'      => esc_url_raw( add_query_arg( $arg, '%#%' ) ),
				'format'    => '',
				'current'   => $page,
				'total'     => $pages,
				'type'      => 'list',
				'prev_text' => __( 'Previous', 'wpinterface-lms' ),
				'next_text' => __( 'Next', 'wpinterface-lms' ),
			)
		);
		return is_string( $links ) ? '<nav class="publms-pagination" aria-label="' . esc_attr__( 'Pages', 'wpinterface-lms' ) . '">' . $links . '</nav>' : '';
	}
}
