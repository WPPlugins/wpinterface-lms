<?php
/**
 * Email: a grade.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array{name: string, item: string, course: string, grade: string, passed: bool, feedback: string, url: string} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<h1 style="font-size:20px;margin:0 0 12px;"><?php echo esc_html( $args['item'] ); ?></h1>
<p><?php echo esc_html( sprintf( /* translators: 1: grade, 2: course title. */ __( 'Your grade: %1$s (%2$s).', 'wpinterface-lms' ), $args['grade'], $args['course'] ) ); ?></p>
<p><?php echo esc_html( $args['passed'] ? __( 'You passed.', 'wpinterface-lms' ) : __( 'This did not reach the passing mark yet.', 'wpinterface-lms' ) ); ?></p>
<?php if ( '' !== $args['feedback'] ) : ?>
	<blockquote style="margin:0 0 16px;padding:12px 16px;background:#f4f5f7;border-radius:6px;"><?php echo nl2br( esc_html( $args['feedback'] ) ); ?></blockquote>
<?php endif; ?>
<p><a href="<?php echo esc_url( $args['url'] ); ?>"><?php esc_html_e( 'Open it in the course', 'wpinterface-lms' ); ?></a></p>
