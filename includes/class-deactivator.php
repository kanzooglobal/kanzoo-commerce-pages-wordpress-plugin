<?php
/**
 * Deactivation routine.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Runs once when the plugin is deactivated.
 *
 * Deactivation restores the original WooCommerce page assignments, and WooCommerce's cart and
 * checkout on pages where our shortcode took their place, so the shop keeps working. No pages,
 * orders, customers or settings are deleted here.
 */
final class Deactivator {

	/**
	 * Deactivation entry point.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		Page_Manager::leave_shop();

		CSS_Generator::clear_cache();
		delete_option( 'kcp_activation_redirect' );

		flush_rewrite_rules( false );
	}
}
