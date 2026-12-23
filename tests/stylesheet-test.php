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
 *   6. Text on a dark summary can be read, and shops without one get no rule for it.
 *   7. No preset leaves a colour of the preset before it behind.
 *   8. The line beside the order summary follows the columns when these change places.
 *   9. Extra protection keeps text links and small buttons quiet, except where Custom CSS styles them.
 *  10. Long names without spaces can be broken after a slash and before a bracket.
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

use Kanzoo\CommercePages\Admin\Presets;
use Kanzoo\CommercePages\CSS_Generator;
use Kanzoo\CommercePages\Defaults;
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
	'own tick boxes win'            => array( '.kcp-page input[type="checkbox"]{appearance:none;opacity : .9 ;color:red}.kcp-page p{opacity:.5}', ".kcp-page input[type=\"checkbox\"]$in{appearance:none !important;opacity : .9 !important;color:red}.kcp-page p$in{opacity:.5}" ),
	'also in a media query'         => array( '@media print{.kcp-page .kcp-radio-card__input{appearance:none!important;visibility:hidden}}', "@media print{.kcp-page .kcp-radio-card__input$in{appearance:none!important;visibility:hidden !important}}" ),
	'not those of the whole shop'   => array( 'input[type=radio],.kcp-page .x{opacity:0}', "input[type=radio],input[type=radio]$else,.kcp-page .x$in{opacity:0}" ),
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

Settings::push_overrides( 'checkout', array( 'logo_width' => 220 ) );
$got = CSS_Generator::build();
kcp_assert( str_contains( $got, '.kcp-checkout__logo img{max-width:min(100%,220px)}' ), 'the logo is never wider than the setting or its place' );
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

echo "\n6. Text on the summary background\n";

/**
 * Calls a private part of the generator.
 *
 * @param string $name Method name.
 * @param mixed  ...$arguments Arguments.
 * @return mixed
 */
function kcp_part( string $name, ...$arguments ) {
	$method = new ReflectionMethod( CSS_Generator::class, $name );
	$method->setAccessible( true );

	return $method->invoke( null, ...$arguments );
}

/**
 * Builds the stylesheet for a design, and picks out the rules for the summary background.
 *
 * @param array<string,mixed> $design Design values.
 * @return array{0:string,1:string} The whole sheet, and those rules.
 */
function kcp_sheet( array $design ): array {
	Settings::push_overrides( 'design', $design );
	$css      = CSS_Generator::build();
	$settings = Settings::all();
	Settings::clear_overrides();

	// The parts around them. What is between the custom properties and the layout rules is ours.
	$start = strpos( $css, "}\n" ) + 2;
	$end   = strpos( $css, kcp_part( 'page_css', (string) $settings['design']['color_page_bg'] ) . kcp_part( 'layout_css', $settings ), $start );

	return array( $css, substr( $css, $start, (int) $end - $start ) );
}

$presets = Presets::all();
$dark    = $presets['dark-summary']['values']['design'];
$page    = array(
	'color_page_bg'    => '#0f1115',
	'color_content_bg' => '#12151b',
	'color_text'       => '#f2f4f7',
	'color_heading'    => '#ffffff',
	'color_text_muted' => '#9aa3b2',
);

$readable = array(
	'the default design'               => array(),
	'a design that is dark everywhere' => $page + array( 'color_summary_bg' => '#1b1f27' ),
	'muted text that is pale anywhere' => array( 'color_text_muted' => '#c9ccd1' ),
	'light summary text on white'      => array( 'color_summary_text' => '#f2f4f7' ),
	'Custom CSS with its own colours'  => array( 'custom_css' => '.kcp-page{--kcp-color-text:#fff}' ) + $dark,
);

foreach ( array_diff_key( $presets, array( 'dark-summary' => 1 ) ) as $key => $preset ) {
	$readable[ 'the preset ' . $key ] = $preset['values']['design'];
}

foreach ( $readable as $label => $design ) {
	kcp_assert( '' === kcp_sheet( $design )[1], $label . ' gets the same stylesheet as before', kcp_sheet( $design )[1] );
}

