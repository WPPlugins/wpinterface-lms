<?php
/**
 * Course facts: rating, students, length, level and last update.
 *
 * @package PublicLMS
 * @version 1.0.0
 *
 * @var array<string, mixed> $args Blocks::data_course_meta().
 */

use PublicLMS\Core\Terms;
use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms_c     = $args['counts'];
$publms_total = $publms_c['lessons'] + $publms_c['quizzes'] + $publms_c['assignments'];
?>
<dl class="publms-facts publms-facts--course">
	<?php if ( $args['rating']['count'] > 0 ) : ?>
		<div><dt><?php esc_html_e( 'Rating', 'wpinterface-lms' ); ?></dt><dd><?php echo wp_kses( View::stars( (float) $args['rating']['average'], (int) $args['rating']['count'] ), \PublicLMS\Frontend\Kses::html() ); ?></dd></div>
	<?php endif; ?>
	<div><dt><?php echo esc_html( Terms::label( Terms::STUDENT, Terms::PLURAL ) ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $args['students'] ) ); ?></dd></div>
	<div><dt><?php esc_html_e( 'Content', 'wpinterface-lms' ); ?></dt><dd>
		<?php
		$publms_parts = array();
		if ( $publms_c['lessons'] > 0 ) {
			/* translators: %s: number of lessons. */
			$publms_parts[] = sprintf( _n( '%s lesson', '%s lessons', $publms_c['lessons'], 'wpinterface-lms' ), number_format_i18n( $publms_c['lessons'] ) );
		}
		if ( $publms_c['quizzes'] > 0 ) {
			/* translators: %s: number of quizzes. */
			$publms_parts[] = sprintf( _n( '%s quiz', '%s quizzes', $publms_c['quizzes'], 'wpinterface-lms' ), number_format_i18n( $publms_c['quizzes'] ) );
		}
		if ( $publms_c['assignments'] > 0 ) {
			/* translators: %s: number of assignments. */
			$publms_parts[] = sprintf( _n( '%s assignment', '%s assignments', $publms_c['assignments'], 'wpinterface-lms' ), number_format_i18n( $publms_c['assignments'] ) );
		}
		echo esc_html( 0 === $publms_total ? __( 'Coming soon', 'wpinterface-lms' ) : wp_sprintf( '%l', $publms_parts ) );
		?>
	</dd></div>
	<?php if ( $publms_c['minutes'] > 0 ) : ?>
		<div><dt><?php esc_html_e( 'Length', 'wpinterface-lms' ); ?></dt><dd><?php echo esc_html( View::duration( (int) $publms_c['minutes'] ) ); ?></dd></div>
	<?php endif; ?>
	<?php if ( '' !== $args['level'] ) : ?>
		<div><dt><?php esc_html_e( 'Level', 'wpinterface-lms' ); ?></dt><dd><?php echo esc_html( $args['level'] ); ?></dd></div>
	<?php endif; ?>
	<div><dt><?php esc_html_e( 'Updated', 'wpinterface-lms' ); ?></dt><dd><?php echo esc_html( $args['updated'] ); ?></dd></div>
</dl>
