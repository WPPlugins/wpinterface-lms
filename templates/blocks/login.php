<?php
/**
 * Login form, or a short note when logged in.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array<string, mixed> $args Blocks::data_login().
 */

defined( 'ABSPATH' ) || exit;

if ( null !== $args['user'] ) :
	?>
	<p class="publms-login__hello">
		<?php
		/* translators: %s: name. */
		echo esc_html( sprintf( __( 'You are logged in as %s.', 'wpinterface-lms' ), $args['user']->display_name ) );
		?>
		<?php if ( '' !== $args['dashboard'] ) : ?>
			<a href="<?php echo esc_url( $args['dashboard'] ); ?>"><?php esc_html_e( 'Go to my learning', 'wpinterface-lms' ); ?></a>
		<?php endif; ?>
		<a href="<?php echo esc_url( wp_logout_url( $args['redirect'] ) ); ?>"><?php esc_html_e( 'Log out', 'wpinterface-lms' ); ?></a>
	</p>
	<?php
	return;
endif;

wp_login_form(
	array(
		'redirect'       => $args['redirect'],
		'form_id'        => 'publms-login-' . wp_unique_id(),
		'label_username' => __( 'Username or email', 'wpinterface-lms' ),
	)
);
?>
<p class="publms-login__links">
	<a href="<?php echo esc_url( wp_lostpassword_url( $args['redirect'] ) ); ?>"><?php esc_html_e( 'Forgot your password?', 'wpinterface-lms' ); ?></a>
	<?php if ( '' !== $args['register'] ) : ?>
		<a href="<?php echo esc_url( $args['register'] ); ?>"><?php esc_html_e( 'Create an account', 'wpinterface-lms' ); ?></a>
	<?php endif; ?>
</p>
