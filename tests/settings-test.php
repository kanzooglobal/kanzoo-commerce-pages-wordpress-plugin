<?php
/**
 * Kanzoo Commerce Pages — settings and detection test.
 *
 * Answers the three ways a shop owner experiences "the settings do nothing":
 *
 *   1. the field renders no control, so it cannot be changed and nothing is posted for it;
 *   2. the value is posted but does not survive sanitising, so it silently reverts;
 *   3. the value is saved correctly but the stylesheet never reaches the page, so no design
 *      setting has any visible effect. That is what happens when the interface is placed
 *      with a page builder, because builders keep their layout in post meta and
 *      `has_shortcode( $post->post_content, ... )` never sees it.
 *
 * Usage:  php tests/settings-test.php
 * Exit code 0 on success, 1 on any failure.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.DevelopmentFunctions

declare( strict_types = 1 );

if ( 'cli' !== PHP_SAPI ) {
	exit( 'This test must be run from the command line.' . PHP_EOL );
}

$failures = 0;
$checks   = 0;

/**
 * Records a check result.
 *
 * @param bool   $passed Whether it passed.
 * @param string $label  Description.
 * @param string $detail Extra context.
 * @return void
 */
function kcp_assert( bool $passed, string $label, string $detail = '' ): void {
	global $failures, $checks;

	++$checks;
	if ( ! $passed ) {
		++$failures;
	}

	printf( "    [%s] %s%s\n", $passed ? ' ok ' : 'FAIL', $label, '' !== $detail ? ' — ' . $detail : '' );
}

/**
 * Runs one bootstrap script in an isolated process.
 *
 * @param string              $script Script name inside tests/bootstrap/.
 * @param array<string,mixed> $input  Input payload.
 * @return array<string,mixed>
 */
function kcp_run( string $script, array $input = array() ): array {
	$runner  = __DIR__ . '/bootstrap/' . $script;
	$json    = escapeshellarg( (string) json_encode( $input ) );
	$output  = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $runner ) . ' ' . $json . ' 2>&1' );
	$decoded = json_decode( (string) $output, true );

	return is_array( $decoded ) ? $decoded : array( 'error' => trim( (string) $output ) );
}

echo "\nKanzoo settings and detection test\n==================================\n";

/* ---------------------------------------------------------------------------
 * 1. Every field renders a usable control, on one screen
 * ------------------------------------------------------------------------ */

echo "\n  1. Every setting has one control the shop owner can use\n";

foreach ( array( 'with pages and media' => true, 'on a site with no pages yet' => false ) as $label => $with_pages ) {
	$result = kcp_run( 'run-settings-fields.php', array( 'with_pages' => $with_pages ) );

	if ( isset( $result['error'] ) ) {
		kcp_assert( false, $label . ': the settings screens render', $result['error'] );
		continue;
	}

	$fields  = (array) $result['fields'];
	$old     = array( 'checkout.privacy_text', 'checkout.terms_text' );
	$retired = array_filter( $fields, static fn( array $f ): bool => $f['retired'] );
	$usable  = array_diff_key( $fields, $retired, array_flip( $old ) );
	$missing = array_keys( array_filter( $usable, static fn( array $f ): bool => ! $f['control'] ) );
	$times   = array_keys( array_filter( $usable, static fn( array $f ): bool => 1 !== $f['times'] || 1 !== $f['rows'] ) );

	kcp_assert( count( $fields ) > 150, $label . ': the whole schema was looked at', count( $fields ) . ' fields' );
	kcp_assert( ! $missing, $label . ': every setting has a form control', implode( ', ', array_slice( $missing, 0, 8 ) ) );
	kcp_assert( ! $times, $label . ': every setting is on exactly one screen, once', implode( ', ', array_slice( $times, 0, 8 ) ) );
	kcp_assert( ! $result['unknown'], $label . ': no screen asks for a setting that does not exist', implode( ', ', $result['unknown'] ) );
	kcp_assert( ! array_filter( $retired, static fn( array $f ): bool => $f['rows'] > 0 ), $label . ': settings that do nothing are not shown', implode( ', ', array_keys( $retired ) ) );
	kcp_assert( 0 === $fields[ $old[0] ]['rows'] + $fields[ $old[1] ]['rows'], $label . ': the old texts are not shown to a shop that never used them' );
	kcp_assert( ! $result['bad_rules'], $label . ': every rule about when a setting counts can be true', implode( ', ', $result['bad_rules'] ) );
}

