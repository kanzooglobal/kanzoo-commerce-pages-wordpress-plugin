<?php
/**
 * Renders one kind of front-end request with the plugin booted and real hook dispatch,
 * then reports what Kanzoo did to it.
 *
 * Run in an isolated process by tests/frontend-test.php.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

$input = json_decode( $argv[1] ?? '{}', true );
$input = is_array( $input ) ? $input : array();

function is_admin() { return false; }

$GLOBALS['kcp_request']  = (array) ( $input['request'] ?? array() );
$GLOBALS['kcp_scenario'] = array(
	'cart_needs_shipping'   => true,
	'shipping_enabled'      => true,
	'shipping_method_count' => 1,
	'ship_to_destination'   => 'billing',
	'billing_mode'          => 'same_default',
);

require __DIR__ . '/checkout-chain.php';
require dirname( __DIR__, 2 ) . '/kanzoo-commerce-pages.php';

/** Fires every callback on a hook. */
function kcp_run( $hook, ...$args ) {
	$all = $GLOBALS['kcp_hooks'][ $hook ] ?? array();
	ksort( $all );
	foreach ( $all as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			call_user_func_array( $callback, $args );
		}
	}
}

/** Applies every callback on a filter. */
function kcp_apply( $hook, $value, ...$args ) {
	$all = $GLOBALS['kcp_hooks'][ $hook ] ?? array();
	ksort( $all );
	foreach ( $all as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			$value = call_user_func_array( $callback, array_merge( array( $value ), $args ) );
		}
	}
	return $value;
}

kcp_run( 'plugins_loaded' );
kcp_run( 'init' );
kcp_run( 'wp' );
kcp_run( 'wp_loaded' );
kcp_run( 'template_redirect' );
kcp_run( 'wp_enqueue_scripts' );

$classes = kcp_apply( 'body_class', array( 'archive' ) );

ob_start();
kcp_run( 'wp_head' );
$head = (string) ob_get_clean();

$content = kcp_apply( 'the_content', '<p>Original page content.</p>' );

// The templates a product archive resolves. Kanzoo must not touch any of them.
$fake      = WC_ABSPATH . 'templates/';
$resolved  = array();
foreach ( array( 'content-product.php' => array( 'content', 'product' ) ) as $file => $part ) {
	$resolved[ $file ] = (string) kcp_apply( 'wc_get_template_part', $fake . $file, $part[0], $part[1] );
}
foreach ( array( 'loop/price.php', 'single-product/title.php', 'cart/mini-cart.php', 'checkout/form-checkout.php' ) as $name ) {
	$resolved[ $name ] = (string) kcp_apply( 'wc_get_template', $fake . $name, $name, array(), '', '' );
}

ob_start();
kcp_run( 'wp_footer' );
$footer = (string) ob_get_clean();

// The stubbed WooCommerce lives under tests/, so compare against the plugin's own
// templates directory rather than the plugin root.
$kanzoo_templates = dirname( __DIR__, 2 ) . '/templates/';
$swapped          = array();

foreach ( $resolved as $name => $path ) {
	if ( str_starts_with( $path, $kanzoo_templates ) ) {
		$swapped[] = $name;
	}
}

echo wp_json_encode(
	array(
		'body_classes'    => array_values( array_filter( $classes, static fn( $c ) => str_starts_with( (string) $c, 'kcp-' ) ) ),
		'content_changed' => '<p>Original page content.</p>' !== $content,
		'head_bytes'      => strlen( $head ),
		'footer_bytes'    => strlen( $footer ),
		'swapped'         => $swapped,
	)
);
