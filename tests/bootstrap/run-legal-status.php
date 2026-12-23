<?php
/**
 * Reports Legal::status() for one configuration.
 *
 * Run in an isolated process by tests/settings-test.php.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

$input = json_decode( $argv[1] ?? '{}', true );
$input = is_array( $input ) ? $input : array();

function is_admin() { return true; }

require __DIR__ . '/wordpress.php';
require __DIR__ . '/woocommerce.php';
require __DIR__ . '/admin.php';

foreach ( (array) ( $input['pages'] ?? array() ) as $id => $title ) {
	kcp_register_stub_page( (int) $id, (string) $title, (string) ( $input['page_status'] ?? 'publish' ) );
}

foreach ( (array) ( $input['options'] ?? array() ) as $key => $value ) {
	$GLOBALS['kcp_options'][ $key ] = $value;
}

$GLOBALS['kcp_stub_wc_terms_checkbox'] = ! empty( $input['terms_checkbox'] );

// Simulate the stored settings of an upgraded or freshly configured store.
if ( isset( $input['from'] ) ) {
	$GLOBALS['kcp_options']['kcp_version']  = (string) $input['from'];
	$GLOBALS['kcp_options']['kcp_settings'] = (array) ( $input['settings'] ?? array() );
} elseif ( ! empty( $input['settings'] ) ) {
	$GLOBALS['kcp_options']['kcp_settings'] = (array) $input['settings'];
}

require dirname( __DIR__, 2 ) . '/kanzoo-commerce-pages.php';

if ( ! isset( $input['from'] ) && empty( $input['settings'] ) ) {
	Kanzoo\CommercePages\Activator::activate();
}

Kanzoo\CommercePages\Plugin::instance()->boot();

// WordPress runs this on `init`, which the stand-in for WordPress does not have.
Kanzoo\CommercePages\Plugin::instance()->maybe_upgrade();

$legal  = Kanzoo\CommercePages\Plugin::instance()->get( 'legal' );
$status = $legal->status();

echo wp_json_encode(
	array(
		'shows'      => $status['shows'],
		'reason'     => $status['reason'],
		'policies'   => array_keys( $status['policies'] ),
		'unresolved' => $status['unresolved'],
		'consent'    => $status['consent'],
		'message'    => $legal->message(),
		'label'      => Kanzoo\CommercePages\Defaults::schema()['legal']['show_message']['label'],
	)
);
