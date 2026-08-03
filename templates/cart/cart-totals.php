<?php
/**
 * Kanzoo cart totals.
 *
 * Overrides WooCommerce `cart/cart-totals.php`. The table and its WooCommerce class names
 * are kept because extensions inject `<tr>` rows through the cart totals hooks fired here.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;
?>
<div class="cart_totals kcp-cart__totals-card <?php echo WC()->customer->has_calculated_shipping() ? 'calculated_shipping' : ''; ?>">

	<?php do_action( 'woocommerce_before_cart_totals' ); ?>

	<div class="kcp-cart__totals-inner">
		<h2 class="kcp-cart__totals-title"><?php esc_html_e( 'Order summary', 'kanzoo-commerce-pages' ); ?></h2>

		<table cellspacing="0" class="shop_table shop_table_responsive kcp-cart__totals-table">
			<caption class="screen-reader-text"><?php esc_html_e( 'Cart totals', 'kanzoo-commerce-pages' ); ?></caption>

			<tr class="cart-subtotal">
				<th scope="row"><?php esc_html_e( 'Subtotal', 'kanzoo-commerce-pages' ); ?></th>
				<td data-title="<?php esc_attr_e( 'Subtotal', 'kanzoo-commerce-pages' ); ?>"><?php wc_cart_totals_subtotal_html(); ?></td>
			</tr>

			<?php foreach ( WC()->cart->get_coupons() as $kcp_code => $kcp_coupon ) : ?>
				<tr class="cart-discount coupon-<?php echo esc_attr( sanitize_title( $kcp_code ) ); ?>">
					<th scope="row"><?php wc_cart_totals_coupon_label( $kcp_coupon ); ?></th>
					<td data-title="<?php echo esc_attr( wc_cart_totals_coupon_label( $kcp_coupon, false ) ); ?>"><?php wc_cart_totals_coupon_html( $kcp_coupon ); ?></td>
				</tr>
			<?php endforeach; ?>

			<?php if ( WC()->cart->needs_shipping() && WC()->cart->show_shipping() ) : ?>

				<?php do_action( 'woocommerce_cart_totals_before_shipping' ); ?>

				<?php wc_cart_totals_shipping_html(); ?>

				<?php do_action( 'woocommerce_cart_totals_after_shipping' ); ?>

			<?php elseif ( WC()->cart->needs_shipping() && 'yes' === get_option( 'woocommerce_enable_shipping_calc' ) && Settings::flag( 'cart', 'show_shipping_calculator' ) ) : ?>

				<tr class="shipping">
					<th scope="row"><?php esc_html_e( 'Shipping', 'kanzoo-commerce-pages' ); ?></th>
					<td data-title="<?php esc_attr_e( 'Shipping', 'kanzoo-commerce-pages' ); ?>"><?php woocommerce_shipping_calculator(); ?></td>
				</tr>

			<?php endif; ?>

			<?php foreach ( WC()->cart->get_fees() as $kcp_fee ) : ?>
				<tr class="fee">
					<th scope="row"><?php echo esc_html( $kcp_fee->name ); ?></th>
					<td data-title="<?php echo esc_attr( $kcp_fee->name ); ?>"><?php wc_cart_totals_fee_html( $kcp_fee ); ?></td>
				</tr>
			<?php endforeach; ?>

			<?php
			if ( wc_tax_enabled() && ! WC()->cart->display_prices_including_tax() ) {
				$kcp_taxable_address = WC()->customer->get_taxable_address();
				$kcp_estimated_text  = '';

				if ( WC()->customer->is_customer_outside_base() && ! WC()->customer->has_calculated_shipping() ) {
					$kcp_estimated_text = sprintf(
						/* translators: %s: location. */
						' <small>' . esc_html__( '(estimated for %s)', 'kanzoo-commerce-pages' ) . '</small>',
						WC()->countries->estimated_for_prefix( $kcp_taxable_address[0] ) . WC()->countries->countries[ $kcp_taxable_address[0] ]
					);
				}

				if ( 'itemized' === get_option( 'woocommerce_tax_total_display' ) ) {
					foreach ( WC()->cart->get_tax_totals() as $kcp_code => $kcp_tax ) {
						?>
						<tr class="tax-rate tax-rate-<?php echo esc_attr( sanitize_title( $kcp_code ) ); ?>">
							<th scope="row"><?php echo esc_html( $kcp_tax->label ) . wp_kses_post( $kcp_estimated_text ); ?></th>
							<td data-title="<?php echo esc_attr( $kcp_tax->label ); ?>"><?php echo wp_kses_post( $kcp_tax->formatted_amount ); ?></td>
						</tr>
						<?php
					}
				} else {
					?>
					<tr class="tax-total">
						<th scope="row"><?php echo esc_html( WC()->countries->tax_or_vat() ) . wp_kses_post( $kcp_estimated_text ); ?></th>
						<td data-title="<?php echo esc_attr( WC()->countries->tax_or_vat() ); ?>"><?php wc_cart_totals_taxes_total_html(); ?></td>
					</tr>
					<?php
				}
			}
			?>

			<?php do_action( 'woocommerce_cart_totals_before_order_total' ); ?>

			<tr class="order-total kcp-cart__grand-total">
				<th scope="row"><?php esc_html_e( 'Total', 'kanzoo-commerce-pages' ); ?></th>
				<td data-title="<?php esc_attr_e( 'Total', 'kanzoo-commerce-pages' ); ?>"><?php wc_cart_totals_order_total_html(); ?></td>
			</tr>

			<?php do_action( 'woocommerce_cart_totals_after_order_total' ); ?>
		</table>

		<div class="wc-proceed-to-checkout kcp-cart__proceed">
			<?php do_action( 'woocommerce_proceed_to_checkout' ); ?>
		</div>
	</div>

	<?php do_action( 'woocommerce_after_cart_totals' ); ?>

</div>
