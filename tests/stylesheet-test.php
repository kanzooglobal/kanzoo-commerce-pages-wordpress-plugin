<?php
/**
 * Kanzoo Commerce Pages — stylesheet test.
 *
 * The page layout follows the space the theme gives it (container queries), the plugin's rules
 * outweigh the theme's, and the merchant's own CSS outweighs the plugin's. Each of those rests
 * on text that is assembled in PHP or repeated in more than one file, and breaks without an
 * error message. This suite checks:
 *
 *   1. The breakpoint setting ends up in the rules, within its limits.
 *   2. Browsers without usable containers get exactly the same rules, measured on the screen.
 *   3. The test that separates the two groups of browsers is the same everywhere.
 *   4. Custom CSS keeps its meaning when it is given the weight of the plugin's rules.
 *   5. Every page is printed inside the box that the queries measure.
 *
 * Usage:  php tests/stylesheet-test.php
 * Exit code 0 on success, 1 on any failure.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.DevelopmentFunctions

declare( strict_types = 1 );

if ( 'cli' !== PHP_SAPI ) {
	exit( 'This test must be run from the command line.' . PHP_EOL );
}

require __DIR__ . '/bootstrap/wordpress.php';
require __DIR__ . '/bootstrap/woocommerce.php';
require __DIR__ . '/bootstrap/admin.php';
require dirname( __DIR__ ) . '/kanzoo-commerce-pages.php';

use Kanzoo\CommercePages\CSS_Generator;
use Kanzoo\CommercePages\Settings;

$plugin_dir = dirname( __DIR__ );
$failures   = 0;
$checks     = 0;

/**
 * Records a check result.
 *
 * @param bool   $passed Whether it passed.
 * @param string $label  Description.
 * @param string $detail Extra context, shown on failure.
 * @return void
 */
function kcp_assert( bool $passed, string $label, string $detail = '' ): void {
	global $failures, $checks;

	++$checks;
	if ( ! $passed ) {
		++$failures;
	}

	printf( "    [%s] %s%s\n", $passed ? ' ok ' : 'FAIL', $label, ! $passed && '' !== $detail ? ' — ' . $detail : '' );
}

/**
 * Builds the stylesheet for a breakpoint.
 *
 * @param int $breakpoint Setting value.
 * @return array{containers:string,screens:string,all:string}
 */
function kcp_responsive_parts( int $breakpoint ): array {
	$method = new ReflectionMethod( CSS_Generator::class, 'responsive_css' );
	$method->setAccessible( true );

	$css   = (string) $method->invoke( null, $breakpoint );
	$parts = explode( '@supports not ', $css, 2 );

	return array(
		'containers' => trim( $parts[0] ),
		'screens'    => trim( $parts[1] ?? '' ),
		'all'        => $css,
	);
}

/**
 * Removes comments and all white space, so that formatting does not matter.
 *
 * @param string $css CSS.
 * @return string
 */
function kcp_squeeze( string $css ): string {
	return (string) preg_replace( array( '#/\*.*?\*/#s', '/\s+/' ), '', $css );
}

echo "\nStylesheet test\n===============\n\n1. The breakpoint setting\n";

$default = kcp_responsive_parts( 900 );
$wide    = kcp_responsive_parts( 950 );

kcp_assert( str_contains( kcp_squeeze( $default['containers'] ), '@container(max-width:900px){' ), 'the default breakpoint is 900px' );
kcp_assert( str_contains( kcp_squeeze( $wide['containers'] ), '@container(max-width:950px){' ), 'another breakpoint is written into the rules' );
kcp_assert( ! str_contains( kcp_squeeze( $wide['all'] ), '(max-width:900px)' ), 'and the default one is gone from both copies' );
kcp_assert( str_contains( kcp_squeeze( $wide['all'] ), '(max-width:600px)' ), 'the phone layout keeps its own width' );
kcp_assert( str_contains( kcp_responsive_parts( 10 )['all'], '(max-width:480px)' ), 'a breakpoint below the limit is raised to 480px' );
kcp_assert( str_contains( kcp_responsive_parts( 9999 )['all'], '(max-width:1000px)' ), 'a breakpoint above the limit is lowered to 1000px' );
kcp_assert( str_contains( CSS_Generator::build(), $default['containers'] ), 'the generated stylesheet contains the rules' );

echo "\n2. Browsers without usable containers\n";

$braces = strpos( $default['screens'], '{' );
$body   = trim( substr( $default['screens'], (int) $braces + 1, -1 ) );

kcp_assert( '' !== $default['screens'], 'there is a copy for them' );
kcp_assert( ! str_contains( $body, '@container' ), 'it does not use containers' );
kcp_assert( str_replace( '@container', '@media', $default['containers'] ) === $body, 'it holds the same rules' );
kcp_assert( substr_count( $default['all'], '{' ) === substr_count( $default['all'], '}' ), 'the braces are balanced' );

