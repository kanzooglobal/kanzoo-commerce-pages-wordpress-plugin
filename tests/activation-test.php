<?php
/**
 * Kanzoo Commerce Pages — activation safety test.
 *
 * Covers the failure modes that make WordPress say "the plugin could not be activated
 * because it triggered a fatal error", none of which the other suites can reach:
 *
 *   1. the plugin file being loaded twice, from two installed copies;
 *   2. the main plugin file declaring anything that could collide;
 *   3. the main plugin file using syntax newer than the PHP version it claims to support,
 *      which would be a parse error before its own version guard could run;
 *   4. the version being consistent everywhere it is declared.
 *
 * Usage:  php tests/activation-test.php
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
$root     = dirname( __DIR__ );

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

echo "\nKanzoo activation safety test\n=============================\n";

/* ---------------------------------------------------------------------------
 * 1. The main plugin file must declare nothing
 * ------------------------------------------------------------------------ */

echo "\n  1. The main plugin file declares nothing of its own\n";

$main = (string) file_get_contents( $root . '/kanzoo-commerce-pages.php' );

/*
 * PHP binds top level functions, classes and namespaced constants when a file is compiled,
 * not when it runs. A guard can stop the file's *code* running but never its declarations,
 * so the main file must contain none — they live in includes/bootstrap.php instead.
 */
foreach ( array(
	'/^\s*function\s+\w+/m'      => 'no top level function declaration',
	'/^\s*const\s+\w+/m'         => 'no namespaced constant declaration',
	'/^\s*(final\s+)?class\s+/m' => 'no class declaration',
	'/^\s*trait\s+/m'            => 'no trait declaration',
	'/^\s*interface\s+/m'        => 'no interface declaration',
) as $pattern => $label ) {
	kcp_assert( 0 === preg_match( $pattern, $main ), $label );
}

// define() is runtime, so it is allowed — and is how the guard works.
kcp_assert( str_contains( $main, "define( 'KCP_PLUGIN_FILE'" ), 'the guard constant is defined at runtime' );
kcp_assert(
	strpos( $main, "defined( 'KCP_PLUGIN_FILE' )" ) < strpos( $main, "define( 'KCP_PLUGIN_FILE'" ),
	'the duplicate guard runs before the constant is defined'
);

/* ---------------------------------------------------------------------------
 * 2. The main file must parse on the oldest PHP it claims to support
 * ------------------------------------------------------------------------ */

echo "\n  2. The main file stays parseable on unsupported PHP\n";

/*
 * If the main file used syntax newer than the running PHP, the site would get a parse error
 * instead of the polite "requires PHP 8.1" notice the file tries to show.
 */
foreach ( array(
	'/\bfn\s*\(/'          => 'no arrow functions (PHP 7.4+)',
	'/\?\?=/'              => 'no null coalescing assignment (PHP 7.4+)',
	'/\breadonly\s+/'      => 'no readonly properties (PHP 8.1+)',
	'/\benum\s+\w+/'       => 'no enums (PHP 8.1+)',
	'/#\[\s*\\\\?\w+/'     => 'no attributes (PHP 8.0+)',
	'/\bmatch\s*\(/'       => 'no match expressions (PHP 8.0+)',
	'/\bnever\b\s*[{;]/'   => 'no never return type (PHP 8.1+)',
	'/\.\.\.\s*\)/'        => 'no first class callable syntax (PHP 8.1+)',
) as $pattern => $label ) {
	kcp_assert( 0 === preg_match( $pattern, $main ), $label );
}

kcp_assert(
	str_contains( $main, "version_compare( PHP_VERSION, '8.1', '<' )" ),
	'the PHP version guard is present'
);

/* ---------------------------------------------------------------------------
 * 3. Loading the plugin twice must not be fatal
 * ------------------------------------------------------------------------ */

echo "\n  3. A second installed copy does not crash the site\n";

$copy = sys_get_temp_dir() . '/kcp-double-' . getmypid();

@mkdir( $copy, 0777, true );

foreach ( array( 'includes', 'admin', 'public', 'templates', 'assets', 'languages' ) as $dir ) {
	if ( is_dir( $root . '/' . $dir ) ) {
		exec( sprintf( 'cp -R %s %s', escapeshellarg( $root . '/' . $dir ), escapeshellarg( $copy . '/' ) ) );
	}
}

copy( $root . '/kanzoo-commerce-pages.php', $copy . '/kanzoo-commerce-pages.php' );

$runner = __DIR__ . '/bootstrap/run-double-load.php';
$output = shell_exec(
	escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $runner ) . ' '
	. escapeshellarg( $copy . '/kanzoo-commerce-pages.php' ) . ' 2>&1'
);

$result = json_decode( (string) $output, true );

exec( sprintf( 'rm -rf %s', escapeshellarg( $copy ) ) );

if ( ! is_array( $result ) ) {
	kcp_assert( false, 'loading two copies is survivable', trim( (string) $output ) );
} else {
	kcp_assert( true === $result['survived'], 'loading two copies is survivable' );
	kcp_assert( true === $result['first_loaded'], 'the first copy loaded normally' );
	kcp_assert(
		$root . '/kanzoo-commerce-pages.php' === $result['plugin_file'],
		'the first copy stays in charge',
		(string) $result['plugin_file']
	);
	kcp_assert( true === $result['notice_shown'], 'the duplicate is explained in an admin notice' );
	kcp_assert( true === $result['names_both'], 'the notice names the duplicate path' );
}

/* ---------------------------------------------------------------------------
 * 4. Version consistency
 * ------------------------------------------------------------------------ */

echo "\n  4. The version is the same everywhere it is declared\n";

preg_match( '/^\s*\*\s*Version:\s*(.+)$/m', $main, $header );
$version = isset( $header[1] ) ? trim( $header[1] ) : '';

kcp_assert( '' !== $version, 'the plugin header declares a version', $version );

$sources = array(
	'kanzoo-commerce-pages.php (KCP_VERSION)' => array( $root . '/kanzoo-commerce-pages.php', "/define\( 'KCP_VERSION', '([^']+)' \)/" ),
	'includes/bootstrap.php (VERSION)'        => array( $root . '/includes/bootstrap.php', "/const VERSION\s*=\s*'([^']+)'/" ),
	'readme.txt (Stable tag)'                 => array( $root . '/readme.txt', '/^Stable tag:\s*(.+)$/m' ),
	'package.json'                            => array( $root . '/package.json', '/"version":\s*"([^"]+)"/' ),
	'README.md'                               => array( $root . '/README.md', '/\*\*Version\*\*\s*([0-9][^\s]*)/' ),
	'tools/phpstan-bootstrap.php'             => array( $root . '/tools/phpstan-bootstrap.php', "/'KCP_VERSION', '([^']+)'/" ),
);

foreach ( $sources as $label => $source ) {
	list( $file, $pattern ) = $source;

	if ( ! is_readable( $file ) ) {
		kcp_assert( false, $label . ' is readable' );
		continue;
	}

	preg_match( $pattern, (string) file_get_contents( $file ), $found );
	$declared = isset( $found[1] ) ? trim( $found[1] ) : '';

	kcp_assert( $version === $declared, $label . ' matches the header', $declared );
}

printf(
	"\n=============================\n%d checks, %d failure%s\n\n",
	$checks,
	$failures,
	1 === $failures ? '' : 's'
);

exit( $failures > 0 ? 1 : 0 );
