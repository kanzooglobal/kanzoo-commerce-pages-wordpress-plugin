<?php
/**
 * Classic checkout layout.
 *
 * The arrangement shoppers already know — address details on the left, the order and
 * payment on the right — drawn in the Kanzoo visual language: generous whitespace, a
 * restrained palette and quiet typography.
 *
 * Everything commercial still belongs to WooCommerce. The coupon form, payment methods,
 * shipping rates and totals are all rendered by WooCommerce through its own hooks; this
 * template only decides where they sit.
 *
 * This template can be overridden by copying it to
 * `yourtheme/kanzoo-commerce-pages/checkout/layout-classic.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.5
 *
 * @var WC_Checkout                                 $checkout   Checkout instance.
 * @var Kanzoo\CommercePages\Checkout\Checkout|null $controller Checkout controller.
 */

use Kanzoo\CommercePages\Checkout\Checkout;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! isset( $checkout ) || ! $checkout instanceof WC_Checkout ) {
	return;
}

$kcp_controller = $controller ?? kcp_controller( 'checkout' );
$kcp_is_ctrl    = $kcp_controller instanceof Checkout;
$kcp_wc_address = $kcp_is_ctrl && $kcp_controller->uses_woocommerce_addresses();
$kcp_settings   = Settings::group( 'checkout' );
?>

<?php kcp_get_template( 'checkout/section-header' ); ?>

<?php kcp_get_template( 'checkout/section-login' ); ?>

<form name="checkout" method="post" class="checkout woocommerce-checkout kcp-checkout__form kcp-classic" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" aria-label="<?php esc_attr_e( 'Checkout', 'kanzoo-commerce-pages' ); ?>">

	<div class="kcp-checkout__grid kcp-checkout__grid--classic">

		<div class="kcp-checkout__main kcp-classic__main">

			<?php if ( $checkout->get_checkout_fields() ) : ?>

				<?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>

				<div class="kcp-customer-details" id="customer_details">

					<?php
					if ( $kcp_is_ctrl && ! $kcp_wc_address ) {
						/*
						 * Classic puts every address field in one column, so the contact
						 * section is not rendered separately — email and phone sit at the
						 * end of the billing block where the field order places them.
						 */
						$kcp_controller->render_classic_login();
					}

					/*
					 * Billing first, then the delivery address, exactly as a shopper expects
					 * to read the form. Both actions fire once, so third-party callbacks
					 * hooked to them keep working.
					 */
					do_action( 'woocommerce_checkout_billing' );
					do_action( 'woocommerce_checkout_shipping' );
					?>

					<?php kcp_get_template( 'checkout/section-notes', array( 'checkout' => $checkout ) ); ?>

				</div>

				<?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>

			<?php endif; ?>

		</div>

		<div class="kcp-checkout__aside kcp-classic__aside">

			<?php do_action( 'kcp_before_order_summary' ); ?>

			<div class="kcp-classic__panel">

				<?php do_action( 'woocommerce_checkout_before_order_review_heading' ); ?>

				<div class="kcp-classic__panel-head">
					<h2 id="order_review_heading" class="kcp-classic__panel-title"><?php echo esc_html( Settings::text( 'checkout', 'summary_title' ) ); ?></h2>

					<?php if ( ! empty( $kcp_settings['show_edit_cart'] ) ) : ?>
						<?php $kcp_edit_text = Settings::text( 'checkout', 'edit_cart_text' ); ?>
						<a class="kcp-link kcp-classic__edit-cart" href="<?php echo esc_url( wc_get_cart_url() ); ?>">
							<?php echo esc_html( '' !== $kcp_edit_text ? $kcp_edit_text : __( 'Edit cart', 'kanzoo-commerce-pages' ) ); ?>
						</a>
					<?php endif; ?>
				</div>

				<?php do_action( 'woocommerce_checkout_before_order_review' ); ?>

				<div id="order_review" class="woocommerce-checkout-review-order kcp-classic__review">
					<?php
					/*
					 * WooCommerce renders the line items, coupons, shipping, fees, taxes and
					 * the total. Quantities are shown, never edited: changing what is being
					 * bought belongs in the cart, and the Edit cart link above goes there.
					 */
					do_action( 'woocommerce_checkout_order_review' );
					?>
				</div>

				<?php do_action( 'woocommerce_checkout_after_order_review' ); ?>

				<?php if ( $kcp_is_ctrl && WC()->cart->needs_shipping() ) : ?>
					<div class="kcp-shipping-methods-wrap kcp-classic__shipping">
						<?php $kcp_controller->render_shipping_methods_section(); ?>
					</div>
				<?php endif; ?>

				<?php do_action( 'kcp_before_payment_methods' ); ?>

				<section class="kcp-section kcp-section--payment kcp-classic__payment" aria-labelledby="kcp-payment-heading">
					<div class="kcp-section__head">
						<h2 class="kcp-section__title" id="kcp-payment-heading"><?php echo esc_html( Settings::text( 'checkout', 'payment_title' ) ); ?></h2>
						<?php if ( Settings::flag( 'checkout', 'show_payment_help' ) && '' !== Settings::text( 'checkout', 'payment_help' ) ) : ?>
							<p class="kcp-section__help"><?php echo esc_html( Settings::text( 'checkout', 'payment_help' ) ); ?></p>
						<?php endif; ?>
					</div>
					<?php woocommerce_checkout_payment(); ?>
				</section>

				<?php do_action( 'kcp_after_payment_methods' ); ?>

				<?php kcp_get_template( 'checkout/section-secure' ); ?>

			</div>

			<?php do_action( 'kcp_after_order_summary' ); ?>

		</div>

	</div>

</form>
