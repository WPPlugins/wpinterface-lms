<?php
/**
 * Course reviews: the summary, the list and, for enrolled students, the form.
 *
 * @package PublicLMS
 * @version 1.0.0
 *
 * @var array<string, mixed> $args Blocks::data_course_reviews().
 */

use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms_sum = $args['summary'];
if ( 0 === (int) $publms_sum['count'] && ! $args['can_post'] ) {
	return;
}
?>
<h2 class="publms-block__title" id="publms-reviews"><?php esc_html_e( 'Reviews', 'wpinterface-lms' ); ?></h2>
<?php if ( $publms_sum['count'] > 0 ) : ?>
	<div class="publms-reviews__summary">
		<p class="publms-reviews__average"><?php echo esc_html( number_format_i18n( (float) $publms_sum['average'], 1 ) ); ?></p>
		<div>
			<?php echo wp_kses( View::stars( (float) $publms_sum['average'], (int) $publms_sum['count'] ), \PublicLMS\Frontend\Kses::html() ); ?>
			<ul class="publms-reviews__histogram">
				<?php for ( $publms_star = 5; $publms_star >= 1; $publms_star-- ) : ?>
					<?php $publms_n = (int) ( $publms_sum['histogram'][ $publms_star ] ?? 0 ); ?>
					<li>
						<span class="publms-reviews__stars">
							<?php
							/* translators: %s: number of stars. */
							echo esc_html( sprintf( _n( '%s star', '%s stars', $publms_star, 'wpinterface-lms' ), number_format_i18n( $publms_star ) ) );
							?>
						</span>
						<span class="publms-meter" aria-hidden="true"><span class="publms-meter__fill" style="--publms-fill:<?php echo esc_attr( (string) round( $publms_n / max( 1, (int) $publms_sum['count'] ) * 100 ) ); ?>%"></span></span>
						<span class="publms-reviews__n"><?php echo esc_html( number_format_i18n( $publms_n ) ); ?></span>
					</li>
				<?php endfor; ?>
			</ul>
		</div>
	</div>
	<ol class="publms-reviews__list">
		<?php foreach ( $args['items'] as $publms_review ) : ?>
			<li class="publms-review">
				<p class="publms-review__meta">
					<strong><?php echo esc_html( $publms_review['author'] ); ?></strong>
					<?php echo wp_kses( View::stars( (float) $publms_review['rating'] ), \PublicLMS\Frontend\Kses::html() ); ?>
					<span><?php echo esc_html( View::date( $publms_review['date'] ) ); ?></span>
				</p>
				<?php if ( '' !== $publms_review['text'] ) : ?>
					<div class="publms-review__text"><?php echo wp_kses_post( wpautop( $publms_review['text'] ) ); ?></div>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
	<?php echo wp_kses( View::pagination( (int) $args['page'], (int) $args['pages'], 'reviews_page' ), \PublicLMS\Frontend\Kses::html() ); ?>
<?php endif; ?>

<?php if ( $args['can_post'] ) : ?>
	<form class="publms-review-form" method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>">
		<?php echo wp_kses( FormHandler::fields( 'publms_review' ), \PublicLMS\Frontend\Kses::form() ); ?>
		<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $args['course_id'] ); ?>">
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
			<span class="publms-field__label"><?php esc_html_e( 'Your review (optional)', 'wpinterface-lms' ); ?></span>
			<textarea class="publms-input" name="text" rows="4"></textarea>
		</label>
		<button type="submit" class="publms-button"><?php esc_html_e( 'Post review', 'wpinterface-lms' ); ?></button>
	</form>
<?php endif; ?>
