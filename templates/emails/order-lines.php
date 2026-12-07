<?php
/**
 * Email part: the lines and totals of an order.
 *
 * @package PublicLMS
 * @version 0.6.0
 *
 * @var array<string, mixed> $args Order variables (OrderEmails::vars()).
 */

defined( 'ABSPATH' ) || exit;

// Mail clients ignore logical CSS properties: amounts go on the side text ends.
$publms_end = is_rtl() ? 'left' : 'right';
?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:16px 0;font-size:14px;">
	<?php foreach ( (array) $args['items'] as $publms_item ) : ?>
		<tr>
			<td style="padding:8px 0;border-bottom:1px solid #e5e7eb;"><a href="<?php echo esc_url( (string) $publms_item['url'] ); ?>" style="color:#1e1e1e;"><?php echo esc_html( (string) $publms_item['name'] ); ?></a></td>
			<td style="padding:8px 0;border-bottom:1px solid #e5e7eb;text-align:<?php echo esc_attr( $publms_end ); ?>;white-space:nowrap;"><?php echo esc_html( (string) $publms_item['total'] ); ?></td>
		</tr>
	<?php endforeach; ?>
	<?php if ( '' !== $args['discount'] ) : ?>
		<tr><td style="padding:6px 0;color:#6b7280;"><?php echo esc_html( sprintf( /* translators: %s: coupon code. */ __( 'Discount (%s)', 'wpinterface-lms' ), (string) $args['coupon'] ) ); ?></td><td style="padding:6px 0;text-align:<?php echo esc_attr( $publms_end ); ?>;color:#6b7280;">−<?php echo esc_html( (string) $args['discount'] ); ?></td></tr>
	<?php endif; ?>
	<?php if ( '' !== $args['tax'] ) : ?>
		<tr><td style="padding:6px 0;color:#6b7280;"><?php echo esc_html( $args['tax_note'] ? sprintf( /* translators: %s: tax name, e.g. VAT. */ __( 'Includes %s', 'wpinterface-lms' ), (string) $args['tax_name'] ) : (string) $args['tax_name'] ); ?></td><td style="padding:6px 0;text-align:<?php echo esc_attr( $publms_end ); ?>;color:#6b7280;"><?php echo esc_html( (string) $args['tax'] ); ?></td></tr>
	<?php endif; ?>
	<tr><td style="padding:10px 0;font-weight:600;"><?php esc_html_e( 'Total', 'wpinterface-lms' ); ?></td><td style="padding:10px 0;text-align:<?php echo esc_attr( $publms_end ); ?>;font-weight:600;"><?php echo esc_html( (string) $args['total'] ); ?></td></tr>
</table>
