<?php
/**
 * Kanzoo payment box.
 *
 * Overrides WooCommerce `checkout/payment.php`. The `#payment`,
 * `.woocommerce-checkout-payment`, `.payment_methods` and `#place_order` hooks and class
 * names are preserved because WooCommerce's checkout script and every payment gateway
 * depend on them. The WooCommerce checkout nonce is rendered here exactly as it is in the
 * stock template.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var WC_Checkout             $checkout           Checkout instance.
 * @var WC_Payment_Gateway[]    $available_gateways Available gateways.
 * @var string                  $order_button_text  Submit button label.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_privacy = Settings::text( 'checkout', 'privacy_text' );
?>
<div id="payment" class="woocommerce-checkout-payment kcp-payment">
	<?php if ( WC()->cart->needs_payment() ) : ?>
		<ul class="wc_payment_methods payment_methods methods kcp-payment__methods">
			<?php
			if ( ! empty( $available_gateways ) ) {
				foreach ( $available_gateways as $kcp_gateway ) {
					wc_get_template( 'checkout/payment-method.php', array( 'gateway' => $kcp_gateway ) );
				}
			} else {
				echo '<li class="woocommerce-notice woocommerce-notice--info woocommerce-info kcp-payment__empty">';
				echo wp_kses_post(
					apply_filters(
						'woocommerce_no_available_payment_methods_message',
						WC()->customer->get_billing_country()
							? esc_html__( 'Sorry, it seems that there are no payment methods available for your location. Please contact us if you need help or wish to make alternative arrangements.', 'woocommerce' )
							: esc_html__( 'Please fill in your details above to see available payment methods.', 'woocommerce' )
					)
				);
				echo '</li>';
			}
			?>
		</ul>
	<?php endif; ?>

	<div class="form-row place-order kcp-place-order">
		<noscript>
			<?php
			printf(
				/* translators: %s: submit button text. */
				esc_html__( 'Since your browser does not support JavaScript, or it is disabled, please ensure you click the %1$s button before placing your order. You may be charged more than the amount stated above if you fail to do so.', 'woocommerce' ),
				'<em>' . esc_html__( 'Update totals', 'woocommerce' ) . '</em>'
			);
			?>
			<br /><button type="submit" class="button alt kcp-button" name="woocommerce_checkout_update_totals" value="<?php esc_attr_e( 'Update totals', 'woocommerce' ); ?>"><?php esc_html_e( 'Update totals', 'woocommerce' ); ?></button>
		</noscript>

		<?php wc_get_template( 'checkout/terms.php' ); ?>

		<?php do_action( 'woocommerce_review_order_before_submit' ); ?>

		<?php
		echo apply_filters( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce core filter, markup escaped before filtering.
			'woocommerce_order_button_html',
			'<button type="submit" class="button alt kcp-button kcp-button--primary kcp-place-order__button' . esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ) . '" name="woocommerce_checkout_place_order" id="place_order" value="' . esc_attr( $order_button_text ) . '" data-value="' . esc_attr( $order_button_text ) . '"><span class="kcp-button__label">' . esc_html( $order_button_text ) . '</span><span class="kcp-button__spinner" aria-hidden="true"></span></button>'
		);
		?>

		<?php do_action( 'woocommerce_review_order_after_submit' ); ?>

		<?php wp_nonce_field( 'woocommerce-process_checkout', 'woocommerce-process-checkout-nonce' ); ?>
	</div>

	<?php if ( '' !== $kcp_privacy ) : ?>
		<div class="kcp-payment__privacy"><?php echo wp_kses_post( wpautop( $kcp_privacy ) ); ?></div>
	<?php endif; ?>
</div>
