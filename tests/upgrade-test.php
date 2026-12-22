<?php
/**
 * Kanzoo Commerce Pages — upgrade safety test.
 *
 * Simulates a store already running an older version, runs the real upgrade routine, and
 * asserts the two things a shop owner cares about when they press Update:
 *
 *   1. nothing they configured was changed or reset;
 *   2. nothing their customers see changed on its own.
 *
 * Each version is checked in an isolated process, because the plugin, its settings cache and
 * the stubbed option store are all process global.
 *
 * Usage:  php tests/upgrade-test.php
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
 * Runs one upgrade scenario in an isolated PHP process.
 *
 * @param array<string,mixed> $scenario Scenario.
 * @return array<string,mixed>
 */
function kcp_upgrade_from( array $scenario ): array {
	$runner  = __DIR__ . '/bootstrap/run-upgrade.php';
	$json    = escapeshellarg( (string) json_encode( $scenario ) );
	$output  = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $runner ) . ' ' . $json . ' 2>&1' );
	$decoded = json_decode( (string) $output, true );

	return is_array( $decoded ) ? $decoded : array( 'error' => trim( (string) $output ) );
}

// Read the version from the plugin header — the same string WordPress reads — rather than
// repeating it here or grepping for a constant that may move between files.
preg_match(
	'/^\s*\*\s*Version:\s*(.+)$/m',
	(string) file_get_contents( dirname( __DIR__ ) . '/kanzoo-commerce-pages.php' ),
	$kcp_version_match
);
$kcp_version_match[1] = isset( $kcp_version_match[1] ) ? trim( $kcp_version_match[1] ) : '';

define( 'KCP_EXPECTED_VERSION', $kcp_version_match[1] ?? '' );

printf( "\nKanzoo upgrade safety test (target %s)\n==========================================\n", KCP_EXPECTED_VERSION );

/*
 * A store on 1.2.0 with a handful of deliberate choices. None of these may move.
 */
$configured = array(
	'checkout' => array(
		'billing_mode' => 'different_default',
		'button_text'  => 'Complete purchase',
		'show_company' => true,
		'layout'       => 'single',
	),
	'design'   => array(
		'color_accent' => '#8a5a2b',
		'radius'       => 4,
	),
);

foreach ( array( '1.0.0', '1.0.1', '1.1.0', '1.2.0' ) as $from ) {
	printf( "\n  Upgrading from %s\n", $from );

	$result = kcp_upgrade_from(
		array(
			'from'     => $from,
			'settings' => $configured,
		)
	);

	if ( isset( $result['error'] ) ) {
		kcp_assert( false, 'upgrade runs', $result['error'] );
		continue;
	}

	kcp_assert( KCP_EXPECTED_VERSION === $result['version'], 'the stored version is updated', (string) $result['version'] );

	foreach ( $configured as $group => $values ) {
		foreach ( $values as $key => $value ) {
			kcp_assert(
				$value === ( $result['settings'][ $group ][ $key ] ?? null ),
				sprintf( '%s.%s is preserved', $group, $key ),
				var_export( $result['settings'][ $group ][ $key ] ?? null, true )
			);
		}
	}

	// Every setting added since must exist, so nothing reads a missing key at runtime.
	kcp_assert( empty( $result['missing_keys'] ), 'every current setting key exists', implode( ', ', (array) $result['missing_keys'] ) );

	// The behaviour a customer sees must be exactly what it was.
	kcp_assert( 'modern' === ( $result['settings']['checkout']['layout_mode'] ?? null ), 'the checkout layout stays Modern' );
	kcp_assert( 'first_last' === ( $result['settings']['checkout']['name_mode'] ?? null ), 'the name fields stay first + last' );
	kcp_assert( false === ( $result['settings']['legal']['require_consent'] ?? null ), 'no consent is suddenly required' );
	kcp_assert( false === ( $result['settings']['legal']['secure_enable'] ?? null ), 'the secure checkout block stays hidden' );
	kcp_assert( false === ( $result['settings']['checkout']['button_show_total'] ?? null ), 'the total stays out of the button' );

	/*
	 * The legal message defaults to on for a fresh install, which would put a new sentence on
	 * an upgrading store's checkout. The migration turns it off unless the store was already
	 * showing the legacy privacy text.
	 */
	kcp_assert(
		false === ( $result['settings']['legal']['show_message'] ?? null ),
		'no legal message appears on a store that had no privacy text'
	);
}

printf( "\n  Upgrading a store that had privacy text\n" );

$kept = kcp_upgrade_from(
	array(
		'from'     => '1.2.0',
		'settings' => array( 'checkout' => array( 'privacy_text' => 'We look after your data.' ) ),
	)
);

kcp_assert(
	true === ( $kept['settings']['legal']['show_message'] ?? null ),
	'the legal message stays on for a store that was already showing one'
);
kcp_assert(
	'We look after your data.' === ( $kept['settings']['checkout']['privacy_text'] ?? null ),
	'the legacy privacy wording is kept, not discarded'
);

printf( "\n  Upgrading a store with its own mobile breakpoint\n" );

foreach ( array( 1200 => 1000, 1000 => 1000, 900 => 900, 600 => 600 ) as $kcp_saved => $kcp_kept ) {
	$kept = kcp_upgrade_from(
		array(
			'from'     => '1.3.5',
			'settings' => array( 'design' => array( 'mobile_breakpoint' => $kcp_saved ) ),
		)
	);

	kcp_assert( $kcp_kept === ( $kept['settings']['design']['mobile_breakpoint'] ?? null ), "$kcp_saved becomes $kcp_kept" );
}

$replaced = kcp_upgrade_from( array( 'from' => '1.3.5', 'activate' => true, 'settings' => array( 'design' => array( 'mobile_breakpoint' => 1200 ) ) ) );

kcp_assert( 1000 === ( $replaced['settings']['design']['mobile_breakpoint'] ?? null ), 'also when the plugin was deactivated, replaced and activated again' );
kcp_assert( KCP_EXPECTED_VERSION === ( $replaced['version'] ?? '' ), 'and the new version is stored after that' );

printf( "\n  A fresh install\n" );

$fresh = kcp_upgrade_from( array( 'from' => '', 'settings' => array() ) );

kcp_assert(
	true === ( $fresh['settings']['legal']['show_message'] ?? null ),
	'a fresh install gets the legal message by default'
);

printf(
	"\n==========================\n%d checks, %d failure%s\n\n",
	$checks,
	$failures,
	1 === $failures ? '' : 's'
);

exit( $failures > 0 ? 1 : 0 );
