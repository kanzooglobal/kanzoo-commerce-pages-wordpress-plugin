<?php
/**
 * Kanzoo checkout cart errors.
 *
 * Overrides WooCommerce `checkout/cart-errors.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.1
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_cart_has_errors' );

// The reasons, unless a plugin has printed them just now. WooCommerce throws them away after this.
?>
<div class="woocommerce-notices-wrapper"><?php wc_print_notices(); ?></div>
<div class="kcp-empty kcp-empty--errors">
	<div class="kcp-empty__icon" aria-hidden="true">
		<?php echo kcp_icon( 'alert', 40 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
	</div>

	<h2 class="kcp-empty__title"><?php esc_html_e( 'There are some issues with the items in your cart', 'kanzoo-commerce-pages' ); ?></h2>
	<p class="kcp-empty__text"><?php esc_html_e( 'Please review the messages above, update your cart, then try again.', 'kanzoo-commerce-pages' ); ?></p>

	<p class="kcp-empty__actions">
		<a class="kcp-button kcp-button--primary" href="<?php echo esc_url( wc_get_cart_url() ); ?>">
			<?php esc_html_e( 'Return to cart', 'kanzoo-commerce-pages' ); ?>
		</a>
	</p>
</div>
