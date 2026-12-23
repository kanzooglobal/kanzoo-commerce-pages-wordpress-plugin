<?php
/**
 * Plugin Name:       Kanzoo Commerce Pages
 * Plugin URI:        https://kanzoo.global/plugins/kanzoo-commerce-pages/
 * Description:       Modern, premium Cart, Checkout, My Account and Order Tracking interfaces for WooCommerce, available through shortcodes and optional page replacement.
 * Version:           1.5.2
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * Author:            Kanzoo Global
 * Author URI:        https://kanzoo.global/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kanzoo-commerce-pages
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.4
 *
 * @package Kanzoo\CommercePages
 */

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/*
 * This file deliberately declares no constants, functions or classes of its own.
 *
 * PHP binds top level functions and constants when a file is *compiled*, not when it runs,
 * so a `return` here could never prevent a redeclaration fatal — only not compiling the
 * declarations at all can. Everything declarable therefore lives in includes/bootstrap.php,
 * which the guards below can genuinely skip.
 *
 * It also uses no syntax newer than PHP 7.1, so that on an unsupported PHP version the site
 * gets the notice below rather than a parse error.
 */

// A second copy of this plugin is already loaded. Two copies end up installed when an
// update is uploaded without removing the old folder first; loading both is a fatal error.
if ( defined( 'KCP_PLUGIN_FILE' ) ) {
	add_action(
		'admin_notices',
		function () {
			$first  = defined( 'KCP_PLUGIN_FILE' ) ? KCP_PLUGIN_FILE : '';
			$second = __FILE__;

			printf(
				'<div class="notice notice-error"><p><strong>%1$s</strong></p><p>%2$s</p><ul style="list-style:disc;margin-left:20px;"><li><code>%3$s</code></li><li><code>%4$s</code></li></ul><p>%5$s</p></div>',
				esc_html__( 'Kanzoo Commerce Pages is installed twice.', 'kanzoo-commerce-pages' ),
				esc_html__( 'Two copies of this plugin are present. Only the first is running; the second has been stopped so the site does not crash. Delete the copy you do not want from Plugins, then reactivate.', 'kanzoo-commerce-pages' ),
				esc_html( $first ),
				esc_html( $second ),
				esc_html__( 'This usually happens when an update is uploaded before the previous version is deleted.', 'kanzoo-commerce-pages' )
			);
		}
	);

	return;
}

// Minimum supported PHP is enforced before anything namespaced or typed is compiled.
if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: required PHP version, 2: current PHP version. */
						__( 'Kanzoo Commerce Pages requires PHP %1$s or newer. This site runs PHP %2$s.', 'kanzoo-commerce-pages' ),
						'8.1',
						PHP_VERSION
					)
				)
			);
		}
	);

	return;
}

define( 'KCP_PLUGIN_FILE', __FILE__ );
define( 'KCP_VERSION', '1.5.2' );
define( 'KCP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KCP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'KCP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once __DIR__ . '/includes/bootstrap.php';
