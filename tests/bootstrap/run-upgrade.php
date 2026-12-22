<?php
/**
 * Runs the real upgrade routine for one starting version and reports the result as JSON.
 *
 * Executed in an isolated process by tests/upgrade-test.php.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

$input = json_decode( $argv[1] ?? '{}', true );
$input = is_array( $input ) ? $input : array();

require __DIR__ . '/wordpress.php';
require __DIR__ . '/woocommerce.php';
require __DIR__ . '/admin.php';
require dirname( __DIR__, 2 ) . '/kanzoo-commerce-pages.php';

$from = (string) ( $input['from'] ?? '' );

// Seed the option store as an older installation would have left it.
if ( '' !== $from ) {
	$GLOBALS['kcp_options']['kcp_version']  = $from;
	$GLOBALS['kcp_options']['kcp_settings'] = (array) ( $input['settings'] ?? array() );
}

if ( '' === $from || ! empty( $input['activate'] ) ) {
	// A fresh install seeds its settings from the activation hook, not the upgrade routine. The hook
	// also runs on an update when the old version was deactivated first.
	Kanzoo\CommercePages\Activator::activate();
}

Kanzoo\CommercePages\Plugin::instance()->boot();

// WordPress runs this on `init`, which the stand-in for WordPress does not have.
Kanzoo\CommercePages\Plugin::instance()->maybe_upgrade();

$settings = get_option( Kanzoo\CommercePages\Settings::OPTION, array() );
$settings = is_array( $settings ) ? $settings : array();

// Any current schema key absent after the upgrade would be read as null at runtime.
$missing = array();

foreach ( Kanzoo\CommercePages\Defaults::schema() as $group => $fields ) {
	foreach ( array_keys( $fields ) as $key ) {
		if ( ! array_key_exists( $key, (array) ( $settings[ $group ] ?? array() ) ) ) {
			$missing[] = $group . '.' . $key;
		}
	}
}

echo wp_json_encode(
	array(
		'version'      => (string) get_option( 'kcp_version', '' ),
		'db_version'   => (string) get_option( 'kcp_db_version', '' ),
		'settings'     => $settings,
		'missing_keys' => $missing,
	)
);
