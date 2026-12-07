<?php
/**
 * Classic themes: the plugin's own pages (dashboards, certificate verification), full width.
 *
 * Override in your theme: wpinterface-lms/page-app.php.
 *
 * @package PublicLMS
 * @version 0.3.0
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="main" class="publms-shell publms-bleed publms-app-page">
	<?php
	while ( have_posts() ) :
		the_post();
		?>
		<h1 class="publms-app-page__title"><?php the_title(); ?></h1>
		<div class="publms-app-page__content"><?php the_content(); ?></div>
		<?php
	endwhile;
	?>
</main>
<?php
get_footer();
