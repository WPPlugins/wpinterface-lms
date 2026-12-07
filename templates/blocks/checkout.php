<?php
/**
 * Checkout: the cart, the buyer's details and the payment method beside a summary that stays in
 * view; or the receipt of an order; or an empty cart. One page, no steps to click through.
 *
 * The place-order form is empty and its fields join it with the form attribute, so the remove
 * forms can sit between them without nesting. The coupon's Apply and Remove buttons post the
 * place-order form too (without the browser's checks), so what the buyer typed comes back with
 * the new total (Checkout::kept()). Its first button places the order, so Enter in a field
 * does that. Works without JavaScript.
 *
 * @package PublicLMS
 * @version 1.0.1
 *
 * Optional arguments (Pro's subscription checkout): form_action, form_fields, heading,
 * removable, coupons, total_label, recurring, place_label, fine; on the receipt, heading and
 * note (Pro: gifts).
 *
 * @var array<string, mixed> $args Checkout::checkout_data() or Checkout::receipt_data().
 */

use PublicLMS\Commerce\Checkout;
use PublicLMS\Frontend\FormHandler;
use PublicLMS\Frontend\Notices;
use PublicLMS\Frontend\View;

defined( 'ABSPATH' ) || exit;

$publms_mode = (string) ( $args['mode'] ?? 'empty' );
?>
<div class="publms-checkout publms-checkout--<?php echo esc_attr( $publms_mode ); ?>">
	<?php Notices::render(); ?>

	<?php if ( 'receipt' === $publms_mode ) : ?>
		<?php
		$publms_status   = (string) $args['status'];
		$publms_headings = array(
			'completed'          => __( 'You’re in. Your courses are open.', 'wpinterface-lms' ),
			'on-hold'            => __( 'Order received. It opens when your payment arrives.', 'wpinterface-lms' ),
			'pending'            => __( 'Waiting for the payment service to confirm your payment.', 'wpinterface-lms' ),
			'failed'             => __( 'The payment did not go through.', 'wpinterface-lms' ),
			'cancelled'          => __( 'This order was cancelled.', 'wpinterface-lms' ),
			'refunded'           => __( 'This order was refunded.', 'wpinterface-lms' ),
			'partially-refunded' => __( 'Part of this order was refunded.', 'wpinterface-lms' ),
		);
		?>
		<div class="publms-receipt">
			<div class="publms-receipt__main">
			<header class="publms-receipt__head">
				<p class="publms-receipt__number">
					<?php
					/* translators: %s: order number. */
					echo esc_html( sprintf( __( 'Order #%s', 'wpinterface-lms' ), (string) $args['number'] ) );
					?>
					<span aria-hidden="true">·</span>
					<?php echo esc_html( View::date( (string) $args['date'] ) ); ?>
				</p>
				<h2 class="publms-receipt__title"><?php echo esc_html( '' !== (string) ( $args['heading'] ?? '' ) && 'completed' === $publms_status ? (string) $args['heading'] : ( $publms_headings[ $publms_status ] ?? $publms_status ) ); ?></h2>
				<?php if ( '' !== (string) ( $args['note'] ?? '' ) ) : ?>
					<p><?php echo esc_html( (string) $args['note'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== (string) ( $args['sign_in'] ?? '' ) && '' !== $args['email'] ) : ?>
					<p class="publms-receipt__account">
						<?php
						/* translators: %s: email address. */
						echo esc_html( sprintf( __( 'Your account is ready. We emailed %s a link to set your password: set it, then log in to start learning.', 'wpinterface-lms' ), (string) $args['email'] ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( '' !== $args['email'] && in_array( $publms_status, array( 'completed', 'on-hold' ), true ) ) : ?>
					<p class="publms-muted">
						<?php
						/* translators: %s: email address. */
						echo esc_html( sprintf( __( 'A copy is on its way to %s.', 'wpinterface-lms' ), (string) $args['email'] ) );
						?>
					</p>
				<?php endif; ?>
			</header>

			<?php if ( '' !== $args['instructions'] ) : ?>
				<section class="publms-receipt__instructions" aria-labelledby="publms-pay-how">
					<h3 id="publms-pay-how"><?php esc_html_e( 'How to pay', 'wpinterface-lms' ); ?></h3>
					<?php echo wp_kses_post( wpautop( (string) $args['instructions'] ) ); ?>
				</section>
			<?php endif; ?>

			<p class="publms-receipt__actions">
				<?php if ( '' !== $args['refresh'] ) : ?>
					<a class="publms-button publms-button--primary" href="<?php echo esc_url( (string) $args['refresh'] ); ?>"><?php esc_html_e( 'Check again', 'wpinterface-lms' ); ?></a>
				<?php endif; ?>
				<?php if ( '' !== $args['retry'] ) : ?>
					<a class="publms-button publms-button--primary" href="<?php echo esc_url( (string) $args['retry'] ); ?>"><?php esc_html_e( 'Try again', 'wpinterface-lms' ); ?></a>
				<?php endif; ?>
				<?php if ( '' !== (string) ( $args['sign_in'] ?? '' ) ) : ?>
					<a class="publms-button" href="<?php echo esc_url( (string) $args['sign_in'] ); ?>"><?php esc_html_e( 'Log in', 'wpinterface-lms' ); ?></a>
				<?php elseif ( '' !== $args['dashboard_url'] ) : ?>
					<a class="publms-button" href="<?php echo esc_url( (string) $args['dashboard_url'] ); ?>"><?php esc_html_e( 'Go to my learning', 'wpinterface-lms' ); ?></a>
				<?php endif; ?>
				<?php foreach ( (array) ( $args['links'] ?? array() ) as $publms_link ) : ?>
					<a class="publms-button" href="<?php echo esc_url( (string) $publms_link['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) $publms_link['label'] ); ?></a>
				<?php endforeach; ?>
			</p>
			</div>
			<aside class="publms-receipt__summary publms-checkout__summary" aria-labelledby="publms-receipt-summary">
				<h3 id="publms-receipt-summary" class="publms-checkout__heading"><?php esc_html_e( 'Order summary', 'wpinterface-lms' ); ?></h3>
				<ul class="publms-receipt__items">
					<?php foreach ( (array) $args['items'] as $publms_item ) : ?>
						<li>
							<span class="publms-receipt__name"><?php echo esc_html( (string) $publms_item['name'] ); ?></span>
							<span class="publms-receipt__amount"><?php echo esc_html( (string) $publms_item['total'] ); ?></span>
							<?php if ( $publms_item['open'] ) : ?>
								<a class="publms-button publms-button--small publms-button--primary" href="<?php echo esc_url( (string) $publms_item['url'] ); ?>"><?php echo esc_html( (string) ( $publms_item['label'] ?? __( 'Start learning', 'wpinterface-lms' ) ) ); ?></a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>

				<dl class="publms-totals">
					<div><dt><?php esc_html_e( 'Subtotal', 'wpinterface-lms' ); ?></dt><dd><?php echo esc_html( (string) $args['subtotal'] ); ?></dd></div>
					<?php if ( '' !== $args['discount'] ) : ?>
						<div><dt>
							<?php
							/* translators: %s: coupon code. */
							echo esc_html( sprintf( __( 'Discount (%s)', 'wpinterface-lms' ), (string) $args['coupon'] ) );
							?>
						</dt><dd>−<?php echo esc_html( (string) $args['discount'] ); ?></dd></div>
					<?php endif; ?>
					<?php if ( '' !== $args['tax'] ) : ?>
						<div><dt>
							<?php
							/* translators: %s: tax name, e.g. VAT. */
							echo esc_html( $args['tax_included'] ? sprintf( __( 'Includes %s', 'wpinterface-lms' ), (string) $args['tax_label'] ) : (string) $args['tax_label'] );
							?>
						</dt><dd><?php echo esc_html( (string) $args['tax'] ); ?></dd></div>
					<?php endif; ?>
					<div class="publms-totals__total"><dt><?php esc_html_e( 'Total', 'wpinterface-lms' ); ?></dt><dd><?php echo esc_html( (string) $args['total'] ); ?></dd></div>
					<?php if ( '' !== $args['refunded'] ) : ?>
						<div><dt><?php esc_html_e( 'Refunded', 'wpinterface-lms' ); ?></dt><dd>−<?php echo esc_html( (string) $args['refunded'] ); ?></dd></div>
					<?php endif; ?>
				</dl>
				<?php if ( '' !== $args['method'] ) : ?>
					<p class="publms-muted">
						<?php
						/* translators: %s: payment method. */
						echo esc_html( sprintf( __( 'Payment method: %s', 'wpinterface-lms' ), (string) $args['method'] ) );
						?>
					</p>
				<?php endif; ?>
			</aside>
		</div>

	<?php elseif ( 'empty' === $publms_mode ) : ?>
		<?php foreach ( (array) ( $args['dropped'] ?? array() ) as $publms_line ) : ?>
			<p class="publms-notice publms-notice--error"><?php echo esc_html( (string) $publms_line ); ?></p>
		<?php endforeach; ?>
		<div class="publms-empty-state">
			<?php echo wp_kses( View::icon( 'book' ), \PublicLMS\Frontend\Kses::svg() ); ?>
			<p><?php esc_html_e( 'Your cart is empty. Pick a course and it waits for you here.', 'wpinterface-lms' ); ?></p>
			<?php if ( '' !== $args['courses_url'] ) : ?>
				<a class="publms-button publms-button--primary" href="<?php echo esc_url( (string) $args['courses_url'] ); ?>"><?php esc_html_e( 'Browse courses', 'wpinterface-lms' ); ?></a>
			<?php endif; ?>
		</div>

	<?php else : ?>
		<?php foreach ( (array) $args['dropped'] as $publms_line ) : ?>
			<p class="publms-notice publms-notice--error"><?php echo esc_html( (string) $publms_line ); ?></p>
		<?php endforeach; ?>
		<form id="publms-checkout-form" method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>" data-publms-once>
			<?php echo wp_kses( Checkout::fields( (string) ( $args['form_action'] ?? 'publms_checkout' ) ), \PublicLMS\Frontend\Kses::form() ); ?>
			<?php foreach ( (array) ( $args['form_fields'] ?? array() ) as $publms_field => $publms_value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( (string) $publms_field ); ?>" value="<?php echo esc_attr( (string) $publms_value ); ?>">
			<?php endforeach; ?>
			<?php
			// The form's default button: Enter in a field places the order, not a coupon button.
			?>
			<button type="submit" class="publms-hp" tabindex="-1" aria-hidden="true"><?php esc_html_e( 'Place order', 'wpinterface-lms' ); ?></button>
		</form>

		<div class="publms-checkout__layout">
			<div class="publms-checkout__main">
				<section class="publms-checkout__section" aria-labelledby="publms-cart-title">
					<h2 id="publms-cart-title" class="publms-checkout__heading">
						<?php
						$publms_count   = count( (array) $args['lines'] );
						$publms_courses = array() === array_filter( (array) $args['lines'], static fn( $line ): bool => 'course' !== ( $line['type'] ?? 'course' ) );
						if ( (string) ( $args['heading'] ?? '' ) !== '' ) {
							$publms_heading = (string) $args['heading'];
						} elseif ( $publms_courses ) {
							/* translators: %s: number of courses. */
							$publms_heading = 1 === $publms_count ? __( 'Your course', 'wpinterface-lms' ) : sprintf( __( 'Your %s courses', 'wpinterface-lms' ), number_format_i18n( $publms_count ) );
						} else {
							/* translators: %s: number of items (courses and bundles). */
							$publms_heading = sprintf( _n( 'Your %s item', 'Your %s items', $publms_count, 'wpinterface-lms' ), number_format_i18n( $publms_count ) );
						}
						echo esc_html( $publms_heading );
						?>
					</h2>
					<ul class="publms-cart">
						<?php foreach ( (array) $args['lines'] as $publms_line ) : ?>
							<li class="publms-cart__line">
								<span class="publms-cart__media">
									<?php
									if ( '' !== $publms_line['image'] ) {
										echo wp_kses( $publms_line['image'], \PublicLMS\Frontend\Kses::media() );
									} else {
										printf( '<span class="publms-cart__placeholder" aria-hidden="true">%s</span>', esc_html( mb_strtoupper( mb_substr( wp_strip_all_tags( (string) $publms_line['name'] ), 0, 1 ) ) ) );
									}
									?>
								</span>
								<span class="publms-cart__text">
									<a class="publms-cart__name" href="<?php echo esc_url( (string) $publms_line['url'] ); ?>"><?php echo esc_html( (string) $publms_line['name'] ); ?></a>
									<?php if ( '' !== $publms_line['author'] ) : ?>
										<span class="publms-muted">
											<?php
											echo esc_html(
												'course' === ( $publms_line['type'] ?? 'course' )
													/* translators: %s: instructor's name. */
													? sprintf( __( 'by %s', 'wpinterface-lms' ), (string) $publms_line['author'] )
													: (string) $publms_line['author']
											);
											?>
										</span>
									<?php endif; ?>
								</span>
								<span class="publms-cart__price">
									<?php if ( '' !== $publms_line['regular'] ) : ?>
										<del><?php echo esc_html( (string) $publms_line['regular'] ); ?></del>
									<?php endif; ?>
									<?php echo esc_html( (string) $publms_line['price'] ); ?>
								</span>
								<?php if ( $args['removable'] ?? true ) : ?>
								<form class="publms-cart__remove" method="post" action="<?php echo esc_url( FormHandler::action_url() ); ?>">
									<?php echo wp_kses( Checkout::fields( 'publms_cart_remove' ), \PublicLMS\Frontend\Kses::form() ); ?>
									<input type="hidden" name="item" value="<?php echo esc_attr( (string) $publms_line['ref'] ); ?>">
									<button type="submit" class="publms-button publms-button--quiet publms-button--small">
										<?php esc_html_e( 'Remove', 'wpinterface-lms' ); ?>
										<span class="screen-reader-text"><?php echo esc_html( (string) $publms_line['name'] ); ?></span>
									</button>
								</form>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>

				<section class="publms-checkout__section" aria-labelledby="publms-you-title">
					<h2 id="publms-you-title" class="publms-checkout__heading"><?php esc_html_e( 'Your details', 'wpinterface-lms' ); ?></h2>
					<?php if ( ! $args['guest'] ) : ?>
						<p class="publms-checkout__who">
							<?php
							/* translators: 1: name, 2: email address. */
							echo esc_html( sprintf( __( 'Buying as %1$s (%2$s). Your courses go to this account.', 'wpinterface-lms' ), (string) $args['user_name'], (string) $args['user_email'] ) );
							?>
						</p>
					<?php elseif ( $args['guest_allowed'] ) : ?>
						<p class="publms-muted">
							<?php esc_html_e( 'We make an account for you so you can come back to your courses, and email you a link to choose a password.', 'wpinterface-lms' ); ?>
							<a href="<?php echo esc_url( (string) $args['login_url'] ); ?>"><?php esc_html_e( 'Already have an account? Log in.', 'wpinterface-lms' ); ?></a>
						</p>
						<div class="publms-checkout__fields">
							<p class="publms-field">
								<label for="publms-name"><?php esc_html_e( 'Full name', 'wpinterface-lms' ); ?></label>
								<input class="publms-input" id="publms-name" name="name" type="text" autocomplete="name" required form="publms-checkout-form" value="<?php echo esc_attr( Checkout::kept( 'name' ) ); ?>">
							</p>
							<p class="publms-field">
								<label for="publms-email"><?php esc_html_e( 'Email address', 'wpinterface-lms' ); ?></label>
								<input class="publms-input" id="publms-email" name="email" type="email" autocomplete="email" required form="publms-checkout-form" value="<?php echo esc_attr( Checkout::kept( 'email' ) ); ?>">
							</p>
						</div>
						<p class="publms-hp" aria-hidden="true">
							<label for="publms-website"><?php esc_html_e( 'Leave this empty', 'wpinterface-lms' ); ?></label>
							<input id="publms-website" name="publms_website" type="text" tabindex="-1" autocomplete="off" form="publms-checkout-form">
						</p>
					<?php else : ?>
						<p>
							<a class="publms-button publms-button--primary" href="<?php echo esc_url( (string) $args['login_url'] ); ?>"><?php esc_html_e( 'Log in to buy', 'wpinterface-lms' ); ?></a>
						</p>
					<?php endif; ?>

					<?php
					/**
					 * Fires in "Your details" at checkout, for fields that join the order form
					 * (form="publms-checkout-form"). Pro adds "This is a gift".
					 *
					 * @since 0.7.0
					 * @param array<string, mixed> $args Checkout data.
					 */
					do_action( 'publms_checkout_details', $args );
					?>

					<?php if ( $args['tax_varies'] ) : ?>
						<form class="publms-checkout__country" method="get" data-publms-autosubmit>
							<label for="publms-country"><?php esc_html_e( 'Country', 'wpinterface-lms' ); ?></label>
							<select class="publms-input" id="publms-country" name="country">
								<option value=""><?php esc_html_e( 'Somewhere else', 'wpinterface-lms' ); ?></option>
								<?php foreach ( (array) $args['countries'] as $publms_code => $publms_country ) : ?>
									<option value="<?php echo esc_attr( (string) $publms_code ); ?>" <?php selected( $args['country'], $publms_code ); ?>><?php echo esc_html( (string) $publms_country ); ?></option>
								<?php endforeach; ?>
							</select>
							<button type="submit" class="publms-button publms-button--small" data-publms-apply><?php esc_html_e( 'Update total', 'wpinterface-lms' ); ?></button>
						</form>
						<input type="hidden" name="country" value="<?php echo esc_attr( (string) $args['country'] ); ?>" form="publms-checkout-form">
					<?php endif; ?>
				</section>

				<?php if ( $args['needs_payment'] ) : ?>
					<section class="publms-checkout__section" aria-labelledby="publms-pay-title">
						<h2 id="publms-pay-title" class="publms-checkout__heading"><?php esc_html_e( 'How you’ll pay', 'wpinterface-lms' ); ?></h2>
						<?php if ( array() === $args['gateways'] ) : ?>
							<p class="publms-notice publms-notice--error"><?php esc_html_e( 'This store cannot take payments yet. Please try again later.', 'wpinterface-lms' ); ?></p>
						<?php else : ?>
							<?php
							$publms_kept_gateway = Checkout::kept( 'gateway' );
							$publms_gateway_ids  = array_map( 'strval', array_column( (array) $args['gateways'], 'id' ) );
							$publms_chosen       = in_array( $publms_kept_gateway, $publms_gateway_ids, true ) ? $publms_kept_gateway : (string) ( $publms_gateway_ids[0] ?? '' );
							?>
							<fieldset class="publms-choices">
								<legend class="screen-reader-text"><?php esc_html_e( 'Payment method', 'wpinterface-lms' ); ?></legend>
								<?php foreach ( (array) $args['gateways'] as $publms_gateway ) : ?>
									<label class="publms-choice publms-pay-choice">
										<input type="radio" name="gateway" value="<?php echo esc_attr( (string) $publms_gateway['id'] ); ?>" form="publms-checkout-form" required <?php checked( $publms_chosen, (string) $publms_gateway['id'] ); ?>>
										<span>
											<strong><?php echo esc_html( (string) $publms_gateway['title'] ); ?></strong>
											<?php if ( $publms_gateway['test'] ) : ?>
												<span class="publms-pill"><?php esc_html_e( 'Test mode', 'wpinterface-lms' ); ?></span>
											<?php endif; ?>
											<span class="publms-muted publms-pay-choice__note"><?php echo esc_html( (string) $publms_gateway['description'] ); ?></span>
										</span>
									</label>
								<?php endforeach; ?>
							</fieldset>
						<?php endif; ?>
					</section>
				<?php endif; ?>
			</div>

			<aside class="publms-checkout__summary" aria-labelledby="publms-summary-title">
				<h2 id="publms-summary-title" class="publms-checkout__heading"><?php esc_html_e( 'Order summary', 'wpinterface-lms' ); ?></h2>
				<dl class="publms-totals">
					<div><dt><?php esc_html_e( 'Subtotal', 'wpinterface-lms' ); ?></dt><dd><?php echo esc_html( (string) $args['subtotal'] ); ?></dd></div>
					<?php if ( '' !== $args['discount'] ) : ?>
						<div class="publms-totals__discount">
							<dt>
								<?php
								/* translators: %s: coupon code. */
								echo esc_html( sprintf( __( 'Coupon %s', 'wpinterface-lms' ), (string) $args['coupon'] ) );
								?>
								<button type="submit" class="publms-link-button" form="publms-checkout-form" name="publms_coupon_remove" value="1" formnovalidate><?php esc_html_e( 'Remove', 'wpinterface-lms' ); ?></button>
							</dt>
							<dd>−<?php echo esc_html( (string) $args['discount'] ); ?></dd>
						</div>
					<?php endif; ?>
					<?php if ( '' !== $args['tax'] ) : ?>
						<div><dt>
							<?php
							/* translators: %s: tax name, e.g. VAT. */
							echo esc_html( $args['tax_included'] ? sprintf( __( 'Includes %s', 'wpinterface-lms' ), (string) $args['tax_label'] ) : (string) $args['tax_label'] );
							?>
						</dt><dd><?php echo esc_html( (string) $args['tax'] ); ?></dd></div>
					<?php endif; ?>
					<div class="publms-totals__total"><dt><?php echo esc_html( (string) ( $args['total_label'] ?? __( 'Total', 'wpinterface-lms' ) ) ); ?></dt><dd><?php echo esc_html( (string) $args['total'] ); ?></dd></div>
				</dl>
				<?php if ( '' !== (string) ( $args['recurring'] ?? '' ) ) : ?>
					<p class="publms-checkout__recurring"><?php echo esc_html( (string) $args['recurring'] ); ?></p>
				<?php endif; ?>

				<?php if ( '' === $args['coupon'] && ( $args['coupons'] ?? true ) ) : ?>
					<details class="publms-coupon"<?php echo '' !== $args['coupon_error'] ? ' open' : ''; ?>>
						<summary><?php esc_html_e( 'Have a coupon code?', 'wpinterface-lms' ); ?></summary>
						<div class="publms-coupon__form">
							<label class="screen-reader-text" for="publms-coupon"><?php esc_html_e( 'Coupon code', 'wpinterface-lms' ); ?></label>
							<input class="publms-input" id="publms-coupon" name="coupon" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="50" form="publms-checkout-form" data-publms-coupon>
							<button type="submit" class="publms-button" form="publms-checkout-form" name="publms_coupon_apply" value="1" formnovalidate data-publms-coupon-apply><?php esc_html_e( 'Apply', 'wpinterface-lms' ); ?></button>
						</div>
					</details>
				<?php endif; ?>

				<?php if ( ! $args['guest'] || $args['guest_allowed'] ) : ?>
					<button type="submit" form="publms-checkout-form" class="publms-button publms-button--primary publms-button--wide publms-checkout__place"<?php disabled( $args['needs_payment'] && array() === $args['gateways'] ); ?>>
						<?php
						echo esc_html(
							(string) ( $args['place_label'] ?? '' ) !== ''
								? (string) $args['place_label']
								: ( $args['needs_payment']
									/* translators: %s: total to pay. */
									? sprintf( __( 'Place order · %s', 'wpinterface-lms' ), (string) $args['total'] )
									: __( 'Get my courses', 'wpinterface-lms' ) )
						);
						?>
					</button>
				<?php endif; ?>
				<p class="publms-checkout__fine publms-muted">
					<?php
					echo esc_html(
						(string) ( $args['fine'] ?? '' ) !== '' ? (string) $args['fine'] : ( ! $args['needs_payment']
							? __( 'Nothing to pay. Your courses open right away.', 'wpinterface-lms' )
							: ( $args['offsite']
								? __( 'Card and PayPal payments happen on the payment service’s own secure page. Your courses open as soon as the payment is confirmed.', 'wpinterface-lms' )
								: __( 'Your courses open as soon as the payment is confirmed.', 'wpinterface-lms' ) ) )
					);
					?>
				</p>
			</aside>
		</div>
	<?php endif; ?>
</div>
