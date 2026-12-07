<?php
/**
 * A public profile.
 *
 * @package PublicLMS
 * @version 1.0.0
 *
 * @var array<string, mixed> $args BlockData::data_profile().
 */

use PublicLMS\Core\Terms;
use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms_user  = $args['user'];
$publms_stats = $args['stats'];
?>
<header class="publms-profile-hero">
	<img class="publms-profile-hero__avatar" src="<?php echo esc_url( $args['avatar'] ); ?>" alt="" width="128" height="128">
	<div class="publms-profile-hero__text">
		<p class="publms-profile-hero__role"><?php echo esc_html( $args['teaches'] ? Terms::label( Terms::INSTRUCTOR, Terms::SINGULAR ) : Terms::label( Terms::STUDENT, Terms::SINGULAR ) ); ?></p>
		<h1 class="publms-profile-hero__name"><?php echo esc_html( $publms_user->display_name ); ?></h1>
		<?php if ( '' !== $args['bio'] ) : ?>
			<div class="publms-profile-hero__bio"><?php echo wp_kses_post( wpautop( $args['bio'] ) ); ?></div>
		<?php endif; ?>
		<ul class="publms-hero__facts">
			<?php if ( $args['teaches'] ) : ?>
				<li>
					<?php
					/* translators: %s: number of courses. */
					echo esc_html( sprintf( _n( '%s course', '%s courses', (int) $publms_stats['courses'], 'wpinterface-lms' ), number_format_i18n( (int) $publms_stats['courses'] ) ) );
					?>
				</li>
				<li>
					<?php
					/* translators: %s: number of students. */
					echo esc_html( sprintf( _n( '%s student', '%s students', (int) $publms_stats['students'], 'wpinterface-lms' ), number_format_i18n( (int) $publms_stats['students'] ) ) );
					?>
				</li>
				<?php if ( null !== $publms_stats['rating'] ) : ?>
					<li class="publms-hero__rating"><strong><?php echo esc_html( number_format_i18n( (float) $publms_stats['rating'], 1 ) ); ?></strong> <?php echo wp_kses( View::stars( (float) $publms_stats['rating'] ), \PublicLMS\Frontend\Kses::html() ); ?></li>
				<?php endif; ?>
			<?php endif; ?>
			<li>
				<?php
				/* translators: %s: date. */
				echo esc_html( sprintf( __( 'Member since %s', 'wpinterface-lms' ), $args['since'] ) );
				?>
			</li>
			<?php if ( '' !== $args['website'] ) : ?>
				<li><a href="<?php echo esc_url( $args['website'] ); ?>" rel="nofollow ugc"><?php echo esc_html( (string) wp_parse_url( $args['website'], PHP_URL_HOST ) ); ?></a></li>
			<?php endif; ?>
		</ul>
	</div>
</header>

<?php if ( array() !== $args['courses'] ) : ?>
	<section class="publms-profile-section" aria-labelledby="publms-profile-courses">
		<h2 id="publms-profile-courses" class="publms-block__title">
			<?php
			/* translators: %s: person's name. */
			echo esc_html( sprintf( __( 'Courses by %s', 'wpinterface-lms' ), $publms_user->display_name ) );
			?>
		</h2>
		<ul class="publms-grid publms-grid--grid">
			<?php foreach ( $args['courses'] as $publms_card ) : ?>
				<li><?php View::part( 'blocks/course-card', array( 'card' => $publms_card ) ); ?></li>
			<?php endforeach; ?>
		</ul>
	</section>
<?php endif; ?>

<?php if ( array() !== $args['completed'] ) : ?>
	<section class="publms-profile-section" aria-labelledby="publms-profile-completed">
		<h2 id="publms-profile-completed" class="publms-block__title"><?php esc_html_e( 'Completed courses', 'wpinterface-lms' ); ?></h2>
		<ul class="publms-grid publms-grid--grid">
			<?php foreach ( $args['completed'] as $publms_card ) : ?>
				<li><?php View::part( 'blocks/course-card', array( 'card' => $publms_card ) ); ?></li>
			<?php endforeach; ?>
		</ul>
	</section>
<?php endif; ?>

<?php if ( array() !== $args['certificates'] ) : ?>
	<section class="publms-profile-section" aria-labelledby="publms-profile-certificates">
		<h2 id="publms-profile-certificates" class="publms-block__title"><?php esc_html_e( 'Certificates', 'wpinterface-lms' ); ?></h2>
		<ul class="publms-cert-grid">
			<?php foreach ( $args['certificates'] as $publms_cert ) : ?>
				<li class="publms-cert-tile">
					<?php echo wp_kses( View::icon( 'award' ), \PublicLMS\Frontend\Kses::svg() ); ?>
					<h3><a href="<?php echo esc_url( $publms_cert['url'] ); ?>"><?php echo esc_html( $publms_cert['course'] ); ?></a></h3>
					<p class="publms-muted"><?php echo esc_html( View::date( $publms_cert['issued_at'] ) ); ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
<?php endif; ?>
