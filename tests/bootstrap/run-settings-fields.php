<?php
/**
 * Draws every settings screen and reports what a browser would do with it.
 *
 * A setting without a control cannot be changed. A setting that is drawn twice is saved from
 * the last one, whatever the owner chose in the first. And a form that is saved without a
 * change must not change anything, whatever is stored.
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
	kcp_register_stub_page( 13, 'Privacy, being rewritten', 'draft' );
	kcp_register_stub_attachment( 42, 'Trust marks' );
}

require dirname( __DIR__, 2 ) . '/kanzoo-commerce-pages.php';

use Kanzoo\CommercePages\Admin\Settings_Layout;
use Kanzoo\CommercePages\Admin\Settings_Page;
use Kanzoo\CommercePages\Defaults;
use Kanzoo\CommercePages\Sanitizer;
use Kanzoo\CommercePages\Settings;

Kanzoo\CommercePages\Plugin::instance()->boot();

$renderer = new Settings_Page();
$schema   = Defaults::schema();
$option   = Settings::OPTION;

/**
 * Returns the values a browser sends for the fields in a piece of HTML.
 *
 * @param string $html HTML of the fields.
 * @return array<string,mixed>
 */
function kcp_browser_post( string $html ): array {
	$dom = new DOMDocument();
	@$dom->loadHTML( '<?xml encoding="utf-8"?><form>' . $html . '</form>' );
	$pairs = array();

	foreach ( ( new DOMXPath( $dom ) )->query( '//input|//select|//textarea' ) as $field ) {
		$name = $field->getAttribute( 'name' );
		$type = $field->getAttribute( 'type' );

		if ( '' === $name || $field->hasAttribute( 'disabled' ) || ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $field->hasAttribute( 'checked' ) ) ) {
			continue;
		}

		if ( 'select' === $field->nodeName ) {
			$value = null;
			foreach ( $field->getElementsByTagName( 'option' ) as $choice ) {
				if ( null === $value || $choice->hasAttribute( 'selected' ) ) {
					$value = $choice->getAttribute( 'value' );
				}
			}
			if ( null === $value ) {
				continue;
			}
		} elseif ( 'textarea' === $field->nodeName ) {
			$value = $field->textContent;
		} else {
			$value = $field->getAttribute( 'value' );
		}

		$pairs[] = rawurlencode( $name ) . '=' . rawurlencode( $value );
	}

	parse_str( implode( '&', $pairs ), $post );

	return $post;
}

/**
 * Draws a screen.
 *
 * @param Settings_Page $renderer Renderer.
 * @param string        $screen   Screen key.
 * @return string
 */
function kcp_draw( Settings_Page $renderer, string $screen ): string {
	ob_start();
	$renderer->render_screen( $screen );

	return (string) ob_get_clean();
}

/*
 * 1. How often every setting is on a screen, and whether it has a control.
 */
$drawn = array();
$html  = array();

foreach ( array_keys( Settings_Layout::screens() ) as $screen ) {
	$html[ $screen ] = kcp_draw( $renderer, $screen );
	$drawn           = array_merge( $drawn, Settings_Layout::paths( $screen ) );
}

$all    = implode( '', $html );
$times  = array_count_values( $drawn );
$report = array();
$posted = kcp_browser_post( $all );

foreach ( $schema as $group => $fields ) {
	foreach ( $fields as $key => $field ) {
		$path    = $group . '.' . $key;
		$name    = preg_quote( $option . '[' . $group . '][' . $key . ']', '/' );
		$suffix  = 'labels' === $field['type'] ? '\[[a-z0-9_\-]+\]' : '';
		$pattern = '/<(input|select|textarea)\b(?![^>]*type="hidden" name="[^"]*" value="0")[^>]*name="' . $name . $suffix . '"/i';

		$report[ $path ] = array(
			'type'    => (string) $field['type'],
			'retired' => ! empty( $field['retired'] ),
			'times'   => $times[ $path ] ?? 0,
			'rows'    => substr_count( $all, 'data-kcp-row="' . $path . '"' ),
			'control' => (bool) preg_match( $pattern, $all ),
		);
	}
}

/*
 * 2. Every rule about when a setting counts must name settings and values that exist.
 */
