<?php
/**
 * Plugin Name:       Kanzoo Commerce Pages
 * Plugin URI:        https://kanzoo.global/plugins/kanzoo-commerce-pages/
 * Description:       Modern, premium Cart, Checkout, My Account and Order Tracking interfaces for WooCommerce, available through shortcodes and optional page replacement.
 * Version:           1.1.0
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * Author:            Kanzoo Global
 * Author URI:        https://kanzoo.global/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kanzoo-commerce-pages
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   9.6
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

const VERSION     = '1.1.0';
const DB_VERSION  = '1';
const PLUGIN_FILE = __FILE__;

define( 'KCP_VERSION', VERSION );
define( 'KCP_PLUGIN_FILE', __FILE__ );
define( 'KCP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KCP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'KCP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Minimum supported PHP is enforced before anything namespaced/typed is loaded.
if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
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

require_once __DIR__ . '/includes/class-autoloader.php';
Autoloader::register();
require_once __DIR__ . '/includes/functions.php';

register_activation_hook( __FILE__, array( Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Deactivator::class, 'deactivate' ) );

/**
 * Declares compatibility with WooCommerce feature flags.
 *
 * High-Performance Order Storage is fully supported: the plugin never queries order
 * post tables directly and only uses CRUD objects. Cart & Checkout Blocks are declared
 * incompatible on purpose — this plugin renders the classic shortcode based interfaces
 * and does not ship block variants.
 *
 * @return void
 */
function declare_woocommerce_compatibility(): void {
	if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		return;
	}

	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'product_block_editor', __FILE__, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, false );
}
add_action( 'before_woocommerce_init', __NAMESPACE__ . '\\declare_woocommerce_compatibility' );

/**
 * Returns the plugin container.
 *
 * @return Plugin
 */
function plugin(): Plugin {
	return Plugin::instance();
}

add_action( 'plugins_loaded', static fn() => plugin()->boot(), 5 );
