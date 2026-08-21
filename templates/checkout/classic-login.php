<?php
/**
 * Classic checkout sign in affordance.
 *
 * WooCommerce's own login form, rendered inline so returning customers do not have to
 * leave the page. It keeps the WooCommerce nonce, validation and redirect handling.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.0
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( is_user_logged_in() || ! Settings::flag( 'checkout', 'show_signin' ) ) {
	return;
}
?>
<div class="kcp-classic__login">
	<p class="kcp-classic__login-prompt">
		<?php esc_html_e( 'Returning customer?', 'kanzoo-commerce-pages' ); ?>
		<button type="button" class="kcp-link kcp-signin-toggle" aria-expanded="false" aria-controls="kcp-login-panel" data-kcp-login-toggle>
			<?php echo esc_html( Settings::text( 'checkout', 'signin_text' ) ); ?>
		</button>
	</p>

	<div class="kcp-login-panel" id="kcp-login-panel" hidden>
		<?php
		woocommerce_login_form(
			array(
				'message'  => esc_html__( 'Sign in for a faster checkout.', 'kanzoo-commerce-pages' ),
				'redirect' => wc_get_checkout_url(),
				'hidden'   => false,
			)
		);
		?>
	</div>
</div>