$rules = kcp_sheet( $dark )[1];
$first = explode( "\n", $rules )[0];

foreach ( array( '.kcp-summary', '.kcp-cart__totals-card', '.kcp-classic__panel', '.kcp-classic__login', '.kcp-login-panel', '.kcp-tracking__summary', '.kcp-order-overview', '.kcp-notice--info', '.kcp-orders thead th' ) as $box ) {
	kcp_assert( str_contains( $first, $box ), 'on a dark summary the text colours reach ' . $box );
}

kcp_assert( str_contains( $first, '--kcp-color-text:#f2f4f7;--kcp-color-muted:#9aa3b2}' ), 'they are the summary text colours of the settings', $first );
kcp_assert( 1 === preg_match( '/\n[^\n]*\.kcp-payment__methods[^\n]*textarea[^\n]*\{[^}]*--kcp-color-text:#14171c/', $rules ), 'payment boxes and fields keep the normal ones', $rules );
kcp_assert( str_contains( $rules, 'border-color:var(--kcp-color-button-text)' ), 'a button in the colour of the box gets an edge' );
kcp_assert( ! str_contains( kcp_sheet( array( 'color_button_bg' => '#3d7dff' ) + $dark )[1], 'border-color:var(--kcp-color-button-text)' ), 'a button in another colour does not' );
kcp_assert( substr_count( $rules, '{' ) === substr_count( $rules, '}' ) && ! str_contains( $rules, ':;' ), 'the rules are complete', $rules );

// "No orders yet" is printed as an info and a message at once, and has the pale green of a message.
kcp_assert( 1 === preg_match( '/class="[^"]*\bwoocommerce-message\b[^"]*\bwoocommerce-info\b/', (string) file_get_contents( $plugin_dir . '/templates/my-account/orders.php' ) ) && ! preg_match( '/\.woocommerce-info(?!:not\(\.woocommerce-message\))/', $rules ), 'the box for an empty list of orders keeps the normal ones', $rules );

// Paper gets no background unless the shopper asks for it, and light text would be lost on it.
kcp_assert( 1 === preg_match( '/^@media screen\{.*\}\n@media print\{\.kcp-page\{--kcp-color-summary-bg:#ffffff;--kcp-color-summary-text:#14171c;--kcp-color-summary-muted:#69717f\}\}\n$/s', $rules ), 'on paper the summary has the colours of the page', $rules );

// Every background that comes from this setting has to be known to the generator.
$base  = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $plugin_dir . '/public/css/kcp-frontend.css' ) );
$known = $rules . ' .kcp-notice'; // A notice always has a type, and those are in the rules.
preg_match_all( '/([^{}]+)\{[^{}]*background(?:-color)?:[^;{}]*--kcp-color-summary-bg/', $base, $painted );

foreach ( array_map( 'trim', explode( ',', implode( ',', $painted[1] ) ) ) as $selector ) {
	preg_match_all( '/\.(?:kcp|woocommerce)-[\w-]+/', $selector, $classes );
	kcp_assert( array() !== array_filter( $classes[0], static fn( string $name ): bool => 1 === preg_match( '/' . preg_quote( $name, '/' ) . '(?![\w-])/', $known ) ), 'the generator knows the background of ' . $selector );
}

// White on a dark background. On a medium one the normal text can still be read, and stays.
foreach ( array( '#12151b' => '#ffffff', '#3a3f48' => '#ffffff', '#777777' => '#14171c' ) as $behind => $expected ) {
	$rules = kcp_sheet( array( 'color_summary_bg' => $behind, 'color_summary_text' => $behind ) + $dark )[1];
	kcp_assert( str_contains( $rules, '--kcp-color-text:' . $expected ), 'summary text in the colour of the background ' . $behind . ' becomes ' . $expected, $rules );
}

$rules = kcp_sheet( $page + array( 'color_summary_bg' => '#ffffff', 'color_summary_text' => '#f2f4f7' ) )[1];
kcp_assert( str_contains( $rules, '--kcp-color-text:#000000' ), 'and black on a light summary in a dark design', $rules );

