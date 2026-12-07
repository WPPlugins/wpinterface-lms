<?php
/**
 * Email: a refund.
 *
 * @package PublicLMS
 * @version 0.5.0
 *
 * @var array<string, mixed> $args OrderEmails::vars() plus name, amount and full.
 */

defined( 'ABSPATH' ) || exit;
?>
<h1 style="font-size:20px;margin:0 0 12px;"><?php echo esc_html( sprintf( /* translators: %s: amount. */ __( 'We refunded %s', 'wpinterface-lms' ), (string) $args['amount'] ) ); ?></h1>
<p><?php echo esc_html( sprintf( /* translators: 1: buyer's name, 2: order number. */ __( 'Hi %1$s, we sent a refund for order #%2$s. It can take a few days to show on your statement.', 'wpinterface-lms' ), (string) $args['name'], (string) $args['number'] ) ); ?></p>
<?php if ( $args['full'] ) : ?>
	<p><?php esc_html_e( 'The order was refunded in full, so its courses are no longer open to you.', 'wpinterface-lms' ); ?></p>
<?php endif; ?>
