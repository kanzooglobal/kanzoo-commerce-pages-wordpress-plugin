<?php
/**
 * Renders the Kanzoo preview templates to standalone HTML files for design review.
 *
 * Boots the plugin against the test stubs, renders each preview template with the real
 * frontend stylesheet and the generated design CSS inlined, and writes one file per
 * interface. Used by tools/screenshot.mjs to capture before/after design screenshots
 * without needing a WordPress install.
 *
 * Usage: php tools/render-previews.php <output-dir> [preset-key] [settings-json]
 *
 * The optional third argument is a JSON object of setting overrides, e.g.
 * '{"checkout":{"layout_mode":"classic"}}', so a layout can be reviewed without changing
 * any stored configuration.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

$out       = rtrim( $argv[1] ?? sys_get_temp_dir() . '/kcp-previews', '/' );
$preset    = $argv[2] ?? '';
$overrides = json_decode( $argv[3] ?? '{}', true );
$overrides = is_array( $overrides ) ? $overrides : array();

require __DIR__ . '/../tests/bootstrap/wordpress.php';
require __DIR__ . '/../tests/bootstrap/woocommerce.php';
require __DIR__ . '/../tests/bootstrap/admin.php';
require __DIR__ . '/../kanzoo-commerce-pages.php';

Kanzoo\CommercePages\Plugin::instance()->boot();

if ( '' !== $preset ) {
	Kanzoo\CommercePages\Admin\Presets::apply( $preset );
}

foreach ( $overrides as $group => $values ) {
	Kanzoo\CommercePages\Settings::push_overrides( (string) $group, (array) $values );
}

@mkdir( $out, 0777, true );

$base = file_get_contents( __DIR__ . '/../public/css/kcp-frontend.css' );
$design = Kanzoo\CommercePages\CSS_Generator::build();

foreach ( array( 'checkout', 'cart', 'account', 'tracking' ) as $view ) {
	ob_start();
	kcp_get_template( 'preview/' . $view );
	$body = (string) ob_get_clean();

	$html = "<!doctype html><html lang=\"en\"><head><meta charset=\"utf-8\">"
		. "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">"
		. "<title>Kanzoo {$view}</title>"
		. "<style>{$base}</style><style>{$design}</style>"
		. "<style>body{margin:0;padding:24px;background:var(--kcp-color-page-bg,#fff);"
		. "font-family:var(--kcp-font,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif)}</style>"
		. "</head><body>{$body}</body></html>";

	$suffix = '' !== $preset ? '-' . $preset : '';
	$suffix .= isset( $overrides['checkout']['layout_mode'] ) ? '-' . $overrides['checkout']['layout_mode'] : '';
	$name    = $out . '/' . $view . $suffix . '.html';
	file_put_contents( $name, $html );
	echo "rendered {$name} (" . strlen( $html ) . " bytes)\n";
}
