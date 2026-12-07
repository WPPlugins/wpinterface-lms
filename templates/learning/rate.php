<?php
/**
 * After the last item of a course: a short invitation to rate it (adoption plan R11). Shown once
 * per enrollment, until the student rates the course or says "Not now". Plain forms, so it works
 * without JavaScript.
 *
 * @package PublicLMS
 * @version 1.0.0
 *
 * @var array<string, mixed> $args { learning: the learning area context }
 */

use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\View;
use PublicLMS\Learning\Community\ReviewService;

defined( 'ABSPATH' ) || exit;

$publms            = $args['learning'];
$publms_enrollment = $publms['enrollment'] ?? null;
$publms_reviews    = View::service( ReviewService::class );
if ( ! $publms_enrollment instanceof \PublicLMS\Learning\Enrollment || 'completed' !== $publms_enrollment->status || null === $publms_reviews ) {
	return;
}
if ( FormHandler::rating_dismissed( $publms_enrollment->user_id, $publms_enrollment->id ) || null !== $publms_reviews->find_by_user( $publms_enrollment->user_id, $publms_enrollment->course_id ) ) {
	return;
}
?>
<section class="publms-rate" aria-labelledby="publms-rate-title">
	<h2 id="publms-rate-title" class="publms-learn__subtitle"><?php esc_html_e( 'How was this course?', 'wpinterface-lms' ); ?></h2>
	<p class="publms-learn__muted"><?php esc_html_e( 'Your rating helps other students choose. It appears on the course page with your name.', 'wpinterface-lms' ); ?></p>
	<form class="publms-review-form" method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>">
		<?php echo wp_kses( FormHandler::fields( 'publms_review' ), \PublicLMS\Frontend\Kses::form() ); ?>
		<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $publms_enrollment->course_id ); ?>">
		<fieldset class="publms-rating-input">
			<legend class="publms-field__label"><?php esc_html_e( 'Your rating', 'wpinterface-lms' ); ?></legend>
			<?php for ( $publms_star = 1; $publms_star <= 5; $publms_star++ ) : ?>
				<label>
					<input type="radio" name="rating" value="<?php echo esc_attr( (string) $publms_star ); ?>" required>
					<span>
						<?php
						/* translators: %s: number of stars. */
						echo esc_html( sprintf( _n( '%s star', '%s stars', $publms_star, 'wpinterface-lms' ), number_format_i18n( $publms_star ) ) );
						?>
					</span>
				</label>
			<?php endfor; ?>
		</fieldset>
		<label class="publms-field">
			<span class="publms-field__label"><?php esc_html_e( 'A few words (optional)', 'wpinterface-lms' ); ?></span>
			<textarea class="publms-input" name="text" rows="3"></textarea>
		</label>
		<button type="submit" class="publms-button publms-button--primary"><?php esc_html_e( 'Post rating', 'wpinterface-lms' ); ?></button>
	</form>
	<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>" class="publms-rate__later">
		<?php echo wp_kses( FormHandler::fields( 'publms_rate_later' ), \PublicLMS\Frontend\Kses::form() ); ?>
		<input type="hidden" name="enrollment_id" value="<?php echo esc_attr( (string) $publms_enrollment->id ); ?>">
		<button type="submit" class="publms-button publms-button--link"><?php esc_html_e( 'Not now', 'wpinterface-lms' ); ?></button>
	</form>
</section>
