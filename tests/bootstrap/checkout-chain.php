<?php
/**
 * Reproduces the real checkout render chain:
 *   Checkout::render() -> WC_Shortcode_Checkout::output() -> wc_get_template()
 *   -> Template_Loader override -> templates/checkout/form-checkout.php
 *   -> do_action('woocommerce_checkout_billing') -> section-billing.php
 *
 * Scenario is controlled by $GLOBALS['kcp_scenario'] so each cart shape can be tested.
 */

require __DIR__ . '/wordpress-core.php';

// ---------------------------------------------------------------------------
// Real hook dispatcher (the smoke-test stubs are no-ops, which hides this bug).
// ---------------------------------------------------------------------------
$GLOBALS['kcp_hooks'] = array();
$GLOBALS['wp_filter'] = &$GLOBALS['kcp_hooks'];

function add_action( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['kcp_hooks'][ $hook ][ $priority ][] = $cb;
	return true;
}
function add_filter( $hook, $cb, $priority = 10, $args = 1 ) {
	return add_action( $hook, $cb, $priority, $args );
}
function remove_action( $hook, $cb, $priority = 10 ) {
	if ( ! isset( $GLOBALS['kcp_hooks'][ $hook ][ $priority ] ) ) {
		return false;
	}
	foreach ( $GLOBALS['kcp_hooks'][ $hook ][ $priority ] as $i => $existing ) {
		if ( kcp_same_callback( $existing, $cb ) ) {
			unset( $GLOBALS['kcp_hooks'][ $hook ][ $priority ][ $i ] );
			return true;
		}
	}
	return false;
}
function remove_filter( $hook, $cb, $priority = 10 ) { return remove_action( $hook, $cb, $priority ); }
function kcp_same_callback( $a, $b ) {
	if ( is_array( $a ) && is_array( $b ) ) {
		return ( $a[0] === $b[0] || ( is_object( $a[0] ) && is_object( $b[0] ) && $a[0] === $b[0] ) ) && $a[1] === $b[1];
	}
	return $a === $b;
}
function has_action( $hook, $cb = false ) {
	if ( false === $cb ) { return ! empty( $GLOBALS['kcp_hooks'][ $hook ] ); }
	foreach ( (array) ( $GLOBALS['kcp_hooks'][ $hook ] ?? array() ) as $prio => $cbs ) {
		foreach ( $cbs as $existing ) { if ( kcp_same_callback( $existing, $cb ) ) { return $prio; } }
	}
	return false;
}
function do_action( $hook, ...$args ) {
	$all = $GLOBALS['kcp_hooks'][ $hook ] ?? array();
	ksort( $all );
	foreach ( $all as $cbs ) {
		foreach ( $cbs as $cb ) { call_user_func_array( $cb, $args ); }
	}
}
function apply_filters( $hook, $value, ...$args ) {
	$all = $GLOBALS['kcp_hooks'][ $hook ] ?? array();
	ksort( $all );
	foreach ( $all as $cbs ) {
		foreach ( $cbs as $cb ) { $value = call_user_func_array( $cb, array_merge( array( $value ), $args ) ); }
	}
	return $value;
}

require __DIR__ . '/woocommerce-checkout.php';
require __DIR__ . '/admin.php';
