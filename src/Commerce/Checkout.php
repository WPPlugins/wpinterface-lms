<?php
/**
 * Cart, checkout and receipts on the front end.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Commerce;

use PublicLMS\Commerce\Coupons\CouponService;
use PublicLMS\Commerce\Gateways\Gateways;
use PublicLMS\Commerce\Gateways\OfflineGateway;
use PublicLMS\Commerce\Orders\Order;
use PublicLMS\Commerce\Orders\OrderService;
use PublicLMS\Core\Pages;
use PublicLMS\Core\Roles;
use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\Notices;
use PublicLMS\Learning\Rules\CourseRules;

defined( 'ABSPATH' ) || exit;

/**
 * The buying side of the front end. Every form posts to admin-post.php with a nonce and works
 * without JavaScript, like the rest of the plugin's forms:
 *
 * - publms_cart_add (course_id, buy_now), publms_cart_remove, publms_coupon, publms_coupon_remove;
 * - publms_checkout: makes the account for a visitor, creates the order and starts paying. Its
 *   "Apply" and "Remove" coupon buttons post the same form (publms_coupon_apply,
 *   publms_coupon_remove), so what the buyer typed comes back with the new total.
 *
 * What the buyer typed into the checkout form is kept for half an hour (a transient named by a
 * cookie), so a coupon, a refused answer or a failed payment does not empty the form. It is
 * forgotten once the order is placed.
 *
 * Buyers come back from Stripe or PayPal to the checkout page with ?publms_return={gateway}
 * &order={key}; the payment is checked with the service before anything is believed. The receipt
 * is the checkout page with ?order_received={key}.
 */
final class Checkout {

	/**
	 * Form actions and their methods.
	 */
	public const ACTIONS = array(
		'publms_cart_add'      => 'add',
		'publms_cart_remove'   => 'remove',
		'publms_coupon'        => 'coupon',
		'publms_coupon_remove' => 'coupon_remove',
		'publms_checkout'      => 'place',
	);

	/**
	 * The cookie that names the buyer's kept checkout fields.
	 */
	public const KEEP_COOKIE = 'publms_checkout_keep';

	/**
	 * Posted fields that are not the buyer's input.
	 */
	private const KEEP_SKIP = array( '_publms_nonce', '_wp_http_referer', 'action', 'redirect_to', 'publms_website', 'coupon', 'publms_coupon_apply', 'publms_coupon_remove', 'plan' );

	/**
	 * The fields kept from the last checkout post, read once per request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $kept = null;

	/**
	 * Constructor.
	 *
	 * @param Cart            $cart       Cart.
	 * @param Store           $store      Store settings.
	 * @param OrderService    $orders     Orders.
	 * @param CouponService   $coupons    Coupons.
	 * @param Gateways        $gateways   Gateways.
	 * @param Pages           $pages      The plugin's pages.
	 * @param PlaceOrderGuard $guard      Double-submit guard.
	 * @param CourseRules     $rules      Course rules.
	 * @param Products        $products   Products.
	 */
	public function __construct(
		private readonly Cart $cart,
		private readonly Store $store,
		private readonly OrderService $orders,
		private readonly CouponService $coupons,
		private readonly Gateways $gateways,
		private readonly Pages $pages,
		private readonly PlaceOrderGuard $guard,
		private readonly CourseRules $rules,
		private readonly Products $products
	) {
	}

	/**
	 * Attach hooks.
	 */
	public function hooks(): void {
		foreach ( array_keys( self::ACTIONS ) as $action ) {
			add_action( 'admin_post_' . $action, array( $this, 'handle' ) );
			add_action( 'admin_post_nopriv_' . $action, array( $this, 'handle' ) );
		}
		add_action( 'template_redirect', array( $this, 'returning' ) );
		add_filter( 'publms_course_price', array( $this, 'price_text' ), 10, 2 );
		add_filter( 'publms_block_data', array( $this, 'block_data' ), 10, 2 );
	}

	/**
	 * The checkout page's address, or '' when it has not been created.
	 */
	public function checkout_url(): string {
		return $this->pages->url( Pages::CHECKOUT );
	}

	/**
	 * The receipt of an order.
	 *
	 * @param Order $order Order.
	 */
	public function receipt_url( Order $order ): string {
		$base = $this->checkout_url();
		return add_query_arg( 'order_received', $order->order_key, '' !== $base ? $base : home_url( '/' ) );
	}

	// Forms.