$bad_rules = array();

foreach ( Settings_Layout::conditions() as $path => $condition ) {
	if ( null === Settings_Layout::field( $path ) || '' === trim( (string) ( $condition['why'] ?? '' ) ) ) {
		$bad_rules[] = $path;
	}

	foreach ( $condition['when'] as $rules ) {
		foreach ( $rules as $other => $wanted ) {
			$other_field = Settings_Layout::field( $other );

			foreach ( (array) $wanted as $one ) {
				$one    = ltrim( (string) $one, '!' );
				$exists = match ( $other_field['type'] ?? '' ) {
					'select'             => isset( $other_field['choices'][ $one ] ),
					'bool'               => in_array( $one, array( '0', '1' ), true ),
					'attachment', 'page' => '0' === $one,
					default              => false,
				};

				if ( ! $exists ) {
					$bad_rules[] = $path . ' needs ' . $other . ' = ' . $one;
				}
			}
		}
	}
}

/*
 * 3. Save round trip: give every field a plausible non-default value, push it through the real
 * sanitiser, and check the value survives.
 */
$posted = array();
$want   = array();

foreach ( $schema as $group => $fields ) {
	foreach ( $fields as $key => $field ) {
		$type    = (string) $field['type'];
		$default = $field['default'];

		switch ( $type ) {
			case 'bool':
				$value = empty( $default ) ? '1' : '0';
				$expect = empty( $default );
				break;
			case 'int':
				$expect = (int) min( $field['max'], max( $field['min'], (int) $default + 1 ) );
				$value  = (string) $expect;
				break;
			case 'float':
				$expect = min( (float) $field['max'], max( (float) $field['min'], (float) $default + 0.1 ) );
				$value  = (string) $expect;
				break;
			case 'color':
				$value = $expect = '#8a5a2b';
				break;
			case 'select':
				$other = array_values( array_diff( array_map( 'strval', array_keys( $field['choices'] ) ), array( (string) $default ) ) );
				$value = $expect = (string) $other[0];
				break;
			case 'url':
				$value = $expect = 'https://example.test/page';
				break;
			case 'attachment':
				$value  = '42';
				$expect = 42;
				break;
			case 'page':
				$value  = '11';
				$expect = ! empty( $input['with_pages'] ) ? 11 : 0;
				break;
			case 'labels':
				// "loyalty" is the page of a plugin that is not active now.
				$value = $expect = array( 'dashboard' => 'Overview', 'loyalty' => 'Points' );
				break;
			case 'css':
				$value = $expect = '.kcp-page .kcp-button > span::before { content: "<&\'\\201C"; color: #123456; }';
				break;
			case 'html':
			case 'textarea':
				$value = $expect = "Kanzoo round \"trip\" & text's.";
				break;
			default:
				$value = $expect = 'Kanzoo round "trip" & ' . $key . "'s";
				break;
		}

		$posted[ $group ][ $key ]    = $value;
		$want[ $group . '.' . $key ] = $expect;
	}
}

$saved = Sanitizer::tree( $posted );
$lost  = array();

foreach ( $want as $path => $expect ) {
	list( $group, $key ) = explode( '.', $path, 2 );
	$actual = $saved[ $group ][ $key ] ?? null;

	if ( is_float( $expect ) ? ! is_numeric( $actual ) || abs( (float) $actual - $expect ) > 0.0001 : $actual !== $expect ) {
		$lost[ $path ] = array(
			'type'     => (string) $schema[ $group ][ $key ]['type'],
			'expected' => $expect,
			'actual'   => $actual,
		);
	}
}

/*
 * 4. Saving a screen without touching it changes nothing: with the standard values, with every
 * setting different, and with things stored that are rare but right.
 */
$odd = $saved;

$odd['checkout']['privacy_text']       = 'We use your data. <a href="https://example.test/p">More</a>';
$odd['checkout']['show_company']       = true;
$odd['cart']['continue_url']           = '/shop';
$odd['legal']['privacy_page']          = ! empty( $input['with_pages'] ) ? 13 : 0;
$odd['account']['greeting_text']       = 'Hi %1$s!';
$odd['something_newer']['of_a_plugin'] = 'keep';

