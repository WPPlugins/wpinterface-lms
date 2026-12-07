<?php
/**
 * Course grid: the toolbar (count, active filters, sort, view) and the cards.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array<string, mixed> $args BlockData::data_course_grid().
 */

use PublicLMS\Frontend\BlockData;
use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms_f    = $args['filters'];
$publms_view = 'list' === $publms_f['view'] ? 'list' : 'grid';
?>
<?php if ( $args['toolbar'] ) : ?>
	<div class="publms-toolbar">
		<p class="publms-toolbar__count" role="status">
			<?php
			/* translators: %s: number of courses. */
			echo esc_html( sprintf( _n( '%s course', '%s courses', (int) $args['total'], 'wpinterface-lms' ), number_format_i18n( (int) $args['total'] ) ) );
			?>
		</p>
		<?php if ( array() !== $args['chips'] ) : ?>
			<ul class="publms-chips" aria-label="<?php esc_attr_e( 'Active filters', 'wpinterface-lms' ); ?>">
				<?php foreach ( $args['chips'] as $publms_chip ) : ?>
					<li>
						<a class="publms-chip" href="<?php echo esc_url( $publms_chip['url'] ); ?>">
							<?php echo esc_html( $publms_chip['label'] ); ?>
							<?php echo wp_kses( View::icon( 'close' ), \PublicLMS\Frontend\Kses::svg() ); ?>
							<span class="screen-reader-text"><?php esc_html_e( 'Remove this filter', 'wpinterface-lms' ); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<div class="publms-toolbar__end">
			<form method="get" action="
			<?php
			echo esc_url(
				BlockData::catalog_url(
					array(
						'sort' => 'date',
						'page' => 1,
					) + $publms_f
				)
			);
			?>
										" class="publms-toolbar__sort" data-publms-autosubmit>
				<?php
				// Keep every other filter when the sort changes.
				foreach ( $publms_f['category'] as $publms_slug ) {
					printf( '<input type="hidden" name="course_category[]" value="%s">', esc_attr( $publms_slug ) );
				}
				foreach ( $publms_f['level'] as $publms_slug ) {
					printf( '<input type="hidden" name="course_level[]" value="%s">', esc_attr( $publms_slug ) );
				}
				foreach ( array(
					'course_search' => $publms_f['search'],
					'course_rating' => $publms_f['rating'] ? (string) $publms_f['rating'] : '',
					'course_view'   => 'list' === $publms_view ? 'list' : '',
				) as $publms_name => $publms_value ) {
					if ( '' !== $publms_value ) {
						printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( $publms_name ), esc_attr( $publms_value ) );
					}
				}
				?>
				<label>
					<span class="publms-toolbar__label"><?php esc_html_e( 'Sort by', 'wpinterface-lms' ); ?></span>
					<select class="publms-input" name="course_sort">
						<?php foreach ( $args['sorts'] as $publms_key => $publms_label ) : ?>
							<option value="<?php echo esc_attr( $publms_key ); ?>" <?php selected( $publms_f['sort'], $publms_key ); ?>><?php echo esc_html( $publms_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<button type="submit" class="publms-button" data-publms-apply><?php esc_html_e( 'Sort', 'wpinterface-lms' ); ?></button>
			</form>
			<div class="publms-view-switch" role="group" aria-label="<?php esc_attr_e( 'Show courses as', 'wpinterface-lms' ); ?>">
				<a href="<?php echo esc_url( BlockData::catalog_url( array( 'view' => 'grid' ) + $publms_f ) ); ?>" <?php echo 'grid' === $publms_view ? 'aria-current="true"' : ''; ?>>
					<?php echo wp_kses( View::icon( 'grid' ), \PublicLMS\Frontend\Kses::svg() ); ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Grid', 'wpinterface-lms' ); ?></span>
				</a>
				<a href="<?php echo esc_url( BlockData::catalog_url( array( 'view' => 'list' ) + $publms_f ) ); ?>" <?php echo 'list' === $publms_view ? 'aria-current="true"' : ''; ?>>
					<?php echo wp_kses( View::icon( 'list' ), \PublicLMS\Frontend\Kses::svg() ); ?>
					<span class="screen-reader-text"><?php esc_html_e( 'List', 'wpinterface-lms' ); ?></span>
				</a>
			</div>
		</div>
	</div>
<?php endif; ?>

<?php if ( array() === $args['cards'] ) : ?>
	<div class="publms-empty-state">
		<?php echo wp_kses( View::icon( 'book' ), \PublicLMS\Frontend\Kses::svg() ); ?>
		<p>
			<?php
			echo esc_html( array() !== $args['chips'] ? __( 'No courses match these filters. Remove a filter to see more.', 'wpinterface-lms' ) : __( 'No courses are published yet.', 'wpinterface-lms' ) );
			?>
		</p>
	</div>
	<?php
	return;
endif;
?>
<ul class="publms-grid publms-grid--<?php echo esc_attr( $publms_view ); ?>">
	<?php foreach ( $args['cards'] as $publms_card ) : ?>
		<li>
			<?php
			View::part(
				'blocks/course-card',
				array(
					'card'   => $publms_card,
					'layout' => $publms_view,
				)
			);
			?>
		</li>
	<?php endforeach; ?>
</ul>
<?php
if ( $args['pages'] > 1 ) {
	$publms_links = array();
	for ( $publms_p = 1; $publms_p <= (int) $args['pages']; $publms_p++ ) {
		$publms_links[ $publms_p ] = BlockData::catalog_url( array( 'page' => $publms_p ) + $publms_f );
	}
	View::part(
		'blocks/pagination',
		array(
			'page'  => (int) $args['page'],
			'links' => $publms_links,
		)
	);
}
