<?php
/**
 * Kanzoo checkout form.
 *
 * Overrides WooCommerce `checkout/form-checkout.php` while the Kanzoo checkout renders.
 * Every WooCommerce action fired by the original template is fired here too, in the same
 * order, so third-party extensions keep working.
 *
 * This file only decides which layout renders. The markup lives in
 * `checkout/layout-modern.php` and `checkout/layout-classic.php`.
 *
 * This template can be overridden by copying it to
 * `yourtheme/kanzoo-commerce-pages/checkout/form-checkout.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.0
 *
 * @var WC_Checkout $checkout Checkout instance supplied by WooCommerce.
 */

use Kanzoo\CommercePages\Checkout\Checkout;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_controller = kcp_controller( 'checkout' );
$kcp_layout     = $kcp_controller instanceof Checkout ? $kcp_controller->layout_mode() : 'modern';

do_action( 'woocommerce_before_checkout_form', $checkout );

// Registration is required and the visitor is not logged in: WooCommerce blocks checkout.
if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) {
	echo wp_kses_post(
		kcp_notice(
			esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to check out.', 'woocommerce' ) ) ),
			'warning'
		)
	);

	// Shown whatever the settings say about offering to log in: here it is the only way to order.
	kcp_get_template( 'checkout/section-login', array( 'required' => true ) );

	// With both switched off, up to 1.4.0 only this link stood here. It stays: new customers sign up
	// there, and a shop may have another way to log in on that page.
	if ( 'yes' !== get_option( 'woocommerce_enable_checkout_login_reminder' ) && ! Settings::flag( 'checkout', 'show_signin' ) ) {
		printf(
			'<p><a class="kcp-button kcp-button--secondary" href="%s">%s</a></p>',
			esc_url( wc_get_page_permalink( 'myaccount' ) ),
			'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) ? esc_html__( 'Create an account', 'kanzoo-commerce-pages' ) : esc_html__( 'My account', 'woocommerce' )
		);
	}

	return;
}

kcp_get_template(
	'checkout/layout-' . $kcp_layout,
	array(
		'checkout'   => $checkout,
		'controller' => $kcp_controller,
	)
);

do_action( 'woocommerce_after_checkout_form', $checkout );
