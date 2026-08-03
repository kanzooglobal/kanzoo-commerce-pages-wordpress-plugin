<?php
/**
 * Kanzoo mini cart wrapper.
 *
 * Rendered by the [kanzoo_mini_cart] shortcode. The inner list is produced by
 * `woocommerce_mini_cart()` so the WooCommerce cart fragments script keeps it in sync.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var bool   $show_buttons Whether the action buttons are rendered.
 * @var string $title        Optional heading.
 */

defined( 'ABSPATH' ) || exit;

$kcp_show_buttons = ! isset( $show_buttons ) || (bool) $show_buttons;
$kcp_title        = isset( $title ) ? (string) $title : '';
?>
<div class="<?php echo esc_attr( kcp_wrapper_classes( 'mini-cart' ) ); ?>">
	<div class="kcp-mini-cart widget_shopping_cart_content">
		<div class="kcp-mini-cart__head">
			<?php if ( '' !== $kcp_title ) : ?>
				<h2 class="kcp-mini-cart__title"><?php echo esc_html( $kcp_title ); ?></h2>
			<?php endif; ?>

			<p class="kcp-mini-cart__meta">
				<?php echo kcp_icon( 'bag', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
				<span class="kcp-mini-cart-count"><?php echo esc_html( (string) WC()->cart->get_cart_contents_count() ); ?></span>
				<span class="kcp-mini-cart__meta-label">
					<?php esc_html_e( 'items', 'kanzoo-commerce-pages' ); ?>
				</span>
				<span class="kcp-mini-cart-total"><?php echo wp_kses_post( WC()->cart->get_cart_subtotal() ); ?></span>
			</p>
		</div>

		<?php woocommerce_mini_cart( array( 'kcp_show_buttons' => $kcp_show_buttons ) ); ?>
	</div>
</div>
