<?php
/**
 * Kanzoo order summary.
 *
 * Overrides WooCommerce `checkout/review-order.php`. The table element and its
 * `woocommerce-checkout-review-order-table` class are kept because WooCommerce replaces
 * this exact selector on every AJAX refresh, and because extensions inject additional
 * `<tr>` rows through the review order hooks fired below.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.5
 *
 * @var WC_Checkout $checkout Checkout instance.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_cart        = WC()->cart;
$kcp_controller  = kcp_controller( 'checkout' );
$kcp_show_thumbs = Settings::flag( 'checkout', 'show_thumbnails' );
$kcp_show_badge  = Settings::flag( 'checkout', 'show_qty_badge' );
$kcp_show_coupon = Settings::flag( 'checkout', 'show_coupon' ) && wc_coupons_enabled();
?>
<table class="shop_table woocommerce-checkout-review-order-table kcp-summary__table">
	<caption class="screen-reader-text"><?php esc_html_e( 'Order summary', 'kanzoo-commerce-pages' ); ?></caption>
	<thead>
		<tr>
			<th class="product-name" scope="col"><?php esc_html_e( 'Product', 'kanzoo-commerce-pages' ); ?></th>
			<th class="product-total" scope="col"><?php esc_html_e( 'Subtotal', 'kanzoo-commerce-pages' ); ?></th>
		</tr>
	</thead>

	<tbody>
		<?php
		do_action( 'woocommerce_review_order_before_cart_contents' );

		foreach ( $kcp_cart->get_cart() as $kcp_item_key => $kcp_item ) {
			$kcp_product = apply_filters( 'woocommerce_cart_item_product', $kcp_item['data'], $kcp_item, $kcp_item_key );

			if ( ! $kcp_product || ! $kcp_product->exists() || $kcp_item['quantity'] <= 0 || ! apply_filters( 'woocommerce_checkout_cart_item_visible', true, $kcp_item, $kcp_item_key ) ) {
				continue;
			}

			$kcp_quantity  = wc_stock_amount( $kcp_item['quantity'] );
			$kcp_name      = method_exists( $kcp_cart, 'get_item_product_name' ) ? $kcp_cart->get_item_product_name( $kcp_item, $kcp_product ) : $kcp_product->get_name();
			$kcp_thumbnail = $kcp_show_thumbs
				? $kcp_product->get_image( 'woocommerce_thumbnail', array( 'class' => 'kcp-line__image', 'alt' => '' ) )
				: '';
			?>
			<tr class="<?php echo esc_attr( apply_filters( 'woocommerce_cart_item_class', 'cart_item kcp-line', $kcp_item, $kcp_item_key ) ); ?>">
				<td class="product-name kcp-line__cell">
					<div class="kcp-line__inner">
						<?php if ( '' !== $kcp_thumbnail ) : ?>
							<div class="kcp-line__media">
								<?php echo wp_kses_post( $kcp_thumbnail ); ?>
								<?php if ( $kcp_show_badge ) : ?>
									<span class="kcp-line__badge" aria-hidden="true"><?php echo esc_html( (string) $kcp_quantity ); ?></span>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<div class="kcp-line__info">
							<span class="kcp-line__name">
								<?php echo wp_kses_post( apply_filters( 'woocommerce_cart_item_name', $kcp_name, $kcp_item, $kcp_item_key ) ); ?>
							</span>

							<?php
							$kcp_item_data = wc_get_formatted_cart_item_data( $kcp_item, false, $kcp_name );
							if ( '' !== $kcp_item_data ) :
								?>
								<span class="kcp-line__variation"><?php echo wp_kses_post( $kcp_item_data ); ?></span>
							<?php endif; ?>

							<?php do_action( 'woocommerce_checkout_after_cart_item_meta', $kcp_item, $kcp_item_key ); ?>

							<span class="kcp-line__qty">
								<?php
								echo wp_kses_post(
									apply_filters(
										'woocommerce_checkout_cart_item_quantity',
										'<span class="product-quantity">' . sprintf(
											/* translators: %s: quantity. */
											esc_html__( 'Qty %s', 'kanzoo-commerce-pages' ),
											esc_html( (string) $kcp_quantity )
										) . '</span>',
										$kcp_item,
										$kcp_item_key
									)
								);
								?>
							</span>
						</div>
					</div>
				</td>
				<td class="product-total kcp-line__total">
					<?php echo wp_kses_post( apply_filters( 'woocommerce_cart_item_subtotal', $kcp_cart->get_product_subtotal( $kcp_product, $kcp_item['quantity'] ), $kcp_item, $kcp_item_key ) ); ?>
				</td>
			</tr>
			<?php
		}

		do_action( 'woocommerce_review_order_after_cart_contents' );
		?>

		<?php if ( $kcp_show_coupon ) : ?>
			<tr class="kcp-coupon-row">
				<td class="kcp-coupon-cell" colspan="2">
					<?php kcp_get_template( 'checkout/coupon-widget' ); ?>
				</td>
			</tr>
		<?php endif; ?>
	</tbody>

	<tfoot>
		<tr class="cart-subtotal">
			<th scope="row"><?php esc_html_e( 'Subtotal', 'kanzoo-commerce-pages' ); ?></th>
			<td data-title="<?php esc_attr_e( 'Subtotal', 'kanzoo-commerce-pages' ); ?>"><?php wc_cart_totals_subtotal_html(); ?></td>
		</tr>

		<?php foreach ( $kcp_cart->get_coupons() as $kcp_code => $kcp_coupon ) : ?>
			<tr class="cart-discount coupon-<?php echo esc_attr( sanitize_title( $kcp_code ) ); ?>">
				<th scope="row"><?php wc_cart_totals_coupon_label( $kcp_coupon ); ?></th>
				<td data-title="<?php echo esc_attr( wc_cart_totals_coupon_label( $kcp_coupon, false ) ); ?>"><?php wc_cart_totals_coupon_html( $kcp_coupon ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php if ( $kcp_cart->needs_shipping() && $kcp_cart->show_shipping() ) : ?>
			<?php do_action( 'woocommerce_review_order_before_shipping' ); ?>

			<tr class="woocommerce-shipping-totals shipping kcp-summary__shipping">
				<th scope="row"><?php esc_html_e( 'Shipping', 'kanzoo-commerce-pages' ); ?></th>
				<td data-title="<?php esc_attr_e( 'Shipping', 'kanzoo-commerce-pages' ); ?>">
					<?php
					// The selectable rates live in the delivery column; this row shows the
					// resulting cost so the totals stay complete.
					if ( $kcp_controller instanceof \Kanzoo\CommercePages\Checkout\Checkout && $kcp_controller->has_chosen_rate() ) {
						echo wp_kses_post( $kcp_cart->get_cart_shipping_total() );
					} else {
						// Without a method the cost is zero, which WooCommerce would print as "Free!".
						echo '<span class="kcp-summary__shipping-note">' . (
							WC()->customer && WC()->customer->has_calculated_shipping() && WC()->customer->get_shipping_country()
								? esc_html__( 'Not available for this address', 'kanzoo-commerce-pages' )
								: esc_html__( 'Enter your address to see available options', 'kanzoo-commerce-pages' )
						) . '</span>';
					}
					?>
				</td>
			</tr>

			<?php do_action( 'woocommerce_review_order_after_shipping' ); ?>
		<?php endif; ?>

		<?php foreach ( $kcp_cart->get_fees() as $kcp_fee ) : ?>
			<tr class="fee">
				<th scope="row"><?php echo esc_html( $kcp_fee->name ); ?></th>
				<td data-title="<?php echo esc_attr( $kcp_fee->name ); ?>"><?php wc_cart_totals_fee_html( $kcp_fee ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php if ( wc_tax_enabled() && ! $kcp_cart->display_prices_including_tax() ) : ?>
			<?php if ( 'itemized' === get_option( 'woocommerce_tax_total_display' ) ) : ?>
				<?php foreach ( $kcp_cart->get_tax_totals() as $kcp_code => $kcp_tax ) : ?>
					<tr class="tax-rate tax-rate-<?php echo esc_attr( sanitize_title( $kcp_code ) ); ?>">
						<th scope="row"><?php echo esc_html( $kcp_tax->label ); ?></th>
						<td data-title="<?php echo esc_attr( $kcp_tax->label ); ?>"><?php echo wp_kses_post( $kcp_tax->formatted_amount ); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php else : ?>
				<tr class="tax-total">
					<th scope="row"><?php echo esc_html( WC()->countries->tax_or_vat() ); ?></th>
					<td data-title="<?php echo esc_attr( WC()->countries->tax_or_vat() ); ?>"><?php wc_cart_totals_taxes_total_html(); ?></td>
				</tr>
			<?php endif; ?>
		<?php endif; ?>

		<?php do_action( 'woocommerce_review_order_before_order_total' ); ?>

		<tr class="order-total kcp-summary__total">
			<th scope="row"><?php esc_html_e( 'Total', 'kanzoo-commerce-pages' ); ?></th>
			<td data-title="<?php esc_attr_e( 'Total', 'kanzoo-commerce-pages' ); ?>"><?php wc_cart_totals_order_total_html(); ?></td>
		</tr>

		<?php do_action( 'woocommerce_review_order_after_order_total' ); ?>
	</tfoot>
</table>
