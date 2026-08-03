<?php
/**
 * Kanzoo Commerce Pages — checkout billing address regression test.
 *
 * Runs the real checkout render chain
 *
 *   Checkout::render() → WC_Shortcode_Checkout::output() → wc_get_template()
 *   → Template_Loader override → templates/checkout/form-checkout.php
 *   → do_action( 'woocommerce_checkout_billing' ) → section-billing.php
 *
 * against a stubbed WooCommerce whose `needs_shipping()` / `needs_shipping_address()`
 * reproduce the real WooCommerce logic, and asserts the billing address selector appears
 * in exactly the cart shapes where it should.
 *
 * This test reproduces the 1.0.1 defect where the selector was gated on
 * `needs_shipping_address()` and therefore vanished whenever shipping was disabled, no
 * shipping method was reachable, or the store forced shipping to the billing address.
 *
 * Usage:  php tests/checkout-billing-test.php     (or: composer test:checkout)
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
 * Renders the checkout for one cart scenario in an isolated PHP process.
 *
 * Isolation matters: the plugin, WooCommerce stubs and hook registry are all process
 * global, so each scenario needs a clean interpreter.
 *
 * @param array<string,mixed> $scenario Scenario overrides.
 * @return array<string,mixed> Decoded result.
 */
function kcp_render_scenario( array $scenario ): array {
	$runner = __DIR__ . '/bootstrap/render-checkout.php';
	$json   = escapeshellarg( (string) wp_json_encode( $scenario ) );

	$output = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $runner ) . ' ' . $json . ' 2>&1' );
	$decoded = json_decode( (string) $output, true );

	if ( ! is_array( $decoded ) ) {
		return array(
			'error' => trim( (string) $output ),
		);
	}

	return $decoded;
}

// wp_json_encode is only available once the stubs load; define a shim for this file.
if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * Minimal shim.
	 *
	 * @param mixed $data Data.
	 * @return string
	 */
	function wp_json_encode( $data ): string {
		return (string) json_encode( $data );
	}
}

echo "\nKanzoo checkout billing address regression test\n==============================================\n";

/*
 * Each scenario declares what the customer should experience.
 *
 * selector = the "same as delivery / different billing" radio pair.
 * The selector is only meaningful when WooCommerce collects a delivery address to be
 * "the same as"; otherwise a single billing section is correct.
 */
$scenarios = array(
	array(
		'label'            => 'Physical cart, WooCommerce defaults',
		'scenario'         => array( 'ship_to_destination' => 'billing' ),
		'expect_selector'  => true,
		'expect_shipping'  => true,
		'expect_billing'   => true,
	),
	array(
		'label'            => 'Physical cart, ship to shipping address',
		'scenario'         => array( 'ship_to_destination' => 'shipping' ),
		'expect_selector'  => true,
		'expect_shipping'  => true,
		'expect_billing'   => true,
	),
	array(
		'label'            => 'Local pickup only (still a shipping method)',
		'scenario'         => array( 'shipping_method_count' => 1, 'cart_needs_shipping' => true ),
		'expect_selector'  => true,
		'expect_shipping'  => true,
		'expect_billing'   => true,
	),
	array(
		'label'            => 'Force shipping to billing address',
		'scenario'         => array( 'ship_to_destination' => 'billing_only' ),
		'expect_selector'  => false,
		'expect_shipping'  => false,
		'expect_billing'   => true,
		'expect_reason'    => 'Force shipping',
	),
	array(
		'label'            => 'No shipping method reachable',
		'scenario'         => array( 'shipping_method_count' => 0 ),
		'expect_selector'  => false,
		'expect_shipping'  => false,
		'expect_billing'   => true,
		'expect_reason'    => 'No enabled shipping methods',
	),
	array(
		'label'            => 'Shipping disabled store-wide',
		'scenario'         => array( 'shipping_enabled' => false ),
		'expect_selector'  => false,
		'expect_shipping'  => false,
		'expect_billing'   => true,
		'expect_reason'    => 'Shipping is disabled',
	),
	array(
		'label'            => 'Virtual / downloadable only cart',
		'scenario'         => array( 'cart_needs_shipping' => false ),
		'expect_selector'  => false,
		'expect_shipping'  => false,
		'expect_billing'   => true,
		'expect_reason'    => 'no items that need shipping',
	),
);

foreach ( $scenarios as $case ) {
	echo "\n  " . $case['label'] . "\n";

	$result = kcp_render_scenario( $case['scenario'] );

	if ( isset( $result['error'] ) ) {
		kcp_assert( false, 'renders without error', $result['error'] );
		continue;
	}

	kcp_assert(
		$case['expect_selector'] === $result['has_selector'],
		'billing selector ' . ( $case['expect_selector'] ? 'present' : 'correctly absent' ),
		$case['expect_selector'] ? '' : ( $result['reason'] ?: 'no reason given' )
	);

	if ( ! $case['expect_selector'] && ! empty( $case['expect_reason'] ) ) {
		kcp_assert(
			str_contains( (string) $result['reason'], $case['expect_reason'] ),
			'absence is explained to the shop owner'
		);
	}

	kcp_assert(
		$case['expect_shipping'] === ( $result['shipping_fields'] > 0 ),
		'delivery address ' . ( $case['expect_shipping'] ? 'collected' : 'not collected' ),
		$result['shipping_fields'] . ' shipping fields'
	);

	kcp_assert(
		$result['billing_fields'] > 0,
		'a complete billing address is always collected',
		$result['billing_fields'] . ' billing fields'
	);

	kcp_assert(
		! $result['core_billing_form_ran'],
		'the Kanzoo billing renderer replaced the WooCommerce one'
	);

	// Regression: the order summary must never ship collapsed, because its reveal button
	// is display:none above the mobile breakpoint.
	kcp_assert(
		! $result['summary_hidden_attr'],
		'order summary is not hidden server-side'
	);

	// Regression: no field id may be rendered twice.
	kcp_assert(
		empty( $result['duplicate_field_ids'] ),
		'no duplicated checkout field ids',
		implode( ', ', (array) $result['duplicate_field_ids'] )
	);
}

echo "\n  Billing mode setting\n";

foreach ( array(
	'same_default'      => array( 'selector' => true, 'separate' => false ),
	'different_default' => array( 'selector' => true, 'separate' => true ),
	'always_full'       => array( 'selector' => false, 'separate' => true ),
	'hidden_same'       => array( 'selector' => false, 'separate' => false ),
) as $mode => $expected ) {
	$result = kcp_render_scenario( array( 'billing_mode' => $mode ) );

	if ( isset( $result['error'] ) ) {
		kcp_assert( false, $mode . ' renders', $result['error'] );
		continue;
	}

	kcp_assert(
		$expected['selector'] === $result['has_selector'],
		$mode . ': selector ' . ( $expected['selector'] ? 'shown' : 'hidden' )
	);

	kcp_assert(
		$expected['separate'] === $result['billing_is_separate'],
		$mode . ': default choice is ' . ( $expected['separate'] ? 'separate billing' : 'same as delivery' )
	);

	if ( ! $expected['selector'] ) {
		kcp_assert(
			$result['has_hidden_choice_input'],
			$mode . ': the effective choice is still posted without JavaScript'
		);
	}
}

printf(
	"\n==============================================\n%d checks, %d failure%s\n\n",
	$checks,
	$failures,
	1 === $failures ? '' : 's'
);

exit( $failures > 0 ? 1 : 0 );
