<?php
/**
 * Checkout sign in panel.
 *
 * WooCommerce's own login form, so the nonce, validation and redirect handling are
 * unchanged. It is rendered before the checkout form and must stay outside it: browsers
 * discard a form nested in another form, which turns its button into a second "Place order".
 *
 * The button that opens it is any element with `data-kcp-login-toggle`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.5
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( is_user_logged_in() || ! Settings::flag( 'checkout', 'show_signin' ) ) {
	return;
}

// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only decides whether the panel starts open after a failed sign in.
$kcp_open = isset( $_POST['login'] );
?>
<div class="kcp-login-panel" id="kcp-login-panel"<?php echo $kcp_open ? '' : ' hidden'; ?>>
	<?php
	woocommerce_login_form(
		array(
			'message'  => esc_html__( 'Already have an account? Sign in for a faster checkout.', 'kanzoo-commerce-pages' ),
			'redirect' => wc_get_checkout_url(),
			'hidden'   => false,
		)
	);
	?>
</div>