kcp_assert( ! str_contains( implode( '', kcp_sheet( array( 'color_summary_bg' => '' ) + $dark ) ), '@media print{.kcp-page{--kcp-color-summary' ), 'an empty summary background changes nothing: what is behind it is not known' );

kcp_assert( '' !== kcp_sheet( array( 'custom_css' => '.kcp-page .promo { color: var(--kcp-color-accent) }' ) + $dark )[1], 'Custom CSS that only uses one of the colours changes nothing' );

$rules = kcp_sheet( array( 'custom_css' => '.kcp-cart__totals-card { background: #fff }' ) + $dark )[1];
kcp_assert( ! str_contains( $rules, '.kcp-cart__totals-card' ) && str_contains( $rules, '.kcp-classic__panel' ), 'a box that Custom CSS paints itself is left alone', $rules );

echo "\n7. Changing from one preset to another\n";

$named = array();
foreach ( $presets as $preset ) {
	foreach ( $preset['values'] as $group => $values ) {
		$named[ $group ] = array_merge( $named[ $group ] ?? array(), array_filter( array_keys( $values ), static fn( string $key ): bool => str_starts_with( $key, 'color_' ) ) );
	}
}

foreach ( $presets as $key => $preset ) {
	kcp_assert( array() === array_diff( $named['design'], array_keys( $preset['values']['design'] ) ), $key . ' names every colour that another preset names', implode( ', ', array_diff( $named['design'], array_keys( $preset['values']['design'] ) ) ) );
	kcp_assert( kcp_part( 'contrast', $preset['values']['design']['color_summary_text'], $preset['values']['design']['color_summary_bg'] ) >= 4.5, 'its summary text can be read' );
}

foreach ( array( 'color_summary_text', 'color_summary_muted' ) as $key ) {
	kcp_assert( Defaults::schema()['design'][ $key ]['default'] === $presets[ Presets::default_key() ]['values']['design'][ $key ], 'the default preset has the default ' . $key );
}

$saved = get_option( Settings::OPTION, array() );
Presets::apply( 'dark-summary' );
Presets::apply( 'compact-checkout' );
$stored = get_option( Settings::OPTION, array() );
kcp_assert( '#1f2328' === $stored['design']['color_summary_text'] && '#6b7280' === $stored['design']['color_summary_muted'], 'no light text is left on the light summary', wp_json_encode( $stored['design'] ) );
update_option( Settings::OPTION, $saved );
Settings::flush();

echo "\n8. The line beside the order summary\n";

$sides = array();
foreach ( array( false, true ) as $reversed ) {
	Settings::push_overrides( 'checkout', array( 'reverse_columns' => $reversed ) );
	$sides[] = CSS_Generator::build();
	Settings::clear_overrides();
}

$aside = '.kcp-checkout__grid--split:not(#kcp):not(#k)>.kcp-checkout__aside';
kcp_assert( ! str_contains( $sides[0], $aside . '{padding-inline:0' ), 'stays where it is in the normal order' );
kcp_assert( str_contains( $sides[1], $aside . '{padding-inline:0 var(--kcp-aside-gap)}' ) && str_contains( $sides[1], $aside . '::after{inset-inline:auto 0}' ), 'moves to the other side of the summary, with the space beside it' );
kcp_assert( str_contains( $base, '--kcp-aside-gap:' ), 'the space is defined in the stylesheet' );
kcp_assert( 2 === substr_count( $sides[1], $aside . '{padding-inline-end:0}' ) && ! str_contains( $sides[0], 'padding-inline-end:0}}' ), 'no space is left when the columns are stacked, in both groups of browsers', (string) substr_count( $sides[1], $aside . '{padding-inline-end:0}' ) );

echo "\n9. Protection against theme styles\n";

