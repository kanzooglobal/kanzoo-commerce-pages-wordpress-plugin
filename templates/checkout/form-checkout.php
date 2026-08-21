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
 * @version 1.3.0
 *
 * @var WC_Checkout $checkout Checkout instance supplied by WooCommerce.
 */

use Kanzoo\CommercePages\Checkout\Checkout;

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
