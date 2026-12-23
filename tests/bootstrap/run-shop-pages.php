<?php
/**
 * Runs small parts of the cart, account, tracking and font code and reports what came out.
 *
 * Run in an isolated process by tests/frontend-test.php. A fatal error ends this process, and the
 * suite then reports the message.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

$input = json_decode( $argv[1] ?? '{}', true );
$input = is_array( $input ) ? $input : array();

function is_admin() { return false; }
function check_ajax_referer( ...$args ) { return true; }
function wptexturize( $text ) { return $text; }
function wp_style_is( $handle, $list = 'enqueued' ) { return false; }
function wp_enqueue_style( $handle, $src = '', ...$args ) { $GLOBALS['kcp_styles'][ $handle ] = $src; }
function wp_add_inline_style( ...$args ) {}
function wp_send_json_success( $data = null ) { $GLOBALS['kcp_answer'] = $data; }
function wc_maybe_define_constant( $name, $value ) { defined( $name ) || define( $name, $value ); }

require __DIR__ . '/wordpress.php';
require __DIR__ . '/woocommerce.php';
require dirname( __DIR__, 2 ) . '/kanzoo-commerce-pages.php';

use Kanzoo\CommercePages\Settings;
use Kanzoo\CommercePages\Template_Loader;

Kanzoo\CommercePages\Plugin::instance()->boot();

/** The sample order's number lets the template take this order without a database. */
class Kcp_Noted_Order extends WC_Order {
	public function get_id() { return ( new ReflectionClassConstant( Kanzoo\CommercePages\Preview\Sample::class, 'ORDER_ID' ) )->getValue(); }
	public function get_customer_note() { return $GLOBALS['kcp_note']; }
	public function get_order_key() { return 'wc_order_x'; }
	public function get_user_id() { return 0; }
	public function get_status() { return 'processing'; }
	public function get_items() { return array(); }
	public function get_order_item_totals() { return array(); }
	public function __call( $name, $args ) { return str_starts_with( $name, 'has_' ) ? false : ''; }
}

$report = array();

foreach ( (array) ( $input['greetings'] ?? array() ) as $text ) {
	Settings::push_overrides( 'account', array( 'greeting_text' => $text ) );
	ob_start();
	kcp_get_template( 'preview/account' );
	preg_match( '/kcp-account__greeting">(.*?)<\/span>/s', (string) ob_get_clean(), $found );
	$report['greetings'][] = array( kcp_controller( 'account' )->greeting(), $found[1] ?? '' );
}

foreach ( (array) ( $input['fonts'] ?? array() ) as list( $family, $weights ) ) {
	Settings::push_overrides( 'design', array( 'font_family' => 'webfont', 'google_font_enable' => true, 'google_font_family' => $family, 'google_font_weights' => $weights ) );
	Settings::push_overrides( 'advanced', array( 'css_mode' => 'inline' ) );
	$GLOBALS['kcp_styles'] = array();
	( new Kanzoo\CommercePages\Assets() )->enqueue_core();
	// The stand-in for add_query_arg() encodes the values, WordPress does not.
	parse_str( (string) parse_url( $GLOBALS['kcp_styles']['kcp-webfont'] ?? '', PHP_URL_QUERY ), $query );
	$report['fonts'][] = array( $query['family'] ?? '', Settings::get( 'design', 'google_font_weights' ) );
}

foreach ( (array) ( $input['notes'] ?? array() ) as $case ) {
	$GLOBALS['kcp_note'] = $case['note'] ?? 'Ring twice';
	Settings::push_overrides( 'tracking', array( 'show_customer_note' => $case['on'], 'show_notes' => false ) );
	Template_Loader::instance()->activate( $case['context'] );
	ob_start();
	// Another template stands for one from a theme, which has no block for the note.
	if ( 'tracking' === $case['context'] && empty( $case['theme'] ) ) {
		kcp_get_template( 'order-tracking/tracking', array( 'order' => new Kcp_Noted_Order() ) );
	}
	// The stand-in for do_action() does nothing, so the table is printed here, where that page has it.
	kcp_get_template( 'common/order-details', array( 'order_id' => 1, 'order' => new Kcp_Noted_Order() ) );
	$html              = (string) ob_get_clean();
	$report['notes'][] = array( substr_count( $html, '"kcp-tracking__customer-note"' ), substr_count( $html, '"kcp-order-details__note"' ) );
	Template_Loader::instance()->deactivate( $case['context'] );
}

if ( ! empty( $input['ajax'] ) ) {
	WC()->cart = new class extends WC_Cart {
		public function calculate_totals() { $GLOBALS['kcp_cart_known'] = defined( 'WOOCOMMERCE_CART' ); }
	};
	( new Kanzoo\CommercePages\Ajax() )->cart_fragments();
	$report['ajax'] = array( 'answered' => isset( $GLOBALS['kcp_answer']['fragments'] ), 'cart_known' => $GLOBALS['kcp_cart_known'] ?? null );
}

echo json_encode( $report );
