<?php
/**
 * Classic themes: the full-width course page, inside the theme's header and footer.
 *
 * Block themes use the "Single course" block template instead, editable in the Site Editor.
 * Override in your theme: wpinterface-lms/single-course.php.
 *
 * @package PublicLMS
 * @version 0.3.0
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

get_header();
$publms_blocks = View::blocks();
while ( have_posts() ) :
	the_post();
	$publms_attrs = array( 'courseId' => (int) get_the_ID() );
	?>
	<main id="main" class="publms-shell publms-bleed publms-course-page">
		<?php echo null === $publms_blocks ? '' : wp_kses( $publms_blocks->render( 'course-hero', $publms_attrs ), \PublicLMS\Frontend\Kses::html() ); ?>
		<div class="publms-course-page__body">
			<div class="publms-course-page__main">
				<?php echo null === $publms_blocks ? '' : wp_kses( $publms_blocks->render( 'course-outcomes', $publms_attrs ), \PublicLMS\Frontend\Kses::html() ); ?>
				<section class="publms-block publms-course-description">
					<h2 class="publms-block__title"><?php esc_html_e( 'About this course', 'wpinterface-lms' ); ?></h2>
					<div class="entry-content"><?php the_content(); ?></div>
				</section>
				<?php
				if ( null !== $publms_blocks ) {
					echo wp_kses( $publms_blocks->render( 'course-curriculum', $publms_attrs ), \PublicLMS\Frontend\Kses::html() );
					echo wp_kses( $publms_blocks->render( 'course-faq', $publms_attrs ), \PublicLMS\Frontend\Kses::html() );
					echo wp_kses( $publms_blocks->render( 'course-instructors', $publms_attrs ), \PublicLMS\Frontend\Kses::html() );
					echo wp_kses( $publms_blocks->render( 'course-reviews', $publms_attrs ), \PublicLMS\Frontend\Kses::html() );
				}
				?>
			</div>
			<aside class="publms-course-page__aside">
				<?php echo null === $publms_blocks ? '' : wp_kses( $publms_blocks->render( 'enroll-button', $publms_attrs ), \PublicLMS\Frontend\Kses::html() ); ?>
			</aside>
		</div>
	</main>
	<?php
endwhile;
get_footer();
