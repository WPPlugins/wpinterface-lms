<?php
/**
 * LMS → Status.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Admin;

use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Features\Features;
use PublicLMS\Core\Logger;
use PublicLMS\Core\StatusReport;

defined( 'ABSPATH' ) || exit;

/**
 * The status checks, the feature report and the newest log entries, for administrators. Plain
 * PHP, so it works before assets are built and when JavaScript fails.
 */
final class StatusPage {

	public const SLUG = 'publms-status';

	/**
	 * Constructor.
	 *
	 * @param StatusReport $report   Status checks.
	 * @param Logger       $logger   Log.
	 * @param Features     $features Feature availability.
	 */
	public function __construct(
		private readonly StatusReport $report,
		private readonly Logger $logger,
		private readonly Features $features
	) {
	}

	/**
	 * Add the page to the menu.
	 *
	 * @param Menu $menu Menu.
	 */
	public function add_page( Menu $menu ): void {
		$menu->add_deferred(
			fn(): AdminPage => new AdminPage(
				self::SLUG,
				__( 'WPInterface LMS status', 'wpinterface-lms' ),
				__( 'Status', 'wpinterface-lms' ),
				Capabilities::MANAGE_LMS,
				90,
				array( $this, 'render' )
			)
		);
	}

	/**
	 * Page URL.
	 */
	public static function url(): string {
		return Menu::url( self::SLUG );
	}

	/**
	 * The page.
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_LMS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'wpinterface-lms' ), '', array( 'response' => 403 ) );
		}
		$labels = array(
			StatusReport::GOOD     => __( 'Good', 'wpinterface-lms' ),
			StatusReport::WARNING  => __( 'Needs attention', 'wpinterface-lms' ),
			StatusReport::CRITICAL => __( 'Problem', 'wpinterface-lms' ),
		);
		?>
		<div class="wrap publms-admin publms-status">
			<h1><?php esc_html_e( 'WPInterface LMS status', 'wpinterface-lms' ); ?></h1>

			<h2><?php esc_html_e( 'Checks', 'wpinterface-lms' ); ?></h2>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Check', 'wpinterface-lms' ); ?></th><th><?php esc_html_e( 'Status', 'wpinterface-lms' ); ?></th><th><?php esc_html_e( 'Details', 'wpinterface-lms' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $this->report->checks() as $check ) : ?>
					<tr>
						<td><?php echo esc_html( $check['label'] ); ?></td>
						<td><span class="publms-status-badge publms-status-badge--<?php echo esc_attr( $check['status'] ); ?>"><?php echo esc_html( $labels[ $check['status'] ] ?? $check['status'] ); ?></span></td>
						<td>
							<?php echo esc_html( $check['message'] ); ?>
							<?php if ( null !== $check['action'] ) : ?>
								<a href="<?php echo esc_url( $check['action']['url'] ); ?>"><?php echo esc_html( $check['action']['label'] ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Features', 'wpinterface-lms' ); ?></h2>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Feature', 'wpinterface-lms' ); ?></th><th><?php esc_html_e( 'Available', 'wpinterface-lms' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $this->features->report() as $id => $row ) : ?>
					<?php
					if ( $this->features->is_locked( $id ) ) {
						// The free edition lists only its own features.
						continue;
					}
					?>
					<tr>
						<td><code><?php echo esc_html( $id ); ?></code></td>
						<td><?php echo $row['available'] ? '&#10003;' : '&mdash;'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Log', 'wpinterface-lms' ); ?></h2>
			<?php $entries = $this->logger->recent( 50 ); ?>
			<?php if ( array() === $entries ) : ?>
				<p><?php esc_html_e( 'Nothing logged yet.', 'wpinterface-lms' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Time', 'wpinterface-lms' ); ?></th><th><?php esc_html_e( 'Level', 'wpinterface-lms' ); ?></th><th><?php esc_html_e( 'Message', 'wpinterface-lms' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $entries as $entry ) : ?>
						<tr>
							<td><?php echo esc_html( $entry['created_at'] ); ?></td>
							<td><?php echo esc_html( $entry['level'] ); ?></td>
							<td><?php echo esc_html( $entry['message'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
