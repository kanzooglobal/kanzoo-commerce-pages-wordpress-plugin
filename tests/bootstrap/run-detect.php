<?php
/**
 * Reports which contexts Kanzoo detects for a page, and whether its assets get enqueued.
 *
 * Run in an isolated process by tests/settings-test.php.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

$input = json_decode( $argv[1] ?? '{}', true );
$input = is_array( $input ) ? $input : array();

function is_admin() { return false; }

$GLOBALS['kcp_request'] = array( 'is_page' => true, 'in_the_loop' => true, 'is_main_query' => true );

require __DIR__ . '/wordpress.php';
require __DIR__ . '/woocommerce.php';
require __DIR__ . '/admin.php';

$post_id = 900;

kcp_register_stub_page( $post_id, 'Checkout' );
$GLOBALS['kcp_stub_pages'][ $post_id ]['content'] = (string) ( $input['post_content'] ?? '' );

foreach ( (array) ( $input['meta'] ?? array() ) as $key => $value ) {
	kcp_set_stub_meta( $post_id, (string) $key, $value );
}

$GLOBALS['kcp_current_post'] = $post_id;

require dirname( __DIR__, 2 ) . '/kanzoo-commerce-pages.php';

Kanzoo\CommercePages\Plugin::instance()->boot();

$contexts = Kanzoo\CommercePages\Assets::contexts();

echo wp_json_encode(
	array(
		'contexts' => $contexts,
		'is_kanzoo' => Kanzoo\CommercePages\Assets::is_kanzoo_request(),
	)
);
