<?php
/**
 * Email: a course announcement.
 *
 * @package PublicLMS
 * @version 0.6.0
 *
 * @var array{name: string, course: string, title: string, content: string, author: string, url: string} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<p style="margin:0 0 4px;color:#6b7280;font-size:13px;"><?php echo esc_html( $args['course'] ); ?></p>
<h1 style="font-size:20px;margin:0 0 12px;"><?php echo esc_html( $args['title'] ); ?></h1>
<?php echo wp_kses_post( wpautop( $args['content'] ) ); ?>
<?php if ( '' !== $args['author'] ) : ?>
	<p style="color:#6b7280;font-size:13px;"><?php echo esc_html( sprintf( /* translators: %s: name of the instructor. */ __( 'From %s', 'wpinterface-lms' ), $args['author'] ) ); ?></p>
<?php endif; ?>
<p><a href="<?php echo esc_url( $args['url'] ); ?>" style="display:inline-block;background:#1d4ed8;color:#ffffff;padding:10px 18px;border-radius:6px;text-decoration:none;"><?php esc_html_e( 'Go to the course', 'wpinterface-lms' ); ?></a></p>
