<?php
/**
 * Page links for the catalogue.
 *
 * @package PublicLMS
 * @version 0.3.0
 *
 * @var array<string, mixed> $args { page: current page, links: page number => URL }
 */

defined( 'ABSPATH' ) || exit;

$publms_page  = (int) $args['page'];
$publms_links = (array) $args['links'];
$publms_last  = (int) max( array_keys( $publms_links ) );
?>
<nav class="publms-pagination" aria-label="<?php esc_attr_e( 'Pages of courses', 'wpinterface-lms' ); ?>">
	<ul>
		<?php if ( $publms_page > 1 ) : ?>
			<li><a href="<?php echo esc_url( $publms_links[ $publms_page - 1 ] ); ?>" rel="prev"><?php esc_html_e( 'Previous', 'wpinterface-lms' ); ?></a></li>
		<?php endif; ?>
		<?php foreach ( $publms_links as $publms_n => $publms_url ) : ?>
			<?php
			// Show the first, last and nearby pages; collapse the rest.
			if ( $publms_n > 1 && $publms_n < $publms_last && abs( $publms_n - $publms_page ) > 2 ) {
				if ( abs( $publms_n - $publms_page ) === 3 ) {
					echo '<li aria-hidden="true"><span>…</span></li>';
				}
				continue;
			}
			?>
			<li>
				<?php if ( $publms_n === $publms_page ) : ?>
					<span class="current" aria-current="page"><?php echo esc_html( number_format_i18n( $publms_n ) ); ?></span>
				<?php else : ?>
					<a href="<?php echo esc_url( $publms_url ); ?>"><?php echo esc_html( number_format_i18n( $publms_n ) ); ?></a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
		<?php if ( $publms_page < $publms_last ) : ?>
			<li><a href="<?php echo esc_url( $publms_links[ $publms_page + 1 ] ); ?>" rel="next"><?php esc_html_e( 'Next', 'wpinterface-lms' ); ?></a></li>
		<?php endif; ?>
	</ul>
</nav>
