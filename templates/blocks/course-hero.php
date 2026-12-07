<?php
/**
 * The course page's header band: what the course is, who teaches it, how it is rated.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array<string, mixed> $args BlockData::data_course_hero().
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms_c = $args['counts'];
?>
<div class="publms-hero<?php echo '' === $args['media'] ? ' publms-hero--text' : ''; ?>">
	<div class="publms-hero__text">
		<?php if ( array() !== $args['categories'] ) : ?>
			<p class="publms-hero__crumbs">
				<?php
				$publms_links = array();
				foreach ( $args['categories'] as $publms_term ) {
					$publms_links[] = '<a href="' . esc_url( (string) get_term_link( $publms_term ) ) . '">' . esc_html( $publms_term->name ) . '</a>';
				}
				echo wp_kses( implode( ', ', $publms_links ), array( 'a' => array( 'href' => true ) ) );
				?>
			</p>
		<?php endif; ?>
		<h1 class="publms-hero__title"><?php echo esc_html( $args['title'] ); ?></h1>
		<?php if ( '' !== $args['excerpt'] ) : ?>
			<p class="publms-hero__summary"><?php echo esc_html( $args['excerpt'] ); ?></p>
		<?php endif; ?>
		<div class="publms-hero__byline">
			<?php if ( '' !== $args['avatar'] ) : ?>
				<img class="publms-avatar" src="<?php echo esc_url( $args['avatar'] ); ?>" alt="" width="40" height="40">
			<?php endif; ?>
			<span>
				<?php
				$publms_name = '' !== $args['profile'] ? '<a href="' . esc_url( $args['profile'] ) . '">' . esc_html( $args['author'] ) . '</a>' : esc_html( $args['author'] );
				/* translators: %s: instructor name. */
				echo wp_kses( sprintf( esc_html__( 'Taught by %s', 'wpinterface-lms' ), $publms_name ), array( 'a' => array( 'href' => true ) ) );
				?>
			</span>
		</div>
		<ul class="publms-hero__facts">
			<?php if ( $args['rating']['count'] > 0 ) : ?>
				<li class="publms-hero__rating">
					<strong><?php echo esc_html( number_format_i18n( (float) $args['rating']['average'], 1 ) ); ?></strong>
					<?php echo wp_kses( View::stars( (float) $args['rating']['average'], (int) $args['rating']['count'] ), \PublicLMS\Frontend\Kses::html() ); ?>
				</li>
			<?php endif; ?>
			<li>
				<?php
				/* translators: %s: number of students. */
				echo esc_html( sprintf( _n( '%s student', '%s students', (int) $args['students'], 'wpinterface-lms' ), number_format_i18n( (int) $args['students'] ) ) );
				?>
			</li>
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
			<?php if ( '' !== $args['level'] ) : ?>
				<li><?php echo esc_html( $args['level'] ); ?></li>
			<?php endif; ?>
			<li>
				<?php
				/* translators: %s: date. */
				echo esc_html( sprintf( __( 'Updated %s', 'wpinterface-lms' ), $args['updated'] ) );
				?>
			</li>
		</ul>
	</div>
	<?php if ( '' !== $args['media'] ) : ?>
		<figure class="publms-hero__media<?php echo $args['is_video'] ? ' is-video' : ''; ?>">
			<?php echo wp_kses( $args['media'], \PublicLMS\Frontend\Kses::media() ); ?>
		</figure>
	<?php endif; ?>
</div>
