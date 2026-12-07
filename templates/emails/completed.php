<?php
/**
 * Email: course completed.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array{name: string, course: string, url: string, certificate: string} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<h1 style="font-size:20px;margin:0 0 12px;"><?php esc_html_e( 'Congratulations!', 'wpinterface-lms' ); ?></h1>
<p><?php echo esc_html( sprintf( /* translators: 1: student name, 2: course title. */ __( 'Well done, %1$s: you completed %2$s.', 'wpinterface-lms' ), $args['name'], $args['course'] ) ); ?></p>
<?php if ( '' !== $args['certificate'] ) : ?>
	<p><a href="<?php echo esc_url( $args['certificate'] ); ?>" style="display:inline-block;background:#1d4ed8;color:#ffffff;padding:10px 18px;border-radius:6px;text-decoration:none;"><?php esc_html_e( 'View your certificate', 'wpinterface-lms' ); ?></a></p>
<?php endif; ?>
