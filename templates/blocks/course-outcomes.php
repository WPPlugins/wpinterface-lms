<?php
/**
 * What students will learn, what they need first, and who the course is for.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array<string, mixed> $args BlockData::data_course_outcomes().
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;
?>
<?php if ( array() !== $args['outcomes'] ) : ?>
	<section class="publms-outcomes">
		<h2 class="publms-block__title"><?php esc_html_e( 'What you will learn', 'wpinterface-lms' ); ?></h2>
		<ul class="publms-outcomes__list">
			<?php foreach ( $args['outcomes'] as $publms_line ) : ?>
				<li><?php echo wp_kses( View::icon( 'check' ), \PublicLMS\Frontend\Kses::svg() ); ?><span><?php echo esc_html( $publms_line ); ?></span></li>
			<?php endforeach; ?>
		</ul>
	</section>
<?php endif; ?>
<?php if ( array() !== $args['requirements'] || array() !== $args['audience'] ) : ?>
	<div class="publms-outcomes__pair">
		<?php if ( array() !== $args['requirements'] ) : ?>
			<section>
				<h2 class="publms-block__title publms-block__title--small"><?php esc_html_e( 'Before you start', 'wpinterface-lms' ); ?></h2>
				<ul class="publms-plain-list">
					<?php foreach ( $args['requirements'] as $publms_line ) : ?>
						<li><?php echo esc_html( $publms_line ); ?></li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>
		<?php if ( array() !== $args['audience'] ) : ?>
			<section>
				<h2 class="publms-block__title publms-block__title--small"><?php esc_html_e( 'Who this course is for', 'wpinterface-lms' ); ?></h2>
				<ul class="publms-plain-list">
					<?php foreach ( $args['audience'] as $publms_line ) : ?>
						<li><?php echo esc_html( $publms_line ); ?></li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>
	</div>
<?php endif; ?>
