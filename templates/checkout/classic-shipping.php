<?php
/**
 * Classic checkout delivery block.
 *
 * Rendered on the `woocommerce_checkout_shipping` action while the classic layout is in
 * use. The shipping address is optional and sits behind a "Ship to a different address?"
 * checkbox, which is WooCommerce's own `ship_to_different_address` field — the same name,
 * the same value, the same server-side meaning.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.0
 *
 * @var WC_Checkout                                 $checkout   Checkout instance.
 * @var Kanzoo\CommercePages\Checkout\Checkout|null $controller Checkout controller.
 */

use Kanzoo\CommercePages\Checkout\Checkout;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! isset( $checkout ) || ! $checkout instanceof WC_Checkout || ! $controller instanceof Checkout ) {
	return;
}

if ( ! $controller->delivery_uses_shipping() ) {
	// WooCommerce is not collecting a delivery address for this cart.
	return;
}

$kcp_checked = (bool) apply_filters( 'woocommerce_ship_to_different_address_checked', 'shipping' === get_option( 'woocommerce_ship_to_destination', 'billing' ) );

do_action( 'kcp_before_delivery_section' );
?>
<section class="kcp-section kcp-section--delivery kcp-classic__delivery" aria-labelledby="kcp-delivery-heading">
	<div class="kcp-section__head" id="ship-to-different-address">
		<h2 class="kcp-section__title kcp-section__title--toggle" id="kcp-delivery-heading">
			<label class="kcp-checkbox kcp-checkbox--heading" for="ship-to-different-address-checkbox">
				<input id="ship-to-different-address-checkbox"
					class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox kcp-checkbox__input"
					type="checkbox"
					name="ship_to_different_address"
					value="1"
					aria-controls="kcp-shipping-fields"
					aria-expanded="<?php echo $kcp_checked ? 'true' : 'false'; ?>"
					<?php checked( $kcp_checked ); ?> />
				<span class="kcp-checkbox__box" aria-hidden="true"></span>
				<span class="kcp-checkbox__label"><?php echo esc_html( Settings::text( 'checkout', 'ship_different_label' ) ); ?></span>
			</label>
		</h2>
	</div>

	<?php
	/*
	 * The wrapper keeps WooCommerce's `shipping_address` class and the checkbox keeps its
	 * `ship-to-different-address` container id, so WooCommerce's own checkout script shows
	 * and hides this block exactly as it does on a stock checkout. It is rendered visible
	 * so the fields are still reachable when JavaScript does not run.
	 */
	?>
	<div class="shipping_address kcp-shipping-fields" id="kcp-shipping-fields">
		<?php do_action( 'woocommerce_before_checkout_shipping_form', $checkout ); ?>

		<div class="kcp-fields">
			<?php $controller->render_fields( (array) $checkout->get_checkout_fields( 'shipping' ), $checkout ); ?>
		</div>

		<?php do_action( 'woocommerce_after_checkout_shipping_form', $checkout ); ?>
	</div>
</section>
<?php
do_action( 'kcp_after_delivery_section' );
