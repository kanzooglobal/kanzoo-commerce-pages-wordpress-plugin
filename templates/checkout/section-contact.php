<?php
/**
 * Checkout contact section.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var WC_Checkout                                 $checkout   Checkout instance.
 * @var Kanzoo\CommercePages\Checkout\Checkout|null $controller Checkout controller.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! isset( $checkout ) || ! $checkout instanceof WC_Checkout ) {
	return;
}

$kcp_fields  = (array) $checkout->get_checkout_fields( 'billing' );
$kcp_contact = $controller instanceof \Kanzoo\CommercePages\Checkout\Checkout ? $controller->contact_field_keys() : array( 'billing_email' );
$kcp_help    = Settings::text( 'checkout', 'contact_help' );

do_action( 'kcp_before_contact_section' );
?>
<section class="kcp-section kcp-section--contact" aria-labelledby="kcp-contact-heading">
	<div class="kcp-section__head">
		<h2 class="kcp-section__title" id="kcp-contact-heading"><?php echo esc_html( Settings::text( 'checkout', 'contact_title' ) ); ?></h2>

		<?php if ( ! is_user_logged_in() && Settings::flag( 'checkout', 'show_signin' ) ) : ?>
			<button type="button" class="kcp-link kcp-signin-toggle" aria-expanded="false" aria-controls="kcp-login-panel" data-kcp-login-toggle>
				<?php echo esc_html( Settings::text( 'checkout', 'signin_text' ) ); ?>
			</button>
		<?php endif; ?>
	</div>

	<?php if ( '' !== $kcp_help ) : ?>
		<p class="kcp-section__help"><?php echo esc_html( $kcp_help ); ?></p>
	<?php endif; ?>

	<?php if ( ! is_user_logged_in() && Settings::flag( 'checkout', 'show_signin' ) ) : ?>
		<div class="kcp-login-panel" id="kcp-login-panel" hidden>
			<?php
			/**
			 * WooCommerce's own login form, rendered inline instead of above the checkout.
			 * It keeps the WooCommerce nonce, validation and redirect handling.
			 */
			woocommerce_login_form(
				array(
					'message'  => esc_html__( 'Already have an account? Sign in for a faster checkout.', 'kanzoo-commerce-pages' ),
					'redirect' => wc_get_checkout_url(),
					'hidden'   => false,
				)
			);
			?>
		</div>
	<?php endif; ?>

	<div class="kcp-fields">
		<?php
		if ( $controller instanceof \Kanzoo\CommercePages\Checkout\Checkout ) {
			$controller->render_fields( $kcp_fields, $checkout, $kcp_contact );
		}
		?>
	</div>

	<?php if ( Settings::flag( 'checkout', 'show_marketing' ) ) : ?>
		<p class="form-row kcp-field kcp-field--checkbox kcp-col-12">
			<label class="woocommerce-form__label woocommerce-form__label-for-checkbox kcp-checkbox">
				<input class="woocommerce-form__input woocommerce-form__input-checkbox kcp-checkbox__input"
					type="checkbox"
					name="kcp_marketing_optin"
					id="kcp_marketing_optin"
					value="1"
					<?php checked( ! empty( $_POST['kcp_marketing_optin'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- repopulating a non-authoritative checkbox after a failed submission. ?> />
				<span class="kcp-checkbox__label"><?php echo esc_html( Settings::text( 'checkout', 'marketing_label' ) ); ?></span>
			</label>
		</p>
	<?php endif; ?>

	<?php
	if ( $checkout->is_registration_enabled() && ! is_user_logged_in() ) :
		do_action( 'woocommerce_before_checkout_registration_form', $checkout );

		$kcp_account_fields = (array) $checkout->get_checkout_fields( 'account' );

		if ( $kcp_account_fields ) :
			?>
			<div class="kcp-account-fields">
				<?php
				if ( $controller instanceof \Kanzoo\CommercePages\Checkout\Checkout ) {
					$controller->render_fields( $kcp_account_fields, $checkout );
				}
				?>
			</div>
			<?php
		endif;

		do_action( 'woocommerce_after_checkout_registration_form', $checkout );
	endif;
	?>
</section>
<?php
do_action( 'kcp_after_contact_section' );
