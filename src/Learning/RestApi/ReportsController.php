<?php
/**
 * Sales and enrollment overview.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\RestApi;

use PublicLMS\Commerce\Store;
use PublicLMS\Core\Capabilities;
use PublicLMS\Core\Install\Schema;
use PublicLMS\Plugin;
use PublicLMS\RestApi\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * GET /reports/overview?days=30 for people who manage courses (plan G5's free part): net sales
 * per day (charges minus refunds, from the transactions table), paid orders, new enrollments and
 * completions per day, each with the previous period for comparison, and the top courses.
 * Days are the site's days.
 */
final class ReportsController extends RestController {

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/reports/overview',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'overview' ),
				'permission_callback' => self::requires( Capabilities::VIEW_REPORTS ),
				'args'                => array(
					'days' => array(
						'type'    => 'integer',
						'default' => 30,
						'enum'    => array( 7, 30, 90, 365 ),
					),
				),
			)
		);
	}

	/**
	 * GET /reports/overview.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function overview( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;
		$days   = (int) $request['days'];
		$offset = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
		$today  = new \DateTimeImmutable( 'today', wp_timezone() );
		$start  = $today->modify( '-' . ( $days - 1 ) . ' days' );
		$prev   = $start->modify( '-' . $days . ' days' );
		$from   = $start->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$before = $prev->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; reports.
		// Money in the store currency only: sales in other currencies (Pro price zones) are not added in.
		$plugin      = \PublicLMS\Plugin::instance();
		$currency    = null !== $plugin && $plugin->container()->has( Store::class ) ? $plugin->container()->get( Store::class )->currency() : '';
		$sales       = $wpdb->get_results( $wpdb->prepare( "SELECT DATE( DATE_ADD( t.created_at, INTERVAL %d SECOND ) ) AS day, SUM( CASE WHEN t.type = 'refund' THEN -t.amount ELSE t.amount END ) AS value FROM %i t INNER JOIN %i o ON o.id = t.order_id WHERE t.created_at >= %s AND ( %s = '' OR o.currency = %s ) GROUP BY day", $offset, Schema::table( 'transactions' ), Schema::table( 'orders' ), $from, $currency, $currency ), ARRAY_A );
		$orders      = $wpdb->get_results( $wpdb->prepare( 'SELECT DATE( DATE_ADD( paid_at, INTERVAL %d SECOND ) ) AS day, COUNT(*) AS value FROM %i WHERE paid_at >= %s GROUP BY day', $offset, Schema::table( 'orders' ), $from ), ARRAY_A );
		$enrolled    = $wpdb->get_results( $wpdb->prepare( 'SELECT DATE( DATE_ADD( enrolled_at, INTERVAL %d SECOND ) ) AS day, COUNT(*) AS value FROM %i WHERE enrolled_at >= %s GROUP BY day', $offset, Schema::table( 'enrollments' ), $from ), ARRAY_A );
		$completed   = $wpdb->get_results( $wpdb->prepare( 'SELECT DATE( DATE_ADD( completed_at, INTERVAL %d SECOND ) ) AS day, COUNT(*) AS value FROM %i WHERE completed_at >= %s GROUP BY day', $offset, Schema::table( 'enrollments' ), $from ), ARRAY_A );
		$prev_totals = array(
			'sales'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE( SUM( CASE WHEN t.type = 'refund' THEN -t.amount ELSE t.amount END ), 0 ) FROM %i t INNER JOIN %i o ON o.id = t.order_id WHERE t.created_at >= %s AND t.created_at < %s AND ( %s = '' OR o.currency = %s )", Schema::table( 'transactions' ), Schema::table( 'orders' ), $before, $from, $currency, $currency ) ),
			'orders'    => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE paid_at >= %s AND paid_at < %s', Schema::table( 'orders' ), $before, $from ) ),
			'enrolled'  => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE enrolled_at >= %s AND enrolled_at < %s', Schema::table( 'enrollments' ), $before, $from ) ),
			'completed' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE completed_at >= %s AND completed_at < %s', Schema::table( 'enrollments' ), $before, $from ) ),
		);
		$top         = $wpdb->get_results( $wpdb->prepare( 'SELECT course_id, COUNT(*) AS enrolled FROM %i WHERE enrolled_at >= %s GROUP BY course_id ORDER BY enrolled DESC LIMIT 5', Schema::table( 'enrollments' ), $from ), ARRAY_A );
		$revenue     = $wpdb->get_results( $wpdb->prepare( "SELECT i.course_id, SUM( i.total ) AS revenue FROM %i i INNER JOIN %i o ON o.id = i.order_id WHERE o.paid_at >= %s AND o.status IN ( 'completed', 'partially-refunded' ) AND ( %s = '' OR o.currency = %s ) GROUP BY i.course_id", Schema::table( 'order_items' ), Schema::table( 'orders' ), $from, $currency, $currency ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		$series = static function ( $rows ) use ( $start, $days ): array {
			$by_day = array();
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$by_day[ (string) $row['day'] ] = (int) $row['value'];
			}
			$out = array();
			for ( $i = 0; $i < $days; $i++ ) {
				$day   = $start->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
				$out[] = array(
					'day'   => $day,
					'value' => $by_day[ $day ] ?? 0,
				);
			}
			return $out;
		};
		$sum    = static fn( array $rows ): int => (int) array_sum( array_column( $rows, 'value' ) );

		$store  = null;
		$plugin = Plugin::instance();
		if ( null !== $plugin && $plugin->container()->has( Store::class ) ) {
			$store = $plugin->container()->get( Store::class );
		}
		$money  = static fn( int $minor ): string => null === $store ? (string) $minor : $store->format( $minor );
		$earned = array();
		foreach ( is_array( $revenue ) ? $revenue : array() as $row ) {
			$earned[ (int) $row['course_id'] ] = (int) $row['revenue'];
		}
		$courses = array();
		foreach ( is_array( $top ) ? $top : array() as $row ) {
			$courses[] = array(
				'id'       => (int) $row['course_id'],
				'title'    => get_the_title( (int) $row['course_id'] ),
				'enrolled' => (int) $row['enrolled'],
				'revenue'  => $money( $earned[ (int) $row['course_id'] ] ?? 0 ),
			);
		}

		$data              = array(
			'days'      => $days,
			'sales'     => $series( $sales ),
			'orders'    => $series( $orders ),
			'enrolled'  => $series( $enrolled ),
			'completed' => $series( $completed ),
			'courses'   => $courses,
			'currency'  => null === $store ? '' : $store->currency(),
		);
		$data['totals']    = array(
			'sales'     => $sum( $data['sales'] ),
			'orders'    => $sum( $data['orders'] ),
			'enrolled'  => $sum( $data['enrolled'] ),
			'completed' => $sum( $data['completed'] ),
		);
		$data['previous']  = $prev_totals;
		$data['formatted'] = array(
			'sales'          => $money( $data['totals']['sales'] ),
			'previous_sales' => $money( $prev_totals['sales'] ),
		);
		return self::private_response( $data );
	}
}