/* ---------------------------------------------------------------------------
 * 2. Every field survives a save, and an untouched one stays as it is
 * ------------------------------------------------------------------------ */

echo "\n  2. Every setting survives being saved, and nothing else changes\n";

$saved = kcp_run( 'run-settings-fields.php', array( 'with_pages' => true ) );

if ( isset( $saved['error'] ) ) {
	kcp_assert( false, 'the save round trip runs', $saved['error'] );
} else {
	$lost = (array) $saved['round_trip_lost'];

	kcp_assert( (int) $saved['round_trip_checked'] > 150, 'the whole schema was round tripped', $saved['round_trip_checked'] . ' fields' );

	foreach ( array_slice( $lost, 0, 8, true ) as $path => $detail ) {
		kcp_assert(
			false,
			$path . ' survives sanitising',
			sprintf( '(%s) expected %s, got %s', $detail['type'], var_export( $detail['expected'], true ), var_export( $detail['actual'], true ) )
		);
	}

	kcp_assert( empty( $lost ), 'no setting is silently discarded on save', count( $lost ) . ' were' );
	kcp_assert( ! $saved['untouched_changed'], 'saving a screen without touching it changes nothing', implode( "\n      ", array_slice( $saved['untouched_changed'], 0, 12 ) ) );
}

// Value that is saved, and how many messages the owner gets: one for the mistake and one that says
// the rest was saved.
$typed = array(
	'design.color_button_bg #00cc00'                  => array( '#00cc00', 0 ),
	'design.color_button_bg #0c0'                     => array( '#0c0', 0 ),
	'design.color_button_bg 00cc00'                   => array( '#00cc00', 0 ),
	'design.color_button_bg #cc00'                    => array( '#cc0000', 2 ),
	'design.color_button_bg red'                      => array( '#cc0000', 2 ),
	'design.color_button_bg '                         => array( '#111827', 2 ),
	'design.color_button_bg  #cc0000 '                => array( '#cc0000', 0 ),
	'design.color_page_bg '                           => array( '', 0 ),
	'design.color_page_bg #ffffff'                    => array( '#ffffff', 0 ),
	'design.line_height 1.55'                         => array( 1.55, 0 ),
	'design.line_height 9'                            => array( 2.4, 2 ),
	'design.line_height abc'                          => array( 1, 2 ),
	'design.line_height '                             => array( 1.5, 2 ),
	'checkout.col_left_width 61'                      => array( 61, 0 ),
	'checkout.col_left_width 20'                      => array( 30, 2 ),
	'cart.continue_url https://example.test/other'    => array( 'https://example.test/other', 0 ),
	'cart.continue_url /shop/'                        => array( '/shop/', 0 ),
	'cart.continue_url ?page_id=4'                    => array( '?page_id=4', 0 ),
	'cart.continue_url '                              => array( '', 0 ),
	'cart.continue_url example.com/shop'              => array( 'http://example.com/shop', 0 ),
	'cart.continue_url https://দোকান.বাংলা/'            => array( 'https://দোকান.বাংলা/', 0 ),
	'cart.continue_url http://localhost:8080/x'       => array( 'http://localhost:8080/x', 0 ),
	'cart.continue_url tel:+880123'                   => array( 'tel:+880123', 0 ),
	'cart.continue_url https://example.test/shop'     => array( 'https://example.test/shop', 0 ),
	'cart.continue_url my shop page'                  => array( 'https://example.test/shop', 2 ),
	'cart.continue_url shop'                          => array( 'https://example.test/shop', 2 ),
	'cart.continue_url javascript:alert(1)'           => array( 'https://example.test/shop', 2 ),
	'checkout.button_text Red'                        => array( 'Red', 0 ),
	'checkout.button_text '                           => array( '', 0 ),
);
$wrong = array();

