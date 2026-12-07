<?php
/**
 * The catalogue's filter panel. A plain GET form: it works without JavaScript and keeps pages
 * cacheable; the front-end script applies a filter as soon as it changes.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array<string, mixed> $args BlockData::data_course_filters().
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms_f = $args['filters'];
?>
<details class="publms-filters" open data-publms-filters>
	<summary class="publms-filters__toggle">
		<?php echo wp_kses( View::icon( 'filter' ), \PublicLMS\Frontend\Kses::svg() ); ?>
		<?php esc_html_e( 'Filters', 'wpinterface-lms' ); ?>
	</summary>
	<form class="publms-filters__form" method="get" action="<?php echo esc_url( $args['action'] ); ?>" role="search" data-publms-autosubmit>
		<label class="publms-field">
			<span class="publms-field__label"><?php esc_html_e( 'Search', 'wpinterface-lms' ); ?></span>
			<input type="search" class="publms-input" name="course_search" value="<?php echo esc_attr( $publms_f['search'] ); ?>" placeholder="<?php esc_attr_e( 'Course title or topic', 'wpinterface-lms' ); ?>">
		</label>

		<?php if ( array() !== $args['categories'] ) : ?>
			<fieldset class="publms-filters__group">
				<legend><?php esc_html_e( 'Category', 'wpinterface-lms' ); ?></legend>
				<?php foreach ( $args['categories'] as $publms_term ) : ?>
					<label class="publms-check">
						<input type="checkbox" name="course_category[]" value="<?php echo esc_attr( $publms_term->slug ); ?>" <?php checked( in_array( $publms_term->slug, $publms_f['category'], true ) ); ?>>
						<span><?php echo esc_html( $publms_term->name ); ?></span>
						<span class="publms-check__count"><?php echo esc_html( number_format_i18n( (int) $publms_term->count ) ); ?></span>
					</label>
				<?php endforeach; ?>
			</fieldset>
		<?php endif; ?>

		<?php if ( array() !== $args['levels'] ) : ?>
			<fieldset class="publms-filters__group">
				<legend><?php esc_html_e( 'Level', 'wpinterface-lms' ); ?></legend>
				<?php foreach ( $args['levels'] as $publms_term ) : ?>
					<label class="publms-check">
						<input type="checkbox" name="course_level[]" value="<?php echo esc_attr( $publms_term->slug ); ?>" <?php checked( in_array( $publms_term->slug, $publms_f['level'], true ) ); ?>>
						<span><?php echo esc_html( $publms_term->name ); ?></span>
						<span class="publms-check__count"><?php echo esc_html( number_format_i18n( (int) $publms_term->count ) ); ?></span>
					</label>
				<?php endforeach; ?>
			</fieldset>
		<?php endif; ?>

		<fieldset class="publms-filters__group">
			<legend><?php esc_html_e( 'Rating', 'wpinterface-lms' ); ?></legend>
			<?php foreach ( array( 0, 4, 3, 2 ) as $publms_stars ) : ?>
				<label class="publms-check">
					<input type="radio" name="course_rating" value="<?php echo esc_attr( (string) $publms_stars ); ?>" <?php checked( $publms_f['rating'], $publms_stars ); ?>>
					<?php if ( 0 === $publms_stars ) : ?>
						<span><?php esc_html_e( 'Any rating', 'wpinterface-lms' ); ?></span>
					<?php else : ?>
						<span><?php echo wp_kses( View::stars( (float) $publms_stars ), \PublicLMS\Frontend\Kses::html() ); ?> <?php esc_html_e( 'and up', 'wpinterface-lms' ); ?></span>
					<?php endif; ?>
				</label>
			<?php endforeach; ?>
		</fieldset>

		<input type="hidden" name="course_sort" value="<?php echo esc_attr( $publms_f['sort'] ); ?>">
		<input type="hidden" name="course_view" value="<?php echo esc_attr( $publms_f['view'] ); ?>">
		<div class="publms-filters__actions">
			<button type="submit" class="publms-button publms-button--primary" data-publms-apply><?php esc_html_e( 'Show courses', 'wpinterface-lms' ); ?></button>
			<?php if ( $args['active'] ) : ?>
				<a class="publms-button publms-button--quiet" href="<?php echo esc_url( $args['clear'] ); ?>"><?php esc_html_e( 'Clear all', 'wpinterface-lms' ); ?></a>
			<?php endif; ?>
		</div>
	</form>
</details>
