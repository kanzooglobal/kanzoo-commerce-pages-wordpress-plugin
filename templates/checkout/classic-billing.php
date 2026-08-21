<?php
/**
 * Classic checkout billing block.
 *
 * Rendered on the `woocommerce_checkout_billing` action while the classic layout is in
 * use. Billing is the primary address here, exactly as WooCommerce models it, so every
 * billing field is collected in one column in the configured order.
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

	<div class="kcp-fields kcp-billing-fields" id="kcp-billing-fields">
		<?php $controller->render_fields( (array) $checkout->get_checkout_fields( 'billing' ), $checkout ); ?>
	</div>

	<?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); ?>

	<?php
	if ( $checkout->is_registration_enabled() && ! is_user_logged_in() ) :
		do_action( 'woocommerce_before_checkout_registration_form', $checkout );

		$kcp_account_fields = (array) $checkout->get_checkout_fields( 'account' );

		if ( $kcp_account_fields ) :
			?>
			<div class="kcp-fields kcp-account-fields">
				<?php $controller->render_fields( $kcp_account_fields, $checkout ); ?>
			</div>
			<?php
		endif;

		do_action( 'woocommerce_after_checkout_registration_form', $checkout );
	endif;
	?>

	<?php if ( Settings::flag( 'checkout', 'show_marketing' ) ) : ?>
		<p class="form-row kcp-field kcp-field--checkbox kcp-col-12">
			<label class="woocommerce-form__label woocommerce-form__label-for-checkbox kcp-checkbox" for="kcp_marketing_optin">
				<input class="woocommerce-form__input woocommerce-form__input-checkbox kcp-checkbox__input"
					type="checkbox"
					name="kcp_marketing_optin"
					id="kcp_marketing_optin"
					value="1"
					<?php checked( ! empty( $_POST['kcp_marketing_optin'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- repopulating a non-authoritative checkbox after a failed submission. ?> />
				<span class="kcp-checkbox__box" aria-hidden="true"></span>
				<span class="kcp-checkbox__label"><?php echo esc_html( Settings::text( 'checkout', 'marketing_label' ) ); ?></span>
			</label>
		</p>
	<?php endif; ?>
</section>
<?php
do_action( 'kcp_after_billing_section' );