$changed = array();
$states  = array(
	'standard values'     => Defaults::all(),
	'everything changed'  => $saved,
	'rare values'         => $odd,
	'yes and no as words' => array_map( static fn( array $fields ): array => array_map( static fn( $value ) => is_bool( $value ) ? ( $value ? 'yes' : 'no' ) : $value, $fields ), $saved ),
	'nothing stored'      => null,
);

foreach ( $states as $label => $stored ) {
	null === $stored ? delete_option( $option ) : update_option( $option, $stored );
	Settings::flush();

	$before = Settings::stored();

	foreach ( array_keys( Settings_Layout::screens() ) as $screen ) {
		$post  = kcp_browser_post( kcp_draw( $renderer, $screen ) );
		$after = Sanitizer::tree( $post[ $option ] ?? array(), is_array( $stored ) ? $stored : array() );

		foreach ( $schema as $group => $fields ) {
			foreach ( array_keys( $fields ) as $key ) {
				$was = $stored[ $group ][ $key ] ?? $before[ $group ][ $key ];
				$now = $after[ $group ][ $key ] ?? null;

				if ( 'bool' === $schema[ $group ][ $key ]['type'] ) {
					$was = Sanitizer::bool( $was );
					$now = Sanitizer::bool( $now );
				}

				if ( $was != $now || is_bool( $was ) !== is_bool( $now ) ) {
					$changed[] = "$label, $screen: $group.$key from " . json_encode( $was ) . ' to ' . json_encode( $now );
				}
			}
		}
	}
}

/*
 * 5. Typing mistakes: what is saved for each, and whether the owner is told.
 */
$admin    = new Kanzoo\CommercePages\Admin\Admin();
$mistakes = array();
$stored   = Defaults::all();

$stored['design']['color_button_bg'] = '#cc0000';
$stored['design']['color_page_bg']   = '';
$stored['cart']['continue_url']      = 'https://example.test/shop';
$_POST['option_page']                = 'kcp_group_design';

foreach (
	array(
		'design.color_button_bg'  => array( '#00cc00', '#0c0', '00cc00', '#cc00', 'red', '', ' #cc0000 ' ),
		'design.color_page_bg'    => array( '', '#ffffff' ),
		'design.line_height'      => array( '1.55', '9', 'abc', '' ),
		'checkout.col_left_width' => array( '61', '20' ),
		'cart.continue_url'       => array( 'https://example.test/other', '/shop/', '?page_id=4', '', 'example.com/shop', 'https://দোকান.বাংলা/', 'http://localhost:8080/x', 'tel:+880123', 'my shop page', 'shop', 'javascript:alert(1)', 'https://example.test/shop' ),
		'checkout.button_text'    => array( 'Red', '' ),
	) as $path => $tries
) {
	list( $group, $key ) = explode( '.', $path );

	foreach ( $tries as $try ) {
		update_option( $option, $stored );
		$GLOBALS['kcp_settings_errors'] = array();

		$after = $admin->sanitize_settings( array( $group => array( $key => $try ) ) );
		$again = $admin->sanitize_settings( $after );

		$mistakes[ $path . ' ' . $try ] = array( $after[ $group ][ $key ], count( $GLOBALS['kcp_settings_errors'] ), $again === $after );
	}
}

$schema = array();

foreach ( Defaults::schema() as $group => $fields ) {
	foreach ( $fields as $key => $field ) {
		$schema[ $group . '.' . $key ] = array_intersect_key( $field, array_flip( array( 'type', 'default', 'min', 'max' ) ) ) + ( isset( $field['choices'] ) ? array( 'choices' => array_keys( $field['choices'] ) ) : array() );
	}
}

echo wp_json_encode(
	array(
		'schema'             => $schema,
		'fields'             => $report,
		'unknown'            => array_values( array_filter( array_keys( $times ), static fn( string $path ): bool => null === Settings_Layout::field( $path ) ) ),
		'bad_rules'          => $bad_rules,
		'round_trip_checked' => count( $want ),
		'round_trip_lost'    => $lost,
		'untouched_changed'  => $changed,
		'mistakes'           => $mistakes,
	)
);
