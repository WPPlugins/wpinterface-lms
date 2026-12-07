<?php
/**
 * What a visitor sees instead of content they cannot open.
 *
 * @package PublicLMS
 * @version 0.6.0
 *
 * @var array<string, mixed> $args { learning: the learning area context }
 */

use PublicLMS\Frontend\View;
use PublicLMS\Learning\AccessDecision;

defined( 'ABSPATH' ) || exit;

$publms = $args['learning'];
?>
<div class="publms-learn__locked">
	<?php echo wp_kses( View::icon( 'lock' ), \PublicLMS\Frontend\Kses::svg() ); ?>
	<p class="publms-learn__locked-text"><?php echo esc_html( $publms['decision']->message() ); ?></p>
	<?php if ( AccessDecision::PREREQUISITES === $publms['decision']->reason ) : ?>
		<ul class="publms-learn__locked-list">
			<?php foreach ( (array) ( $publms['decision']->context['courses'] ?? array() ) as $publms_course ) : ?>
				<li><a href="<?php echo esc_url( (string) get_permalink( (int) $publms_course ) ); ?>"><?php echo esc_html( get_the_title( (int) $publms_course ) ); ?></a></li>
			<?php endforeach; ?>
		</ul>
	<?php elseif ( AccessDecision::SEQUENCE === $publms['decision']->reason && isset( $publms['decision']->context['item'] ) ) : ?>
		<a class="publms-button publms-button--primary" href="<?php echo esc_url( (string) get_permalink( (int) $publms['decision']->context['item'] ) ); ?>"><?php esc_html_e( 'Go to it', 'wpinterface-lms' ); ?></a>
	<?php endif; ?>
	<?php
	if ( in_array( $publms['decision']->reason, array( AccessDecision::LOGGED_OUT, AccessDecision::NOT_ENROLLED, AccessDecision::EXPIRED ), true ) ) {
		$publms_blocks = View::blocks();
		if ( null !== $publms_blocks ) {
			echo wp_kses( $publms_blocks->render( 'enroll-button', array( 'courseId' => $publms['course_id'] ) ), \PublicLMS\Frontend\Kses::html() );
		}
	}
	?>
</div>
