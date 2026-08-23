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
 * 1. Every field renders a usable control
 * ------------------------------------------------------------------------ */

echo "\n  1. Every setting renders a control the shop owner can use\n";

foreach ( array( 'with pages and media' => true, 'on a site with no pages yet' => false ) as $label => $with_pages ) {
	$result = kcp_run( 'run-settings-fields.php', array( 'with_pages' => $with_pages ) );

	if ( isset( $result['error'] ) ) {
		kcp_assert( false, $label . ': the settings screens render', $result['error'] );
		continue;
	}

	$fields  = (array) $result['fields'];
	$missing = array_keys( array_filter( $fields, static fn( array $f ): bool => empty( $f['control'] ) ) );

	kcp_assert( count( $fields ) > 150, $label . ': the whole schema was rendered', count( $fields ) . ' fields' );
	kcp_assert(
		empty( $missing ),
		$label . ': every field has a form control',
		implode( ', ', array_slice( $missing, 0, 8 ) )
	);
}

/* ---------------------------------------------------------------------------
 * 2. Every field survives a save
 * ------------------------------------------------------------------------ */

echo "\n  2. Every setting survives being saved\n";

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
}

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

printf(
	"\n==================================\n%d checks, %d failure%s\n\n",
	$checks,
	$failures,
	1 === $failures ? '' : 's'
);

exit( $failures > 0 ? 1 : 0 );