	/**
	 * Route a posted form.
	 */
	public function handle(): void {
		$action = (string) preg_replace( '/^admin_post_(nopriv_)?/', '', sanitize_key( (string) current_action() ) );
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			wp_die( esc_html__( 'Unknown action.', 'wpinterface-lms' ), '', array( 'response' => 400 ) );
		}
		// A visitor's "add to cart" sits on course pages that page caches keep for a day or more,
		// longer than a nonce lives, and a visitor has no account a forged request could harm: it
		// only puts a course in that browser's cart. Everything else needs the nonce.
		$guest_add = 'publms_cart_add' === $action && ! is_user_logged_in();
		if ( ! $guest_add && ( ! isset( $_POST['_publms_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_publms_nonce'] ) ), $action ) ) ) {
			$this->back( __( 'This form expired. Load the page again and retry.', 'wpinterface-lms' ), 'error' );
		}
		$method = self::ACTIONS[ $action ];
		$this->{$method}();
	}

	/**
	 * Add a course (course_id) or another product (item, "type:id", with qty for a quantity) to
	 * the cart, and go to checkout when buying now.
	 */
	private function add(): void {
		$ref = '' !== self::posted( 'item' ) ? self::posted( 'item' ) : (string) self::posted_int( 'course_id' );
		// A quantity from the form (Pro: seats for a team) joins the reference.
		$qty = min( 99999, self::posted_int( 'qty' ) );
		if ( $qty > 1 && null !== Products::parse( $ref ) && 1 === Products::parse( $ref )['qty'] ) {
			$ref .= ':' . $qty;
		}
		$parsed  = Products::parse( $ref );
		$user    = get_current_user_id();
		$product = null === $parsed ? null : $this->products->get( $ref );
		if ( null === $product ) {
			$this->back( __( 'This is not for sale.', 'wpinterface-lms' ), 'error' );
		}
		$found = $this->orders->lines( array( $product['ref'] ), $user );
		if ( array() === $found['lines'] ) {
			$reason = (string) ( $found['dropped'][ $product['ref'] ] ?? '' );
			if ( Products::COURSE === $product['type'] ) {
				$joinable = $this->rules->can_join( $user, (int) $product['id'] );
				if ( is_wp_error( $joinable ) ) {
					$this->back( $joinable->get_error_message(), 'error' );
				}
			}
			/* translators: 1: product name, 2: reason, e.g. "is already yours". */
			$this->back( sprintf( __( '%1$s %2$s.', 'wpinterface-lms' ), $product['name'], '' !== $reason ? $reason : __( 'is not for sale', 'wpinterface-lms' ) ), 'error' );
		}
		$this->cart->add_item( $product['ref'] );
		if ( '' !== self::posted( 'buy_now' ) && '' !== $this->checkout_url() ) {
			$this->go( $this->checkout_url() );
		}
		$this->back( __( 'Added to your cart.', 'wpinterface-lms' ) );
	}

	/**
	 * Take a product out of the cart.
	 */
	private function remove(): void {
		$this->cart->remove_item( '' !== self::posted( 'item' ) ? self::posted( 'item' ) : (string) self::posted_int( 'course_id' ) );
		$this->back( __( 'Removed from your cart.', 'wpinterface-lms' ) );
	}

	/**
	 * Apply a coupon code.
	 */
	private function coupon(): void {
		if ( $this->coupons->locked() ) {
			$this->back( __( 'Too many codes tried. Wait ten minutes and try again.', 'wpinterface-lms' ), 'error' );
		}
		$code = self::posted( 'coupon' );
		if ( '' === $code ) {
			$this->back( __( 'Enter a coupon code.', 'wpinterface-lms' ), 'error' );
		}
		$quote = $this->orders->quote( $this->cart->refs(), $code, '', get_current_user_id() );
		if ( null !== $quote['coupon_error'] || null === $quote['coupon'] ) {
			$this->coupons->failed();
			$message = null !== $quote['coupon_error'] ? $quote['coupon_error']->get_error_message() : __( 'That coupon code is not valid.', 'wpinterface-lms' );
			$this->back( $message, 'error' );
		}
		$this->cart->set_coupon( $quote['coupon']->code );
		$this->back( __( 'Coupon applied.', 'wpinterface-lms' ) );
	}

	/**
	 * Remove the coupon.
	 */
	private function coupon_remove(): void {
		$this->cart->set_coupon( '' );
		$this->back( __( 'Coupon removed.', 'wpinterface-lms' ) );
	}

	/**
	 * Place the order.
	 */
	private function place(): void {
		// A field people cannot see: bots fill it in.
		if ( '' !== self::posted( 'publms_website' ) ) {
			$this->back( __( 'Your order could not be placed.', 'wpinterface-lms' ), 'error' );
		}
		// Whatever happens next, the buyer's input comes back with the form.
		self::keep_posted();
		// "Apply" and "Remove" next to the coupon post this form, so nothing typed is lost. A code
		// typed in the coupon field (Enter there, or Place order with it filled in) is applied
		// first, so the buyer sees the new total before paying.
		if ( '' !== self::posted( 'publms_coupon_remove' ) ) {
			$this->coupon_remove();
		}
		if ( '' !== self::posted( 'publms_coupon_apply' ) || '' !== self::posted( 'coupon' ) ) {
			$this->coupon();
		}
		$user = get_current_user_id();
		// Check the cart before making an account. The cart cookie is SameSite=Lax, so a form
		// posted from another site arrives with an empty cart and cannot sign anyone in.
		if ( array() === $this->orders->lines( $this->cart->refs(), $user )['lines'] ) {
			$this->back( __( 'Your cart has no courses to buy.', 'wpinterface-lms' ), 'error' );
		}
		/**
		 * Filters whether the checkout form's own fields are acceptable, before an account is
		 * made or an order placed (Pro: required checkout questions). Return a WP_Error to send
		 * the buyer back to the checkout with its message. The form's nonce is checked first.
		 * Pro's plan checkout applies it too, with the context "plan".
		 *
		 * @since 1.0.0
		 * @param \WP_Error|null $error   Error so far, or null.
		 * @param string         $context "cart" for the cart's checkout, "plan" for a subscription.
		 */
		$invalid = apply_filters( 'publms_checkout_validate', null, 'cart' );
		if ( is_wp_error( $invalid ) ) {
			$this->back( $invalid->get_error_message(), 'error' );
		}
		$country = strtoupper( substr( self::posted( 'country' ), 0, 2 ) );
		$gateway = sanitize_key( self::posted( 'gateway' ) );

		// A double click sends this form twice: the second request waits for the first and
		// goes where it went, instead of making a second order.
		$fingerprint = (string) wp_json_encode( array( $user > 0 ? $user : strtolower( sanitize_email( self::posted( 'email' ) ) ), $this->cart->refs(), $this->cart->coupon(), $gateway, $country ) );
		if ( ! $this->guard->acquire( $fingerprint ) ) {
			$to = $this->guard->wait( $fingerprint );
			if ( '' === $to ) {
				$this->back( __( 'Your order is still being placed. Check My Learning → Orders in a moment before trying again.', 'wpinterface-lms' ), 'error' );
			}
			$this->leave( $to );
		}

		if ( $user <= 0 ) {
			$user = $this->create_account();
			if ( is_wp_error( $user ) ) {
				$this->guard->release( $fingerprint );
				$this->back( $user->get_error_message(), 'error' );
			}
		}
		/**
		 * Filters more order columns from the checkout form (Pro: a gift's recipient), as
		 * ['data' => JSON]. The form's nonce is checked before this runs. Pro's plan checkout
		 * applies it too, for the subscription's first order, with the context "plan".
		 *
		 * @since 0.7.0
		 * @since 1.0.0 The context argument.
		 * @param array<string, mixed> $extra   Extra columns.
		 * @param string               $context "cart" for the cart's checkout, "plan" for a subscription.
		 */
		$extra = (array) apply_filters( 'publms_checkout_order_extra', array(), 'cart' );
		$order = $this->orders->create( $user, $this->cart->refs(), $this->cart->coupon(), $country, $gateway, $extra );
		if ( is_wp_error( $order ) ) {
			$this->guard->release( $fingerprint );
			if ( str_starts_with( (string) $order->get_error_code(), 'publms_coupon' ) ) {
				$this->cart->set_coupon( '' );
			}
			$this->back( $order->get_error_message(), 'error' );
		}
		$base = '' !== $this->checkout_url() ? $this->checkout_url() : home_url( '/' );
		$to   = $this->orders->pay(
			$order,
			array(
				'return' => add_query_arg(
					array(
						'publms_return' => $order->gateway,
						'order'         => $order->order_key,
					),
					$base
				),
				'cancel' => add_query_arg(
					array(
						'publms_cancel' => '1',
						'order'         => $order->order_key,
					),
					$base
				),
			)
		);
		if ( is_wp_error( $to ) ) {
			$this->guard->release( $fingerprint );
			$this->back( $to->get_error_message(), 'error' );
		}
		if ( '' === $to ) {
			$this->cart->clear();
			$to = $this->receipt_url( $order );
		}
		$this->guard->done( $fingerprint, $to );
		self::forget_kept();
		$this->leave( $to );
	}

	/**
	 * Send the buyer on: to the receipt, or to the payment service's own page.
	 *
	 * @param string $to Destination.
	 * @return never
	 */
	private function leave( string $to ) {
		if ( '' !== wp_validate_redirect( $to, '' ) ) {
			$this->go( $to );
		}
		// The payment service's own page, from its API reply.
		wp_redirect( esc_url_raw( $to ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- An address on Stripe or PayPal, returned by their API.
		exit;
	}

	/**
	 * Make an account for a visitor who checks out, when the store allows it, and send WordPress's
	 * set-your-password email (ADR 0001, decision 4). The order and the enrollment need an account
	 * to belong to. The visitor is not signed in: they set a password from the email and log in
	 * through WordPress's own login, so whatever guards it (security plugins, two-factor) applies.
	 * Until then the receipt, the payment's return and the cart work from the order's secret key
	 * and the visitor's cart cookie.
	 *
	 * @return int|\WP_Error User id.
	 */
	private function create_account() {
		if ( ! $this->store_allows_guests() ) {
			return new \WP_Error( 'publms_login', __( 'Log in to buy courses.', 'wpinterface-lms' ) );
		}
		$name  = sanitize_text_field( self::posted( 'name' ) );
		$email = sanitize_email( self::posted( 'email' ) );
		if ( '' === $name || ! is_email( $email ) ) {
			return new \WP_Error( 'publms_details', __( 'Enter your name and a valid email address.', 'wpinterface-lms' ) );
		}
		if ( email_exists( $email ) ) {
			return new \WP_Error( 'publms_email_exists', __( 'An account already uses that email address. Log in to finish your order; your cart will be waiting.', 'wpinterface-lms' ) );
		}
		$login = sanitize_user( (string) strstr( $email, '@', true ), true );
		$login = '' !== $login ? $login : 'student';
		$base  = $login;
		$i     = 2;
		while ( username_exists( $login ) ) {
			$login = $base . $i;
			++$i;
		}
		$parts = preg_split( '/\s+/', $name, 2 ) ?: array( $name );
		$id    = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 24 ),
				'display_name' => $name,
				'first_name'   => $parts[0],
				'last_name'    => $parts[1] ?? '',
				'role'         => null !== get_role( Roles::STUDENT ) ? Roles::STUDENT : (string) get_option( 'default_role', 'subscriber' ),
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		wp_new_user_notification( (int) $id, null, 'user' );
		return (int) $id;
	}

	/**
	 * Whether this request is the order's buyer: its signed-in owner, or a signed-out visitor
	 * coming back from the payment service with the order's secret key (a guest whose account was
	 * just made and who has not set a password yet). Only used for their own cart and pending order.
	 *
	 * @param Order $order Order.
	 */
	private static function is_buyer( Order $order ): bool {
		return is_user_logged_in() ? get_current_user_id() === $order->user_id : $order->user_id > 0;
	}

	/**
	 * Whether visitors may check out by giving a name and email.
	 */
	private function store_allows_guests(): bool {
		return $this->store->guest_checkout();
	}


	// Coming back from the payment service.

	/**
	 * Confirm a returning buyer's payment, or note that they cancelled.
	 */
	public function returning(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Links from the payment service; nothing is believed until the service confirms it.
		if ( ! isset( $_GET['order'] ) || ( ! isset( $_GET['publms_return'] ) && ! isset( $_GET['publms_cancel'] ) ) ) {
			return;
		}
		$order = $this->orders->orders()->find_by_key( sanitize_text_field( wp_unslash( (string) $_GET['order'] ) ) );
		if ( null === $order ) {
			return;
		}
		$query = array();
		foreach ( (array) map_deep( wp_unslash( $_GET ), 'sanitize_text_field' ) as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$query[ sanitize_key( (string) $key ) ] = (string) $value;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( isset( $query['publms_cancel'] ) ) {
			if ( Order::PENDING === $order->status && self::is_buyer( $order ) ) {
				$this->orders->cancel( $order, __( 'The buyer left the payment page.', 'wpinterface-lms' ) );
			}
			$this->go( Notices::url( '' !== $this->checkout_url() ? $this->checkout_url() : home_url( '/' ), __( 'Payment cancelled. Your cart is still here.', 'wpinterface-lms' ), 'error' ) );
		}
		$gateway = $this->gateways->get( $order->gateway );
		if ( null !== $gateway && $gateway->id() === ( $query['publms_return'] ?? '' ) && Order::PENDING === $order->status ) {
			$event = $gateway->confirm( $order, $query );
			if ( is_array( $event ) ) {
				$this->orders->apply( $gateway, $event );
			} elseif ( is_wp_error( $event ) ) {
				$this->orders->note( $order, $event->get_error_message() );
			}
		}
		$fresh = $this->orders->orders()->get( $order->id ) ?? $order;
		if ( in_array( $fresh->status, array( Order::COMPLETED, Order::ON_HOLD ), true ) && self::is_buyer( $fresh ) ) {
			$this->cart->clear();
		}
		$this->go( $this->receipt_url( $fresh ) );
	}

	// What blocks show.

	/**
	 * A paid course's price for the enroll card and course cards.
	 *
	 * @param string $price     Price text so far.
	 * @param int    $course_id Course.
	 */
	public function price_text( string $price, int $course_id ): string {
		$prices = $this->store->course_price( $course_id );
		if ( null === $prices ) {
			return $price;
		}
		$context = array(
			'type' => Products::COURSE,
			'id'   => $course_id,
		);
		return 0 === $prices['price'] ? __( 'Free', 'wpinterface-lms' ) : $this->store->display( $prices['price'], $context );
	}

	/**
	 * Data for the checkout block, the enroll card's buy button, and the dashboard's orders.
	 *
	 * @param array<string, mixed>|null $data Data.
	 * @param string                    $name Block.
	 * @return array<string, mixed>|null
	 */
	public function block_data( $data, string $name ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		switch ( $name ) {
			case 'checkout':
				return $this->checkout_data();
			case 'enroll-button':
				return $this->enroll_data( $data );
			case 'student-dashboard':
				if ( null !== ( $data['user'] ?? null ) ) {
					$data['orders'] = $this->orders_data( get_current_user_id() );
				}
				return $data;
		}
		return $data;
	}

	/**
	 * The enroll card of a paid course: buy now, add to cart, or go to checkout.
	 *
	 * @param array<string, mixed> $data Card data.
	 * @return array<string, mixed>
	 */
	private function enroll_data( array $data ): array {
		$course = (int) ( $data['course_id'] ?? 0 );
		$prices = $this->store->course_price( $course );
		if ( null === $prices || 'paid' !== ( $data['state'] ?? '' ) ) {
			return $data;
		}
		$data['state']         = 'buy';
		$data['price_regular'] = null !== $prices['sale'] ? $this->store->display(
			$prices['regular'],
			array(
				'type' => Products::COURSE,
				'id'   => $course,
			)
		) : '';
		$data['buy']           = array(
			'in_cart'  => $this->cart->has( $course ),
			'checkout' => $this->checkout_url(),
			'ready'    => '' !== $this->checkout_url(),
		);
		return $data;
	}

	/**
	 * The checkout block: a receipt, the checkout form, or an empty cart.
	 *
	 * @return array<string, mixed>
	 */
	private function checkout_data(): array {
		$common = array(
			'courses_url'   => (string) get_post_type_archive_link( 'publms_course' ),
			'dashboard_url' => $this->pages->url( Pages::DASHBOARD ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The key is the secret.
		$key = isset( $_GET['order_received'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['order_received'] ) ) : '';
		if ( '' !== $key ) {
			$order = $this->orders->orders()->find_by_key( $key );
			if ( null !== $order ) {
				return $common + $this->receipt_data( $order );
			}
		}
		$user = get_current_user_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only changes the tax shown.
		$country = isset( $_GET['country'] ) ? strtoupper( substr( sanitize_key( wp_unslash( (string) $_GET['country'] ) ), 0, 2 ) ) : '';
		$country = isset( $this->store->country_rates()[ $country ] ) ? $country : '';
		$quote   = $this->orders->quote( $this->cart->refs(), $this->cart->coupon(), $country, $user );
		if ( array() === $quote['lines'] ) {
			return $common + array(
				'mode'    => 'empty',
				'dropped' => $this->dropped( $quote['dropped'] ),
			);
		}
		$totals   = $quote['totals'];
		$currency = $quote['currency'];
		$lines    = array();
		foreach ( $totals['lines'] as $i => $line ) {
			$product = $quote['lines'][ $i ];
			$regular = (int) $product['regular'];
			$object  = (int) $product['object_id'];
			$count   = count( (array) $product['courses'] );
			$lines[] = array(
				'course_id' => $line['course_id'],
				'ref'       => (string) $product['ref'],
				'type'      => (string) $product['type'],
				'name'      => $line['name'],
				'url'       => Products::url( (string) $product['type'], $object ),
				'image'     => (string) get_the_post_thumbnail(
					$object,
					'thumbnail',
					array(
						'alt'     => '',
						'loading' => 'lazy',
					)
				),
				'author'    => Products::COURSE === $product['type']
					? (string) get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', $object ) )
					/* translators: %d: number of courses. */
					: sprintf( _n( '%d course', '%d courses', $count, 'wpinterface-lms' ), $count ),
				'price'     => $this->store->format( $line['price'], $currency ),
				'regular'   => $regular > $line['price'] ? $this->store->format( $regular, $currency ) : '',
			);
		}//end foreach
		$gateways = array();
		$offsite  = false;
		foreach ( $this->gateways->available( $currency ) as $gateway ) {
			$offsite    = $offsite || ! $gateway instanceof OfflineGateway;
			$gateways[] = array(
				'id'          => $gateway->id(),
				'title'       => $gateway->title(),
				'description' => $gateway->description(),
				'test'        => 'test' === $gateway->mode(),
			);
		}
		return $common + array(
			'mode'          => 'checkout',
			'lines'         => $lines,
			'dropped'       => $this->dropped( $quote['dropped'] ),
			'subtotal'      => $this->store->format( $totals['subtotal'], $currency ),
			'discount'      => $totals['discount'] > 0 ? $this->store->format( $totals['discount'], $currency ) : '',
			'coupon'        => null === $quote['coupon'] ? '' : $quote['coupon']->code,
			'coupon_error'  => null === $quote['coupon_error'] ? '' : $quote['coupon_error']->get_error_message(),
			'tax'           => $totals['tax'] > 0 ? $this->store->format( $totals['tax'], $currency ) : '',
			'tax_label'     => $this->store->tax_label(),
			'tax_included'  => $totals['include'],
			'tax_varies'    => $this->store->needs_country(),
			'countries'     => $this->countries(),
			'country'       => $country,
			'total'         => $this->store->format( $totals['total'], $currency ),
			'needs_payment' => $totals['total'] > 0,
			'gateways'      => $gateways,
			'offsite'       => $offsite,
			'guest'         => $user <= 0,
			'guest_allowed' => $this->store->guest_checkout(),
			'login_url'     => wp_login_url( FormHandler::current_url() ),
			'user_name'     => $user > 0 ? wp_get_current_user()->display_name : '',
			'user_email'    => $user > 0 ? wp_get_current_user()->user_email : '',
		);
	}

	/**
	 * The receipt.
	 *
	 * @param Order $order Order.
	 * @return array<string, mixed>
	 */
	private function receipt_data( Order $order ): array {
		$items = array();
		foreach ( $this->orders->orders()->items( $order->id ) as $item ) {
			$url     = Products::url( $item['item_type'], $item['object_id'] );
			$items[] = array(
				'name'  => $item['name'],
				'url'   => $url,
				'total' => $this->store->format( $item['total'], $order->currency ),
				'open'  => $order->is_paid() && '' !== $url,
				'label' => Products::COURSE === $item['item_type'] ? __( 'Start learning', 'wpinterface-lms' ) : __( 'Open', 'wpinterface-lms' ),
			);
		}
		$gateway = $this->gateways->get( $order->gateway );
		return array(
			'mode'         => 'receipt',
			'number'       => $order->number(),
			'status'       => $order->status,
			'date'         => $order->created_at,
			'email'        => $order->billing_email,
			'items'        => $items,
			'subtotal'     => $this->store->format( $order->subtotal, $order->currency ),
			'discount'     => $order->discount > 0 ? $this->store->format( $order->discount, $order->currency ) : '',
			'coupon'       => $order->coupon_code,
			'tax'          => $order->tax > 0 ? $this->store->format( $order->tax, $order->currency ) : '',
			'tax_label'    => $this->store->tax_label(),
			'tax_included' => $order->prices_include_tax,
			'total'        => $this->store->format( $order->total, $order->currency ),
			'refunded'     => $order->refunded > 0 ? $this->store->format( $order->refunded, $order->currency ) : '',
			'method'       => null === $gateway ? '' : $gateway->title(),
			'instructions' => Order::ON_HOLD === $order->status && $gateway instanceof OfflineGateway ? $gateway->instructions() : '',
			'retry'        => in_array( $order->status, array( Order::FAILED, Order::CANCELLED ), true ) ? $this->checkout_url() : '',
			'refresh'      => Order::PENDING === $order->status ? $this->receipt_url( $order ) : '',
			'links'        => self::links( $order ),
			'sign_in'      => ! is_user_logged_in() && $order->user_id > 0 ? wp_login_url( $this->pages->url( Pages::DASHBOARD ) ) : '',
		);
	}

	/**
	 * Documents of an order, such as Pro's invoice.
	 *
	 * @param Order $order Order.
	 * @return list<array{label: string, url: string}>
	 */
	public static function links( Order $order ): array {
		/**
		 * Filters an order's documents, shown on the receipt, in My Learning → Orders and on LMS →
		 * Orders (Pro: the invoice).
		 *
		 * @since 0.7.0
		 * @param list<array{label: string, url: string}> $links Links.
		 * @param Order                                   $order Order.
		 */
		$links = (array) apply_filters( 'publms_order_links', array(), $order );
		return array_values(
			array_filter(
				$links,
				static fn( $link ): bool => is_array( $link ) && isset( $link['label'], $link['url'] ) && '' !== (string) $link['url']
			)
		);
	}

	/**
	 * The buyer's orders for the dashboard.
	 *
	 * @param int $user_id Buyer.
	 * @return list<array<string, mixed>>
	 */
	private function orders_data( int $user_id ): array {
		$out = array();
		foreach ( $this->orders->orders()->for_user( $user_id ) as $order ) {
			$names = array_map( static fn( array $i ): string => $i['name'], $this->orders->orders()->items( $order->id ) );
			$out[] = array(
				'number'  => $order->number(),
				'date'    => $order->created_at,
				'courses' => implode( ', ', $names ),
				'total'   => $this->store->format( $order->total, $order->currency ),
				'status'  => $order->status,
				'url'     => $this->receipt_url( $order ),
				'links'   => self::links( $order ),
			);
		}
		return $out;
	}

	/**
	 * Products dropped from the cart, for a message.
	 *
	 * @param array<string, string> $dropped Reasons by product reference.
	 * @return list<string>
	 */
	private function dropped( array $dropped ): array {
		$out = array();
		foreach ( $dropped as $ref => $reason ) {
			$parsed = Products::parse( (string) $ref );
			$title  = null === $parsed ? '' : get_the_title( $parsed['id'] );
			/* translators: 1: course title, 2: reason, e.g. "is already yours". */
			$out[] = sprintf( __( '%1$s %2$s, so it was left out.', 'wpinterface-lms' ), '' !== $title ? $title : __( 'An item', 'wpinterface-lms' ), $reason );
			$this->cart->remove_item( (string) $ref );
		}
		return $out;
	}

	/**
	 * Countries with their own tax rate, for the country picker.
	 *
	 * @return array<string, string> Name by code.
	 */
	private function countries(): array {
		$out = array();
		foreach ( array_keys( $this->store->country_rates() ) as $code ) {
			$name         = class_exists( '\Locale' ) ? (string) \Locale::getDisplayRegion( '-' . $code, get_locale() ) : '';
			$out[ $code ] = '' !== $name && $name !== $code ? $name : $code;
		}
		asort( $out );
		return $out;
	}

	// Helpers.

	/**
	 * Back to the form's page with a message, and stop.
	 *
	 * @param string $message Message.
	 * @param string $type    success or error.
	 * @return never
	 */
	private function back( string $message, string $type = 'success' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- A destination, validated below.
		$raw = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( (string) $_POST['redirect_to'] ) ) : '';
		$url = wp_validate_redirect( $raw, '' );
		$url = '' !== $url ? $url : (string) wp_get_referer();
		$url = '' !== $url ? $url : ( '' !== $this->checkout_url() ? $this->checkout_url() : home_url( '/' ) );
		$this->go( Notices::url( $url, $message, $type ) );
	}

	/**
	 * Redirect within the site, and stop.
	 *
	 * @param string $url URL.
	 * @return never
	 */
	private function go( string $url ) {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * A posted text field.
	 *
	 * @param string $key Field.
	 */
	private static function posted( string $key ): string {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
	}

	/**
	 * A posted integer.
	 *
	 * @param string $key Field.
	 */
	private static function posted_int( string $key ): int {
		return absint( self::posted( $key ) );
	}

	// The buyer's input, kept across a round trip.

	/**
	 * Keep what the buyer typed into the checkout form (the caller checked the form's nonce), so
	 * the checkout shows it again after a coupon, a refused answer or a failed payment. Kept for
	 * half an hour, in a transient named by a cookie only this browser has.
	 */
	public static function keep_posted(): void {
		$values = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by the caller; every value is sanitized below.
		foreach ( (array) wp_unslash( $_POST ) as $name => $value ) {
			$name = self::field_name( $name );
			if ( '' === $name || in_array( $name, self::KEEP_SKIP, true ) ) {
				continue;
			}
			if ( is_scalar( $value ) ) {
				$values[ $name ] = mb_substr( sanitize_textarea_field( (string) $value ), 0, 2000 );
			} elseif ( is_array( $value ) ) {
				$values[ $name ] = array();
				foreach ( array_slice( $value, 0, 50, true ) as $key => $part ) {
					$key = self::field_name( $key );
					if ( '' !== $key && is_scalar( $part ) ) {
						$values[ $name ][ $key ] = mb_substr( sanitize_textarea_field( (string) $part ), 0, 2000 );
					}
				}
			}
			if ( count( $values ) >= 60 ) {
				break;
			}
		}//end foreach
		self::$kept = $values;
		$token      = self::keep_token();
		$token      = '' !== $token ? $token : strtolower( wp_generate_password( 32, false, false ) );
		set_transient( 'publms_keep_' . $token, $values, 30 * MINUTE_IN_SECONDS );
		self::keep_cookie( $token );
	}

	/**
	 * A posted field name or array key, sanitized: lowercase letters, digits and underscores, up
	 * to 64 characters. Anything else, a trailing newline included, gives ''.
	 *
	 * @param int|string $name Name as posted.
	 */
	private static function field_name( $name ): string {
		$name = (string) $name;
		$key  = sanitize_key( $name );
		return $key === $name && 1 === preg_match( '/^[a-z0-9_]{1,64}\z/', $key ) ? $key : '';
	}

	/**
	 * A field the buyer typed last time ('' when none).
	 *
	 * @param string $name Field name.
	 * @param string $key  For fields posted as an array (publms_questions[id]), the key.
	 */
	public static function kept( string $name, string $key = '' ): string {
		if ( null === self::$kept ) {
			$token      = self::keep_token();
			$stored     = '' === $token ? null : get_transient( 'publms_keep_' . $token );
			self::$kept = is_array( $stored ) ? $stored : array();
		}
		$value = self::$kept[ $name ] ?? '';
		if ( '' !== $key ) {
			$value = is_array( $value ) ? ( $value[ $key ] ?? '' ) : '';
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Forget the kept fields: the order was placed.
	 */
	public static function forget_kept(): void {
		$token = self::keep_token();
		if ( '' !== $token ) {
			delete_transient( 'publms_keep_' . $token );
			self::keep_cookie( '' );
		}
		self::$kept = array();
	}

	/**
	 * Read the kept fields again on the next call (a new request, in tests).
	 */
	public static function reset_kept(): void {
		self::$kept = null;
	}

	/**
	 * The token in this browser's cookie, or ''.
	 */
	private static function keep_token(): string {
		$token = isset( $_COOKIE[ self::KEEP_COOKIE ] ) ? sanitize_key( wp_unslash( (string) $_COOKIE[ self::KEEP_COOKIE ] ) ) : '';
		return 1 === preg_match( '/^[a-z0-9]{32}\z/', $token ) ? $token : '';
	}

	/**
	 * Set or delete the cookie, for this request too.
	 *
	 * @param string $token Token ('' deletes).
	 */
	private static function keep_cookie( string $token ): void {
		if ( '' === $token ) {
			unset( $_COOKIE[ self::KEEP_COOKIE ] );
		} else {
			$_COOKIE[ self::KEEP_COOKIE ] = $token;
		}
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::KEEP_COOKIE,
			$token,
			array(
				'expires'  => '' === $token ? time() - YEAR_IN_SECONDS : time() + 30 * MINUTE_IN_SECONDS,
				'path'     => (string) COOKIEPATH,
				'domain'   => (string) COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Hidden fields of a store form.
	 *
	 * @param string $action One of ACTIONS.
	 */
	public static function fields( string $action ): string {
		return FormHandler::fields( $action );
	}
}
