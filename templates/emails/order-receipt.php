<?php
/**
 * Email: the buyer's receipt, or how to pay while an offline order waits.
 *
 * @package PublicLMS
 * @version 0.5.0
 *
 * @var array<string, mixed> $args OrderEmails::vars() plus name, waiting and instructions.
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;
?>
<?php if ( $args['waiting'] ) : ?>
	<h1 style="font-size:20px;margin:0 0 12px;"><?php echo esc_html( sprintf( /* translators: %s: order number. */ __( 'Order #%s is waiting for your payment', 'wpinterface-lms' ), (string) $args['number'] ) ); ?></h1>
	<p><?php echo esc_html( sprintf( /* translators: %s: buyer's name. */ __( 'Hi %s, thanks for your order. Your courses open as soon as the payment arrives.', 'wpinterface-lms' ), (string) $args['name'] ) ); ?></p>
	<?php if ( '' !== $args['instructions'] ) : ?>
		<div style="padding:12px 16px;background:#f4f5f7;border-radius:6px;"><?php echo wp_kses_post( wpautop( (string) $args['instructions'] ) ); ?></div>
	<?php endif; ?>
<?php else : ?>
	<h1 style="font-size:20px;margin:0 0 12px;"><?php echo esc_html( sprintf( /* translators: %s: order number. */ __( 'Thanks for order #%s', 'wpinterface-lms' ), (string) $args['number'] ) ); ?></h1>
	<p><?php echo esc_html( sprintf( /* translators: %s: buyer's name. */ __( 'Hi %s, your payment went through and your courses are open.', 'wpinterface-lms' ), (string) $args['name'] ) ); ?></p>
<?php endif; ?>
<?php View::part( 'emails/order-lines', $args ); ?>
<?php if ( '' !== $args['method'] ) : ?>
	<p style="color:#6b7280;font-size:13px;"><?php echo esc_html( sprintf( /* translators: %s: payment method. */ __( 'Payment method: %s', 'wpinterface-lms' ), (string) $args['method'] ) ); ?></p>
<?php endif; ?>
<p><a href="<?php echo esc_url( '' !== $args['dashboard'] ? (string) $args['dashboard'] : (string) $args['url'] ); ?>" style="display:inline-block;background:#1d4ed8;color:#ffffff;padding:10px 18px;border-radius:6px;text-decoration:none;"><?php echo $args['waiting'] ? esc_html__( 'View your order', 'wpinterface-lms' ) : esc_html__( 'Start learning', 'wpinterface-lms' ); ?></a></p>
