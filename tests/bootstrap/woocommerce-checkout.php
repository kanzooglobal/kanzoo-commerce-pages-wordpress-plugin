<?php
/**
 * WooCommerce stubs that reproduce the real checkout template chain.
 */

define( 'WC_VERSION', '9.6.0' );
define( 'WC_ABSPATH', __DIR__ . '/fake-wc/' );

class WooCommerce {}

/** Mirrors WC_Cart's real needs_shipping()/needs_shipping_address() logic. */
class WC_Cart {
	public function is_empty() { return false; }
	public function needs_shipping() {
		$s = $GLOBALS['kcp_scenario'];
		if ( ! $s['shipping_enabled'] || 0 === $s['shipping_method_count'] ) { return false; }
		return $s['cart_needs_shipping'];
	}
	public function needs_shipping_address() {
		// Real WooCommerce: needs_shipping() && ! wc_ship_to_billing_address_only()
		return apply_filters(
			'woocommerce_cart_needs_shipping_address',
			true === $this->needs_shipping() && ! wc_ship_to_billing_address_only()
		);
	}
	public function needs_payment() { return true; }
	public function show_shipping() { return true; }
	public function get_cart() { return array(); }
	public function get_coupons() { return array(); }
	public function get_fees() { return array(); }
	public function get_applied_coupons() { return array(); }
	public function get_total() { return '$50.00'; }
	public function get_cart_subtotal() { return '$50.00'; }
	public function get_cart_shipping_total() { return '$5.00'; }
	public function get_cart_contents_count() { return 1; }
	public function display_prices_including_tax() { return false; }
	public function get_tax_totals() { return array(); }
	public function get_shipping_total() { return 5; }
	public function get_shipping_tax() { return 0; }
	public function get_product_subtotal( $p, $q ) { return '$50.00'; }
}

class WC_Countries {
	public $countries = array( 'US' => 'United States', 'GB' => 'United Kingdom' );
	public function get_base_country() { return 'US'; }
	public function tax_or_vat() { return 'Tax'; }
	public function inc_tax_or_vat() { return 'incl. tax'; }
	public function ex_tax_or_vat() { return 'excl. tax'; }
	public function get_formatted_address( $a ) { return '12 Sample Street'; }
	public function get_shipping_countries() { return $this->countries; }
	public function get_states( $c = '' ) { return array(); }
	public function estimated_for_prefix( $c ) { return 'for '; }
}

class WC_Customer {
	public function get_billing_country() { return 'US'; }
	public function get_shipping_country() { return 'US'; }
	public function get_shipping_state() { return ''; }
	public function get_shipping_city() { return ''; }
	public function get_shipping_postcode() { return ''; }
	public function has_calculated_shipping() { return true; }
	public function is_customer_outside_base() { return false; }
	public function get_taxable_address() { return array( 'US', '', '', '' ); }
	public function get_shipping() { return array(); }
}

