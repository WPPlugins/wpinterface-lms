<?php
/**
 * Course curriculum: sections with their progress, items with what the viewer can open.
 *
 * @package PublicLMS
 * @version 1.0.0
 *
 * @var array<string, mixed> $args BlockData::data_course_curriculum().
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms_total = 0;
foreach ( $args['sections'] as $publms_section ) {
	$publms_total += count( $publms_section['items'] );
}
$publms_open_index = 0;
foreach ( $args['sections'] as $publms_index => $publms_section ) {
	foreach ( $publms_section['items'] as $publms_item ) {
		if ( $args['summary']['next'] === $publms_item['id'] ) {
			$publms_open_index = $publms_index;
		}
	}
}
?>
<div class="publms-curriculum__head">
	<h2 class="publms-block__title"><?php esc_html_e( 'Course content', 'wpinterface-lms' ); ?></h2>
	<p class="publms-curriculum__summary">
		<?php
		$publms_parts = array(
			/* translators: %s: number of sections. */
			sprintf( _n( '%s section', '%s sections', count( $args['sections'] ), 'wpinterface-lms' ), number_format_i18n( count( $args['sections'] ) ) ),
			/* translators: %s: number of items. */
			sprintf( _n( '%s item', '%s items', $publms_total, 'wpinterface-lms' ), number_format_i18n( $publms_total ) ),
		);
		if ( $args['minutes'] > 0 ) {
			$publms_parts[] = View::duration( (int) $args['minutes'] );
		}
		echo esc_html( implode( ', ', $publms_parts ) );
		?>
	</p>
</div>
<div class="publms-curriculum">
	<?php foreach ( $args['sections'] as $publms_index => $publms_section ) : ?>
		<?php $publms_count = count( $publms_section['items'] ); ?>
		<details class="publms-curriculum__section" <?php echo $publms_index === $publms_open_index ? 'open' : ''; ?>>
			<summary class="publms-curriculum__section-title">
				<span class="publms-curriculum__section-name"><?php echo esc_html( $publms_section['title'] ); ?></span>
				<span class="publms-curriculum__count">
					<?php
					if ( $args['enrolled'] ) {
						/* translators: 1: items done, 2: items in the section. */
						echo esc_html( sprintf( __( '%1$s of %2$s done', 'wpinterface-lms' ), number_format_i18n( (int) $publms_section['done'] ), number_format_i18n( $publms_count ) ) );
					} else {
						/* translators: %s: number of items. */
						echo esc_html( sprintf( _n( '%s item', '%s items', $publms_count, 'wpinterface-lms' ), number_format_i18n( $publms_count ) ) );
					}
					?>
				</span>
			</summary>
			<ol class="publms-curriculum__items">
				<?php foreach ( $publms_section['items'] as $publms_item ) : ?>
					<?php
					$publms_icon = 'completed' === $publms_item['status'] ? 'check' : ( ! $publms_item['open'] ? 'lock' : ( 'quiz' === $publms_item['type'] ? 'quiz' : ( 'assignment' === $publms_item['type'] ? 'file' : 'play' ) ) );
					$publms_cls  = array( 'publms-curriculum__item', 'is-' . $publms_item['type'] );
					if ( 'completed' === $publms_item['status'] ) {
						$publms_cls[] = 'is-done';
					}
					if ( ! $publms_item['open'] ) {
						$publms_cls[] = 'is-locked';
					}
					if ( $args['summary']['next'] === $publms_item['id'] && $args['enrolled'] ) {
						$publms_cls[] = 'is-next';
					}
					?>
					<li class="<?php echo esc_attr( implode( ' ', $publms_cls ) ); ?>">
						<span class="publms-curriculum__icon"><?php echo wp_kses( View::icon( $publms_icon ), \PublicLMS\Frontend\Kses::svg() ); ?></span>
						<?php if ( $publms_item['open'] ) : ?>
							<a class="publms-curriculum__link" href="<?php echo esc_url( $publms_item['url'] ); ?>"><?php echo esc_html( $publms_item['title'] ); ?></a>
						<?php else : ?>
							<span class="publms-curriculum__link"><?php echo esc_html( $publms_item['title'] ); ?></span>
						<?php endif; ?>
						<span class="publms-curriculum__type">
							<?php if ( $publms_item['preview'] && ! $args['enrolled'] ) : ?>
								<span class="publms-pill"><?php esc_html_e( 'Free preview', 'wpinterface-lms' ); ?></span>
							<?php endif; ?>
							<?php
							echo esc_html( View::type_label( $publms_item['type'] ) );
							if ( (int) ( $publms_item['minutes'] ?? 0 ) > 0 ) {
								/* translators: %d: minutes. */
								echo esc_html( ' · ' . sprintf( _n( '%d min', '%d min', (int) $publms_item['minutes'], 'wpinterface-lms' ), (int) $publms_item['minutes'] ) );
							}
							if ( 'completed' === $publms_item['status'] ) {
								echo '<span class="screen-reader-text">, ' . esc_html__( 'completed', 'wpinterface-lms' ) . '</span>';
							}
							?>
						</span>
					</li>
				<?php endforeach; ?>
			</ol>
		</details>
	<?php endforeach; ?>
</div>
