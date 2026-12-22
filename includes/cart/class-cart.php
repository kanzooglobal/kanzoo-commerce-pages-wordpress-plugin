<?php
/**
 * Cart controller.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Cart;

use Kanzoo\CommercePages\Settings;
use Kanzoo\CommercePages\Template_Loader;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Kanzoo cart and mini cart on top of the WooCommerce cart shortcode.
 */
final class Cart {

	/**
	 * Registers persistent hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_add_to_cart_fragments', array( $this, 'add_mini_cart_fragment' ) );
		add_filter( 'woocommerce_cart_item_remove_link', array( $this, 'filter_remove_link' ), 20, 2 );
	}

	/**
	 * Whether the Kanzoo cart context is active.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return Template_Loader::instance()->is_active( 'cart' );
	}

	/**
	 * Renders the cart page.
	 *
	 * @return string
	 */
	public function render(): string {
		if ( ! function_exists( 'WC' ) || ! \WC()->cart ) {
			return '';
		}

		$loader = Template_Loader::instance();
		$loader->activate( 'cart' );

		$this->prepare_hooks();

		ob_start();

		printf( '<div class="%s">', esc_attr( kcp_wrapper_classes( 'cart' ) ) );

		/**
		 * Fires before the Kanzoo cart markup.
		 *
		 * @since 1.0.0
		 */
		do_action( 'kcp_before_cart' );

		\WC_Shortcode_Cart::output( array() );

		/**
		 * Fires after the Kanzoo cart markup.
		 *
		 * @since 1.0.0
		 */
		do_action( 'kcp_after_cart' );

		echo '</div>';

		$html = (string) ob_get_clean();

		$this->restore_hooks();
		$loader->deactivate( 'cart' );

		return $html;
	}

	/**
	 * Whether the cross-sell callback was detached for this render.
	 */
	private bool $cross_sells_detached = false;

	/**
	 * Moves cross-sells out of the totals column.
	 *
	 * The stock `woocommerce_cart_collaterals` action renders both the totals and the
	 * cross-sells. In the Kanzoo layout the collaterals area is the narrow totals column,
	 * so cross-sells are rendered by the template below the grid instead — or not at all
	 * when the setting is off.
	 *
	 * @return void
	 */
	private function prepare_hooks(): void {
		if ( has_action( 'woocommerce_cart_collaterals', 'woocommerce_cross_sell_display' ) ) {
			remove_action( 'woocommerce_cart_collaterals', 'woocommerce_cross_sell_display' );
			$this->cross_sells_detached = true;
		}
	}

	/**
	 * Reattaches the stock callbacks.
	 *
	 * @return void
	 */
	private function restore_hooks(): void {
		if ( $this->cross_sells_detached ) {
			add_action( 'woocommerce_cart_collaterals', 'woocommerce_cross_sell_display' );
			$this->cross_sells_detached = false;
		}
	}

	/**
	 * Option recording that the shop uses the Kanzoo mini cart.
	 */
	private const MINI_CART_USED = 'kcp_mini_cart_used';

	/**
	 * Renders the mini cart.
	 *
	 * @param bool   $show_buttons Whether to render the action buttons.
	 * @param string $title        Optional heading.
	 * @return string
	 */
	public function render_mini_cart( bool $show_buttons = true, string $title = '' ): string {
		if ( ! function_exists( 'WC' ) || ! \WC()->cart ) {
			return '';
		}

		if ( ! get_option( self::MINI_CART_USED ) ) {
			update_option( self::MINI_CART_USED, 'yes' );
		}

		// Refreshes the mini cart on cached pages and in other tabs, as WooCommerce's own does.
		wp_enqueue_script( 'wc-cart-fragments' );

		$loader = Template_Loader::instance();
		$loader->activate( 'minicart' );

		ob_start();
		kcp_get_template(
			'cart/mini-cart-wrapper',
			array(
				'show_buttons' => $show_buttons,
				'title'        => $title,
			)
		);
		$html = (string) ob_get_clean();

		$loader->deactivate( 'minicart' );

		return $html;
	}

	/**
	 * Keeps the Kanzoo mini cart in sync with WooCommerce cart fragments.
	 *
	 * Only fragments with Kanzoo's own names are added. WooCommerce's mini cart fragment
	 * belongs to the theme and is left exactly as it is.
	 *
	 * @param array<string,string> $fragments Fragments.
	 * @return array<string,string>
	 */
	public function add_mini_cart_fragment( $fragments ): array {
		$fragments = is_array( $fragments ) ? $fragments : array();

		$fragments['span.kcp-mini-cart-count'] = sprintf(
			'<span class="kcp-mini-cart-count">%s</span>',
			esc_html( (string) \WC()->cart->get_cart_contents_count() )
		);

		$fragments['span.kcp-mini-cart-total'] = sprintf(
			'<span class="kcp-mini-cart-total">%s</span>',
			wp_kses_post( \WC()->cart->get_cart_subtotal() )
		);

		if ( get_option( self::MINI_CART_USED ) ) {
			$loader = Template_Loader::instance();
			$loader->activate( 'minicart' );

			ob_start();
			woocommerce_mini_cart();
			$fragments['div.kcp-mini-cart__content'] = '<div class="kcp-mini-cart__content">' . ob_get_clean() . '</div>';

			$loader->deactivate( 'minicart' );
		}

		return $fragments;
	}

	/**
	 * Adds accessible labelling to the cart item remove links.
	 *
	 * @param string $link          Link markup.
	 * @param string $cart_item_key Cart item key.
	 * @return string
	 */
	public function filter_remove_link( $link, $cart_item_key ): string {
		$link = (string) $link;

		if ( ! $this->is_active() && ! Template_Loader::instance()->is_active( 'minicart' ) ) {
			return $link;
		}

		$cart_item = \WC()->cart ? ( \WC()->cart->get_cart()[ $cart_item_key ] ?? null ) : null;
		$name      = '';

		if ( is_array( $cart_item ) && isset( $cart_item['data'] ) && $cart_item['data'] instanceof \WC_Product ) {
			$name = $cart_item['data']->get_name();
		}

		$label = $name
			/* translators: %s: product name. */
			? sprintf( __( 'Remove %s from your cart', 'kanzoo-commerce-pages' ), $name )
			: __( 'Remove this item from your cart', 'kanzoo-commerce-pages' );

		$replacement = sprintf(
			'<a class="kcp-remove remove" aria-label="%s" ',
			esc_attr( $label )
		);

		return (string) preg_replace( '#<a\s+href#i', rtrim( $replacement ) . ' href', $link, 1 );
	}

	/**
	 * Returns the continue shopping URL.
	 *
	 * @return string
	 */
	public function continue_url(): string {
		$url = (string) Settings::get( 'cart', 'continue_url', '' );

		if ( '' === $url ) {
			$shop = wc_get_page_permalink( 'shop' );
			$url  = is_string( $shop ) ? $shop : home_url( '/' );
		}

		return $url;
	}

	/**
	 * Returns the empty cart button URL.
	 *
	 * @return string
	 */
	public function empty_button_url(): string {
		$url = (string) Settings::get( 'cart', 'empty_button_url', '' );

		if ( '' === $url ) {
			return $this->continue_url();
		}

		return $url;
	}
}
