<?php
/**
 * Email: welcome to a course.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array{name: string, course: string, url: string, dashboard: string} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<h1 style="font-size:20px;margin:0 0 12px;"><?php echo esc_html( sprintf( /* translators: %s: course title. */ __( 'Welcome to %s', 'wpinterface-lms' ), $args['course'] ) ); ?></h1>
<p><?php echo esc_html( sprintf( /* translators: %s: student name. */ __( 'Hi %s, you are enrolled. Start whenever you like; your progress is saved as you go.', 'wpinterface-lms' ), $args['name'] ) ); ?></p>
<p><a href="<?php echo esc_url( $args['url'] ); ?>" style="display:inline-block;background:#1d4ed8;color:#ffffff;padding:10px 18px;border-radius:6px;text-decoration:none;"><?php esc_html_e( 'Start learning', 'wpinterface-lms' ); ?></a></p>
