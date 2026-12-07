<?php
/**
 * Email: a question or an answer in a course's Q&A.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array{name: string, course: string, question: string, answer: string, author: string, url: string} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<p><?php echo esc_html( sprintf( /* translators: 1: author name, 2: course title. */ '' !== $args['answer'] ? __( '%1$s answered a question in %2$s:', 'wpinterface-lms' ) : __( '%1$s asked a question in %2$s:', 'wpinterface-lms' ), $args['author'], $args['course'] ) ); ?></p>
<blockquote style="margin:0 0 16px;padding:12px 16px;background:#f4f5f7;border-radius:6px;"><?php echo nl2br( esc_html( $args['question'] ) ); ?></blockquote>
<?php if ( '' !== $args['answer'] ) : ?>
	<p><?php echo nl2br( esc_html( $args['answer'] ) ); ?></p>
<?php endif; ?>
<p><a href="<?php echo esc_url( $args['url'] ); ?>"><?php esc_html_e( 'Open the course', 'wpinterface-lms' ); ?></a></p>
