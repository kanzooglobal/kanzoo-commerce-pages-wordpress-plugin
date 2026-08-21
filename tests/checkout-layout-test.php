<?php
/**
 * Kanzoo Commerce Pages — checkout layout, name mode and legal regression test.
 *
 * Runs the real render chain for each new 1.3.0 feature and asserts what the customer
 * would actually see, rather than what the source appears to say:
 *
 *   - the Classic layout renders, in the specified field order, with no quantity editor
 *   - the Full name mode replaces the name pair with one field, and splits it back
 *   - there is exactly one legal area, and never a duplicate consent checkbox
 *   - the secure checkout block and the total-in-button obey their settings
 *   - `wc_default` billing mode really does hand the address forms back to WooCommerce
 *
 * Usage:  php tests/checkout-layout-test.php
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
 * Renders the checkout for one scenario in an isolated PHP process.
 *
 * @param array<string,mixed> $scenario Scenario overrides.
 * @return array<string,mixed> Decoded result.
 */
function kcp_render_scenario( array $scenario ): array {
	$runner  = __DIR__ . '/bootstrap/render-checkout.php';
	$json    = escapeshellarg( (string) json_encode( $scenario ) );
	$output  = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $runner ) . ' ' . $json . ' 2>&1' );
	$decoded = json_decode( (string) $output, true );

	return is_array( $decoded ) ? $decoded : array( 'error' => trim( (string) $output ) );
}

echo "\nKanzoo checkout layout, name mode and legal test\n===============================================\n";

/* ---------------------------------------------------------------------------
 * 1. Classic checkout layout
 * ------------------------------------------------------------------------ */

echo "\n  1. Classic checkout layout\n";

$classic = kcp_render_scenario(
	array(
		// Company is off by default; the field order can only be verified with it on.
		'settings' => array( 'checkout' => array( 'layout_mode' => 'classic', 'show_company' => true ) ),
	)
);

if ( isset( $classic['error'] ) ) {
	kcp_assert( false, 'classic layout renders', $classic['error'] );
} else {
	kcp_assert( 'classic' === $classic['layout_mode'], 'layout mode resolves to classic' );
	kcp_assert( $classic['is_classic'], 'classic grid is rendered' );
	kcp_assert( $classic['has_ship_to_different'], "WooCommerce's own ship-to-different-address checkbox is present" );
	kcp_assert( ! $classic['has_selector'], 'the modern billing selector is not rendered in classic' );
	kcp_assert( $classic['has_edit_cart'], 'the order summary offers an Edit cart link' );
	kcp_assert( ! $classic['has_qty_input'], 'the order summary has no quantity editor' );
	kcp_assert( $classic['has_coupon_widget'], 'the coupon widget is rendered' );
	kcp_assert( empty( $classic['duplicate_field_ids'] ), 'no duplicated field ids', implode( ', ', (array) $classic['duplicate_field_ids'] ) );

	// The field order the brief specifies, with nothing locale specific in it.
	$expected = array(
		'billing_first_name',
		'billing_last_name',
		'billing_company',
		'billing_country',
		'billing_address_1',
		'billing_address_2',
		'billing_city',
		'billing_state',
		'billing_postcode',
		'billing_email',
		'billing_phone',
	);
	$actual   = array_values( array_intersect( (array) $classic['billing_field_order'], $expected ) );

	kcp_assert(
		$actual === $expected,
		'billing fields render in the classic order',
		implode( ' → ', $actual )
	);
}

$modern = kcp_render_scenario( array() );

kcp_assert( ! empty( $modern ) && 'modern' === ( $modern['layout_mode'] ?? '' ), 'modern remains the default layout' );
kcp_assert( empty( $modern['is_classic'] ), 'the classic grid is not rendered by default' );

/* ---------------------------------------------------------------------------
 * 2. Full name mode
 * ------------------------------------------------------------------------ */

echo "\n  2. Full name mode\n";

$full = kcp_render_scenario(
	array(
		'settings' => array( 'checkout' => array( 'layout_mode' => 'classic', 'name_mode' => 'full' ) ),
	)
);

if ( isset( $full['error'] ) ) {
	kcp_assert( false, 'full name mode renders', $full['error'] );
} else {
	kcp_assert( $full['has_full_name_field'], 'a single billing_full_name field is rendered' );
	kcp_assert( ! $full['has_first_name_field'], 'the first name field is removed from the form' );
	kcp_assert(
		'billing_full_name' === ( $full['billing_field_order'][0] ?? '' ),
		'the full name field keeps the first name position',
		(string) ( $full['billing_field_order'][0] ?? '' )
	);
}

kcp_assert(
	! empty( $modern['has_first_name_field'] ) && empty( $modern['has_full_name_field'] ),
	'first + last remains the default for existing installs'
);

// The split itself is pure, so it is exercised directly.
require_once __DIR__ . '/bootstrap/name-split.php';

