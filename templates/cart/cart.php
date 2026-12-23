<?php
/**
 * Kanzoo cart.
 *
 * Overrides WooCommerce `cart/cart.php`. The form, table and WooCommerce class names are
 * kept because the stock cart script and many extensions target them, and because
 * extensions inject additional `<tr>` rows through `woocommerce_cart_contents` and
 * `woocommerce_after_cart_contents`. The design is applied entirely in CSS.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.1
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_cart_ctrl  = kcp_controller( 'cart' );
$kcp_layout     = (string) Settings::get( 'cart', 'layout', 'split' );
$kcp_sticky     = Settings::flag( 'cart', 'sticky_totals' );
$kcp_qty_style  = (string) Settings::get( 'cart', 'qty_style', 'stepper' );
$kcp_ajax       = Settings::flag( 'cart', 'ajax_updates' );
$kcp_heading    = Settings::text( 'cart', 'heading_text' );
$kcp_continue   = $kcp_cart_ctrl instanceof \Kanzoo\CommercePages\Cart\Cart ? $kcp_cart_ctrl->continue_url() : wc_get_page_permalink( 'shop' );

do_action( 'woocommerce_before_cart' );
?>

<?php if ( '' !== $kcp_heading ) : ?>
	<h1 class="kcp-cart__title"><?php echo esc_html( $kcp_heading ); ?></h1>
<?php endif; ?>

<div class="kcp-cart__grid kcp-cart__grid--<?php echo esc_attr( $kcp_layout ); ?>"<?php echo $kcp_ajax ? ' data-kcp-cart-ajax="1"' : ''; ?>>

	<div class="kcp-cart__items">
		<form class="woocommerce-cart-form kcp-cart__form" action="<?php echo esc_url( wc_get_cart_url() ); ?>" method="post">
			<?php do_action( 'woocommerce_before_cart_table' ); ?>

			<table class="shop_table shop_table_responsive cart woocommerce-cart-form__contents kcp-cart__table" cellspacing="0">
				<caption class="screen-reader-text"><?php esc_html_e( 'Cart contents', 'kanzoo-commerce-pages' ); ?></caption>
				<thead>
					<tr>
						<th scope="col" class="product-remove"><span class="screen-reader-text"><?php esc_html_e( 'Remove item', 'kanzoo-commerce-pages' ); ?></span></th>
						<th scope="col" class="product-thumbnail"><span class="screen-reader-text"><?php esc_html_e( 'Thumbnail image', 'kanzoo-commerce-pages' ); ?></span></th>
						<th scope="col" class="product-name"><?php esc_html_e( 'Product', 'kanzoo-commerce-pages' ); ?></th>
						<th scope="col" class="product-price"><?php esc_html_e( 'Price', 'kanzoo-commerce-pages' ); ?></th>
						<th scope="col" class="product-quantity"><?php esc_html_e( 'Quantity', 'kanzoo-commerce-pages' ); ?></th>
						<th scope="col" class="product-subtotal"><?php esc_html_e( 'Subtotal', 'kanzoo-commerce-pages' ); ?></th>
					</tr>
				</thead>

				<tbody>
					<?php do_action( 'woocommerce_before_cart_contents' ); ?>

					<?php
					foreach ( WC()->cart->get_cart() as $kcp_item_key => $kcp_item ) {
						$kcp_product   = apply_filters( 'woocommerce_cart_item_product', $kcp_item['data'], $kcp_item, $kcp_item_key );
						$kcp_product_id = apply_filters( 'woocommerce_cart_item_product_id', $kcp_item['product_id'], $kcp_item, $kcp_item_key );

						if ( ! $kcp_product instanceof WC_Product || ! $kcp_product->exists() || $kcp_item['quantity'] <= 0 || ! apply_filters( 'woocommerce_cart_item_visible', true, $kcp_item, $kcp_item_key ) ) {
							continue;
						}

						$kcp_name      = method_exists( WC()->cart, 'get_item_product_name' ) ? WC()->cart->get_item_product_name( $kcp_item, $kcp_product ) : $kcp_product->get_name();
						$kcp_permalink = apply_filters( 'woocommerce_cart_item_permalink', $kcp_product->is_visible() ? $kcp_product->get_permalink( $kcp_item ) : '', $kcp_item, $kcp_item_key );
						?>
						<tr class="woocommerce-cart-form__cart-item <?php echo esc_attr( apply_filters( 'woocommerce_cart_item_class', 'cart_item kcp-cart-item', $kcp_item, $kcp_item_key ) ); ?>" data-kcp-cart-item="<?php echo esc_attr( $kcp_item_key ); ?>">

							<td class="product-remove kcp-cart-item__remove">
								<?php
								echo apply_filters( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce core filter output.
									'woocommerce_cart_item_remove_link',
									sprintf(
										'<a role="button" href="%s" class="remove kcp-remove" rel="nofollow" aria-label="%s" data-product_id="%s" data-product_sku="%s">%s</a>',
										esc_url( wc_get_cart_remove_url( $kcp_item_key ) ),
										/* translators: %s: product name. */
										esc_attr( sprintf( __( 'Remove %s from your cart', 'kanzoo-commerce-pages' ), wp_strip_all_tags( $kcp_product->get_name() ) ) ),
										esc_attr( (string) $kcp_product_id ),
										esc_attr( $kcp_product->get_sku() ),
										kcp_icon( 'x', 16 )
									),
									$kcp_item_key
								);
								?>
							</td>

							<td class="product-thumbnail kcp-cart-item__media">
								<?php
								$kcp_thumbnail = apply_filters( 'woocommerce_cart_item_thumbnail', $kcp_product->get_image( 'woocommerce_thumbnail', array( 'class' => 'kcp-cart-item__image', 'alt' => '' ) ), $kcp_item, $kcp_item_key );

								if ( ! $kcp_permalink ) {
									echo wp_kses_post( $kcp_thumbnail );
								} else {
									// The name beside it is the same link, so the picture is not one more stop for the Tab key.
									printf( '<a href="%s" tabindex="-1" aria-hidden="true">%s</a>', esc_url( $kcp_permalink ), wp_kses_post( $kcp_thumbnail ) );
								}
								?>
							</td>

							<td class="product-name kcp-cart-item__info" data-title="<?php esc_attr_e( 'Product', 'kanzoo-commerce-pages' ); ?>">
								<span class="kcp-cart-item__name">
									<?php
									if ( ! $kcp_permalink ) {
										echo wp_kses_post( apply_filters( 'woocommerce_cart_item_name', $kcp_name, $kcp_item, $kcp_item_key ) );
									} else {
										echo wp_kses_post( apply_filters( 'woocommerce_cart_item_name', sprintf( '<a href="%s">%s</a>', esc_url( $kcp_permalink ), $kcp_name ), $kcp_item, $kcp_item_key ) );
									}

									do_action( 'woocommerce_after_cart_item_name', $kcp_item, $kcp_item_key );
									?>
								</span>

								<?php
								$kcp_meta = wc_get_formatted_cart_item_data( $kcp_item, false, $kcp_name );
								if ( '' !== $kcp_meta ) :
									?>
									<span class="kcp-cart-item__variation"><?php echo wp_kses_post( $kcp_meta ); ?></span>
								<?php endif; ?>

								<?php if ( $kcp_product->backorders_require_notification() && $kcp_product->is_on_backorder( $kcp_item['quantity'] ) ) : ?>
									<span class="kcp-cart-item__stock kcp-cart-item__stock--backorder">
										<?php echo wp_kses_post( apply_filters( 'woocommerce_cart_item_backorder_notification', '<span class="backorder_notification">' . esc_html__( 'Available on backorder', 'kanzoo-commerce-pages' ) . '</span>', $kcp_product_id, $kcp_item, $kcp_item_key ) ); ?>
									</span>
								<?php elseif ( ! $kcp_product->is_in_stock() ) : ?>
									<span class="kcp-cart-item__stock kcp-cart-item__stock--out"><?php esc_html_e( 'Out of stock', 'kanzoo-commerce-pages' ); ?></span>
								<?php else : ?>
									<?php
									$kcp_stock_html = wc_get_stock_html( $kcp_product );
									if ( '' !== trim( (string) $kcp_stock_html ) ) :
										?>
										<span class="kcp-cart-item__stock kcp-cart-item__stock--in"><?php echo wp_kses_post( $kcp_stock_html ); ?></span>
									<?php endif; ?>
								<?php endif; ?>
							</td>

							<td class="product-price kcp-cart-item__price" data-title="<?php esc_attr_e( 'Price', 'kanzoo-commerce-pages' ); ?>" data-kcp-item-price>
								<?php echo wp_kses_post( apply_filters( 'woocommerce_cart_item_price', WC()->cart->get_product_price( $kcp_product ), $kcp_item, $kcp_item_key ) ); ?>
							</td>

							<td class="product-quantity kcp-cart-item__qty" data-title="<?php esc_attr_e( 'Quantity', 'kanzoo-commerce-pages' ); ?>">
								<?php
								if ( $kcp_product->is_sold_individually() ) {
									$kcp_min_quantity = 1;
									$kcp_max_quantity = 1;
								} else {
									$kcp_min_quantity = 0;
									$kcp_max_quantity = $kcp_product->get_max_purchase_quantity();
								}

								$kcp_quantity_html = woocommerce_quantity_input(
									array(
										'input_name'   => "cart[{$kcp_item_key}][qty]",
										'input_value'  => $kcp_item['quantity'],
										'max_value'    => $kcp_max_quantity,
										'min_value'    => $kcp_min_quantity,
										'product_name' => $kcp_product->get_name(),
										'classes'      => array( 'input-text', 'qty', 'text', 'kcp-qty__input' ),
									),
									$kcp_product,
									false
								);

								// Extensions replace the input here, for example to lock the quantity of a gift.
								$kcp_quantity_html = (string) apply_filters( 'woocommerce_cart_item_quantity', $kcp_quantity_html, $kcp_item_key, $kcp_item );

								if ( 'stepper' === $kcp_qty_style && str_contains( $kcp_quantity_html, 'kcp-qty__input' ) && ! $kcp_product->is_sold_individually() ) {
									printf(
										'<div class="kcp-qty" data-kcp-qty><button type="button" class="kcp-qty__button" data-kcp-qty-step="-1" aria-label="%1$s">%2$s</button>%3$s<button type="button" class="kcp-qty__button" data-kcp-qty-step="1" aria-label="%4$s">%5$s</button></div>',
										/* translators: %s: product name. */
										esc_attr( sprintf( __( 'Decrease quantity of %s', 'kanzoo-commerce-pages' ), wp_strip_all_tags( $kcp_product->get_name() ) ) ),
										kcp_icon( 'minus', 16 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
										$kcp_quantity_html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce generated markup.
										/* translators: %s: product name. */
										esc_attr( sprintf( __( 'Increase quantity of %s', 'kanzoo-commerce-pages' ), wp_strip_all_tags( $kcp_product->get_name() ) ) ),
										kcp_icon( 'plus', 16 ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
									);
								} else {
									echo '<div class="kcp-qty kcp-qty--plain" data-kcp-qty>' . $kcp_quantity_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce generated markup.
								}
								?>
							</td>

							<td class="product-subtotal kcp-cart-item__subtotal" data-title="<?php esc_attr_e( 'Subtotal', 'kanzoo-commerce-pages' ); ?>" data-kcp-item-subtotal>
								<?php echo wp_kses_post( apply_filters( 'woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal( $kcp_product, $kcp_item['quantity'] ), $kcp_item, $kcp_item_key ) ); ?>
							</td>
						</tr>
						<?php
					}
					?>

					<?php do_action( 'woocommerce_cart_contents' ); ?>

					<tr class="kcp-cart__actions-row">
						<td colspan="6" class="actions kcp-cart__actions">
							<?php if ( wc_coupons_enabled() && Settings::flag( 'cart', 'show_coupon' ) ) : ?>
								<div class="coupon kcp-cart__coupon">
									<label for="coupon_code" class="screen-reader-text"><?php esc_html_e( 'Coupon code', 'kanzoo-commerce-pages' ); ?></label>
									<input type="text" name="coupon_code" class="input-text kcp-coupon__input" id="coupon_code" value="" placeholder="<?php esc_attr_e( 'Coupon code', 'kanzoo-commerce-pages' ); ?>" />
									<button type="submit" class="button kcp-button kcp-button--secondary" name="apply_coupon" value="<?php esc_attr_e( 'Apply coupon', 'kanzoo-commerce-pages' ); ?>"><?php esc_html_e( 'Apply coupon', 'kanzoo-commerce-pages' ); ?></button>
									<?php do_action( 'woocommerce_cart_coupon' ); ?>
								</div>
							<?php endif; ?>

							<button type="submit" class="button kcp-button kcp-button--ghost kcp-cart__update" name="update_cart" value="<?php esc_attr_e( 'Update cart', 'kanzoo-commerce-pages' ); ?>"><?php esc_html_e( 'Update cart', 'kanzoo-commerce-pages' ); ?></button>

							<?php do_action( 'woocommerce_cart_actions' ); ?>

							<?php wp_nonce_field( 'woocommerce-cart', 'woocommerce-cart-nonce' ); ?>
						</td>
					</tr>

					<?php do_action( 'woocommerce_after_cart_contents' ); ?>
				</tbody>
			</table>

			<?php do_action( 'woocommerce_after_cart_table' ); ?>
		</form>

		<p class="kcp-cart__continue">
			<a class="kcp-link kcp-link--back" href="<?php echo esc_url( is_string( $kcp_continue ) ? $kcp_continue : home_url( '/' ) ); ?>">
				<?php echo kcp_icon( 'arrowback', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
				<?php echo esc_html( Settings::text( 'cart', 'continue_text' ) ); ?>
			</a>
		</p>
	</div>

	<div class="kcp-cart__totals<?php echo $kcp_sticky ? ' kcp-cart__totals--sticky' : ''; ?>">
		<?php do_action( 'woocommerce_before_cart_collaterals' ); ?>

		<div class="cart-collaterals kcp-cart__collaterals">
			<?php do_action( 'woocommerce_cart_collaterals' ); ?>
		</div>
	</div>

</div>

<?php if ( Settings::flag( 'cart', 'show_cross_sells' ) ) : ?>
	<div class="kcp-cart__cross-sells">
		<?php woocommerce_cross_sell_display(); ?>
	</div>
<?php endif; ?>

<?php do_action( 'woocommerce_after_cart' ); ?>
