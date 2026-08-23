<?php
/**
 * Renders every settings field and reports whether it produced a usable form control.
 *
 * A field that renders no control is a setting the shop owner cannot change, and — because
 * nothing is posted for it — one whose value is dropped on save. That is indistinguishable
 * from "the setting does nothing".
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

// Some field types can only render when the site has content to offer.
if ( ! empty( $input['with_pages'] ) ) {
	kcp_register_stub_page( 11, 'Privacy Policy' );
	kcp_register_stub_page( 12, 'Terms and Conditions' );
	kcp_register_stub_attachment( 42, 'Trust marks' );
}

require dirname( __DIR__, 2 ) . '/kanzoo-commerce-pages.php';

Kanzoo\CommercePages\Plugin::instance()->boot();

$renderer = new Kanzoo\CommercePages\Admin\Settings_Page();
$schema   = Kanzoo\CommercePages\Defaults::schema();
$option   = Kanzoo\CommercePages\Settings::OPTION;

$report = array();

foreach ( $schema as $group => $fields ) {
	ob_start();
	$renderer->render_group( $group );
	$html = (string) ob_get_clean();

	foreach ( $fields as $key => $field ) {
		$name = $option . '[' . $group . '][' . $key . ']';

		/*
		 * Does a control carrying this field's name exist in the rendered group? A `labels`
		 * field is a repeater, so its controls carry an extra sub-key.
		 */
		$quoted  = preg_quote( $name, '/' );
		$suffix  = 'labels' === $field['type'] ? '\[[a-z0-9_\-]+\]' : '(\[\])?';
		$pattern = '/<(input|select|textarea)\b[^>]*name=["\']' . $quoted . $suffix . '["\']/i';

		$report[ $group . '.' . $key ] = array(
			'type'    => (string) $field['type'],
			'control' => (bool) preg_match( $pattern, $html ),
		);
	}
}

/*
 * Save round trip: give every field a plausible non-default value, push it through the real
 * sanitiser, and check the value survives. A field that silently reverts is the other way a
 * setting "does nothing".
 */
$posted = array();
$want   = array();

foreach ( $schema as $group => $fields ) {
	foreach ( $fields as $key => $field ) {
		$type    = (string) $field['type'];
		$default = $field['default'];

		switch ( $type ) {
			case 'bool':
				$value = empty( $default ) ? '1' : '';
				$expect = empty( $default );
				break;
			case 'int':
				$min    = isset( $field['min'] ) ? (int) $field['min'] : 0;
				$max    = isset( $field['max'] ) ? (int) $field['max'] : 100;
				$expect = (int) min( $max, max( $min, (int) $default + 1 ) );
				$value  = (string) $expect;
				break;
			case 'float':
				$min    = isset( $field['min'] ) ? (float) $field['min'] : 0.0;
				$max    = isset( $field['max'] ) ? (float) $field['max'] : 10.0;
				$expect = min( $max, max( $min, (float) $default + 0.1 ) );
				$value  = (string) $expect;
				break;
			case 'color':
				$value = $expect = '#8a5a2b';
				break;
			case 'select':
				$choices = array_keys( (array) ( $field['choices'] ?? array() ) );
				$other   = array_values( array_diff( $choices, array( (string) $default ) ) );
				$value   = $expect = (string) ( $other[0] ?? ( $choices[0] ?? '' ) );
				break;
			case 'url':
				$value = $expect = 'https://example.test/page';
				break;
			case 'attachment':
				$value = '42';
				$expect = 42;
				break;
			case 'page':
				$value  = '11';
				$expect = ! empty( $input['with_pages'] ) ? 11 : 0;
				break;
			case 'labels':
				$value = $expect = array( 'dashboard' => 'Overview' );
				break;
			case 'css':
				$value = $expect = '.kcp-page .kcp-button { color: #123456; }';
				break;
			case 'html':
			case 'textarea':
				$value = $expect = 'Kanzoo round trip text.';
				break;
			default:
				$value = $expect = 'Kanzoo round trip ' . $key;
				break;
		}

		if ( '' === $value && 'bool' !== $type ) {
			continue;
		}

		$posted[ $group ][ $key ] = $value;
		$want[ $group . '.' . $key ] = $expect;
	}
}

$saved = Kanzoo\CommercePages\Sanitizer::tree( $posted );
$lost  = array();

foreach ( $want as $path => $expect ) {
	list( $group, $key ) = explode( '.', $path, 2 );
	$actual = $saved[ $group ][ $key ] ?? null;

	if ( is_float( $expect ) ) {
		$ok = is_numeric( $actual ) && abs( (float) $actual - $expect ) < 0.0001;
	} else {
		$ok = $actual === $expect;
	}

	if ( ! $ok ) {
		$lost[ $path ] = array(
			'type'     => (string) $schema[ $group ][ $key ]['type'],
			'expected' => $expect,
			'actual'   => $actual,
		);
	}
}

echo wp_json_encode(
	array(
		'fields'    => $report,
		'round_trip_checked' => count( $want ),
		'round_trip_lost'    => $lost,
	)
);