$quiet = static function ( bool $on, string $custom = '' ): string {
	Settings::push_overrides( 'design', array( 'style_isolation' => $on, 'custom_css' => $custom ) );
	$css = CSS_Generator::build();
	Settings::clear_overrides();

	return $css;
};
$box   = "\n.kcp-page:not(#kcp):not(#k) ";
$kind  = '{background:none!important;';
$on    = $quiet( false );

kcp_assert( ! str_contains( $on, '.kcp-isolated' ) && str_contains( $quiet( true ), '.kcp-isolated table{' ), 'the strict rules for titles and tables are only there with extra protection' );
kcp_assert( str_contains( $on, $box . '.kcp-link{background:none!important;border:0!important;' ) && str_contains( $on, 'color:var(--kcp-color-accent)!important}' ), 'text links stay text' );
$parts = array( '.kcp-summary__toggle', '.kcp-qty__button', '.kcp-password__toggle', '.kcp-button--ghost', '.kcp-auth__tab', '.woocommerce-message .button:not(.kcp-button)' );
kcp_assert( array() === array_filter( $parts, static fn( string $part ): bool => ! str_contains( $on, $box . $part . $kind ) ) && str_contains( $on, $box . '.kcp-qty input.qty{width:56px!important;' ), 'also the small buttons, the box of a quantity and the links in messages' );
kcp_assert( ! str_contains( $on, $box . '.kcp-button{' ) && ! str_contains( $on, $box . '.kcp-button--primary' ), 'the big buttons keep the colour of the theme' );

$own = $quiet( false, '.kcp-page .kcp-link{color:red}' );
kcp_assert( ! str_contains( $own, $box . '.kcp-link' . $kind ) && str_contains( $own, $box . '.kcp-qty__button' . $kind ), 'what Custom CSS styles itself is left to it' );
kcp_assert( str_contains( $quiet( false, '.kcp-link-x{color:red}' ), $box . '.kcp-link' . $kind ), 'a longer name is another one' );

echo "\n10. A page with a background of its own\n";

foreach ( array( '', '#fff', '#FFFFFF' ) as $colour ) {
	kcp_assert( '' === kcp_part( 'page_css', $colour ), 'no extra room with the background "' . $colour . '"' );
}

$room = kcp_part( 'page_css', '#f4f1fb' );
kcp_assert( str_contains( $room, '.kcp-page:not(.kcp-mini-cart)>.kcp-fit{padding:' ) && 0 === substr_count( str_replace( ':not(.kcp-mini-cart)', '', $room ), 'mini-cart' ), 'room around the contents of a coloured page, but not in the mini cart' );
kcp_assert( str_contains( kcp_sheet( array( 'color_page_bg' => '#f4f1fb' ) )[0], $room ) && ! str_contains( kcp_sheet( array() )[0], $room ), 'the stylesheet has it only for such a page' );

echo "\n11. Long names\n";

$names = array(
	'the name of a payment method' => array( 'Pay Online(Credit/Debit Card/MobileBanking/bKash)', 'Pay Online<wbr>(Credit/<wbr>Debit Card/<wbr>MobileBanking/<wbr>bKash)' ),
	'other letters'                => array( 'বিকাশ/টাকা/ব্যাংক', 'বিকাশ/<wbr>টাকা/<wbr>ব্যাংক' ),
	'a picture and a link'         => array( '<img src="https://a.test/b/c.png" alt="a/b(c)"/> <a href="/x/y">a/b</a>', '<img src="https://a.test/b/c.png" alt="a/b(c)"/> <a href="/x/y">a/<wbr>b</a>' ),
	'a name with spaces'           => array( 'Cash on delivery (Dhaka) / pickup', 'Cash on delivery (Dhaka) / pickup' ),
	'broken text survives'         => array( "a/b\xff", "a/b\xff" ),
);

foreach ( $names as $label => $case ) {
	kcp_assert( $case[1] === kcp_breakable( $case[0] ), $label, kcp_breakable( $case[0] ) );
}

printf(
	"\n============================\n%d checks, %d failure%s\n\n",
	$checks,
	$failures,
	1 === $failures ? '' : 's'
);

exit( $failures > 0 ? 1 : 0 );
