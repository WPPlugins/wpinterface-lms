<?php
/**
 * The course outline beside the content: one route line with a station per item.
 *
 * @package PublicLMS
 * @version 0.6.0
 *
 * @var array<string, mixed> $args { learning: the learning area context }
 */

use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms   = $args['learning'];
$publms_n = 0;
?>
<nav id="publms-outline" class="publms-learn__outline" aria-label="<?php esc_attr_e( 'Course outline', 'wpinterface-lms' ); ?>">
	<div class="publms-learn__outline-head">
		<p class="publms-learn__outline-title"><?php esc_html_e( 'Course outline', 'wpinterface-lms' ); ?></p>
		<button type="button" class="publms-learn__icon-button publms-learn__outline-close" data-wp-on--click="actions.toggleOutline" hidden data-wp-bind--hidden="!state.enhanced">
			<?php echo wp_kses( View::icon( 'close' ), \PublicLMS\Frontend\Kses::svg() ); ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Close the outline', 'wpinterface-lms' ); ?></span>
		</button>
	</div>
	<?php foreach ( $publms['sections'] as $publms_section ) : ?>
		<section class="publms-route__section">
			<?php
			$publms_done_here = count( array_filter( $publms_section['items'], static fn( array $row ): bool => 'completed' === $row['status'] ) );
			?>
			<h2 class="publms-route__section-title">
				<span><?php echo esc_html( $publms_section['title'] ); ?></span>
				<?php if ( null !== $publms['enrollment'] ) : ?>
					<span class="publms-route__section-count">
						<?php
						/* translators: 1: items done, 2: items in the section. */
						echo esc_html( sprintf( __( '%1$s/%2$s', 'wpinterface-lms' ), number_format_i18n( $publms_done_here ), number_format_i18n( count( $publms_section['items'] ) ) ) );
						?>
					</span>
				<?php endif; ?>
			</h2>
			<ol class="publms-route">
				<?php
				foreach ( $publms_section['items'] as $publms_row ) :
					++$publms_n;
					$publms_open    = ! ( $publms_row['locked'] ?? ! ( $publms['is_staff'] || $publms_row['preview'] ) );
					$publms_classes = array( 'publms-route__stop', 'is-' . $publms_row['type'] );
					if ( 'completed' === $publms_row['status'] ) {
						$publms_classes[] = 'is-done';
					}
					if ( $publms_row['current'] ) {
						$publms_classes[] = 'is-current';
					}
					if ( ! $publms_open ) {
						$publms_classes[] = 'is-locked';
					}
					?>
					<li
						class="<?php echo esc_attr( implode( ' ', $publms_classes ) ); ?>"
						data-wp-context='
						<?php
						echo esc_attr(
							(string) wp_json_encode(
								array(
									'id'   => $publms_row['id'],
									'done' => 'completed' === $publms_row['status'],
								)
							)
						);
						?>
											'
						data-wp-class--is-done="context.done"
						data-wp-watch="callbacks.syncDone"
					>
						<span class="publms-route__station" aria-hidden="true">
							<?php
							if ( ! $publms_open ) {
								echo wp_kses( View::icon( 'lock' ), \PublicLMS\Frontend\Kses::svg() );
							} else {
								echo wp_kses( View::icon( 'check' ), \PublicLMS\Frontend\Kses::svg() );
							}
							?>
						</span>
						<?php if ( $publms_open ) : ?>
							<a class="publms-route__link" href="<?php echo esc_url( $publms_row['url'] ); ?>"<?php echo $publms_row['current'] ? ' aria-current="page"' : ''; ?>>
						<?php else : ?>
							<span class="publms-route__link">
						<?php endif; ?>
							<span class="publms-route__title"><?php echo esc_html( $publms_row['title'] ); ?></span>
							<span class="publms-route__meta">
								<?php
								echo esc_html( View::type_label( $publms_row['type'] ) );
								if ( $publms_row['draft'] ) {
									echo ' · ' . esc_html__( 'Draft', 'wpinterface-lms' );
								} elseif ( $publms_row['preview'] && null === $publms['enrollment'] ) {
									echo ' · ' . esc_html__( 'Free preview', 'wpinterface-lms' );
								} elseif ( '' !== ( $publms_row['note'] ?? '' ) ) {
									echo ' · ' . esc_html( $publms_row['note'] );
								} elseif ( ! $publms_open ) {
									echo '<span class="screen-reader-text">, ' . esc_html__( 'locked', 'wpinterface-lms' ) . '</span>';
								}
								?>
								<span class="screen-reader-text" data-wp-bind--hidden="!context.done"<?php echo 'completed' === $publms_row['status'] ? '' : ' hidden'; ?>><?php esc_html_e( ', completed', 'wpinterface-lms' ); ?></span>
							</span>
						<?php echo $publms_open ? '</a>' : '</span>'; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
	<?php endforeach; ?>
</nav>