/** Mirrors WC_Checkout: registers the two presentation callbacks in its constructor. */
class WC_Checkout {
	private static $instance;
	public static function instance() {
		if ( ! self::$instance ) { self::$instance = new self(); }
		return self::$instance;
	}
	protected function __construct() {
		add_action( 'woocommerce_checkout_billing', array( $this, 'checkout_form_billing' ) );
		add_action( 'woocommerce_checkout_shipping', array( $this, 'checkout_form_shipping' ) );
	}
	public function checkout_form_billing() { echo "<!-- WC core billing form -->"; }
	public function checkout_form_shipping() { echo "<!-- WC core shipping form -->"; }
	public function is_registration_enabled() { return false; }
	public function is_registration_required() { return ! empty( $GLOBALS['kcp_scenario']['registration_required'] ); }
	public function get_value( $key ) { return ''; }
	public function get_checkout_fields( $fieldset = '' ) {
		$address = static function ( $prefix ) {
			return array(
				$prefix . 'country'    => array( 'label' => 'Country', 'required' => true, 'type' => 'country', 'priority' => 40, 'class' => array( 'form-row-wide' ) ),
				$prefix . 'first_name' => array( 'label' => 'First name', 'required' => true, 'priority' => 10, 'class' => array( 'form-row-first' ) ),
				$prefix . 'last_name'  => array( 'label' => 'Last name', 'required' => true, 'priority' => 20, 'class' => array( 'form-row-last' ) ),
				$prefix . 'company'    => array( 'label' => 'Company', 'required' => false, 'priority' => 30, 'class' => array( 'form-row-wide' ) ),
				$prefix . 'address_1'  => array( 'label' => 'Address', 'required' => true, 'priority' => 50, 'class' => array( 'form-row-wide' ) ),
				$prefix . 'address_2'  => array( 'label' => 'Apartment', 'required' => false, 'priority' => 60, 'class' => array( 'form-row-wide' ) ),
				$prefix . 'city'       => array( 'label' => 'City', 'required' => true, 'priority' => 70, 'class' => array( 'form-row-wide' ) ),
				$prefix . 'state'      => array( 'label' => 'State', 'required' => true, 'type' => 'state', 'priority' => 80, 'class' => array( 'form-row-wide' ) ),
				$prefix . 'postcode'   => array( 'label' => 'Postcode', 'required' => true, 'priority' => 90, 'class' => array( 'form-row-wide' ) ),
			);
		};
		$fields = array(
			'billing'  => $address( 'billing_' ) + array(
				'billing_phone' => array( 'label' => 'Phone', 'required' => true, 'type' => 'tel', 'priority' => 100, 'class' => array( 'form-row-wide' ) ),
				'billing_email' => array( 'label' => 'Email', 'required' => true, 'type' => 'email', 'priority' => 110, 'class' => array( 'form-row-wide' ) ),
			),
			'shipping' => $address( 'shipping_' ),
			'account'  => array(),
			'order'    => array( 'order_comments' => array( 'label' => 'Order notes', 'type' => 'textarea', 'required' => false, 'class' => array( 'form-row-wide' ) ) ),
		);
		$fields = apply_filters( 'woocommerce_checkout_fields', $fields );
		return $fieldset ? ( $fields[ $fieldset ] ?? array() ) : $fields;
	}
}

/** Mirrors WC_Shortcode_Checkout::output() for the standard (non-endpoint) case. */
class WC_Shortcode_Checkout {
	public static function output( $atts ) {
		wc_get_template( 'checkout/form-checkout.php', array( 'checkout' => WC()->checkout() ) );
	}
}
class WC_Shortcode_Cart { public static function output( $a ) {} }
class WC_Shortcode_My_Account { public static function output( $a ) {} }
class WC_Shortcode_Order_Tracking { public static function output( $a ) {} }
class WC_Order {}
class WC_Session_Handler {}
class WC_Product {}
class WC_Shipping_Rate {}
class WC_DateTime {}
class WC_Order_Item {}
class WC_Shipping_Zones { public static function get_zones() { return array(); } public static function get_zone( $i ) { return null; } }

function WC() {
	static $wc;
	if ( ! $wc ) {
		$wc = new class {
			public $cart;
			public $countries;
			public $customer;
			public $session = null;
			public $query = null;
			public function __construct() {
				$this->cart      = new WC_Cart();
				$this->countries = new WC_Countries();
				$this->customer  = new WC_Customer();
			}
			public function checkout() { return WC_Checkout::instance(); }
			public function payment_gateways() { return new class { public function get_available_payment_gateways() { return array(); } }; }
			public function shipping() { return new class { public function get_packages() { return array(); } }; }
		};
	}
	return $wc;
}

/** The real template resolver, including the wc_get_template filter Kanzoo hooks. */
function wc_get_template( $template_name, $args = array(), $template_path = '', $default_path = '' ) {
	$located = WC_ABSPATH . 'templates/' . $template_name;
	$located = apply_filters( 'wc_get_template', $located, $template_name, $args, $template_path, $default_path );

	if ( ! is_readable( $located ) ) {
		echo "<!-- MISSING TEMPLATE: {$template_name} -->";
		return;
	}
	if ( $args ) { extract( $args, EXTR_SKIP ); }
	include $located;
}
function wc_get_template_part( $slug, $name = '' ) {}

