<?php
/**
 * Checkout delivery section.
 *
 * Rendered on the `woocommerce_checkout_shipping` action. When the cart needs a shipping
 * address the WooCommerce shipping fieldset is collected here; otherwise the billing
 * fieldset is collected instead, which is the only address WooCommerce needs.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.5
 *
 * @var WC_Checkout                                 $checkout   Checkout instance.
 * @var Kanzoo\CommercePages\Checkout\Checkout|null $controller Checkout controller.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! isset( $checkout ) || ! $checkout instanceof WC_Checkout || ! $controller instanceof \Kanzoo\CommercePages\Checkout\Checkout ) {
	return;
}

$kcp_uses_shipping = $controller->delivery_uses_shipping();
$kcp_title         = $kcp_uses_shipping
	? Settings::text( 'checkout', 'delivery_title' )
	: Settings::text( 'checkout', 'billing_title' );

do_action( 'kcp_before_delivery_section' );
?>
<section class="kcp-section kcp-section--delivery" aria-labelledby="kcp-delivery-heading">
	<div class="kcp-section__head">
		<h2 class="kcp-section__title" id="kcp-delivery-heading"><?php echo esc_html( $kcp_title ); ?></h2>
	</div>

	<?php if ( $kcp_uses_shipping ) : ?>

		<?php
		do_action( 'woocommerce_before_checkout_shipping_form', $checkout );

		/*
		 * The delivery section always collects the shipping fieldset, so WooCommerce is told
		 * to treat it as a separate address. Billing is mirrored from it unless the customer
		 * asks for a different billing address.
		 *
		 * This has to be a ticked checkbox inside `#ship-to-different-address`, not a hidden
		 * input: that is what WooCommerce's checkout script reads to decide which address the
		 * live delivery price is worked out for. Without it, it uses the billing address.
		 */
		?>
		<div id="ship-to-different-address" hidden>
			<input id="ship-to-different-address-checkbox" type="checkbox" name="ship_to_different_address" value="1" tabindex="-1" checked />
		</div>

		<div class="kcp-fields woocommerce-shipping-fields__field-wrapper">
			<?php $controller->render_fields( (array) $checkout->get_checkout_fields( 'shipping' ), $checkout ); ?>

			<?php
			// Phone belongs next to the address in this layout. The field keeps its
			// WooCommerce name so it is stored and validated as a billing field.
			$kcp_extra = $controller->delivery_extra_billing_keys( $checkout );

			if ( $kcp_extra ) {
				$controller->render_fields( (array) $checkout->get_checkout_fields( 'billing' ), $checkout, $kcp_extra );
			}
			?>
		</div>

		<?php if ( ! is_user_logged_in() && ! $checkout->is_registration_enabled() ) : ?>
			<p class="kcp-section__note"><?php esc_html_e( 'Your delivery details are only used to fulfil this order.', 'kanzoo-commerce-pages' ); ?></p>
		<?php endif; ?>

		<?php do_action( 'woocommerce_after_checkout_shipping_form', $checkout ); ?>

	<?php else : ?>

		<?php
		$controller->claim_billing_hooks();
		do_action( 'woocommerce_before_checkout_billing_form', $checkout );
		?>

		<div class="kcp-fields woocommerce-billing-fields__field-wrapper">
			<?php
			$controller->render_fields(
				(array) $checkout->get_checkout_fields( 'billing' ),
				$checkout,
				array(),
				$controller->contact_field_keys()
			);
			?>
		</div>

		<?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); ?>

	<?php endif; ?>
</section>
<?php
do_action( 'kcp_after_delivery_section' );