foreach ( $typed as $what => $want ) {
	$got = (array) ( $saved['mistakes'][ $what ] ?? array( 'not tried', 0, false ) );

	if ( $want[0] != $got[0] || $want[1] !== $got[1] || true !== $got[2] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- 1.5 and "1.5".
		$wrong[] = $what . ': ' . json_encode( $got ) . ' instead of ' . json_encode( $want );
	}
}

kcp_assert( ! $wrong, 'a typing mistake does not reach the shop, and the owner is told', implode( "\n      ", $wrong ) );

// Shops, shortcodes, presets and export files refer to these. A name, a kind of value or a choice that
// disappears would change a shop that is only updated.
$before = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/settings-1.4.0.json' ), true );
$after  = (array) ( $saved['schema'] ?? array() );
$broken = array();

foreach ( (array) $before as $path => $was ) {
	$is = $after[ $path ] ?? null;

	if ( null === $is ) {
		$broken[] = $path . ' is gone';
	} elseif ( $was['type'] !== $is['type'] ) {
		$broken[] = $path . ' is another kind of value';
	} elseif ( $was['default'] !== $is['default'] ) {
		$broken[] = $path . ' has another standard value';
	} elseif ( array_diff( (array) ( $was['choices'] ?? array() ), (array) ( $is['choices'] ?? array() ) ) ) {
		$broken[] = $path . ' lost a choice';
	} elseif ( ( $is['min'] ?? 0 ) > ( $was['min'] ?? 0 ) || ( $is['max'] ?? 0 ) < ( $was['max'] ?? 0 ) ) {
		$broken[] = $path . ' allows less than before';
	}
}

kcp_assert( count( (array) $before ) > 150 && ! $broken, 'every setting of 1.4.0 still means the same', implode( "\n      ", $broken ) );

/* ---------------------------------------------------------------------------
 * 3. The interface is detected wherever it is placed
 * ------------------------------------------------------------------------ */

echo "\n  3. Assets load wherever the shortcode is placed\n";

$placements = array(
	'classic editor content' => array(
		'input'  => array( 'post_content' => '[kanzoo_checkout]' ),
		'expect' => array( 'checkout' ),
	),
	'Elementor shortcode widget' => array(
		'input'  => array(
			'post_content' => '',
			'meta'         => array( '_elementor_data' => '[{"elType":"widget","widgetType":"shortcode","settings":{"shortcode":"[kanzoo_checkout]"}}]' ),
		),
		'expect' => array( 'checkout' ),
	),
	'Beaver Builder' => array(
		'input'  => array( 'post_content' => '', 'meta' => array( '_fl_builder_data' => 'a:1:{s:9:"shortcode";s:14:"[kanzoo_cart]";}' ) ),
		'expect' => array( 'cart' ),
	),
	'Bricks' => array(
		'input'  => array( 'post_content' => '', 'meta' => array( '_bricks_page_content_2' => '{"content":"[kanzoo_my_account]"}' ) ),
		'expect' => array( 'account' ),
	),
	'Oxygen' => array(
		'input'  => array( 'post_content' => '', 'meta' => array( 'ct_builder_shortcodes' => '[ct_section][kanzoo_order_tracking][/ct_section]' ) ),
		'expect' => array( 'tracking' ),
	),
	'a page with no Kanzoo shortcode' => array(
		'input'  => array( 'post_content' => '<p>Just a page.</p>' ),
		'expect' => array(),
	),
);

foreach ( $placements as $label => $case ) {
	$result = kcp_run( 'run-detect.php', $case['input'] );

	if ( isset( $result['error'] ) ) {
		kcp_assert( false, $label . ' is detected', $result['error'] );
		continue;
	}

	$contexts = (array) $result['contexts'];
	sort( $contexts );
	$expect = $case['expect'];
	sort( $expect );

	kcp_assert(
		$contexts === $expect,
		$label . ': detects ' . ( $expect ? implode( ', ', $expect ) : 'nothing' ),
		'got ' . ( $contexts ? implode( ', ', $contexts ) : 'nothing' )
	);
}

/* ---------------------------------------------------------------------------
 * 4. The legal area explains itself
 * ------------------------------------------------------------------------ */

echo "\n  4. The checkout legal area reports why it does or does not show\n";

