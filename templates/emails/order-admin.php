<?php
/**
 * Email: a new order, to the store.
 *
 * @package PublicLMS
 * @version 0.5.0
 *
 * @var array<string, mixed> $args OrderEmails::vars() plus buyer, email, admin and status.
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;
?>
<h1 style="font-size:20px;margin:0 0 12px;"><?php echo esc_html( sprintf( /* translators: %s: order number. */ __( 'New order #%s', 'wpinterface-lms' ), (string) $args['number'] ) ); ?></h1>
<p>
	<?php
	echo esc_html(
		'on-hold' === $args['status']
			/* translators: 1: buyer's name, 2: buyer's email. */
			? sprintf( __( '%1$s (%2$s) ordered and will pay offline. Mark the order paid when the money arrives.', 'wpinterface-lms' ), (string) $args['buyer'], (string) $args['email'] )
			/* translators: 1: buyer's name, 2: buyer's email. */
			: sprintf( __( '%1$s (%2$s) paid and is enrolled.', 'wpinterface-lms' ), (string) $args['buyer'], (string) $args['email'] )
	);
	?>
</p>
<?php View::part( 'emails/order-lines', $args ); ?>
<p><a href="<?php echo esc_url( (string) $args['admin'] ); ?>" style="display:inline-block;background:#1d4ed8;color:#ffffff;padding:10px 18px;border-radius:6px;text-decoration:none;"><?php esc_html_e( 'Open the order', 'wpinterface-lms' ); ?></a></p>
