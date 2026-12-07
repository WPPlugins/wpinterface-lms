<?php
/**
 * A certificate drawn from its design (plan C2, ADR 0003). The same markup and stylesheet are
 * used by the designer's preview, so what staff design is what students get. Sizes are
 * percentages of the page width (container query units), and the page prints edge to edge on
 * the design's paper.
 *
 * @package PublicLMS
 * @version 0.6.0
 *
 * @var array{layout: array<string, mixed>, values: array<string, string>, print?: bool} $args
 */

defined( 'ABSPATH' ) || exit;

$publms_layout = $args['layout'];
$publms_bg     = $publms_layout['background'];
$publms_style  = sprintf( '--publms-cert-bg:%1$s;--publms-cert-accent:%2$s;', $publms_bg['color'], $publms_bg['accent'] );
if ( $publms_bg['image'] > 0 ) {
	$publms_image = wp_get_attachment_image_url( (int) $publms_bg['image'], 'full' );
	if ( is_string( $publms_image ) ) {
		$publms_style .= 'background-image:url(' . esc_url( $publms_image ) . ');';
	}
}
$publms_classes = array(
	'publms-cert',
	'publms-cert--' . $publms_layout['paper'],
	'publms-cert--' . $publms_layout['orientation'],
	'publms-cert--border-' . $publms_bg['border'],
);
if ( ! empty( $args['print'] ) ) {
	// The printed page takes the design's paper. A style-less handle carries the rule: enqueued
	// before wp_head() it prints in the head, later in the footer, where @page still applies.
	wp_register_style( 'publms-certificate-page', false, array(), PUBLMS_VERSION );
	wp_enqueue_style( 'publms-certificate-page' );
	wp_add_inline_style(
		'publms-certificate-page',
		sprintf(
			'@page { size: %1$s %2$s; margin: 0; }',
			'letter' === $publms_layout['paper'] ? 'letter' : 'A4',
			'portrait' === $publms_layout['orientation'] ? 'portrait' : 'landscape'
		)
	);
}
?>
<div class="<?php echo esc_attr( implode( ' ', $publms_classes ) ); ?>" style="<?php echo esc_attr( $publms_style ); ?>" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: student name, 2: course title. */ __( 'Certificate for %1$s, %2$s', 'wpinterface-lms' ), $args['values']['student'], $args['values']['course'] ) ); ?>">
	<?php foreach ( $publms_layout['elements'] as $publms_el ) : ?>
		<?php
		$publms_box = sprintf( 'left:%1$s%%;top:%2$s%%;width:%3$s%%;', $publms_el['x'], $publms_el['y'], $publms_el['w'] );
		if ( 'line' === $publms_el['type'] ) {
			printf( '<span class="publms-cert__el publms-cert__line" style="%s"></span>', esc_attr( $publms_box . 'border-color:' . $publms_el['color'] . ';' ) );
			continue;
		}
		if ( 'image' === $publms_el['type'] ) {
			$publms_src = $publms_el['image'] > 0 ? wp_get_attachment_image_url( (int) $publms_el['image'], 'large' ) : false;
			if ( is_string( $publms_src ) ) {
				printf( '<img class="publms-cert__el publms-cert__image" style="%1$s" src="%2$s" alt="">', esc_attr( $publms_box ), esc_url( $publms_src ) );
			}
			continue;
		}
		$publms_text = 'field' === $publms_el['type'] ? (string) ( $args['values'][ $publms_el['field'] ] ?? '' ) : (string) $publms_el['text'];
		$publms_type = sprintf(
			'font-size:calc(%1$s * 1cqw);color:%2$s;text-align:%3$s;font-weight:%4$d;font-style:%5$s;text-transform:%6$s;letter-spacing:%7$sem;',
			$publms_el['size'],
			$publms_el['color'],
			$publms_el['align'],
			$publms_el['weight'],
			$publms_el['italic'] ? 'italic' : 'normal',
			$publms_el['upper'] ? 'uppercase' : 'none',
			$publms_el['spacing']
		);
		?>
		<p class="publms-cert__el publms-cert__text publms-cert__font--<?php echo esc_attr( $publms_el['font'] ); ?>" style="<?php echo esc_attr( $publms_box . $publms_type ); ?>"><?php echo esc_html( $publms_text ); ?></p>
	<?php endforeach; ?>
</div>
