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
 * @version 1.3.5
 *
 * @var WC_Checkout             $checkout           Checkout instance.
 * @var WC_Payment_Gateway[]    $available_gateways Available gateways.
 * @var bool                    $has_chosen_gateway Whether the server chose a gateway. WooCommerce 11.4+.
 * @var string                  $order_button_text  Submit button label.
 */

use Kanzoo\CommercePages\Plugin;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_legal = Plugin::instance()->get( 'legal' );

/*
 * The total inside the button is rendered server-side on every pass. WooCommerce replaces
 * this whole `.woocommerce-checkout-payment` block through its own `update_order_review`
 * fragment, so a change of shipping method, coupon, tax, fee, country or gateway brings
 * back a freshly calculated figure — there is no second source of truth to drift.
 */
$kcp_button_total = '';

if ( Settings::flag( 'checkout', 'button_show_total' ) && WC()->cart ) {
	// Plain text in an attribute, which the stylesheet prints. WooCommerce replaces everything
	// inside the button with its text whenever a payment method is chosen, and on page load.
	$kcp_button_total = trim( html_entity_decode( wp_strip_all_tags( (string) WC()->cart->get_total() ), ENT_QUOTES, 'UTF-8' ) );
}

if ( ! wp_doing_ajax() ) {
	do_action( 'woocommerce_review_order_before_payment' );
}
?>
<div id="payment" class="woocommerce-checkout-payment kcp-payment">
	<?php if ( WC()->cart && WC()->cart->needs_payment() ) : ?>
		<?php // data-preselected tells WooCommerce's script whether the server already chose a method. ?>
		<ul class="wc_payment_methods payment_methods methods kcp-payment__methods" aria-label="<?php esc_attr_e( 'Payment methods', 'kanzoo-commerce-pages' ); ?>" data-preselected="<?php echo esc_attr( ( $has_chosen_gateway ?? true ) ? 'yes' : 'no' ); ?>">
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

		<?php
		if ( $kcp_legal ) {
			kcp_get_template( 'checkout/section-legal', array( 'legal' => $kcp_legal ) );
		}
		?>

		<?php do_action( 'woocommerce_review_order_before_submit' ); ?>

		<?php
		echo apply_filters( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce core filter, markup escaped before filtering.
			'woocommerce_order_button_html',
			'<button type="submit" class="button alt kcp-button kcp-button--primary kcp-place-order__button' . esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ) . '" name="woocommerce_checkout_place_order" id="place_order" value="' . esc_attr( $order_button_text ) . '" data-value="' . esc_attr( $order_button_text ) . '"' . ( '' !== $kcp_button_total ? ' data-kcp-total="' . esc_attr( $kcp_button_total ) . '"' : '' ) . '>' . esc_html( $order_button_text ) . '</button>'
		);
		?>

		<?php do_action( 'woocommerce_review_order_after_submit' ); ?>

		<?php wp_nonce_field( 'woocommerce-process_checkout', 'woocommerce-process-checkout-nonce' ); ?>
	</div>
</div>
<?php
if ( ! wp_doing_ajax() ) {
	do_action( 'woocommerce_review_order_after_payment' );
}