echo "\n3. The same test everywhere\n";

$gate = '((container-type:inline-size)and(writing-mode:sideways-lr))';
$base = array(
	'kcp-frontend.css'     => '',
	'kcp-frontend.min.css' => '',
);

foreach ( array_keys( $base ) as $file ) {
	$base[ $file ] = kcp_squeeze( (string) file_get_contents( $plugin_dir . '/public/css/' . $file ) );

	kcp_assert( 1 === substr_count( $base[ $file ], '@supports' . substr( $gate, 1, -1 ) . '{' ), $file . ' asks for a container behind the test' );
	kcp_assert( 1 === substr_count( $base[ $file ], 'container-type:inline-size;' ), $file . ' does not ask for one anywhere else' );
	kcp_assert( ! str_contains( $base[ $file ], '@container' ), $file . ' has no layout rules of its own' );
}

kcp_assert( str_starts_with( kcp_squeeze( $default['screens'] ), $gate . '{' ), 'the generated copy uses the opposite test' );

$source = kcp_squeeze( (string) file_get_contents( $plugin_dir . '/public/css/kcp-responsive.css' ) );
kcp_assert( ! preg_match( '/@container[^(]/', $source ), 'no query names a container, which some minifiers break' );
kcp_assert( ! str_contains( $source, '@media' ) && ! str_contains( $source, 'min-width:9' ), 'no rule there measures the screen' );

echo "\n4. Custom CSS\n";

$in   = ':not(#kcp):not(#k)';
$else = ":where(.kcp-page,.kcp-page *)$in";
$cases = array(
	'a rule of the page'            => array( '.kcp-page .kcp-a{color:red}', ".kcp-page .kcp-a$in{color:red}" ),
	'one that leaves out the page'  => array( '.kcp-a{color:red}', ".kcp-a,.kcp-a$else{color:red}" ),
	'a longer name is another one'  => array( '.kcp-page-x{color:red}', ".kcp-page-x,.kcp-page-x$else{color:red}" ),
	'a rule about anything else'    => array( 'input{top:0}', "input,input$else{top:0}" ),
	'a list'                        => array( '#b , .kcp-a:hover{top:0}', "#b,#b$else , .kcp-a:hover,.kcp-a:hover$else{top:0}" ),
	'a pseudo-element comes last'   => array( '.kcp-a::before{top:0}', ".kcp-a::before,.kcp-a$else::before{top:0}" ),
	'the old way to write one'      => array( '.kcp-a:after{top:0}', ".kcp-a:after,.kcp-a$else:after{top:0}" ),
	'one outside the page'          => array( '.a::before{top:0}', ".a::before,.a$else::before{top:0}" ),
	'a pseudo-element by itself'    => array( '::selection{top:0}', "::selection,*$else::selection{top:0}" ),
	'a comma inside :is()'          => array( '.kcp-a:is(.b,.c){top:0}', ".kcp-a:is(.b,.c),.kcp-a:is(.b,.c)$else{top:0}" ),
	'a comma inside an attribute'   => array( '[data-kcp-a="a,b"] > li{top:0}', "[data-kcp-a=\"a,b\"] > li,[data-kcp-a=\"a,b\"] > li$else{top:0}" ),
	'inside a media query'          => array( '@media (max-width:9px){.kcp-a{top:0}}', "@media (max-width:9px){.kcp-a,.kcp-a$else{top:0}}" ),
	'keyframes are left alone'      => array( '@keyframes x{0%{top:0}to{top:1px}}', '@keyframes x{0%{top:0}to{top:1px}}' ),
	'a font is left alone'          => array( '@font-face{font-family:x}', '@font-face{font-family:x}' ),
	'an import before a rule'       => array( '@import url("x.css");.kcp-a{top:0}', "@import url(\"x.css\");.kcp-a,.kcp-a$else{top:0}" ),
	'a nested rule is left alone'   => array( '.kcp-a{top:0;&:hover{top:1px}}', ".kcp-a,.kcp-a$else{top:0;&:hover{top:1px}}" ),
	'braces inside a string'        => array( '.kcp-a::after{content:"}{,"}.kcp-b{top:0}', ".kcp-a::after,.kcp-a$else::after{content:\"}{,\"}.kcp-b,.kcp-b$else{top:0}" ),
	'an address without quotes'     => array( '.kcp-a{background:url(data:image/svg+xml;utf8,<svg>{}</svg>)}.kcp-b{top:0}', ".kcp-a,.kcp-a$else{background:url(data:image/svg+xml;utf8,<svg>{}</svg>)}.kcp-b,.kcp-b$else{top:0}" ),
	'a bracket inside an attribute' => array( '.kcp-a[title=")"],.kcp-b{top:0}', ".kcp-a[title=\")\"],.kcp-a[title=\")\"]$else,.kcp-b,.kcp-b$else{top:0}" ),
	'an escaped comma'              => array( '.kcp-a\\,b,.kcp-c{top:0}', ".kcp-a\\,b,.kcp-a\\,b$else,.kcp-c,.kcp-c$else{top:0}" ),
	'a lonely quote ends its line'  => array( ".kcp-a{content:'}\n.kcp-b{content:'x'}", ".kcp-a,.kcp-a$else{content:'}\n.kcp-b,.kcp-b$else{content:'x'}" ),
	'a state of a pseudo-element'   => array( '.kcp-a::-webkit-scrollbar-thumb:hover{top:0}', ".kcp-a::-webkit-scrollbar-thumb:hover,.kcp-a$else::-webkit-scrollbar-thumb:hover{top:0}" ),
	'an unfinished rule survives'   => array( '.kcp-a{color:red', ".kcp-a,.kcp-a$else{color:red" ),
	'nothing at all'                => array( '', '' ),
);

