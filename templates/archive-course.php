<?php
/**
 * Classic themes: the full-width course catalogue and course taxonomy pages.
 *
 * Override in your theme: wpinterface-lms/archive-course.php.
 *
 * @package PublicLMS
 * @version 0.3.0
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

get_header();
$publms_blocks = View::blocks();
?>
<main id="main" class="publms-shell publms-bleed publms-catalog">
	<header class="publms-catalog__head">
		<h1 class="wp-block-query-title">
			<?php
			if ( is_tax() ) {
				single_term_title();
			} else {
				post_type_archive_title();
			}
			?>
		</h1>
		<?php the_archive_description( '<div class="wp-block-term-description">', '</div>' ); ?>
	</header>
	<div class="publms-catalog__body">
		<?php
		if ( null !== $publms_blocks ) {
			echo wp_kses( $publms_blocks->render( 'course-filters' ), \PublicLMS\Frontend\Kses::html() );
			echo wp_kses( $publms_blocks->render( 'course-grid', array( 'inheritQuery' => true ) ), \PublicLMS\Frontend\Kses::html() );
		}
		?>
	</div>
</main>
<?php
get_footer();
