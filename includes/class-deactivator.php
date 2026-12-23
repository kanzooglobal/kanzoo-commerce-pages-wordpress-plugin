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
	 * @param mixed $network_wide Whether the whole network loses it.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			Activator::on_other_sites( array( self::class, 'leave_site' ) );
		}

		self::leave_site( (bool) $network_wide );

		flush_rewrite_rules( false );
	}

	/**
	 * Leaves the current site with a shop that works without the plugin.
	 *
	 * @since 1.5.1
	 *
	 * @param bool $network_wide Whether the whole network loses it. A site that has switched it on
	 *                           itself then keeps it.
	 * @return void
	 */
	public static function leave_site( bool $network_wide = true ): void {
		if ( $network_wide && in_array( KCP_PLUGIN_BASENAME, (array) get_option( 'active_plugins', array() ), true ) ) {
			return;
		}

		Page_Manager::leave_shop();

		CSS_Generator::clear_cache();
		delete_option( 'kcp_activation_redirect' );
		wp_unschedule_hook( Privacy::CLEAN_HOOK );

		// WordPress makes them again on the next page.
		delete_option( 'rewrite_rules' );
	}
}
