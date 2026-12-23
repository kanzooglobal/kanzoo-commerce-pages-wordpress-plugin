<?php
/**
 * Compatibility helpers and content replacement.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Handles Method B content replacement and environment detection.
 */
final class Compatibility {

	/**
	 * Guards against recursive the_content filtering.
	 */
	private bool $replacing = false;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Before WordPress turns blocks into HTML at 9: WooCommerce's Checkout block takes the
		// scripts of the classic checkout off the page, and the total would no longer change.
		add_filter( 'the_content', array( $this, 'maybe_replace_content' ), 8 );
		add_action( 'template_redirect', array( $this, 'prime_contexts' ), 5 );
		add_action( 'wp', array( $this, 'announce_page' ), 5 );
	}

	/**
	 * Tells WooCommerce, and every extension that asks, what kind of page this is.
	 *
	 * WooCommerce knows the pages assigned in its settings and its own shortcodes. A Kanzoo
	 * shortcode on any other page looks like ordinary content to it: no checkout script, so the
	 * delivery price never follows the address, and no scripts from payment gateways either,
	 * because those ask `is_checkout()` first.
	 *
	 * @return void
	 */
	public function announce_page(): void {
		if ( is_admin() || ! is_singular() ) {
			return;
		}

		$page_id  = (int) get_queried_object_id();
		$checkout = Assets::has_kanzoo_shortcode( $page_id, 'kanzoo_checkout' );
		$cart     = Assets::has_kanzoo_shortcode( $page_id, 'kanzoo_cart' );
		$account  = Assets::has_kanzoo_shortcode( $page_id, 'kanzoo_my_account' );

		if ( $checkout ) {
			add_filter( 'woocommerce_is_checkout', '__return_true' );
		}

		if ( $cart ) {
			// The cart shortcode sets the same constant, but only once the page is being printed.
			wc_maybe_define_constant( 'WOOCOMMERCE_CART', true );
		}

		if ( $account ) {
			add_filter( 'woocommerce_is_account_page', '__return_true' );
		}

		if ( ( $checkout || $cart || $account ) && is_callable( array( 'WC_Cache_Helper', 'set_nocache_constants' ) ) ) {
			// These pages show one visitor's cart and addresses. WooCommerce keeps page caches
			// away from the pages it knows about; this does the same for the others.
			\WC_Cache_Helper::set_nocache_constants();
			nocache_headers();
		}
	}

	/**
	 * Makes sure the assets detector sees content replacement pages.
	 *
	 * @return void
	 */
	public function prime_contexts(): void {
		if ( ! Page_Manager::replaces_content() || ! is_page() ) {
			return;
		}

		$context = $this->context_for_current_page();

		if ( '' !== $context ) {
			Assets::force( 'myaccount' === $context ? 'account' : $context );
		}
	}

	/**
	 * Replaces the content of an assigned WooCommerce page with the matching shortcode.
	 *
	 * Scoped to the exact page that is configured; every other page is untouched. WordPress then
	 * treats it like a shortcode typed into the page: the result is not run through the filters
	 * that add paragraphs, and nothing in it is mistaken for another shortcode.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function maybe_replace_content( $content ): string {
		$content = (string) $content;

		if ( $this->replacing || ! Page_Manager::replaces_content() ) {
			return $content;
		}

		if ( is_admin() || ! in_the_loop() || ! is_main_query() || ! is_page() ) {
			return $content;
		}

		$context = $this->context_for_current_page();

		if ( '' === $context ) {
			return $content;
		}

		$shortcodes = array(
			'cart'      => '[kanzoo_cart]',
			'checkout'  => '[kanzoo_checkout]',
			'myaccount' => '[kanzoo_my_account]',
			'tracking'  => '[kanzoo_order_tracking]',
		);

		$shortcode = $shortcodes[ $context ] ?? '';

		if ( '' === $shortcode ) {
			return $content;
		}

		// The page already renders the Kanzoo interface through its own content.
		if ( has_shortcode( $content, trim( $shortcode, '[]' ) ) ) {
			return $content;
		}

		// Until the shortcode is done: content printed inside it is not the page's own.
		$this->replacing = true;

		$finish = function ( $replacement, $tag ) use ( &$finish, $shortcode, $context, $content ) {
			if ( "[$tag]" !== $shortcode ) {
				return $replacement;
			}

			$this->replacing = false;
			remove_filter( 'do_shortcode_tag', $finish, 5 );

			/**
			 * Filters the replacement content used by Method B page replacement.
			 *
			 * @since 1.0.0
			 *
			 * @param string $replacement Replacement HTML.
			 * @param string $context     Context key.
			 * @param string $content     Original content.
			 */
			return (string) apply_filters( 'kcp_replaced_content', (string) $replacement, $context, $content );
		};

		add_filter( 'do_shortcode_tag', $finish, 5, 2 );

		return $shortcode;
	}

	/**
	 * Returns the Kanzoo context that matches the current page, if any.
	 *
	 * @return string
	 */
	private function context_for_current_page(): string {
		$page_id = (int) get_queried_object_id();

		if ( $page_id < 1 ) {
			return '';
		}

		$targets = array(
			'cart'      => absint( get_option( 'woocommerce_cart_page_id', 0 ) ),
			'checkout'  => absint( get_option( 'woocommerce_checkout_page_id', 0 ) ),
			'myaccount' => absint( get_option( 'woocommerce_myaccount_page_id', 0 ) ),
			'tracking'  => Page_Manager::page_id( 'tracking' ),
		);

		foreach ( $targets as $context => $target_id ) {
			if ( $target_id > 0 && $target_id === $page_id ) {
				return $context;
			}
		}

		return '';
	}

	/**
	 * Whether High-Performance Order Storage is enabled.
	 *
	 * @return bool
	 */
	public static function hpos_enabled(): bool {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			return false;
		}

		return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Returns the enabled payment gateways.
	 *
	 * @return array<string,string> Gateway id => title.
	 */
	public static function active_gateways(): array {
		if ( ! function_exists( 'WC' ) || ! \WC()->payment_gateways() ) {
			return array();
		}

		$gateways = \WC()->payment_gateways()->get_available_payment_gateways();
		$list     = array();

		foreach ( $gateways as $id => $gateway ) {
			$list[ (string) $id ] = (string) $gateway->get_title();
		}

		return $list;
	}

	/**
	 * Returns the enabled shipping methods across all zones.
	 *
	 * @return array<int,string>
	 */
	public static function active_shipping_methods(): array {
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return array();
		}

		$labels = array();
		$zones  = \WC_Shipping_Zones::get_zones();

		foreach ( $zones as $zone ) {
			$zone_name = isset( $zone['zone_name'] ) ? (string) $zone['zone_name'] : '';
			foreach ( (array) ( $zone['shipping_methods'] ?? array() ) as $method ) {
				if ( ! $method instanceof \WC_Shipping_Method || 'yes' !== $method->enabled ) {
					continue;
				}
				$labels[] = $zone_name . ' — ' . $method->get_title();
			}
		}

		$rest = \WC_Shipping_Zones::get_zone( 0 );
		if ( $rest instanceof \WC_Shipping_Zone ) {
			foreach ( $rest->get_shipping_methods( true ) as $method ) {
				$labels[] = $rest->get_zone_name() . ' — ' . $method->get_title();
			}
		}

		return $labels;
	}

	/**
	 * Lists WooCommerce templates that the active theme overrides.
	 *
	 * @return array<int,string>
	 */
	public static function theme_template_overrides(): array {
		$overrides = array();
		$dirs      = array_unique(
			array(
				trailingslashit( get_stylesheet_directory() ) . 'woocommerce/',
				trailingslashit( get_template_directory() ) . 'woocommerce/',
			)
		);

		foreach ( array_keys( Template_Loader::template_versions() ) as $template ) {
			foreach ( $dirs as $dir ) {
				if ( is_readable( $dir . $template ) ) {
					$overrides[] = $template;
					break;
				}
			}
		}

		return $overrides;
	}

	/**
	 * Reads the `@version` tag from a WooCommerce template.
	 *
	 * WordPress's get_file_data() cannot do this: it only matches headers written with a
	 * colon, such as `Version: 1.0`.
	 *
	 * @param string $path Template path.
	 * @return string Version, or an empty string when there is none.
	 */
	private static function template_version( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file, first 2 KB only.
		$head = (string) file_get_contents( $path, false, null, 0, 2048 );

		return preg_match( '/@version\s+([0-9][0-9.]*)/', $head, $match ) ? $match[1] : '';
	}

	/**
	 * Compares the shipped template versions with the installed WooCommerce ones.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function outdated_templates(): array {
		if ( ! defined( 'WC_ABSPATH' ) ) {
			return array();
		}

		$outdated = array();

		foreach ( Template_Loader::template_versions() as $template => $known_version ) {
			$path = WC_ABSPATH . 'templates/' . $template;

			if ( ! is_readable( $path ) ) {
				continue;
			}

			$current = self::template_version( $path );

			if ( '' !== $current && version_compare( $current, $known_version, '>' ) ) {
				$outdated[] = array(
					'template' => $template,
					'ours'     => $known_version,
					'theirs'   => $current,
				);
			}
		}

		return $outdated;
	}
}
