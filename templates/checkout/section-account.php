<?php
/**
 * Checkout account creation.
 *
 * Mirrors the registration part of WooCommerce `checkout/form-billing.php`. When an account
 * is optional WooCommerce only creates one if `createaccount` is posted, so the checkbox has
 * to be here. Its id and the `create-account` class are what WooCommerce's checkout script
 * uses to show and hide the account fields.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.5
 *
 * @var WC_Checkout                                 $checkout   Checkout instance.
 * @var Kanzoo\CommercePages\Checkout\Checkout|null $controller Checkout controller.
 */

use Kanzoo\CommercePages\Checkout\Checkout;

defined( 'ABSPATH' ) || exit;

if ( ! isset( $checkout ) || ! $checkout instanceof WC_Checkout || ! $controller instanceof Checkout ) {
	return;
}

if ( is_user_logged_in() || ! $checkout->is_registration_enabled() ) {
	return;
}

$kcp_account_fields = (array) $checkout->get_checkout_fields( 'account' );
?>
<div class="woocommerce-account-fields kcp-account-fields">
	<?php if ( ! $checkout->is_registration_required() ) : ?>
		<p class="form-row form-row-wide create-account kcp-field kcp-field--checkbox kcp-col-12">
			<label class="woocommerce-form__label woocommerce-form__label-for-checkbox kcp-checkbox" for="createaccount">
				<input class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox kcp-checkbox__input"
					type="checkbox"
					name="createaccount"
					id="createaccount"
					value="1"
					<?php checked( $checkout->get_value( 'createaccount' ) || true === apply_filters( 'woocommerce_create_account_default_checked', false ) ); ?> />
				<span class="kcp-checkbox__label"><?php esc_html_e( 'Create an account?', 'kanzoo-commerce-pages' ); ?></span>
			</label>
		</p>
	<?php endif; ?>

	<?php do_action( 'woocommerce_before_checkout_registration_form', $checkout ); ?>

	<?php if ( $kcp_account_fields ) : ?>
		<div class="create-account">
			<div class="kcp-fields">
				<?php $controller->render_fields( $kcp_account_fields, $checkout ); ?>
			</div>
		</div>
	<?php endif; ?>

	<?php do_action( 'woocommerce_after_checkout_registration_form', $checkout ); ?>
</div>
