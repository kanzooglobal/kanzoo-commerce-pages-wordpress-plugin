<?php
/**
 * Minimal WooCommerce stubs.
 *
 * Enough of the WooCommerce surface for the plugin to boot, register its hooks and render
 * its admin screens outside a real install.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

define( 'WC_VERSION', '9.6.0' );
define( 'WC_ABSPATH', __DIR__ . '/fake-wc/' );

class WooCommerce {}
class WC_Cart {
	public function is_empty() { return true; }
	public function needs_shipping() { return true; }
	public function needs_shipping_address() { return true; }
	public function needs_payment() { return true; }
	public function show_shipping() { return true; }
	public function get_cart() { return array(); }
	public function get_total() { return '$0.00'; }
	public function get_cart_subtotal() { return '$0.00'; }
	public function get_cart_contents_count() { return 0; }
	public function display_prices_including_tax() { return false; }
}
class WC_Countries {
	public $countries = array( 'US' => 'United States' );
	public function get_base_country() { return 'US'; }
	public function tax_or_vat() { return 'Tax'; }
	public function inc_tax_or_vat() { return 'incl. tax'; }
	public function ex_tax_or_vat() { return 'excl. tax'; }
	public function get_formatted_address( $a ) { return '12 Sample Street'; }
}
class WC_Checkout {}
class WC_Order {}
class WC_Product {}
class WC_Shipping_Rate {}
class WC_DateTime {}
class WC_Order_Item {}
class WC_Shortcode_Checkout { public static function output( $a ) {} }
class WC_Shortcode_Cart { public static function output( $a ) {} }
class WC_Shortcode_My_Account { public static function output( $a ) {} }
class WC_Shortcode_Order_Tracking { public static function output( $a ) {} }
class WC_Shipping_Zones {
	public static function get_zones() { return array(); }
	public static function get_zone( $id ) { return null; }
}

function WC() {
	static $wc;
	if ( ! $wc ) {
		$wc = new class {
			public $cart;
			public $countries;
			public $session = null;
			public $query = null;
			public $customer = null;
			public function __construct() { $this->cart = new WC_Cart(); $this->countries = new WC_Countries(); }
			public function checkout() { return new WC_Checkout(); }
			public function payment_gateways() { return new class { public function get_available_payment_gateways() { return array(); } }; }
			public function shipping() { return new class { public function get_packages() { return array(); } }; }
		};
	}
	return $wc;
}
function wc_placeholder_img( $size = '', $attr = array() ) { return '<img src="ph.png" alt="" />'; }
function wc_get_customer_order_count( $id ) { return 0; }
function wc_get_customer_available_downloads( $id ) { return array(); }
function wc_get_orders( $a ) { return array(); }
function wc_get_order( $id ) { return false; }
function wc_price( $v ) { return '$' . number_format( (float) $v, 2 ); }
function wc_tax_enabled() { return true; }
function wc_shipping_enabled() { return true; }
function wc_ship_to_billing_address_only() { return false; }
function wc_get_shipping_method_count( $legacy = false, $enabled = false ) { return 1; }
function wc_get_cart_url() { return home_url( '/cart/' ); }
function wc_get_checkout_url() { return home_url( '/checkout/' ); }
function wc_get_account_endpoint_url( $e ) { return home_url( '/my-account/' . $e ); }
function wc_get_endpoint_url( $e, $v = '', $u = '' ) { return home_url( '/my-account/' . $e . '/' . $v ); }
function wc_is_current_account_menu_item( $e ) { return 'dashboard' === $e; }
function wc_get_account_orders_columns() { return array( 'order-number' => 'Order' ); }
function wc_logout_url() { return home_url( '/logout' ); }
function wc_print_notices() {}
function wc_print_notice( $m, $t = 'success' ) { echo $m; }
function wc_add_notice( $m, $t = 'success' ) {}
function wc_get_template( $n, $a = array() ) {}
function wc_get_order_status_name( $s ) { return ucfirst( $s ); }
function wc_format_datetime( $d, $f = '' ) { return '2026-08-03'; }
function wc_get_stock_html( $p ) { return ''; }
function wc_stock_amount( $v ) { return (float) $v; }
function wc_format_coupon_code( $c ) { return strtoupper( (string) $c ); }
function woocommerce_form_field( $k, $f, $v = null ) {}
function woocommerce_mini_cart( $a = array() ) {}
function woocommerce_checkout_payment() {}
function woocommerce_cart_totals() {}
function woocommerce_login_form( $a = array() ) {}
function woocommerce_shipping_calculator( $t = '' ) {}
function woocommerce_product_loop_start() {}
function woocommerce_product_loop_end() {}
function woocommerce_cross_sell_display() {}
function wc_cart_totals_shipping_html() {}
function wc_cart_totals_subtotal_html() {}
function wc_cart_totals_order_total_html() {}
function wc_cart_totals_taxes_total_html() {}
function wc_cart_totals_fee_html( $f ) {}
function wc_cart_totals_coupon_html( $c ) {}
function wc_cart_totals_coupon_label( $c, $e = true ) { return 'Coupon'; }
function wc_get_formatted_cart_item_data( $i, $flat = false ) { return ''; }
function wc_display_item_meta( $i, $a = array() ) {}
function wc_set_loop_prop( $k, $v ) {}
function wc_get_template_part( $s, $n = '' ) {}
function wc_get_account_formatted_address( $t ) { return '12 Sample Street'; }
function wc_get_order_notes( $a ) { return array(); }
function wc_wp_theme_get_element_class_name( $e ) { return ''; }
function wc_checkout_fields_uasort_comparison( $a, $b ) { return 0; }
function wc_terms_and_conditions_checkbox_enabled() {
	return ! empty( $GLOBALS['kcp_stub_wc_terms_checkbox'] );
}
function wc_terms_and_conditions_page_id() { return (int) get_option( 'woocommerce_terms_page_id', 0 ); }

/*
 * WooCommerce conditional tags, driven by $GLOBALS['kcp_request'] so a test can simulate a
 * shop archive, a product page or a Kanzoo page.
 */
function is_shop() { return (bool) kcp_request( 'is_shop' ); }
function is_product() { return (bool) kcp_request( 'is_product' ); }
function is_product_category( $t = '' ) { return (bool) kcp_request( 'is_product_category' ); }
function is_product_tag( $t = '' ) { return (bool) kcp_request( 'is_product_tag' ); }
function is_woocommerce() { return (bool) kcp_request( 'is_woocommerce' ); }
function is_cart() { return (bool) kcp_request( 'is_cart' ); }
function is_checkout() { return (bool) kcp_request( 'is_checkout' ); }
function is_account_page() { return (bool) kcp_request( 'is_account_page' ); }
function is_order_received_page() { return (bool) kcp_request( 'is_order_received_page' ); }

/**
 * Enough of WooCommerce's session for the preview's in-memory one to extend.
 */
class WC_Session_Handler {
	/**
	 * Session values.
	 *
	 * @var array<string,mixed>
	 */
	protected $_data = array(); // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- WooCommerce's name.
}
