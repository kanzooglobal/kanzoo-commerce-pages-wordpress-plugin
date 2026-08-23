<?php
/**
 * Kanzoo Commerce Pages — front-end safety test.
 *
 * Two guarantees that nothing else covered, both of which produced a live "There has been a
 * critical error on this website" before 1.3.2:
 *
 *   1. Kanzoo is completely inert on pages that are not its own. The shop archive, a single
 *      product, the blog and the front page must come back byte-for-byte unchanged: no
 *      template swapped, no body class, no content filtered, nothing printed.
 *   2. No hook callback has a strictly typed parameter. WordPress hooks are duck typed —
 *      `wc_get_template_part( 'content', get_post_type() )` hands over false when the post
 *      type cannot be resolved, and a null arrives just as easily. Under strict_types a
 *      typed parameter turns that into an uncaught TypeError and a white screen.
 *
 * Usage:  php tests/frontend-test.php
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
 * Renders one kind of request in an isolated process.
 *
 * @param array<string,bool> $request Request predicates.
 * @return array<string,mixed>
 */
function kcp_render_page( array $request ): array {
	$runner  = __DIR__ . '/bootstrap/run-page.php';
	$json    = escapeshellarg( (string) json_encode( array( 'request' => $request ) ) );
	$output  = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $runner ) . ' ' . $json . ' 2>&1' );
	$decoded = json_decode( (string) $output, true );

	return is_array( $decoded ) ? $decoded : array( 'error' => trim( (string) $output ) );
}

echo "\nKanzoo front-end safety test\n============================\n";

/* ---------------------------------------------------------------------------
 * 1. Inert on pages that are not Kanzoo's
 * ------------------------------------------------------------------------ */

echo "\n  1. Kanzoo leaves other pages alone\n";

$pages = array(
	'shop archive'   => array( 'is_shop' => true, 'is_woocommerce' => true, 'is_archive' => true, 'in_the_loop' => true, 'is_main_query' => true ),
	'single product' => array( 'is_product' => true, 'is_woocommerce' => true, 'is_singular' => true, 'in_the_loop' => true, 'is_main_query' => true ),
	'product category' => array( 'is_product_category' => true, 'is_woocommerce' => true, 'is_archive' => true, 'in_the_loop' => true, 'is_main_query' => true ),
	'front page'     => array( 'is_front_page' => true, 'is_page' => true, 'in_the_loop' => true, 'is_main_query' => true ),
	'blog archive'   => array( 'is_home' => true, 'is_archive' => true, 'in_the_loop' => true, 'is_main_query' => true ),
);

foreach ( $pages as $label => $request ) {
	$result = kcp_render_page( $request );

	if ( isset( $result['error'] ) ) {
		kcp_assert( false, $label . ' renders without a fatal', $result['error'] );
		continue;
	}

	kcp_assert( empty( $result['swapped'] ), $label . ': no WooCommerce template is swapped', implode( ', ', (array) $result['swapped'] ) );
	kcp_assert( false === $result['content_changed'], $label . ': the_content is untouched' );
	kcp_assert( empty( $result['body_classes'] ), $label . ': no Kanzoo body class is added', implode( ' ', (array) $result['body_classes'] ) );
	kcp_assert( 0 === (int) $result['head_bytes'], $label . ': nothing printed into wp_head', $result['head_bytes'] . ' bytes' );
	kcp_assert( 0 === (int) $result['footer_bytes'], $label . ': nothing printed into wp_footer', $result['footer_bytes'] . ' bytes' );
}

/* ---------------------------------------------------------------------------
 * 2. No hook callback can be crashed by an unexpected argument type
 * ------------------------------------------------------------------------ */

echo "\n  2. Every hook callback survives hostile argument types\n";

$runner  = __DIR__ . '/bootstrap/run-hook-fuzz.php';
$output  = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $runner ) . ' 2>&1' );
$fuzz    = json_decode( (string) $output, true );

if ( ! is_array( $fuzz ) ) {
	kcp_assert( false, 'the hook fuzzer runs', trim( (string) $output ) );
} else {
	kcp_assert( (int) $fuzz['fired'] > 300, 'the fuzzer exercised the hooks', $fuzz['fired'] . ' calls' );

	foreach ( (array) $fuzz['failures'] as $callback => $message ) {
		kcp_assert( false, 'TypeError in ' . $callback, $message );
	}

	kcp_assert(
		empty( $fuzz['failures'] ),
		'no hook callback raised a TypeError',
		count( (array) $fuzz['failures'] ) . ' did'
	);
}

/*
 * A hook callback with a strictly typed parameter is the defect this suite exists to stop,
 * so it is also asserted statically — a signature can regress without the fuzzer happening
 * to reach it.
 */
echo "\n  3. No hook callback declares a typed parameter\n";

$root  = dirname( __DIR__ );
$files = array();

foreach ( array( 'includes', 'admin', 'public' ) as $dir ) {
	$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir ) );
	foreach ( $iterator as $file ) {
		if ( 'php' === strtolower( $file->getExtension() ) ) {
			$files[] = $file->getPathname();
		}
	}
}

$signatures = array();
$registered = array();

foreach ( $files as $file ) {
	$source = (string) file_get_contents( $file );

	preg_match_all( '/public (?:static )?function (\w+)\s*\(([^)]*)\)/', $source, $matches, PREG_SET_ORDER );
	foreach ( $matches as $match ) {
		$signatures[ $match[1] ][] = array( basename( $file ), trim( preg_replace( '/\s+/', ' ', $match[2] ) ) );
	}

	preg_match_all( "/add_(?:filter|action)\(\s*'([^']+)'\s*,\s*array\(\s*(?:\\\$this|[\w\\\\]+::class)\s*,\s*'(\w+)'\s*\)/", $source, $found, PREG_SET_ORDER );
	foreach ( $found as $match ) {
		$registered[ $match[2] ] = $match[1];
	}
}

$typed = array();

foreach ( $registered as $method => $hook ) {
	foreach ( $signatures[ $method ] ?? array() as $signature ) {
		list( $where, $params ) = $signature;

		if ( '' !== $params && preg_match( '/\b(string|int|float|bool|array|iterable|callable)\s+\$/', $params ) ) {
			$typed[] = sprintf( '%s::%s (%s) on %s', $where, $method, $params, $hook );
		}
	}
}

kcp_assert( empty( $typed ), 'no registered hook callback has a typed parameter', implode( ' | ', $typed ) );
kcp_assert( count( $registered ) > 20, 'the scan found the hook registrations', count( $registered ) . ' callbacks' );

printf(
	"\n============================\n%d checks, %d failure%s\n\n",
	$checks,
	$failures,
	1 === $failures ? '' : 's'
);

exit( $failures > 0 ? 1 : 0 );