foreach ( $cases as $label => $case ) {
	$got = CSS_Generator::raise_custom_css( $case[0] );
	kcp_assert( $case[1] === $got, $label, 'got ' . $got );
}

$got = CSS_Generator::raise_custom_css( "/* { a, b } */\n.kcp-a{top:0}" );
kcp_assert( str_contains( $got, ".kcp-a,.kcp-a$else{top:0}" ) && 1 === substr_count( $got, $in ), 'a comment with braces', 'got ' . $got );

// Sizes that used to exhaust the pattern matcher.
$long = array(
	'an embedded font'          => array( '@font-face{src:url("data:font/woff2;base64,' . str_repeat( 'aB3/', 75000 ) . '")}', '' ),
	'an embedded picture'       => array( ".kcp-x{background:url('data:image/png;base64," . str_repeat( 'aB3/', 75000 ) . "')}", '' ),
	'a very long comment'       => array( '/*' . str_repeat( ' * {,} ', 40000 ) . '*/', '' ),
	'a selector full of spaces' => array( '.kcp-page .kcp-x' . str_repeat( ' ', 60000 ) . '.kcp-y{color:red}', '' ),
	'very many rules'           => array( str_repeat( '.kcp-x:hover,.b::before{top:0}', 5000 ), '' ),
);

foreach ( $long as $label => $case ) {
	$got = CSS_Generator::raise_custom_css( $case[0] . '.kcp-a{top:0}' );
	kcp_assert( str_ends_with( $got, ".kcp-a,.kcp-a$else{top:0}" ) && strlen( $got ) >= strlen( $case[0] ) - 300000, $label . ' does not switch the rest off', substr( $got, -80 ) );
}

Settings::push_overrides( 'design', array( 'custom_css' => '.kcp-page .kcp-x <//**/style><script>window.x=1</script>{color:red}' ) );
$got = CSS_Generator::build();
kcp_assert( str_contains( $got, 'window.x=1' ) && ! preg_match( '#</\s*style#i', $got ), 'taking a comment out can not close the style element', substr( $got, -200 ) );
Settings::clear_overrides();

echo "\n5. The box that is measured\n";

$printed = array();

foreach ( array( 'checkout/class-checkout.php', 'cart/class-cart.php', 'account/class-account.php', 'tracking/class-tracking.php' ) as $file ) {
	$printed[ 'includes/' . $file ] = (string) file_get_contents( $plugin_dir . '/includes/' . $file );
}

foreach ( array( 'checkout', 'checkout-classic', 'cart', 'account', 'tracking' ) as $file ) {
	$printed[ 'templates/preview/' . $file . '.php' ] = (string) file_get_contents( $plugin_dir . '/templates/preview/' . $file . '.php' );
}

foreach ( $printed as $file => $code ) {
	$opened = substr_count( $code, 'kcp_open_wrapper(' );
	kcp_assert( $opened > 0 && substr_count( $code, 'kcp_close_wrapper(' ) === $opened, $file . ' opens and closes it' );
}

ob_start();
kcp_open_wrapper( 'checkout', array( 'kcp-extra"><script>' ) );
kcp_close_wrapper();
$markup = (string) ob_get_clean();

kcp_assert( 1 === preg_match( '#^\s*<div class="kcp-page kcp-checkout[^"<>]*"><div class="kcp-fit">\s*</div></div>\s*$#', $markup ), 'the markup is what the stylesheet expects, and escaped', $markup );

printf(
	"\n============================\n%d checks, %d failure%s\n\n",
	$checks,
	$failures,
	1 === $failures ? '' : 's'
);

exit( $failures > 0 ? 1 : 0 );
