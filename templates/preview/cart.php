<?php
/**
 * Cart preview with sample data.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 */

use Kanzoo\CommercePages\Preview;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_sample = Preview::sample_data();
$kcp_layout = (string) Settings::get( 'cart', 'layout', 'split' );
?>
<div class="<?php echo esc_attr( kcp_wrapper_classes( 'cart' ) ); ?>">
	<div class="kcp-checkout__inner">

		<?php if ( '' !== Settings::text( 'cart', 'heading_text' ) ) : ?>
			<h1 class="kcp-cart__title"><?php echo esc_html( Settings::text( 'cart', 'heading_text' ) ); ?></h1>
		<?php endif; ?>

		<div class="kcp-cart__grid kcp-cart__grid--<?php echo esc_attr( $kcp_layout ); ?>">

			<div class="kcp-cart__items">
				<table class="shop_table kcp-cart__table">
					<tbody>
						<?php foreach ( (array) $kcp_sample['items'] as $kcp_index => $kcp_item ) : ?>
							<tr class="cart_item kcp-cart-item">
								<td class="product-remove kcp-cart-item__remove">
									<span class="kcp-remove"><?php echo kcp_icon( 'x', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
								</td>
								<td class="product-thumbnail kcp-cart-item__media">
									<?php echo wp_kses_post( wc_placeholder_img( 'woocommerce_thumbnail', array( 'class' => 'kcp-cart-item__image', 'alt' => '' ) ) ); ?>
								</td>
								<td class="product-name kcp-cart-item__info">
									<span class="kcp-cart-item__name"><?php echo esc_html( (string) $kcp_item['name'] ); ?></span>
									<span class="kcp-cart-item__variation"><?php echo esc_html( (string) $kcp_item['variation'] ); ?></span>
									<span class="kcp-cart-item__stock kcp-cart-item__stock--in"><?php esc_html_e( 'In stock', 'kanzoo-commerce-pages' ); ?></span>
								</td>
								<td class="product-price kcp-cart-item__price"><?php echo esc_html( (string) $kcp_item['price'] ); ?></td>
								<td class="product-quantity kcp-cart-item__qty">
									<?php if ( 'plain' === Settings::get( 'cart', 'qty_style', 'stepper' ) ) : ?>
										<div class="kcp-qty kcp-qty--plain">
											<input type="number" class="qty" value="<?php echo esc_attr( (string) $kcp_item['qty'] ); ?>" readonly />
										</div>
									<?php else : ?>
										<div class="kcp-qty">
											<span class="kcp-qty__button"><?php echo kcp_icon( 'minus', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
											<input type="number" class="qty" value="<?php echo esc_attr( (string) $kcp_item['qty'] ); ?>" readonly />
											<span class="kcp-qty__button"><?php echo kcp_icon( 'plus', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
										</div>
									<?php endif; ?>
								</td>
								<td class="product-subtotal kcp-cart-item__subtotal"><?php echo esc_html( (string) $kcp_item['price'] ); ?></td>
							</tr>
						<?php endforeach; ?>

						<tr class="kcp-cart__actions-row">
							<td colspan="6" class="kcp-cart__actions">
								<?php if ( Settings::flag( 'cart', 'show_coupon' ) ) : ?>
									<div class="kcp-cart__coupon">
										<input type="text" class="kcp-coupon__input" placeholder="<?php esc_attr_e( 'Coupon code', 'kanzoo-commerce-pages' ); ?>" disabled />
										<button type="button" class="kcp-button kcp-button--secondary" aria-disabled="true" tabindex="-1"><?php esc_html_e( 'Apply coupon', 'kanzoo-commerce-pages' ); ?></button>
									</div>
								<?php endif; ?>
								<button type="button" class="kcp-button kcp-button--ghost" aria-disabled="true" tabindex="-1"><?php esc_html_e( 'Update cart', 'kanzoo-commerce-pages' ); ?></button>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="kcp-cart__continue">
					<span class="kcp-link kcp-link--back">
						<?php echo kcp_icon( 'arrowback', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
						<?php echo esc_html( Settings::text( 'cart', 'continue_text' ) ); ?>
					</span>
				</p>
			</div>

			<div class="kcp-cart__totals<?php echo Settings::flag( 'cart', 'sticky_totals' ) ? ' kcp-cart__totals--sticky' : ''; ?>">
				<div class="kcp-cart__totals-card">
					<div class="kcp-cart__totals-inner">
						<h2 class="kcp-cart__totals-title"><?php esc_html_e( 'Order summary', 'kanzoo-commerce-pages' ); ?></h2>

						<table class="shop_table kcp-cart__totals-table">
							<?php foreach ( (array) $kcp_sample['totals'] as $kcp_label => $kcp_value ) : ?>
								<tr>
									<th scope="row"><?php echo esc_html( (string) $kcp_label ); ?></th>
									<td><?php echo esc_html( (string) $kcp_value ); ?></td>
								</tr>
							<?php endforeach; ?>
							<tr class="order-total kcp-cart__grand-total">
								<th scope="row"><?php esc_html_e( 'Total', 'kanzoo-commerce-pages' ); ?></th>
								<td><?php echo esc_html( (string) $kcp_sample['total'] ); ?></td>
							</tr>
						</table>

						<div class="kcp-cart__proceed">
							<span class="kcp-button kcp-button--primary kcp-button--block"><?php echo esc_html( Settings::text( 'cart', 'checkout_button_text' ) ); ?></span>
						</div>
					</div>
				</div>
			</div>

		</div>
	</div>
</div>
