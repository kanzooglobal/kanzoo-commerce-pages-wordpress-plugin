<?php
/**
 * Fills the browser test store: products, delivery zones, taxes, pages and a customer.
 *
 * Run by tests/e2e/setup.sh through WP-CLI. Delivery is ৳60 inside Dhaka, ৳120 in the rest
 * of Bangladesh and ৳2,500 to the United States, which also has a 10% tax, so a price worked
 * out for the wrong address is always visible.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

foreach ( array(
	'woocommerce_default_country'                          => 'BD:BD-13',
	'woocommerce_currency'                                 => 'BDT',
	'woocommerce_coming_soon'                              => 'no',
	'woocommerce_enable_guest_checkout'                    => 'yes',
	'woocommerce_enable_checkout_login_reminder'           => 'yes',
	'woocommerce_enable_signup_and_login_from_checkout'    => 'yes',
	'woocommerce_calc_taxes'                               => 'yes',
	'woocommerce_enable_coupons'                           => 'yes',
	'woocommerce_ship_to_destination'                      => 'billing',
	'woocommerce_onboarding_profile'                       => array( 'skipped' => true ),
	'woocommerce_cod_settings'                             => array( 'enabled' => 'yes', 'title' => 'Cash on delivery', 'description' => 'Pay with cash upon delivery.', 'enable_for_methods' => array(), 'enable_for_virtual' => 'yes' ),
	'woocommerce_bacs_settings'                            => array( 'enabled' => 'yes', 'title' => 'Bank transfer', 'description' => 'Transfer to our account.' ),
) as $option => $value ) {
	update_option( $option, $value );
}

foreach ( array(
	array( 'Inside Dhaka', 'BD:BD-13', 'state', 60 ),
	array( 'Outside Dhaka', 'BD', 'country', 120 ),
	array( 'United States', 'US', 'country', 2500 ),
) as $order => $row ) {
	$zone = new WC_Shipping_Zone();
	$zone->set_zone_name( $row[0] );
	$zone->set_zone_order( $order );
	$zone->save();
	$zone->add_location( $row[1], $row[2] );
	$zone->save();
	$id = $zone->add_shipping_method( 'flat_rate' );
	update_option( "woocommerce_flat_rate_{$id}_settings", array( 'title' => $row[0], 'tax_status' => 'none', 'cost' => (string) $row[3] ) );
}

WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => 'US', 'tax_rate_state' => '', 'tax_rate' => '10.0000', 'tax_rate_name' => 'US Tax', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 0, 'tax_rate_order' => 0, 'tax_rate_class' => '' ) );

$ids = array();
foreach ( array( array( 'Aurora Trio', 8285, 1000 ), array( 'Last One', 500, 1 ) ) as $row ) {
	$product = new WC_Product_Simple();
	$product->set_name( $row[0] );
	$product->set_regular_price( (string) $row[1] );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( $row[2] );
	$product->set_status( 'publish' );
	$ids[] = $product->save();
}

$pages = array();
foreach ( array( 'checkout' => '[kanzoo_checkout]', 'cart' => '[kanzoo_cart]', 'myaccount' => '[kanzoo_my_account]', 'mini' => '[kanzoo_mini_cart]', 'track' => '[kanzoo_order_tracking]' ) as $key => $content ) {
	$pages[ $key ] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'K ' . $key, 'post_name' => 'k-' . $key, 'post_content' => $content ) );
	if ( ! in_array( $key, array( 'mini', 'track' ), true ) ) {
		update_option( 'woocommerce_' . $key . '_page_id', $pages[ $key ] );
	}
}

// Twenty Twenty-One keeps page content to 610px, which is a layout test of its own.
wp_update_custom_css_post( ':root { --responsive--default-width: 1240px; --responsive--aligndefault-width: 1240px; }', array( 'stylesheet' => 'twentytwentyone' ) );

wc_create_new_customer( 'shopper@example.com', 'shopper', 'shopperpass' );

echo wp_json_encode( array( 'products' => $ids, 'pages' => $pages ) ) . "\n";