function wc_ship_to_billing_address_only() { return 'billing_only' === $GLOBALS['kcp_scenario']['ship_to_destination']; }
function wc_shipping_enabled() { return $GLOBALS['kcp_scenario']['shipping_enabled']; }
function wc_get_shipping_method_count( $enabled = false ) { return $GLOBALS['kcp_scenario']['shipping_method_count']; }
function wc_coupons_enabled() { return true; }
function wc_tax_enabled() { return true; }
function wc_prices_include_tax() { return false; }
function wc_get_cart_url() { return home_url( '/cart/' ); }
function wc_get_checkout_url() { return home_url( '/checkout/' ); }
function wc_get_page_permalink( $p ) { return home_url( '/shop/' ); }
function wc_price( $v ) { return '$' . number_format( (float) $v, 2 ); }
function wc_print_notices() {}
function wc_print_notice( $m, $t = '' ) { echo $m; }
function wc_add_notice( $m, $t = "" ) { $GLOBALS["kcp_notices"][] = array( "message" => (string) $m, "type" => (string) $t ); }
function wc_placeholder_img( $s = '', $a = array() ) { return '<img alt="" src="ph.png" />'; }
function wc_get_formatted_cart_item_data( $i, $flat = false ) { return ''; }
function wc_cart_totals_subtotal_html() { echo '$50.00'; }
function wc_cart_totals_order_total_html() { echo '$55.00'; }
function wc_cart_totals_taxes_total_html() { echo '$0.00'; }
function wc_cart_totals_shipping_html() {}
function wc_cart_totals_fee_html( $f ) {}
function wc_cart_totals_coupon_html( $c ) {}
function wc_cart_totals_coupon_label( $c, $e = true ) { return 'Coupon'; }
function wc_checkout_fields_uasort_comparison( $a, $b ) {
	return ( $a['priority'] ?? 0 ) <=> ( $b['priority'] ?? 0 );
}
function wc_format_coupon_code( $c ) { return strtoupper( (string) $c ); }
function wc_get_order_statuses() { return array(); }
function wc_get_account_menu_items() { return array(); }
function wc_logout_url() { return ''; }
function wc_get_order( $i ) { return false; }
function wc_get_orders( $a ) { return array(); }
function wc_get_customer_order_count( $i ) { return 0; }
function wc_get_customer_available_downloads( $i ) { return array(); }
function get_woocommerce_currency() { return 'USD'; }
function get_woocommerce_currency_symbol() { return '$'; }
function woocommerce_checkout_payment() {
	// Mirrors WooCommerce: renders checkout/payment.php, which the Kanzoo override
	// replaces. Stubbing this out would hide every defect in that template.
	wc_get_template(
		'checkout/payment.php',
		array(
			'checkout'           => WC()->checkout(),
			'available_gateways' => WC()->payment_gateways()->get_available_payment_gateways(),
			'order_button_text'  => apply_filters( 'woocommerce_order_button_text', 'Place order' ),
		)
	);
}
function woocommerce_login_form( $a = array() ) {}
function woocommerce_shipping_calculator( $t = '' ) {}
function woocommerce_mini_cart( $a = array() ) {}
function woocommerce_cart_totals() {}
function wc_wp_theme_get_element_class_name( $e ) { return ''; }

/** Renders a field the way WooCommerce does, enough to detect duplicates and presence. */
function woocommerce_form_field( $key, $args, $value = null ) {
	$class = implode( ' ', (array) ( $args['class'] ?? array() ) );
	printf(
		'<p class="form-row %1$s" id="%2$s_field"><label for="%2$s">%3$s</label><input type="%4$s" name="%2$s" id="%2$s" value="%5$s" /></p>',
		esc_attr( $class ),
		esc_attr( $key ),
		esc_html( (string) ( $args['label'] ?? '' ) ),
		esc_attr( (string) ( $args['type'] ?? 'text' ) ),
		esc_attr( (string) $value )
	);
}
function wc_terms_and_conditions_checkbox_enabled() {
	return ! empty( $GLOBALS['kcp_stub_wc_terms_checkbox'] );
}

/**
 * Mirrors WooCommerce's `checkout/review-order.php` renderer.
 */
function woocommerce_order_review( $deprecated = false ) {
	wc_get_template( 'checkout/review-order.php', array( 'checkout' => WC()->checkout() ) );
}

/*
 * WooCommerce's own template hooks for the order review column, registered here so the
 * Kanzoo overrides of review-order.php and payment.php are genuinely exercised.
 */
add_action( 'woocommerce_checkout_order_review', 'woocommerce_order_review', 10 );
add_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );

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
function is_wc_endpoint_url( $endpoint = '' ) { return '' !== $endpoint && kcp_request( 'endpoint' ) === $endpoint; }
