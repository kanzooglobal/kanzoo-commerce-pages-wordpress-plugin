<?php
/**
 * Kanzoo order received page.
 *
 * Overrides WooCommerce `checkout/thankyou.php`. Every WooCommerce action is fired in the
 * original order, including the gateway specific `woocommerce_thankyou_{gateway}` action,
 * so gateway supplied confirmation content still appears.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.1
 *
 * @var WC_Order|false $order Order.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="woocommerce-order kcp-thankyou">

	<?php if ( $order ) : ?>

		<?php do_action( 'woocommerce_before_thankyou', $order->get_id() ); ?>

		<?php if ( $order->has_status( 'failed' ) ) : ?>

			<div class="kcp-thankyou__head kcp-thankyou__head--failed">
				<div class="kcp-thankyou__icon" aria-hidden="true"><?php echo kcp_icon( 'alert', 32 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></div>
				<h1 class="kcp-thankyou__title woocommerce-notice woocommerce-notice--error woocommerce-thankyou-order-failed">
					<?php esc_html_e( 'Your payment could not be processed', 'kanzoo-commerce-pages' ); ?>
				</h1>
				<p class="kcp-thankyou__subtitle">
					<?php
					$kcp_failed_default = __( 'Please try again, or use a different payment method.', 'kanzoo-commerce-pages' );
					$kcp_failed_text    = apply_filters( 'woocommerce_thankyou_order_failed_text', $kcp_failed_default, $order );
					echo wp_kses_post( is_string( $kcp_failed_text ) ? $kcp_failed_text : $kcp_failed_default );
					?>
				</p>
			</div>

			<p class="woocommerce-notice--error woocommerce-thankyou-order-failed-actions kcp-thankyou__actions">
				<a href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>" class="button pay kcp-button kcp-button--primary">
					<?php esc_html_e( 'Pay again', 'kanzoo-commerce-pages' ); ?>
				</a>
				<?php if ( is_user_logged_in() ) : ?>
					<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>" class="button pay kcp-button kcp-button--secondary">
						<?php esc_html_e( 'My account', 'kanzoo-commerce-pages' ); ?>
					</a>
				<?php endif; ?>
			</p>

		<?php else : ?>

			<?php
			// Not paid yet, or not going ahead. Such an order must not be called confirmed.
			$kcp_open_text = '';

			if ( $order->has_status( 'cancelled' ) ) {
				$kcp_open_text = __( 'This order has been cancelled.', 'kanzoo-commerce-pages' );
			} elseif ( $order->has_status( 'refunded' ) ) {
				$kcp_open_text = __( 'This order has been refunded.', 'kanzoo-commerce-pages' );
			} elseif ( $order->needs_payment() ) {
				$kcp_open_text = __( 'We have not received the payment for it yet.', 'kanzoo-commerce-pages' );
			}

			// On hold can be a bank transfer, a payment that is being checked or an order that the shop
			// confirms by telephone. Received is true for all of them, and WooCommerce sends its email.
			$kcp_open = '' !== $kcp_open_text || $order->has_status( 'on-hold' );
			?>

			<div class="kcp-thankyou__head<?php echo $kcp_open ? ' kcp-thankyou__head--open' : ''; ?>">
				<div class="kcp-thankyou__icon" aria-hidden="true"><?php echo kcp_icon( $kcp_open ? 'clock' : 'check', 32 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></div>
				<h1 class="kcp-thankyou__title woocommerce-notice woocommerce-notice--success woocommerce-thankyou-order-received">
					<?php
					echo wp_kses_post(
						apply_filters(
							'woocommerce_thankyou_order_received_text',
							$kcp_open ? __( 'Thank you. Your order has been received.', 'kanzoo-commerce-pages' ) : __( 'Thank you. Your order is confirmed.', 'kanzoo-commerce-pages' ),
							$order
						)
					);
					?>
				</h1>
				<p class="kcp-thankyou__subtitle">
					<?php
					if ( '' !== $kcp_open_text ) {
						echo esc_html( $kcp_open_text );
					} else {
						printf(
							/* translators: %s: customer first name. */
							esc_html__( 'A confirmation email is on its way, %s.', 'kanzoo-commerce-pages' ),
							esc_html( $order->get_billing_first_name() ? $order->get_billing_first_name() : __( 'thank you', 'kanzoo-commerce-pages' ) )
						);
					}
					?>
				</p>
			</div>

			<ul class="woocommerce-order-overview woocommerce-thankyou-order-details order_details kcp-order-overview">
				<li class="woocommerce-order-overview__order order kcp-order-overview__item">
					<span class="kcp-order-overview__label"><?php esc_html_e( 'Order number', 'kanzoo-commerce-pages' ); ?></span>
					<strong class="kcp-order-overview__value"><?php echo esc_html( $order->get_order_number() ); ?></strong>
				</li>

				<li class="woocommerce-order-overview__date date kcp-order-overview__item">
					<span class="kcp-order-overview__label"><?php esc_html_e( 'Date', 'kanzoo-commerce-pages' ); ?></span>
					<strong class="kcp-order-overview__value"><?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?></strong>
				</li>

				<?php if ( is_user_logged_in() && $order->get_user_id() === get_current_user_id() && $order->get_billing_email() ) : ?>
					<li class="woocommerce-order-overview__email email kcp-order-overview__item">
						<span class="kcp-order-overview__label"><?php esc_html_e( 'Email', 'kanzoo-commerce-pages' ); ?></span>
						<strong class="kcp-order-overview__value"><?php echo esc_html( $order->get_billing_email() ); ?></strong>
					</li>
				<?php endif; ?>

				<li class="woocommerce-order-overview__total total kcp-order-overview__item">
					<span class="kcp-order-overview__label"><?php esc_html_e( 'Total', 'kanzoo-commerce-pages' ); ?></span>
					<strong class="kcp-order-overview__value"><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></strong>
				</li>

				<?php if ( $order->get_payment_method_title() ) : ?>
					<li class="woocommerce-order-overview__payment-method method kcp-order-overview__item">
						<span class="kcp-order-overview__label"><?php esc_html_e( 'Payment method', 'kanzoo-commerce-pages' ); ?></span>
						<strong class="kcp-order-overview__value"><?php echo wp_kses_post( $order->get_payment_method_title() ); ?></strong>
					</li>
				<?php endif; ?>
			</ul>

		<?php endif; ?>

		<?php do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() ); ?>
		<?php do_action( 'woocommerce_thankyou', $order->get_id() ); ?>

	<?php else : ?>

		<div class="kcp-thankyou__head">
			<div class="kcp-thankyou__icon" aria-hidden="true"><?php echo kcp_icon( 'check', 32 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></div>
			<h1 class="kcp-thankyou__title woocommerce-notice woocommerce-notice--success woocommerce-thankyou-order-received">
				<?php echo wp_kses_post( apply_filters( 'woocommerce_thankyou_order_received_text', __( 'Thank you. Your order has been received.', 'kanzoo-commerce-pages' ), null ) ); ?>
			</h1>
		</div>

	<?php endif; ?>

</div>
