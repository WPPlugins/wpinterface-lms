<?php
/**
 * The learning area: a lesson, quiz or assignment with its course's outline.
 *
 * Override in your theme: wpinterface-lms/learning/index.php.
 *
 * @package PublicLMS
 * @version 1.0.0
 */

use PublicLMS\Frontend\LearningArea;
use PublicLMS\Frontend\Notices;
use PublicLMS\Frontend\View;
use PublicLMS\Plugin;

defined( 'ABSPATH' ) || exit;

$publms_plugin = Plugin::instance();
$publms        = null === $publms_plugin ? array() : $publms_plugin->container()->get( LearningArea::class )->current();
if ( array() === $publms || ! $publms['item'] instanceof WP_Post ) {
	return;
}
$publms_item     = $publms['item'];
$publms_course   = $publms['course'];
$publms_decision = $publms['decision'];
$publms_summary  = $publms['summary'];

if ( function_exists( 'wp_interactivity_state' ) ) {
	wp_interactivity_state(
		'publms/learning',
		array(
			'root'         => esc_url_raw( rest_url( 'wpinterface-lms/v1/' ) ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'percent'      => $publms_summary['percent'],
			'done'         => $publms_summary['done'],
			'total'        => $publms_summary['total'],
			'outlineOpen'  => false,
			'touched'      => false,
			'enhanced'     => false,
			'busy'         => false,
			'error'        => '',
			'completed'    => array_values( array_map( static fn( array $row ): int => (int) $row['id'], array_filter( $publms_summary['items'], static fn( array $row ): bool => 'completed' === $row['status'] ) ) ),
			'previousUrl'  => null === $publms['previous'] ? '' : $publms['previous']['url'],
			'nextUrl'      => null === $publms['next'] ? '' : $publms['next']['url'],
			/* translators: 1: items done, 2: items in the course. */
			'doneLabel'    => __( '%1$s of %2$s done', 'wpinterface-lms' ),
			// Derived on the client; given here so the server-rendered page shows them too.
			/* translators: 1: items done, 2: items in the course. */
			'doneText'     => sprintf( __( '%1$s of %2$s done', 'wpinterface-lms' ), number_format_i18n( $publms_summary['done'] ), number_format_i18n( $publms_summary['total'] ) ),
			'percentWidth' => $publms_summary['percent'] . '%',
		)
	);
}//end if
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php
// The learner's light or dark choice, applied before the first paint.
wp_print_inline_script_tag( 'try{var t=localStorage.getItem("publmsTheme");if(t==="dark"||t==="light"){document.documentElement.dataset.publmsTheme=t;}}catch(e){}' );
wp_head();
?>
</head>
<body <?php body_class( 'publms-learn-body' ); ?>>
<?php wp_body_open(); ?>
<div
	class="publms-learn"
	data-wp-interactive="publms/learning"
	data-wp-class--is-enhanced="state.enhanced"
	data-wp-class--is-outline-open="state.outlineOpen"
	data-wp-class--is-outline-collapsed="state.outlineCollapsed"
	data-wp-class--is-touched="state.touched"
	data-wp-init="callbacks.init"
	data-wp-on-window--keydown="actions.keys"
>
	<a class="publms-skip" href="#publms-content"><?php esc_html_e( 'Skip to content', 'wpinterface-lms' ); ?></a>

	<header class="publms-learn__bar">
		<button
			type="button"
			class="publms-learn__icon-button publms-learn__outline-toggle"
			aria-controls="publms-outline"
			aria-expanded="true"
			data-wp-bind--aria-expanded="state.outlineExpanded"
			data-wp-on--click="actions.toggleOutline"
		>
			<?php echo wp_kses( View::icon( 'menu' ), \PublicLMS\Frontend\Kses::svg() ); ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Course outline', 'wpinterface-lms' ); ?></span>
		</button>
		<a class="publms-learn__course" href="<?php echo esc_url( (string) get_permalink( $publms_course ) ); ?>">
			<?php echo esc_html( get_the_title( $publms_course ) ); ?>
		</a>
		<div class="publms-learn__meter" aria-live="polite">
			<span class="publms-learn__meter-text" data-wp-text="state.doneText">
				<?php
				/* translators: 1: items done, 2: items in the course. */
				echo esc_html( sprintf( __( '%1$s of %2$s done', 'wpinterface-lms' ), number_format_i18n( $publms_summary['done'] ), number_format_i18n( $publms_summary['total'] ) ) );
				?>
			</span>
			<span class="publms-learn__meter-track" aria-hidden="true"><span class="publms-learn__meter-fill" style="--publms-fill:<?php echo esc_attr( (string) $publms_summary['percent'] ); ?>%" data-wp-style--inline-size="state.percentWidth"></span></span>
		</div>
		<?php if ( '' !== (string) ( $publms['inbox_url'] ?? '' ) && $publms['user_id'] > 0 ) : ?>
			<a class="publms-learn__icon-button publms-learn__bell" href="<?php echo esc_url( (string) $publms['inbox_url'] ); ?>">
				<?php echo wp_kses( View::icon( 'bell' ), \PublicLMS\Frontend\Kses::svg() ); ?>
				<?php if ( (int) ( $publms['unread'] ?? 0 ) > 0 ) : ?>
					<span class="publms-learn__bell-count" aria-hidden="true"><?php echo esc_html( number_format_i18n( min( 99, (int) $publms['unread'] ) ) ); ?></span>
				<?php endif; ?>
				<span class="screen-reader-text">
					<?php
					/* translators: %s: number of unread notifications. */
					echo esc_html( sprintf( _n( 'Notifications, %s unread', 'Notifications, %s unread', (int) ( $publms['unread'] ?? 0 ), 'wpinterface-lms' ), number_format_i18n( (int) ( $publms['unread'] ?? 0 ) ) ) );
					?>
				</span>
			</a>
		<?php endif; ?>
		<button type="button" class="publms-learn__icon-button publms-learn__theme" data-wp-on--click="actions.toggleTheme" hidden data-wp-bind--hidden="!state.enhanced">
			<?php echo wp_kses( View::icon( 'moon' ), \PublicLMS\Frontend\Kses::svg() ); ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Switch between light and dark', 'wpinterface-lms' ); ?></span>
		</button>
	</header>

	<div class="publms-learn__body">
		<?php View::part( 'learning/outline', array( 'learning' => $publms ) ); ?>

		<main id="publms-content" class="publms-learn__main" tabindex="-1">
			<?php Notices::render(); ?>
			<p class="publms-learn__error" role="alert" hidden data-wp-bind--hidden="!state.error" data-wp-text="state.error"></p>
			<article class="publms-learn__item publms-learn__item--<?php echo esc_attr( $publms['type'] ); ?>">
				<header class="publms-learn__heading">
					<p class="publms-learn__kicker">
						<?php
						echo esc_html( View::type_label( $publms['type'] ) );
						if ( $publms['count'] > 0 ) {
							/* translators: 1: position, 2: number of items. */
							echo ' <span class="publms-learn__position">' . esc_html( sprintf( __( '%1$s of %2$s', 'wpinterface-lms' ), number_format_i18n( $publms['position'] + 1 ), number_format_i18n( $publms['count'] ) ) ) . '</span>';
						}
						?>
					</p>
					<h1 class="publms-learn__title"><?php echo esc_html( get_the_title( $publms_item ) ); ?></h1>
				</header>
				<?php
				if ( ! $publms_decision->granted ) {
					View::part( 'learning/locked', array( 'learning' => $publms ) );
				} else {
					View::part( 'learning/' . $publms['type'], array( 'learning' => $publms ) );
				}
				?>
			</article>

			<?php View::part( 'learning/pager', array( 'learning' => $publms ) ); ?>

			<?php View::part( 'learning/rate', array( 'learning' => $publms ) ); ?>

			<?php
			if ( $publms_decision->granted && ( null !== $publms['enrollment'] || $publms['is_staff'] ) ) {
				View::part( 'learning/notes', array( 'learning' => $publms ) );
				View::part( 'learning/discussion', array( 'learning' => $publms ) );
			}
			?>
		</main>
	</div>
</div>
<?php
// The markup carries its own no-script state (hidden, disabled, classes); the Interactivity
// API hydrates the region in the browser from wp_interactivity_state() above.
wp_footer();
?>
</body>
</html>
