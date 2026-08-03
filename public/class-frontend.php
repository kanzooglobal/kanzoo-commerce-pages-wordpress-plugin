<?php
/**
 * Frontend integration.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Frontend;

use Kanzoo\CommercePages\Assets;
use Kanzoo\CommercePages\Page_Manager;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Small frontend touches that do not belong to a single interface.
 */
final class Frontend {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'no_js_fallback' ), 5 );
		add_filter( 'woocommerce_get_script_data', array( $this, 'filter_checkout_script_data' ), 10, 2 );
		add_action( 'wp_footer', array( $this, 'live_region' ) );
		add_filter( 'woocommerce_return_to_shop_redirect', array( $this, 'filter_return_to_shop' ) );
	}

	/**
	 * Marks the document as JavaScript enabled so CSS can adapt.
	 *
	 * @return void
	 */
	public function no_js_fallback(): void {
		if ( ! Assets::is_kanzoo_request() ) {
			return;
		}

		echo '<script>document.documentElement.classList.add("kcp-js");</script>' . "\n";
	}

	/**
	 * Adds an ARIA live region used by the Kanzoo scripts to announce updates.
	 *
	 * @return void
	 */
	public function live_region(): void {
		if ( ! Assets::is_kanzoo_request() ) {
			return;
		}

		echo '<div class="kcp-live-region screen-reader-text" id="kcp-live-region" role="status" aria-live="polite" aria-atomic="true"></div>' . "\n";
	}

	/**
	 * Keeps the WooCommerce checkout script data intact while adding Kanzoo defaults.
	 *
	 * @param array<string,mixed>|mixed $data   Script data.
	 * @param string                    $handle Script handle.
	 * @return array<string,mixed>|mixed
	 */
	public function filter_checkout_script_data( $data, $handle ) {
		if ( 'wc-checkout' !== $handle || ! is_array( $data ) || ! Assets::is_kanzoo_request( 'checkout' ) ) {
			return $data;
		}

		// WooCommerce scrolls to the notices wrapper; keep that behaviour but let the
		// Kanzoo script take over focus management.
		$data['kcp_active'] = true;

		return $data;
	}

	/**
	 * Sends "return to shop" buttons to the configured continue shopping URL.
	 *
	 * @param string $url Default URL.
	 * @return string
	 */
	public function filter_return_to_shop( $url ): string {
		$configured = (string) Settings::get( 'cart', 'continue_url', '' );

		if ( '' !== $configured && Assets::is_kanzoo_request() ) {
			return $configured;
		}

		return (string) $url;
	}

	/**
	 * Flushes rewrite rules when a flush was scheduled by the admin.
	 *
	 * @return void
	 */
	public static function maybe_flush(): void {
		Page_Manager::maybe_flush_rewrite_rules();
	}
}
