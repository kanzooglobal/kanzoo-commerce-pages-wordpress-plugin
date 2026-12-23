<?php
/**
 * Writes the list of settings in docs/SETTINGS.md from the same definitions the screens use.
 *
 *   php tools/settings-doc.php           writes the file
 *   php tools/settings-doc.php --check   exit code 1 when the file is out of date
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

function is_admin() { return true; }

$kcp_root = dirname( __DIR__ );

require $kcp_root . '/tests/bootstrap/wordpress.php';
require $kcp_root . '/tests/bootstrap/woocommerce.php';
require $kcp_root . '/tests/bootstrap/admin.php';
require $kcp_root . '/kanzoo-commerce-pages.php';

use Kanzoo\CommercePages\Admin\Settings_Layout;

Kanzoo\CommercePages\Plugin::instance()->boot();

$kcp_titles = array(
	'design'   => 'Design',
	'checkout' => 'Checkout',
	'cart'     => 'Cart',
	'account'  => 'My Account',
	'tracking' => 'Tracking',
	'legal'    => 'Legal',
	'advanced' => 'Tools → Advanced',
);

$kcp_cell = static fn( string $text ): string => str_replace( array( '|', "\n" ), array( '\|', ' ' ), trim( strip_tags( $text ) ) );
$kcp_out  = '';

foreach ( Settings_Layout::screens() as $kcp_screen => $kcp_sections ) {
	$kcp_out .= '### ' . $kcp_titles[ $kcp_screen ] . "\n\n";

	foreach ( $kcp_sections as $kcp_section ) {
		$kcp_out .= '**' . $kcp_section['title'] . '** — ' . $kcp_cell( (string) $kcp_section['intro'] ) . "\n\n| Setting | What to know | Stored as |\n| --- | --- | --- |\n";

		foreach ( $kcp_section['keys'] as $kcp_path ) {
			$kcp_field = Settings_Layout::field( $kcp_path );
			$kcp_help  = array_filter( array( (string) ( $kcp_field['help'] ?? '' ), (string) ( Settings_Layout::conditions()[ $kcp_path ]['why'] ?? '' ) ) );

			if ( ! empty( $kcp_field['choices'] ) ) {
				$kcp_choices = array();
				foreach ( $kcp_field['choices'] as $kcp_value => $kcp_label ) {
					$kcp_choices[] = $kcp_label . ( $kcp_value === $kcp_field['default'] ? ' (standard)' : '' );
				}
				array_unshift( $kcp_help, 'Choices: ' . implode( '; ', $kcp_choices ) . '.' );
			} elseif ( isset( $kcp_field['min'], $kcp_field['max'] ) ) {
				array_unshift( $kcp_help, $kcp_field['min'] . ' to ' . $kcp_field['max'] . ', standard ' . $kcp_field['default'] . '.' );
			} elseif ( 'bool' === $kcp_field['type'] ) {
				array_unshift( $kcp_help, $kcp_field['default'] ? 'Standard: on.' : 'Standard: off.' );
			}

			$kcp_out .= '| ' . $kcp_cell( (string) $kcp_field['label'] ) . ' | ' . $kcp_cell( implode( ' ', $kcp_help ) ) . ' | `' . $kcp_path . "` |\n";
		}

		$kcp_out .= "\n";
	}
}

$kcp_file  = $kcp_root . '/docs/SETTINGS.md';
$kcp_old   = (string) file_get_contents( $kcp_file );
$kcp_start = '<!-- list of settings: written by tools/settings-doc.php, do not edit -->';
$kcp_end   = '<!-- end of the list -->';
$kcp_new   = preg_replace_callback(
	'/' . preg_quote( $kcp_start, '/' ) . '.*?' . preg_quote( $kcp_end, '/' ) . '/s',
	static fn(): string => $kcp_start . "\n\n" . $kcp_out . $kcp_end,
	$kcp_old,
	1,
	$kcp_count
);

if ( 1 !== $kcp_count ) {
	fwrite( STDERR, "docs/SETTINGS.md has no place for the list.\n" );
	exit( 1 );
}

if ( in_array( '--check', $argv, true ) ) {
	echo $kcp_new === $kcp_old ? "docs/SETTINGS.md is up to date.\n" : "docs/SETTINGS.md is out of date. Run: php tools/settings-doc.php\n";
	exit( $kcp_new === $kcp_old ? 0 : 1 );
}

file_put_contents( $kcp_file, $kcp_new );
echo substr_count( $kcp_out, "` |\n" ) . " settings written to docs/SETTINGS.md\n";
