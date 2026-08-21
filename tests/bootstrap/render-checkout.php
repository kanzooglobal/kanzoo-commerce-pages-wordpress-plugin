<?php
/**
 * Renders the Kanzoo checkout for one cart scenario and reports the result as JSON.
 *
 * Run in an isolated process by tests/checkout-billing-test.php.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

/** Merges nested setting groups without turning scalars into arrays. */
function array_merge_recursive_distinct( array $base, array $override ): array {
	foreach ( $override as $key => $value ) {
		$base[ $key ] = ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) )
			? array_merge_recursive_distinct( $base[ $key ], $value )
			: $value;
	}

	return $base;
}

$input = json_decode( $argv[1] ?? '{}', true );
$input = is_array( $input ) ? $input : array();

$GLOBALS['kcp_scenario'] = array_merge(
	array(
		'cart_needs_shipping'   => true,
		'shipping_enabled'      => true,
		'shipping_method_count' => 1,
		'ship_to_destination'   => 'billing',
		'billing_mode'          => 'same_default',
		'settings'              => array(),
		'terms_checkbox'        => false,
		'pages'                 => array(),
		'options'               => array(),
	),
	$input
);

require __DIR__ . '/checkout-chain.php';
require dirname( __DIR__, 2 ) . '/kanzoo-commerce-pages.php';

// Apply the billing mode under test before booting so the settings cache picks it up.
$kcp_settings = array_merge_recursive_distinct(
	array( 'checkout' => array( 'billing_mode' => $GLOBALS['kcp_scenario']['billing_mode'] ) ),
	(array) $GLOBALS['kcp_scenario']['settings']
);

$GLOBALS['kcp_options']['kcp_settings']     = $kcp_settings;
$GLOBALS['kcp_stub_wc_terms_checkbox']      = (bool) $GLOBALS['kcp_scenario']['terms_checkbox'];

foreach ( (array) $GLOBALS['kcp_scenario']['pages'] as $kcp_page_id => $kcp_page_title ) {
	kcp_register_stub_page( (int) $kcp_page_id, (string) $kcp_page_title );
}

foreach ( (array) $GLOBALS['kcp_scenario']['options'] as $kcp_option => $kcp_value ) {
	$GLOBALS['kcp_options'][ $kcp_option ] = $kcp_value;
}

Kanzoo\CommercePages\Plugin::instance()->boot();

$controller = Kanzoo\CommercePages\Plugin::instance()->get( 'checkout' );
$html       = $controller->render();

// Detect duplicated field ids, which would break label association and posting.
preg_match_all( '/<input[^>]+id="([^"]+)"/', $html, $matches );
$counts     = array_count_values( $matches[1] );
$duplicates = array_keys( array_filter( $counts, static fn( $n ) => $n > 1 ) );

/** Returns the on-page order of one fieldset's field names. */
function kcp_field_order( string $html, string $prefix ): array {
	preg_match_all( '/name="(' . preg_quote( $prefix, '/' ) . '_[a-z_0-9]+)"/', $html, $m );

	$seen = array();
	foreach ( $m[1] as $name ) {
		if ( ! in_array( $name, $seen, true ) ) {
			$seen[] = $name;
		}
	}

	return $seen;
}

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
		'core_shipping_form_ran'  => str_contains( $html, 'WC core shipping form' ),
		'layout_mode'             => $controller->layout_mode(),
		'is_classic'              => str_contains( $html, 'kcp-checkout__grid--classic' ),
		'has_ship_to_different'   => str_contains( $html, 'name="ship_to_different_address"' ) && str_contains( $html, 'id="ship-to-different-address-checkbox"' ),
		'has_edit_cart'           => str_contains( $html, 'kcp-classic__edit-cart' ),
		'has_qty_input'           => (bool) preg_match( '/name="cart\[[^\]]+\]\[qty\]"/', $html ) || str_contains( $html, 'data-kcp-qty' ),
		'has_full_name_field'     => str_contains( $html, 'name="billing_full_name"' ),
		'has_first_name_field'    => str_contains( $html, 'name="billing_first_name"' ),
		'legal_blocks'            => substr_count( $html, 'class="kcp-legal"' ),
		'has_consent_checkbox'    => str_contains( $html, 'name="kcp_legal_consent"' ),
		'legal_links'             => substr_count( $html, 'kcp-legal__link' ),
		'has_secure_block'        => str_contains( $html, 'class="kcp-secure"' ),
		'has_button_total'        => str_contains( $html, 'kcp-button__total' ),
		'has_coupon_widget'       => str_contains( $html, 'kcp-coupon-row' ),
		'billing_field_order'     => kcp_field_order( $html, 'billing' ),
		'summary_hidden_attr'     => (bool) preg_match( '/kcp-summary__content"[^>]*\shidden/', $html ),
		'duplicate_field_ids'     => $duplicates,
		'length'                  => strlen( $html ),
	)
);
