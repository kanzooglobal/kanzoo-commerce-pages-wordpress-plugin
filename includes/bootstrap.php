<?php
/**
 * Plugin bootstrap.
 *
 * Everything that *declares* something — constants, functions, hooks — lives here rather
 * than in the main plugin file, because PHP binds top level functions and constants when a
 * file is compiled, not when it runs. A guard at the top of the main file can therefore
 * stop this file being included, but could never have stopped those declarations if they
 * were in the main file itself. See `kanzoo-commerce-pages.php`.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

const VERSION     = '1.3.1';
const DB_VERSION  = '1';
const PLUGIN_FILE = KCP_PLUGIN_FILE;

require_once __DIR__ . '/class-autoloader.php';
Autoloader::register();
require_once __DIR__ . '/functions.php';

register_activation_hook( KCP_PLUGIN_FILE, array( Activator::class, 'activate' ) );
register_deactivation_hook( KCP_PLUGIN_FILE, array( Deactivator::class, 'deactivate' ) );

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

	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KCP_PLUGIN_FILE, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'product_block_editor', KCP_PLUGIN_FILE, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KCP_PLUGIN_FILE, false );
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