$legal_cases = array(
	'upgraded from 1.2.0 with policy pages set' => array(
		'input'  => array(
			'from'    => '1.2.0',
			'pages'   => array( 11 => 'Privacy Policy', 12 => 'Terms' ),
			'options' => array( 'wp_page_for_privacy_policy' => 11, 'woocommerce_terms_page_id' => 12 ),
		),
		'shows'  => false,
		'needle' => 'switched off',
	),
	'message on with policy pages set' => array(
		'input'  => array(
			'settings' => array( 'legal' => array( 'show_message' => true ) ),
			'pages'    => array( 11 => 'Privacy Policy', 12 => 'Terms' ),
			'options'  => array( 'wp_page_for_privacy_policy' => 11, 'woocommerce_terms_page_id' => 12 ),
		),
		'shows'  => true,
		'needle' => '',
	),
	'message on with no policy page anywhere' => array(
		'input'  => array( 'settings' => array( 'legal' => array( 'show_message' => true ) ) ),
		'shows'  => false,
		'needle' => 'none of your policies has a published page',
	),
);

foreach ( $legal_cases as $label => $case ) {
	$result = kcp_run( 'run-legal-status.php', $case['input'] );

	if ( isset( $result['error'] ) ) {
		kcp_assert( false, $label, $result['error'] );
		continue;
	}

	kcp_assert(
		$case['shows'] === $result['shows'],
		$label . ': the message ' . ( $case['shows'] ? 'shows' : 'does not show' )
	);

	if ( '' !== $case['needle'] ) {
		kcp_assert(
			str_contains( (string) $result['reason'], $case['needle'] ),
			$label . ': the reason is explained',
			(string) $result['reason']
		);
	} else {
		kcp_assert( '' !== (string) $result['message'], $label . ': a message is actually produced' );
		kcp_assert( count( (array) $result['policies'] ) >= 2, $label . ': the policies are linked', implode( ', ', (array) $result['policies'] ) );
	}
}

// The status quotes the box to tick, so it must carry the name the box has now.
$legal_labels = kcp_run( 'run-legal-status.php', array( 'from' => '1.2.0' ) );
kcp_assert(
	str_contains( (string) ( $legal_labels['reason'] ?? '' ), '“' . (string) ( $legal_labels['label'] ?? '?' ) . '”' ),
	'the reason names the box as the screen does',
	(string) ( $legal_labels['reason'] ?? '' )
);

// A page that is set but still a draft is not the same as no page.
$legal_draft = kcp_run(
	'run-legal-status.php',
	array(
		'settings'    => array( 'legal' => array( 'show_message' => true ) ),
		'pages'       => array( 11 => 'My privacy page' ),
		'page_status' => 'draft',
		'options'     => array( 'wp_page_for_privacy_policy' => 11 ),
	)
);
$legal_lines = implode( "\n", (array) ( $legal_draft['unresolved'] ?? array() ) );
kcp_assert( str_contains( $legal_lines, 'the page “My privacy page”' ) && str_contains( $legal_lines, 'is not published' ), 'a page that is still a draft is named', $legal_lines );
kcp_assert( str_contains( $legal_lines, 'Terms & Conditions: no page is set' ), 'and a missing one is called missing', $legal_lines );

// WooCommerce owning the consent must be reported, not silently ignored.
$wc_owned = kcp_run(
	'run-legal-status.php',
	array(
		'settings'       => array( 'legal' => array( 'show_message' => true, 'require_consent' => true ) ),
		'pages'          => array( 12 => 'Terms' ),
		'options'        => array( 'woocommerce_terms_page_id' => 12 ),
		'terms_checkbox' => true,
	)
);

kcp_assert(
	isset( $wc_owned['consent'] ) && str_contains( (string) $wc_owned['consent'], 'WooCommerce' ),
	'a WooCommerce-owned consent checkbox is reported as such',
	(string) ( $wc_owned['consent'] ?? '' )
);

printf(
	"\n==================================\n%d checks, %d failure%s\n\n",
	$checks,
	$failures,
	1 === $failures ? '' : 's'
);

exit( $failures > 0 ? 1 : 0 );
