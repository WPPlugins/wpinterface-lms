<?php
/**
 * One course: in the catalogue (grid or list) and on the dashboard.
 *
 * @package PublicLMS
 * @version 1.0.0
 *
 * @var array<string, mixed> $args { card: BlockData::card(), layout: grid or list, heading: level }
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms_card   = $args['card'];
$publms_tag    = 'h' . max( 2, min( 6, (int) ( $args['heading'] ?? 3 ) ) );
$publms_e      = $publms_card['enrollment'];
$publms_active = null !== $publms_e && $publms_e->grants_access();
$publms_done   = null !== $publms_e && 'completed' === $publms_e->status;
$publms_c      = $publms_card['counts'];
?>
<article class="publms-card publms-card--<?php echo esc_attr( 'list' === ( $args['layout'] ?? 'grid' ) ? 'list' : 'grid' ); ?>">
	<div class="publms-card__media">
		<?php
		if ( '' !== $publms_card['image'] ) {
			echo wp_kses( $publms_card['image'], \PublicLMS\Frontend\Kses::media() );
		} else {
			// A tile from the course's initials, so cards without a picture still line up.
			printf( '<span class="publms-card__placeholder" aria-hidden="true">%s</span>', esc_html( mb_strtoupper( mb_substr( wp_strip_all_tags( $publms_card['title'] ), 0, 1 ) ) ) );
		}
		?>
		<?php if ( $publms_done ) : ?>
			<span class="publms-badge publms-badge--done"><?php esc_html_e( 'Completed', 'wpinterface-lms' ); ?></span>
		<?php elseif ( $publms_active ) : ?>
			<span class="publms-badge"><?php esc_html_e( 'Enrolled', 'wpinterface-lms' ); ?></span>
		<?php elseif ( ! empty( $publms_card['soon'] ) ) : ?>
			<span class="publms-badge publms-badge--soon"><?php esc_html_e( 'Coming soon', 'wpinterface-lms' ); ?></span>
		<?php elseif ( $publms_card['free'] ) : ?>
			<span class="publms-badge"><?php esc_html_e( 'Free', 'wpinterface-lms' ); ?></span>
		<?php elseif ( '' !== (string) ( $publms_card['price'] ?? '' ) ) : ?>
			<span class="publms-badge publms-badge--price"><?php echo esc_html( (string) $publms_card['price'] ); ?></span>
		<?php endif; ?>
	</div>
	<div class="publms-card__body">
		<?php if ( '' !== $publms_card['category'] || '' !== $publms_card['level'] ) : ?>
			<p class="publms-card__eyebrow">
				<?php echo esc_html( implode( ', ', array_filter( array( $publms_card['category'], $publms_card['level'] ) ) ) ); ?>
			</p>
		<?php endif; ?>
		<<?php echo esc_html( $publms_tag ); ?> class="publms-card__title">
			<a href="<?php echo esc_url( $publms_card['url'] ); ?>"><?php echo esc_html( $publms_card['title'] ); ?></a>
		</<?php echo esc_html( $publms_tag ); ?>>
		<?php if ( '' !== $publms_card['excerpt'] ) : ?>
			<p class="publms-card__excerpt"><?php echo esc_html( $publms_card['excerpt'] ); ?></p>
		<?php endif; ?>
		<p class="publms-card__byline">
			<?php if ( '' !== $publms_card['avatar'] ) : ?>
				<img class="publms-avatar publms-avatar--small" src="<?php echo esc_url( $publms_card['avatar'] ); ?>" alt="" width="24" height="24" loading="lazy">
			<?php endif; ?>
			<span><?php echo esc_html( $publms_card['author'] ); ?></span>
		</p>
		<div class="publms-card__footer">
			<?php if ( $publms_active || $publms_done ) : ?>
				<div class="publms-card__progress">
					<span class="publms-meter" aria-hidden="true"><span class="publms-meter__fill" style="--publms-fill:<?php echo esc_attr( (string) $publms_e->progress ); ?>%"></span></span>
					<span class="publms-card__progress-text">
						<?php
						/* translators: %s: percentage. */
						echo esc_html( $publms_done ? __( '100% complete', 'wpinterface-lms' ) : sprintf( __( '%s%% complete', 'wpinterface-lms' ), number_format_i18n( $publms_e->progress ) ) );
						?>
					</span>
				</div>
				<?php if ( '' !== $publms_card['resume'] ) : ?>
					<a class="publms-button publms-button--primary publms-card__action" href="<?php echo esc_url( $publms_card['resume'] ); ?>">
						<?php echo $publms_done ? esc_html__( 'Revisit', 'wpinterface-lms' ) : ( $publms_e->progress > 0 ? esc_html__( 'Continue', 'wpinterface-lms' ) : esc_html__( 'Start', 'wpinterface-lms' ) ); ?>
					</a>
				<?php endif; ?>
			<?php else : ?>
				<ul class="publms-card__facts">
					<?php if ( $publms_card['rating']['count'] > 0 ) : ?>
						<li class="publms-card__rating"><strong><?php echo esc_html( number_format_i18n( (float) $publms_card['rating']['average'], 1 ) ); ?></strong> <?php echo wp_kses( View::stars( (float) $publms_card['rating']['average'] ), \PublicLMS\Frontend\Kses::html() ); ?> <span class="publms-muted">(<?php echo esc_html( number_format_i18n( (int) $publms_card['rating']['count'] ) ); ?>)</span></li>
					<?php endif; ?>
					<?php if ( $publms_c['items'] > 0 ) : ?>
						<li>
							<?php
							/* translators: %s: number of lessons, quizzes and assignments. */
							echo esc_html( sprintf( _n( '%s item', '%s items', $publms_c['items'], 'wpinterface-lms' ), number_format_i18n( $publms_c['items'] ) ) );
							?>
						</li>
					<?php endif; ?>
					<?php if ( $publms_c['minutes'] > 0 ) : ?>
						<li><?php echo esc_html( View::duration( (int) $publms_c['minutes'] ) ); ?></li>
					<?php endif; ?>
					<?php if ( $publms_card['students'] > 0 ) : ?>
						<li>
							<?php
							/* translators: %s: number of students. */
							echo esc_html( sprintf( _n( '%s student', '%s students', (int) $publms_card['students'], 'wpinterface-lms' ), number_format_i18n( (int) $publms_card['students'] ) ) );
							?>
						</li>
					<?php endif; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>
</article>
