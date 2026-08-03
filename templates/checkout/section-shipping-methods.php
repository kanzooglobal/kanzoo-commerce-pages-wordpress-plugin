<?php
/**
 * Checkout shipping methods section.
 *
 * WooCommerce renders shipping packages as table rows through
 * `cart/cart-shipping.php`, so the section keeps a table wrapper. That preserves the
 * template contract shipping extensions depend on while the Kanzoo override restyles the
 * rates as selectable cards.
 *
 * The whole element is replaced by the `.kcp-shipping-methods` AJAX fragment whenever
 * WooCommerce refreshes the order review, so the root element and its class must stay.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var Kanzoo\CommercePages\Checkout\Checkout|null $controller Checkout controller.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_cart           = function_exists( 'WC' ) ? WC()->cart : null;
$kcp_needs_shipping = $kcp_cart instanceof WC_Cart && $kcp_cart->needs_shipping() && $kcp_cart->show_shipping();
?>
<div class="kcp-shipping-methods">
	<?php if ( $kcp_needs_shipping ) : ?>

		<?php do_action( 'kcp_before_shipping_methods' ); ?>

		<section class="kcp-section kcp-section--shipping" aria-labelledby="kcp-shipping-heading">
			<div class="kcp-section__head">
				<h2 class="kcp-section__title" id="kcp-shipping-heading"><?php echo esc_html( Settings::text( 'checkout', 'shipping_title' ) ); ?></h2>
			</div>

			<table class="kcp-shipping-table" role="presentation">
				<tbody>
					<?php wc_cart_totals_shipping_html(); ?>
				</tbody>
			</table>
		</section>

		<?php do_action( 'kcp_after_shipping_methods' ); ?>

	<?php endif; ?>
</div>
