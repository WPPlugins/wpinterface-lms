<?php
/**
 * Classic themes: a public profile, full width, inside the theme's header and footer.
 *
 * Override in your theme: wpinterface-lms/profile.php.
 *
 * @package PublicLMS
 * @version 0.4.0
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

get_header();
$publms_blocks = View::blocks();
?>
<main id="main" class="publms-shell publms-bleed publms-profile-page">
	<?php echo null === $publms_blocks ? '' : wp_kses( $publms_blocks->render( 'profile' ), \PublicLMS\Frontend\Kses::html() ); ?>
</main>
<?php
get_footer();
