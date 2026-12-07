<?php
/**
 * The people who teach the course.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array<string, mixed> $args BlockData::data_course_instructors().
 */

defined( 'ABSPATH' ) || exit;
?>
<h2 class="publms-block__title"><?php echo esc_html( _n( 'Your instructor', 'Your instructors', count( $args['people'] ), 'wpinterface-lms' ) ); ?></h2>
<ul class="publms-people">
	<?php foreach ( $args['people'] as $publms_person ) : ?>
		<li class="publms-person">
			<img class="publms-avatar publms-avatar--large" src="<?php echo esc_url( $publms_person['avatar'] ); ?>" alt="" width="80" height="80" loading="lazy">
			<div>
				<p class="publms-person__name">
					<?php if ( '' !== $publms_person['profile'] ) : ?>
						<a href="<?php echo esc_url( $publms_person['profile'] ); ?>"><?php echo esc_html( $publms_person['name'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $publms_person['name'] ); ?>
					<?php endif; ?>
				</p>
				<p class="publms-person__meta">
					<?php
					/* translators: %s: number of courses. */
					echo esc_html( sprintf( _n( '%s course', '%s courses', (int) $publms_person['courses'], 'wpinterface-lms' ), number_format_i18n( (int) $publms_person['courses'] ) ) );
					?>
				</p>
				<?php if ( '' !== $publms_person['bio'] ) : ?>
					<div class="publms-person__bio"><?php echo wp_kses_post( wpautop( $publms_person['bio'] ) ); ?></div>
				<?php endif; ?>
			</div>
		</li>
	<?php endforeach; ?>
</ul>
