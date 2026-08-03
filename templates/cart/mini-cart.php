<?php
/**
 * Kanzoo mini cart contents.
 *
 * Overrides WooCommerce `cart/mini-cart.php`. The `woocommerce-mini-cart` class names are
 * preserved so the WooCommerce cart fragments script keeps refreshing this markup.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var bool $kcp_show_buttons Whether the action buttons are rendered. Supplied through
 *                            woocommerce_mini_cart(), which extracts its arguments.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_before_mini_cart' );

$kcp_show_buttons = ! isset( $kcp_show_buttons ) || (bool) $kcp_show_buttons;
?>

<?php if ( ! WC()->cart->is_empty() ) : ?>

	<ul class="woocommerce-mini-cart cart_list product_list_widget kcp-mini-cart__list">
		<?php
		do_action( 'woocommerce_before_mini_cart_contents' );

		foreach ( WC()->cart->get_cart() as $kcp_item_key => $kcp_item ) {
			$kcp_product    = apply_filters( 'woocommerce_cart_item_product', $kcp_item['data'], $kcp_item, $kcp_item_key );
			$kcp_product_id = apply_filters( 'woocommerce_cart_item_product_id', $kcp_item['product_id'], $kcp_item, $kcp_item_key );

			if ( ! $kcp_product || ! $kcp_product->exists() || $kcp_item['quantity'] <= 0 || ! apply_filters( 'woocommerce_widget_cart_item_visible', true, $kcp_item, $kcp_item_key ) ) {
				continue;
			}

			$kcp_name      = apply_filters( 'woocommerce_cart_item_name', $kcp_product->get_name(), $kcp_item, $kcp_item_key );
			$kcp_permalink = apply_filters( 'woocommerce_cart_item_permalink', $kcp_product->is_visible() ? $kcp_product->get_permalink( $kcp_item ) : '', $kcp_item, $kcp_item_key );
			$kcp_thumbnail = apply_filters( 'woocommerce_cart_item_thumbnail', $kcp_product->get_image( 'woocommerce_thumbnail', array( 'class' => 'kcp-mini-cart__image', 'alt' => '' ) ), $kcp_item, $kcp_item_key );
			?>
			<li class="woocommerce-mini-cart-item <?php echo esc_attr( apply_filters( 'woocommerce_mini_cart_item_class', 'mini_cart_item kcp-mini-cart__item', $kcp_item, $kcp_item_key ) ); ?>">
				<?php
				echo apply_filters( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce core filter output.
					'woocommerce_cart_item_remove_link',
					sprintf(
						'<a href="%s" class="remove remove_from_cart_button kcp-remove" aria-label="%s" data-product_id="%s" data-cart_item_key="%s" data-product_sku="%s">%s</a>',
						esc_url( wc_get_cart_remove_url( $kcp_item_key ) ),
						/* translators: %s: product name. */
						esc_attr( sprintf( __( 'Remove %s from your cart', 'kanzoo-commerce-pages' ), wp_strip_all_tags( $kcp_name ) ) ),
						esc_attr( (string) $kcp_product_id ),
						esc_attr( $kcp_item_key ),
						esc_attr( $kcp_product->get_sku() ),
						kcp_icon( 'x', 14 )
					),
					$kcp_item_key
				);
				?>

				<?php if ( $kcp_permalink ) : ?>
					<a href="<?php echo esc_url( $kcp_permalink ); ?>" class="kcp-mini-cart__link">
				<?php else : ?>
					<span class="kcp-mini-cart__link">
				<?php endif; ?>

					<span class="kcp-mini-cart__media"><?php echo wp_kses_post( $kcp_thumbnail ); ?></span>
					<span class="kcp-mini-cart__info">
						<span class="kcp-mini-cart__name"><?php echo wp_kses_post( $kcp_name ); ?></span>
						<?php echo wp_kses_post( wc_get_formatted_cart_item_data( $kcp_item ) ); ?>
						<span class="quantity kcp-mini-cart__qty">
							<?php
							echo wp_kses_post(
								apply_filters(
									'woocommerce_widget_cart_item_quantity',
									'<span class="quantity">' . sprintf( '%s &times; %s', esc_html( (string) $kcp_item['quantity'] ), wp_kses_post( WC()->cart->get_product_price( $kcp_product ) ) ) . '</span>',
									$kcp_item,
									$kcp_item_key
								)
							);
							?>
						</span>
					</span>

				<?php if ( $kcp_permalink ) : ?>
					</a>
				<?php else : ?>
					</span>
				<?php endif; ?>
			</li>
			<?php
		}

		do_action( 'woocommerce_mini_cart_contents' );
		?>
	</ul>

	<p class="woocommerce-mini-cart__total total kcp-mini-cart__total">
		<?php
		/**
		 * Fires before the mini cart total, matching WooCommerce core.
		 */
		do_action( 'woocommerce_widget_shopping_cart_before_buttons' );
		?>
		<strong><?php esc_html_e( 'Subtotal', 'kanzoo-commerce-pages' ); ?></strong>
		<span class="kcp-mini-cart-total"><?php echo wp_kses_post( WC()->cart->get_cart_subtotal() ); ?></span>
	</p>

	<?php if ( $kcp_show_buttons ) : ?>
		<p class="woocommerce-mini-cart__buttons buttons kcp-mini-cart__buttons">
			<a href="<?php echo esc_url( wc_get_cart_url() ); ?>" class="button wc-forward kcp-button kcp-button--secondary"><?php esc_html_e( 'View cart', 'kanzoo-commerce-pages' ); ?></a>
			<a href="<?php echo esc_url( wc_get_checkout_url() ); ?>" class="button checkout wc-forward kcp-button kcp-button--primary"><?php echo esc_html( Settings::text( 'cart', 'checkout_button_text' ) ); ?></a>
		</p>
	<?php endif; ?>

	<?php do_action( 'woocommerce_widget_shopping_cart_after_buttons' ); ?>

<?php else : ?>

	<p class="woocommerce-mini-cart__empty-message kcp-mini-cart__empty"><?php echo esc_html( Settings::text( 'cart', 'empty_text' ) ); ?></p>

<?php endif; ?>

<?php do_action( 'woocommerce_after_mini_cart' ); ?>
