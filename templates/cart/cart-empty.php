<?php
/**
 * Kanzoo empty cart.
 *
 * Overrides WooCommerce `cart/cart-empty.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_cart_ctrl = kcp_controller( 'cart' );
$kcp_message   = has_action( 'woocommerce_cart_is_empty', 'wc_empty_cart_message' );
$kcp_url       = $kcp_cart_ctrl instanceof \Kanzoo\CommercePages\Cart\Cart ? $kcp_cart_ctrl->empty_button_url() : wc_get_page_permalink( 'shop' );
?>
<div class="kcp-empty kcp-empty--cart">
	<?php
	// The title below says it in the shop's own words. What extensions add here stays.
	if ( false !== $kcp_message ) {
		remove_action( 'woocommerce_cart_is_empty', 'wc_empty_cart_message', $kcp_message );
	}

	do_action( 'woocommerce_cart_is_empty' );

	if ( false !== $kcp_message ) {
		add_action( 'woocommerce_cart_is_empty', 'wc_empty_cart_message', $kcp_message );
	}
	?>

	<div class="kcp-empty__icon" aria-hidden="true">
		<?php echo kcp_icon( 'bag', 40 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
	</div>

	<h2 class="kcp-empty__title cart-empty woocommerce-info"><?php echo esc_html( Settings::text( 'cart', 'empty_text' ) ); ?></h2>

	<?php if ( '' !== Settings::text( 'cart', 'empty_subtext' ) ) : ?>
		<p class="kcp-empty__text"><?php echo esc_html( Settings::text( 'cart', 'empty_subtext' ) ); ?></p>
	<?php endif; ?>

	<p class="return-to-shop kcp-empty__actions">
		<a class="button wc-backward kcp-button kcp-button--primary" href="<?php echo esc_url( is_string( $kcp_url ) ? $kcp_url : home_url( '/' ) ); ?>">
			<?php echo esc_html( Settings::text( 'cart', 'empty_button_text' ) ); ?>
		</a>
	</p>
</div>
