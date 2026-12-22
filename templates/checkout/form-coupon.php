<?php
/**
 * Kanzoo standalone coupon form.
 *
 * Overrides WooCommerce `checkout/form-coupon.php`. The Kanzoo checkout renders its own
 * discount widget inside the order summary, so this template only appears when another
 * extension calls `woocommerce_checkout_coupon_form()` directly. It keeps the WooCommerce
 * form class and field names so the stock checkout script handles it.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.5
 *
 * @var WC_Checkout $checkout Checkout instance.
 */

defined( 'ABSPATH' ) || exit;

if ( ! wc_coupons_enabled() ) {
	return;
}
?>
<div class="woocommerce-form-coupon-toggle kcp-coupon-toggle">
	<?php
	wc_print_notice(
		apply_filters(
			'woocommerce_checkout_coupon_message',
			sprintf(
				/* translators: %s: coupon link. */
				esc_html__( 'Have a discount code? %s', 'kanzoo-commerce-pages' ),
				'<a href="#" role="button" aria-controls="woocommerce-checkout-form-coupon" aria-expanded="false" class="showcoupon">' . esc_html__( 'Enter it here', 'kanzoo-commerce-pages' ) . '</a>'
			)
		),
		'notice'
	);
	?>
</div>

<form class="checkout_coupon woocommerce-form-coupon kcp-coupon kcp-coupon--standalone" method="post" style="display:none" id="woocommerce-checkout-form-coupon">
	<p class="kcp-coupon__intro"><?php esc_html_e( 'If you have a discount code, apply it below.', 'kanzoo-commerce-pages' ); ?></p>

	<div class="kcp-coupon__row">
		<label class="screen-reader-text" for="coupon_code"><?php esc_html_e( 'Discount code', 'kanzoo-commerce-pages' ); ?></label>
		<input type="text" name="coupon_code" class="input-text kcp-coupon__input" placeholder="<?php esc_attr_e( 'Discount code', 'kanzoo-commerce-pages' ); ?>" id="coupon_code" value="" />
		<button type="submit" class="button kcp-button kcp-button--secondary" name="apply_coupon" value="<?php esc_attr_e( 'Apply', 'kanzoo-commerce-pages' ); ?>"><?php esc_html_e( 'Apply', 'kanzoo-commerce-pages' ); ?></button>
	</div>

	<?php wp_nonce_field( 'woocommerce-apply-coupon', 'woocommerce-apply-coupon-nonce' ); ?>
</form>
