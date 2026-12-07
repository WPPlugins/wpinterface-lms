<?php
/**
 * Allow-lists for wp_kses() where templates print markup built elsewhere.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Every fragment a template prints that was built by another function or template (icons, star
 * ratings, progress rings, hidden form fields, thumbnails, video embeds, rendered blocks) goes
 * through wp_kses() with one of these lists at the point of output.
 *
 * Inline styles pass WordPress's CSS filter, which keeps custom properties: progress widths are
 * set with `--publms-fill` and applied by the stylesheet.
 */
final class Kses {

	/**
	 * Lists, built once per request.
	 *
	 * @var array<string, array<string, array<string, bool>>>
	 */
	private static array $lists = array();

	/**
	 * Inline SVG icons and rings.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function svg(): array {
		if ( ! isset( self::$lists['svg'] ) ) {
			$paint              = array_fill_keys( array( 'class', 'fill', 'fill-rule', 'clip-rule', 'opacity', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray', 'stroke-dashoffset', 'transform', 'aria-hidden' ), true );
			self::$lists['svg'] = array(
				'svg'      => array_fill_keys( array( 'xmlns', 'viewbox', 'width', 'height', 'class', 'fill', 'stroke', 'aria-hidden', 'aria-label', 'role', 'focusable', 'preserveaspectratio', 'style' ), true ),
				'g'        => $paint,
				'title'    => array(),
				'path'     => $paint + array( 'd' => true ),
				'circle'   => $paint + array_fill_keys( array( 'cx', 'cy', 'r' ), true ),
				'ellipse'  => $paint + array_fill_keys( array( 'cx', 'cy', 'rx', 'ry' ), true ),
				'rect'     => $paint + array_fill_keys( array( 'x', 'y', 'width', 'height', 'rx', 'ry' ), true ),
				'line'     => $paint + array_fill_keys( array( 'x1', 'y1', 'x2', 'y2' ), true ),
				'polyline' => $paint + array( 'points' => true ),
				'polygon'  => $paint + array( 'points' => true ),
			);
		}
		return self::$lists['svg'];
	}

	/**
	 * Form controls: the plugin's hidden fields, nonces and the controls in its forms.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function form(): array {
		if ( ! isset( self::$lists['form'] ) ) {
			$global              = array_fill_keys( array( 'id', 'class', 'style', 'title', 'role', 'hidden', 'tabindex', 'data-*', 'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-invalid', 'aria-required', 'aria-hidden', 'aria-expanded', 'aria-controls' ), true );
			self::$lists['form'] = array(
				'form'     => $global + array_fill_keys( array( 'action', 'method', 'enctype', 'name', 'novalidate', 'target', 'autocomplete', 'accept-charset' ), true ),
				'input'    => $global + array_fill_keys( array( 'type', 'name', 'value', 'checked', 'disabled', 'readonly', 'required', 'placeholder', 'min', 'max', 'step', 'minlength', 'maxlength', 'size', 'pattern', 'autocomplete', 'inputmode', 'spellcheck', 'accept', 'multiple', 'form', 'list', 'autofocus' ), true ),
				'select'   => $global + array_fill_keys( array( 'name', 'disabled', 'required', 'multiple', 'size', 'form', 'autocomplete' ), true ),
				'option'   => $global + array_fill_keys( array( 'value', 'selected', 'disabled', 'label' ), true ),
				'optgroup' => $global + array_fill_keys( array( 'label', 'disabled' ), true ),
				'textarea' => $global + array_fill_keys( array( 'name', 'rows', 'cols', 'disabled', 'readonly', 'required', 'placeholder', 'minlength', 'maxlength', 'form', 'spellcheck', 'autocomplete' ), true ),
				'button'   => $global + array_fill_keys( array( 'type', 'name', 'value', 'disabled', 'form', 'formaction', 'formmethod', 'popovertarget', 'popovertargetaction', 'command', 'commandfor' ), true ),
				'label'    => $global + array( 'for' => true ),
				'fieldset' => $global + array_fill_keys( array( 'disabled', 'form', 'name' ), true ),
				'legend'   => $global,
				'output'   => $global + array_fill_keys( array( 'for', 'form', 'name' ), true ),
			);
		}
		return self::$lists['form'];
	}

	/**
	 * Media from WordPress: the video shortcode, oEmbed iframes, post thumbnails.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function media(): array {
		if ( ! isset( self::$lists['media'] ) ) {
			$global               = array_fill_keys( array( 'id', 'class', 'style', 'title', 'role', 'hidden', 'data-*', 'aria-label', 'aria-hidden' ), true );
			$post                 = wp_kses_allowed_html( 'post' );
			self::$lists['media'] = array_merge(
				$post,
				array(
					'img'    => ( $post['img'] ?? array() ) + array_fill_keys( array( 'srcset', 'sizes', 'decoding', 'fetchpriority' ), true ),
					'iframe' => $global + array_fill_keys( array( 'src', 'width', 'height', 'frameborder', 'allow', 'allowfullscreen', 'loading', 'referrerpolicy', 'sandbox', 'name' ), true ),
					'video'  => ( $post['video'] ?? array() ) + array_fill_keys( array( 'crossorigin', 'controlslist', 'disablepictureinpicture' ), true ),
					'audio'  => $global + array_fill_keys( array( 'src', 'controls', 'loop', 'muted', 'preload', 'autoplay', 'crossorigin' ), true ),
					'source' => array_fill_keys( array( 'src', 'type', 'media', 'srcset', 'sizes' ), true ),
					'track'  => array_fill_keys( array( 'kind', 'src', 'srclang', 'label', 'default' ), true ),
				)
			);
		}
		return self::$lists['media'];
	}

	/**
	 * Everything the plugin's templates and blocks print: post HTML, media, form controls and
	 * inline SVG.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function html(): array {
		if ( ! isset( self::$lists['html'] ) ) {
			$html = self::media();
			foreach ( array_merge( self::form(), self::svg() ) as $tag => $attributes ) {
				$html[ $tag ] = ( $html[ $tag ] ?? array() ) + $attributes;
			}
			// States and values the templates set for assistive technology, on any element.
			$aria = array_fill_keys( array( 'aria-pressed', 'aria-valuenow', 'aria-valuemin', 'aria-valuemax', 'aria-valuetext', 'aria-live', 'aria-atomic', 'aria-busy', 'aria-current', 'aria-describedby', 'aria-labelledby', 'aria-expanded', 'aria-controls', 'aria-selected', 'aria-checked', 'aria-disabled', 'aria-invalid', 'aria-required', 'aria-haspopup', 'aria-modal', 'aria-level', 'role', 'inert' ), true );
			foreach ( $html as $tag => $attributes ) {
				$html[ $tag ] = (array) $attributes + $aria;
			}
			foreach ( array( 'button', 'input' ) as $tag ) {
				$html[ $tag ] += array_fill_keys( array( 'formnovalidate', 'formenctype', 'formtarget' ), true );
			}
			$html['input']      += array_fill_keys( array( 'autocapitalize', 'enterkeyhint' ), true );
			self::$lists['html'] = $html;
		}
		return self::$lists['html'];
	}
}
