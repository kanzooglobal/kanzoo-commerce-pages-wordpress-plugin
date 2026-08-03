<?php
/**
 * Kanzoo proceed to checkout button.
 *
 * Overrides WooCommerce `cart/proceed-to-checkout-button.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;
?>
<a href="<?php echo esc_url( wc_get_checkout_url() ); ?>" class="checkout-button button alt wc-forward kcp-button kcp-button--primary kcp-button--block">
	<?php echo esc_html( Settings::text( 'cart', 'checkout_button_text' ) ); ?>
</a>
