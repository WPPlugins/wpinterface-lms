<?php
/**
 * The enroll card: price, the next step for this visitor, progress, and what the course includes.
 *
 * @package PublicLMS
 * @version 1.0.0
 *
 * @var array<string, mixed> $args BlockData::data_enroll_button().
 */

use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms_state   = $args['state'];
$publms_summary = $args['summary'];
$publms_c       = $args['counts'];
ob_start();
switch ( $publms_state ) {
	case 'learning':
		?>
		<div class="publms-ring-row">
			<?php echo wp_kses( View::ring( (int) $publms_summary['percent'] ), \PublicLMS\Frontend\Kses::html() ); ?>
			<div>
				<p class="publms-enroll__status">
					<?php
					/* translators: 1: items done, 2: items in the course. */
					echo esc_html( sprintf( __( '%1$s of %2$s done', 'wpinterface-lms' ), number_format_i18n( (int) $publms_summary['done'] ), number_format_i18n( (int) $publms_summary['total'] ) ) );
					?>
				</p>
				<?php if ( '' !== $args['next_title'] ) : ?>
					<p class="publms-enroll__next">
						<?php
						/* translators: %s: title of the next lesson. */
						echo esc_html( sprintf( __( 'Up next: %s', 'wpinterface-lms' ), $args['next_title'] ) );
						?>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( '' !== $args['resume'] ) : ?>
			<a class="publms-button publms-button--primary publms-button--wide" href="<?php echo esc_url( $args['resume'] ); ?>">
				<?php echo $publms_summary['done'] > 0 ? esc_html__( 'Continue learning', 'wpinterface-lms' ) : esc_html__( 'Start course', 'wpinterface-lms' ); ?>
			</a>
		<?php endif; ?>
		<?php if ( '' !== (string) ( $args['expires'] ?? '' ) ) : ?>
			<p class="publms-enroll__note"><?php echo esc_html( (string) $args['expires'] ); ?></p>
		<?php endif; ?>
		<?php
		break;

	case 'completed':
		?>
		<div class="publms-ring-row">
			<?php echo wp_kses( View::ring( 100 ), \PublicLMS\Frontend\Kses::html() ); ?>
			<p class="publms-enroll__status"><?php esc_html_e( 'You completed this course.', 'wpinterface-lms' ); ?></p>
		</div>
		<?php if ( '' !== $args['certificate'] ) : ?>
			<a class="publms-button publms-button--primary publms-button--wide" href="<?php echo esc_url( $args['certificate'] ); ?>"><?php esc_html_e( 'View certificate', 'wpinterface-lms' ); ?></a>
		<?php endif; ?>
		<?php if ( '' !== $args['resume'] ) : ?>
			<a class="publms-button publms-button--wide" href="<?php echo esc_url( $args['resume'] ); ?>"><?php esc_html_e( 'Revisit course', 'wpinterface-lms' ); ?></a>
		<?php endif; ?>
		<?php if ( $args['allow_retake'] ) : ?>
			<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>">
				<?php echo wp_kses( FormHandler::fields( 'publms_retake' ), \PublicLMS\Frontend\Kses::form() ); ?>
				<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $args['course_id'] ); ?>">
				<button type="submit" class="publms-button publms-button--quiet publms-button--wide"><?php esc_html_e( 'Start over', 'wpinterface-lms' ); ?></button>
			</form>
		<?php endif; ?>
		<?php
		break;

	case 'staff':
		?>
		<p class="publms-enroll__status">
			<?php
			echo ! empty( $args['teaches'] )
				? esc_html__( 'You teach this course, so you can open everything without enrolling.', 'wpinterface-lms' )
				: esc_html__( 'You manage courses, so you can open everything without enrolling.', 'wpinterface-lms' );
			?>
		</p>
		<?php if ( '' !== $args['resume'] ) : ?>
			<a class="publms-button publms-button--primary publms-button--wide" href="<?php echo esc_url( $args['resume'] ); ?>"><?php esc_html_e( 'Open the learning area', 'wpinterface-lms' ); ?></a>
		<?php endif; ?>
		<?php
		break;

	case 'login':
		?>
		<a class="publms-button publms-button--primary publms-button--wide" href="<?php echo esc_url( $args['login'] ); ?>"><?php esc_html_e( 'Log in to enroll', 'wpinterface-lms' ); ?></a>
		<?php if ( '' !== $args['register'] ) : ?>
			<a class="publms-button publms-button--wide" href="<?php echo esc_url( $args['register'] ); ?>"><?php esc_html_e( 'Create a free account', 'wpinterface-lms' ); ?></a>
		<?php endif; ?>
		<?php
		break;

	case 'enroll':
		?>
		<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>">
			<?php echo wp_kses( FormHandler::fields( 'publms_enroll' ), \PublicLMS\Frontend\Kses::form() ); ?>
			<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $args['course_id'] ); ?>">
			<button type="submit" class="publms-button publms-button--primary publms-button--wide"><?php esc_html_e( 'Enroll now', 'wpinterface-lms' ); ?></button>
		</form>
		<?php if ( null !== $args['seats_left'] && $args['seats_left'] <= 20 ) : ?>
			<p class="publms-enroll__note">
				<?php
				/* translators: %s: number of places. */
				echo esc_html( sprintf( _n( '%s place left', '%s places left', (int) $args['seats_left'], 'wpinterface-lms' ), number_format_i18n( (int) $args['seats_left'] ) ) );
				?>
			</p>
		<?php endif; ?>
		<?php
		break;

	case 'buy':
		// A paid course (ADR 0001): buy now goes straight to checkout; the cart keeps several.
		$publms_buy = (array) ( $args['buy'] ?? array() );
		?>
		<?php if ( ! empty( $publms_buy['in_cart'] ) && '' !== (string) ( $publms_buy['checkout'] ?? '' ) ) : ?>
			<a class="publms-button publms-button--primary publms-button--wide" href="<?php echo esc_url( (string) $publms_buy['checkout'] ); ?>"><?php esc_html_e( 'In your cart · Check out', 'wpinterface-lms' ); ?></a>
		<?php elseif ( empty( $publms_buy['ready'] ) ) : ?>
			<p class="publms-enroll__status"><?php esc_html_e( 'This course goes on sale soon.', 'wpinterface-lms' ); ?></p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>" class="publms-buy">
				<?php echo wp_kses( FormHandler::fields( 'publms_cart_add' ), \PublicLMS\Frontend\Kses::form() ); ?>
				<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $args['course_id'] ); ?>">
				<button type="submit" name="buy_now" value="1" class="publms-button publms-button--primary publms-button--wide"><?php esc_html_e( 'Buy now', 'wpinterface-lms' ); ?></button>
				<button type="submit" class="publms-button publms-button--wide"><?php esc_html_e( 'Add to cart', 'wpinterface-lms' ); ?></button>
			</form>
		<?php endif; ?>
		<?php if ( null !== $args['seats_left'] && $args['seats_left'] <= 20 ) : ?>
			<p class="publms-enroll__note">
				<?php
				/* translators: %s: number of places. */
				echo esc_html( sprintf( _n( '%s place left', '%s places left', (int) $args['seats_left'], 'wpinterface-lms' ), number_format_i18n( (int) $args['seats_left'] ) ) );
				?>
			</p>
		<?php endif; ?>
		<?php
		break;

	case 'coming_soon':
		?>
		<p class="publms-enroll__status">
			<?php
			echo esc_html(
				'' !== (string) ( $args['launch'] ?? '' )
					/* translators: %s: date. */
					? sprintf( __( 'Coming soon: opens on %s.', 'wpinterface-lms' ), (string) $args['launch'] )
					: __( 'Coming soon.', 'wpinterface-lms' )
			);
			?>
		</p>
		<?php
		break;

	case 'prerequisites':
		?>
		<p class="publms-enroll__status"><?php esc_html_e( 'Complete these courses first, then you can join this one:', 'wpinterface-lms' ); ?></p>
		<ul class="publms-enroll__prereqs">
			<?php foreach ( (array) $args['prerequisites'] as $publms_req ) : ?>
				<li><a href="<?php echo esc_url( (string) $publms_req['url'] ); ?>"><?php echo esc_html( (string) $publms_req['title'] ); ?></a></li>
			<?php endforeach; ?>
		</ul>
		<?php if ( ! is_user_logged_in() ) : ?>
			<a class="publms-button publms-button--wide" href="<?php echo esc_url( $args['login'] ); ?>"><?php esc_html_e( 'Already finished them? Log in', 'wpinterface-lms' ); ?></a>
		<?php endif; ?>
		<?php
		break;

	case 'full':
		?>
		<p class="publms-enroll__status"><?php esc_html_e( 'This course is full.', 'wpinterface-lms' ); ?></p>
		<?php
		break;

	case 'manual':
		?>
		<p class="publms-enroll__status"><?php esc_html_e( 'An instructor enrolls students in this course.', 'wpinterface-lms' ); ?></p>
		<?php
		break;

	case 'closed':
		?>
		<p class="publms-enroll__status"><?php esc_html_e( 'Enrollment in this course is closed.', 'wpinterface-lms' ); ?></p>
		<?php
		break;

	default:
		?>
		<p class="publms-enroll__status"><?php esc_html_e( 'This course is not on sale yet.', 'wpinterface-lms' ); ?></p>
		<?php
		break;
}//end switch
$publms_action = (string) ob_get_clean();
?>
<div class="publms-enroll-card">
	<?php
	// Unmet prerequisites still show the price: what the course costs once they are done.
	?>
	<?php if ( '' !== $args['price'] && in_array( $publms_state, array( 'enroll', 'login', 'store', 'buy', 'paid', 'full', 'manual', 'closed', 'prerequisites' ), true ) ) : ?>
		<p class="publms-enroll-card__price">
			<?php echo esc_html( $args['price'] ); ?>
			<?php if ( '' !== (string) ( $args['price_regular'] ?? '' ) ) : ?>
				<del><?php echo esc_html( (string) $args['price_regular'] ); ?></del>
			<?php endif; ?>
		</p>
	<?php endif; ?>
	<div class="publms-enroll-card__action">
		<?php
		/**
		 * Filter the enroll card's action, e.g. to show a buy button for the "store" state.
		 *
		 * @since 0.3.0
		 * @param string               $html  Markup.
		 * @param string               $state State.
		 * @param array<string, mixed> $args  Data.
		 */
		echo wp_kses( apply_filters( 'publms_enroll_button_html', $publms_action, $publms_state, $args ), \PublicLMS\Frontend\Kses::html() );
		?>
	</div>
	<?php
	/**
	 * Fires after the enroll card's action, for other ways to get the course.
	 *
	 * @since 0.9.0
	 * @param array<string, mixed> $args Enroll card data.
	 */
	do_action( 'publms_enroll_card_after_action', $args );
	?>
	<?php if ( '' !== (string) ( $args['closes'] ?? '' ) ) : ?>
		<p class="publms-enroll__note"><?php echo esc_html( (string) $args['closes'] ); ?></p>
	<?php endif; ?>
	<?php if ( $args['includes'] ) : ?>
		<div class="publms-enroll-card__includes">
			<p class="publms-enroll-card__heading"><?php esc_html_e( 'This course includes', 'wpinterface-lms' ); ?></p>
			<ul>
				<?php if ( $publms_c['lessons'] > 0 ) : ?>
					<li><?php echo wp_kses( View::icon( 'play' ), \PublicLMS\Frontend\Kses::svg() ); ?><?php /* translators: %s: number of lessons. */ echo esc_html( sprintf( _n( '%s lesson', '%s lessons', $publms_c['lessons'], 'wpinterface-lms' ), number_format_i18n( $publms_c['lessons'] ) ) ); ?></li>
				<?php endif; ?>
				<?php if ( $publms_c['quizzes'] > 0 ) : ?>
					<li><?php echo wp_kses( View::icon( 'quiz' ), \PublicLMS\Frontend\Kses::svg() ); ?><?php /* translators: %s: number of quizzes. */ echo esc_html( sprintf( _n( '%s quiz', '%s quizzes', $publms_c['quizzes'], 'wpinterface-lms' ), number_format_i18n( $publms_c['quizzes'] ) ) ); ?></li>
				<?php endif; ?>
				<?php if ( $publms_c['assignments'] > 0 ) : ?>
					<li><?php echo wp_kses( View::icon( 'file' ), \PublicLMS\Frontend\Kses::svg() ); ?><?php /* translators: %s: number of assignments. */ echo esc_html( sprintf( _n( '%s assignment', '%s assignments', $publms_c['assignments'], 'wpinterface-lms' ), number_format_i18n( $publms_c['assignments'] ) ) ); ?></li>
				<?php endif; ?>
				<?php if ( $publms_c['minutes'] > 0 ) : ?>
					<li><?php echo wp_kses( View::icon( 'clock' ), \PublicLMS\Frontend\Kses::svg() ); ?><?php echo esc_html( View::duration( (int) $publms_c['minutes'] ) ); ?></li>
				<?php endif; ?>
				<?php if ( '' !== $args['level'] ) : ?>
					<li><?php echo wp_kses( View::icon( 'level' ), \PublicLMS\Frontend\Kses::svg() ); ?><?php echo esc_html( $args['level'] ); ?></li>
				<?php endif; ?>
				<?php if ( $args['gives_cert'] ) : ?>
					<li><?php echo wp_kses( View::icon( 'award' ), \PublicLMS\Frontend\Kses::svg() ); ?><?php esc_html_e( 'Certificate of completion', 'wpinterface-lms' ); ?></li>
				<?php endif; ?>
				<?php if ( '' !== (string) ( $args['access'] ?? '' ) ) : ?>
					<li><?php echo wp_kses( View::icon( 'clock' ), \PublicLMS\Frontend\Kses::svg() ); ?><?php echo esc_html( (string) $args['access'] ); ?></li>
				<?php endif; ?>
				<li><?php echo wp_kses( View::icon( 'device' ), \PublicLMS\Frontend\Kses::svg() ); ?><?php esc_html_e( 'Learn on any device, at your pace', 'wpinterface-lms' ); ?></li>
			</ul>
		</div>
	<?php endif; ?>
</div>
