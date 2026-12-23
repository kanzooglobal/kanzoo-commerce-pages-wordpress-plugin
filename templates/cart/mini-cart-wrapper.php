<?php
/**
 * Kanzoo mini cart wrapper.
 *
 * Rendered by the [kanzoo_mini_cart] shortcode. The list inside `kcp-mini-cart__content` is
 * replaced by a cart fragment of the same name after every cart change. It deliberately does
 * not use WooCommerce's `widget_shopping_cart_content` class, because that fragment belongs
 * to the theme's own mini cart.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.5
 *
 * @var bool   $show_buttons Whether the action buttons are rendered.
 * @var string $title        Optional heading.
 */

defined( 'ABSPATH' ) || exit;

$kcp_show_buttons = ! isset( $show_buttons ) || (bool) $show_buttons;
$kcp_title        = isset( $title ) ? (string) $title : '';
?>
<div class="<?php echo esc_attr( kcp_wrapper_classes( 'mini-cart', $kcp_show_buttons ? array() : array( 'kcp-mini-cart--no-buttons' ) ) ); ?>">
	<div class="kcp-mini-cart__head">
		<?php if ( '' !== $kcp_title ) : ?>
			<h2 class="kcp-mini-cart__title"><?php echo esc_html( $kcp_title ); ?></h2>
		<?php endif; ?>

		<p class="kcp-mini-cart__meta">
			<?php echo kcp_icon( 'bag', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
			<span class="kcp-mini-cart-count"><?php echo esc_html( (string) WC()->cart->get_cart_contents_count() ); ?></span>
			<span class="kcp-mini-cart__meta-label">
				<?php echo esc_html( _n( 'item', 'items', (int) ceil( WC()->cart->get_cart_contents_count() ), 'kanzoo-commerce-pages' ) ); ?>
			</span>
			<span class="kcp-mini-cart-total"><?php echo wp_kses_post( WC()->cart->get_cart_subtotal() ); ?></span>
		</p>
	</div>

	<div class="kcp-mini-cart__content"><?php woocommerce_mini_cart(); ?></div>
</div>
