<?php
/**
 * Classic checkout billing block.
 *
 * Rendered on the `woocommerce_checkout_billing` action while the classic layout is in
 * use. Billing is the primary address here, exactly as WooCommerce models it, so every
 * billing field is collected in one column in the configured order.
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

if ( ! isset( $checkout ) || ! $checkout instanceof WC_Checkout || ! $controller instanceof Checkout ) {
	return;
}

$kcp_help = Settings::text( 'checkout', 'billing_help' );

$controller->claim_billing_hooks();

do_action( 'kcp_before_billing_section' );
?>
<section class="kcp-section kcp-section--billing kcp-classic__billing" aria-labelledby="kcp-billing-heading" data-kcp-billing-section>
	<div class="kcp-section__head">
		<h2 class="kcp-section__title" id="kcp-billing-heading"><?php echo esc_html( Settings::text( 'checkout', 'billing_title' ) ); ?></h2>
	</div>

	<?php if ( '' !== $kcp_help ) : ?>
		<p class="kcp-section__help"><?php echo esc_html( $kcp_help ); ?></p>
	<?php endif; ?>

	<?php do_action( 'woocommerce_before_checkout_billing_form', $checkout ); ?>

	<div class="kcp-fields kcp-billing-fields woocommerce-billing-fields__field-wrapper" id="kcp-billing-fields">
		<?php $controller->render_fields( (array) $checkout->get_checkout_fields( 'billing' ), $checkout ); ?>
	</div>

	<?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); ?>

	<?php
	kcp_get_template(
		'checkout/section-account',
		array(
			'checkout'   => $checkout,
			'controller' => $controller,
		)
	);
	?>

	<?php kcp_get_template( 'checkout/field-marketing' ); ?>
</section>
<?php
do_action( 'kcp_after_billing_section' );
