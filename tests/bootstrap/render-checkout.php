<?php
/**
 * Renders the Kanzoo checkout for one cart scenario and reports the result as JSON.
 *
 * Run in an isolated process by tests/checkout-billing-test.php.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

$input = json_decode( $argv[1] ?? '{}', true );
$input = is_array( $input ) ? $input : array();

$GLOBALS['kcp_scenario'] = array_merge(
	array(
		'cart_needs_shipping'   => true,
		'shipping_enabled'      => true,
		'shipping_method_count' => 1,
		'ship_to_destination'   => 'billing',
		'billing_mode'          => 'same_default',
	),
	$input
);

require __DIR__ . '/checkout-chain.php';
require dirname( __DIR__, 2 ) . '/kanzoo-commerce-pages.php';

// Apply the billing mode under test before booting so the settings cache picks it up.
$GLOBALS['kcp_options']['kcp_settings'] = array(
	'checkout' => array( 'billing_mode' => $GLOBALS['kcp_scenario']['billing_mode'] ),
);

Kanzoo\CommercePages\Plugin::instance()->boot();

$controller = Kanzoo\CommercePages\Plugin::instance()->get( 'checkout' );
$html       = $controller->render();

// Detect duplicated field ids, which would break label association and posting.
preg_match_all( '/<input[^>]+id="([^"]+)"/', $html, $matches );
$counts     = array_count_values( $matches[1] );
$duplicates = array_keys( array_filter( $counts, static fn( $n ) => $n > 1 ) );

echo wp_json_encode(
	array(
		'has_selector'            => str_contains( $html, 'name="kcp_billing_same"' ) && str_contains( $html, 'kcp-radio-group--billing' ),
		'has_hidden_choice_input' => (bool) preg_match( '/<input type="hidden" name="kcp_billing_same"/', $html ),
		'billing_is_separate'     => $controller->billing_is_separate(),
		'billing_mode'            => $controller->billing_mode(),
		'reason'                  => $controller->billing_selector_reason(),
		'shipping_fields'         => substr_count( $html, 'name="shipping_' ),
		'billing_fields'          => substr_count( $html, 'name="billing_' ),
		'core_billing_form_ran'   => str_contains( $html, 'WC core billing form' ),
		'summary_hidden_attr'     => (bool) preg_match( '/kcp-summary__content"[^>]*\shidden/', $html ),
		'duplicate_field_ids'     => $duplicates,
		'length'                  => strlen( $html ),
	)
);
