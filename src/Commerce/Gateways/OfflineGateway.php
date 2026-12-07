<?php
/**
 * Offline payments.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce\Gateways;

use PublicLMS\Commerce\Orders\Order;

defined( 'ABSPATH' ) || exit;

/**
 * Bank transfer, cash or a cheque: the buyer gets the instructions, the order waits on hold, and
 * a manager marks it paid when the money arrives.
 */
final class OfflineGateway implements PaymentGateway {

	public const ID = 'offline';

	/**
	 * Constructor.
	 *
	 * @param GatewaySettings $settings Settings.
	 */
	public function __construct( private readonly GatewaySettings $settings ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		$title = (string) $this->settings->get( self::ID, 'title' );
		return '' !== $title ? $title : __( 'Bank transfer', 'wpinterface-lms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Pay by bank transfer. You get the details next, and access once the payment arrives.', 'wpinterface-lms' );
	}

	/**
	 * The instructions buyers get.
	 */
	public function instructions(): string {
		return (string) $this->settings->get( self::ID, 'instructions' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $currency Currency.
	 */
	public function is_available( string $currency ): bool {
		unset( $currency );
		return (bool) $this->settings->get( self::ID, 'enabled', false );
	}

	/**
	 * {@inheritDoc}
	 */
	public function mode(): string {
		return 'live';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Order                                                 $order Order.
	 * @param array{return: string, cancel: string}                 $urls  URLs.
	 * @param list<array{course_id: int, name: string, total: int}> $items Lines.
	 * @return array{status: string}
	 */
	public function start( Order $order, array $urls, array $items ) {
		unset( $order, $urls, $items );
		return array( 'status' => Order::ON_HOLD );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Order                 $order Order.
	 * @param array<string, string> $query Query.
	 */
	public function confirm( Order $order, array $query ) {
		unset( $order, $query );
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_Error
	 */
	public function webhook( \WP_REST_Request $request ) {
		unset( $request );
		return new \WP_Error( 'publms_no_webhook', __( 'This payment method has no webhook.', 'wpinterface-lms' ), array( 'status' => 404 ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function supports_refunds(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Order  $order  Order.
	 * @param string $charge Charge.
	 * @param int    $amount Amount.
	 * @param string $reason Reason.
	 * @return \WP_Error
	 */
	public function refund( Order $order, string $charge, int $amount, string $reason ) {
		unset( $order, $charge, $amount, $reason );
		return new \WP_Error( 'publms_refund_manual', __( 'Return offline payments yourself, then record the refund.', 'wpinterface-lms' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields(): array {
		return array(
			array(
				'id'      => 'enabled',
				'label'   => __( 'Accept offline payments', 'wpinterface-lms' ),
				'type'    => 'toggle',
				'default' => false,
			),
			array(
				'id'      => 'title',
				'label'   => __( 'Name at checkout', 'wpinterface-lms' ),
				'type'    => 'text',
				'default' => '',
				'help'    => __( 'For example “Bank transfer” or “Pay at the front desk”.', 'wpinterface-lms' ),
			),
			array(
				'id'      => 'instructions',
				'label'   => __( 'Payment instructions', 'wpinterface-lms' ),
				'type'    => 'textarea',
				'default' => '',
				'help'    => __( 'Shown after ordering and in the order email: account details, the reference to use, and when access starts.', 'wpinterface-lms' ),
			),
		);
	}
}
