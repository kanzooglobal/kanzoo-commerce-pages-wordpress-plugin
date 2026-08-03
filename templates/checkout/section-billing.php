<?php
/**
 * Checkout billing section.
 *
 * Rendered on the `woocommerce_checkout_billing` action. When the delivery section
 * already collected the billing fieldset (a cart with no shippable items) this section
 * only fires the hooks that third-party extensions rely on.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var WC_Checkout                                 $checkout   Checkout instance.
 * @var Kanzoo\CommercePages\Checkout\Checkout|null $controller Checkout controller.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! isset( $checkout ) || ! $checkout instanceof WC_Checkout || ! $controller instanceof \Kanzoo\CommercePages\Checkout\Checkout ) {
	return;
}

if ( ! $controller->delivery_uses_shipping() ) {
	// The billing fieldset and its hooks were already rendered inside the delivery
	// section. Nothing further to output here.
	return;
}

$kcp_separate = $controller->billing_is_separate();
$kcp_skip     = $controller->contact_field_keys();

foreach ( $controller->delivery_extra_billing_keys( $checkout ) as $kcp_moved ) {
	$kcp_skip[] = $kcp_moved;
}

$controller->claim_billing_hooks();

do_action( 'kcp_before_billing_section' );
?>
<section class="kcp-section kcp-section--billing" aria-labelledby="kcp-billing-heading">
	<div class="kcp-section__head">
		<h2 class="kcp-section__title" id="kcp-billing-heading"><?php echo esc_html( Settings::text( 'checkout', 'billing_title' ) ); ?></h2>
	</div>

	<fieldset class="kcp-radio-group kcp-radio-group--billing">
		<legend class="screen-reader-text"><?php esc_html_e( 'Billing address', 'kanzoo-commerce-pages' ); ?></legend>

		<label class="kcp-radio-card" for="kcp_billing_same_yes">
			<input type="radio"
				class="kcp-radio-card__input"
				name="kcp_billing_same"
				id="kcp_billing_same_yes"
				value="1"
				data-kcp-billing-same
				<?php checked( ! $kcp_separate ); ?> />
			<span class="kcp-radio-card__body">
				<span class="kcp-radio-card__title"><?php esc_html_e( 'Same as delivery address', 'kanzoo-commerce-pages' ); ?></span>
			</span>
		</label>

		<label class="kcp-radio-card" for="kcp_billing_same_no">
			<input type="radio"
				class="kcp-radio-card__input"
				name="kcp_billing_same"
				id="kcp_billing_same_no"
				value="0"
				data-kcp-billing-same
				<?php checked( $kcp_separate ); ?> />
			<span class="kcp-radio-card__body">
				<span class="kcp-radio-card__title"><?php esc_html_e( 'Use a different billing address', 'kanzoo-commerce-pages' ); ?></span>
			</span>
		</label>
	</fieldset>

	<?php do_action( 'woocommerce_before_checkout_billing_form', $checkout ); ?>

	<div class="kcp-billing-fields kcp-fields" data-kcp-billing-fields<?php echo $kcp_separate ? '' : ' hidden'; ?>>
		<?php $controller->render_fields( (array) $checkout->get_checkout_fields( 'billing' ), $checkout, array(), $kcp_skip ); ?>
	</div>

	<?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); ?>
</section>
<?php
do_action( 'kcp_after_billing_section' );
