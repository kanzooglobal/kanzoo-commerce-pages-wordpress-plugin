<?php
/**
 * Loads the plugin file twice, from two different directories, and reports what happened.
 *
 * Run in an isolated process by tests/activation-test.php. Two copies of a plugin end up
 * installed whenever an update is uploaded before the old folder is deleted, and WordPress
 * loads both. PHP binds top level functions and constants at compile time, so this is a
 * fatal unless the main plugin file declares nothing of its own.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

$second = $argv[1] ?? '';

function is_admin() { return true; }

$GLOBALS['kcp_hooks'] = array();
function add_action( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['kcp_hooks'][ $h ][ $p ][] = $c; return true; }
function add_filter( $h, $c, $p = 10, $a = 1 ) { return add_action( $h, $c, $p, $a ); }
function remove_action( $h, $c, $p = 10 ) { return true; }
function remove_filter( $h, $c, $p = 10 ) { return true; }
function has_action( $h, $c = false ) { return ! empty( $GLOBALS['kcp_hooks'][ $h ] ); }
function do_action( $h, ...$a ) {}
function apply_filters( $h, $v, ...$a ) { return $v; }

require __DIR__ . '/wordpress-core.php';

require dirname( __DIR__, 2 ) . '/kanzoo-commerce-pages.php';
$first_loaded = defined( 'KCP_VERSION' );

require $second;

// Render the notices the second copy registered, so the test can assert it explains itself.
ob_start();
foreach ( ( $GLOBALS['kcp_hooks']['admin_notices'] ?? array() ) as $callbacks ) {
	foreach ( $callbacks as $callback ) {
		call_user_func( $callback );
	}
}
$notices = (string) ob_get_clean();

echo wp_json_encode(
	array(
		'first_loaded'   => $first_loaded,
		'survived'       => true,
		'plugin_file'    => (string) ( defined( 'KCP_PLUGIN_FILE' ) ? KCP_PLUGIN_FILE : '' ),
		'notice_shown'   => str_contains( $notices, 'installed twice' ),
		'names_both'     => str_contains( $notices, $second ),
	)
);