foreach ( array(
	'Mohammed Muneebur Rahman' => array( 'Mohammed Muneebur', 'Rahman' ),
	'Ada Lovelace'             => array( 'Ada', 'Lovelace' ),
	'  Ada   Lovelace  '       => array( 'Ada', 'Lovelace' ),
	'Prince'                   => array( 'Prince', '' ),
	''                         => array( '', '' ),
) as $input => $expected ) {
	$parts = kcp_split_full_name( (string) $input );

	kcp_assert(
		array( $parts['first'], $parts['last'] ) === $expected,
		sprintf( 'split %s', '' === $input ? '(empty)' : '"' . $input . '"' ),
		sprintf( 'first="%s" last="%s"', $parts['first'], $parts['last'] )
	);
}

/* ---------------------------------------------------------------------------
 * 3. Legal and policies
 * ------------------------------------------------------------------------ */

echo "\n  3. Legal and policies\n";

$pages = array( 11 => 'Privacy Policy', 12 => 'Terms', 13 => 'Returns' );

$legal = kcp_render_scenario(
	array(
		'pages'    => $pages,
		'options'  => array(
			'wp_page_for_privacy_policy' => 11,
			'woocommerce_terms_page_id'  => 12,
		),
		'settings' => array( 'legal' => array( 'returns_page' => 13 ) ),
	)
);

if ( isset( $legal['error'] ) ) {
	kcp_assert( false, 'legal area renders', $legal['error'] );
} else {
	kcp_assert( 1 === (int) $legal['legal_blocks'], 'exactly one legal area is rendered', $legal['legal_blocks'] . ' found' );
	kcp_assert( 3 === (int) $legal['legal_links'], 'all three policies are linked', $legal['legal_links'] . ' links' );
	kcp_assert( ! $legal['has_consent_checkbox'], 'no consent checkbox until the shop asks for one' );
}

// A policy page that does not exist must never produce a dead link.
$missing = kcp_render_scenario(
	array(
		'options' => array( 'wp_page_for_privacy_policy' => 999 ),
	)
);

kcp_assert(
	0 === (int) ( $missing['legal_links'] ?? -1 ) && 0 === (int) ( $missing['legal_blocks'] ?? -1 ),
	'nothing is rendered when no policy page resolves'
);

// Consent, when the shop requires it.
$consent = kcp_render_scenario(
	array(
		'pages'    => $pages,
		'options'  => array( 'woocommerce_terms_page_id' => 12 ),
		'settings' => array( 'legal' => array( 'require_consent' => true ) ),
	)
);

kcp_assert( ! empty( $consent['has_consent_checkbox'] ), 'the consent checkbox renders when required' );
kcp_assert( 1 === (int) ( $consent['legal_blocks'] ?? 0 ), 'still exactly one legal area with consent on' );

// WooCommerce already owns the acceptance: Kanzoo must not add a second checkbox.
$wc_terms = kcp_render_scenario(
	array(
		'pages'          => $pages,
		'options'        => array( 'woocommerce_terms_page_id' => 12 ),
		'settings'       => array( 'legal' => array( 'require_consent' => true ) ),
		'terms_checkbox' => true,
	)
);

kcp_assert(
	empty( $wc_terms['has_consent_checkbox'] ),
	'no duplicate consent checkbox when WooCommerce already requires terms'
);

/* ---------------------------------------------------------------------------
 * 4. Secure checkout block and total in button
 * ------------------------------------------------------------------------ */

echo "\n  4. Secure checkout and place order button\n";

kcp_assert( empty( $modern['has_secure_block'] ), 'the secure block is off by default' );
kcp_assert( empty( $modern['has_button_total'] ), 'the total is not in the button by default' );

$extras = kcp_render_scenario(
	array(
		'settings' => array(
			'legal'    => array( 'secure_enable' => true ),
			'checkout' => array( 'button_show_total' => true ),
		),
	)
);

kcp_assert( ! empty( $extras['has_secure_block'] ), 'the secure block renders when enabled' );
kcp_assert( ! empty( $extras['has_button_total'] ), 'the total renders in the button when enabled' );

/* ---------------------------------------------------------------------------
 * 5. WooCommerce default billing mode
 * ------------------------------------------------------------------------ */

echo "\n  5. WooCommerce default billing mode\n";

$wc_default = kcp_render_scenario( array( 'billing_mode' => 'wc_default' ) );

kcp_assert(
	! empty( $wc_default['core_billing_form_ran'] ),
	"WooCommerce's own billing form renders in wc_default mode"
);
kcp_assert(
	! empty( $wc_default['core_shipping_form_ran'] ),
	"WooCommerce's own shipping form renders in wc_default mode"
);
kcp_assert(
	empty( $wc_default['has_selector'] ),
	'the Kanzoo billing selector is not rendered in wc_default mode'
);

printf(
	"\n===============================================\n%d checks, %d failure%s\n\n",
	$checks,
	$failures,
	1 === $failures ? '' : 's'
);

exit( $failures > 0 ? 1 : 0 );
