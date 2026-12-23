<?php
/**
 * Frontend AJAX endpoints.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the small set of AJAX endpoints the Kanzoo cart needs.
 *
 * Checkout AJAX is intentionally left to WooCommerce: quantity and removal are the only
 * operations that benefit from a dedicated endpoint here.
 */
final class Ajax {

	/**
	 * Registers the endpoints for both logged in and logged out visitors.
	 *
	 * @return void
	 */
	public function register(): void {
		foreach ( array( 'kcp_update_quantity', 'kcp_remove_item', 'kcp_cart_fragments' ) as $action ) {
			add_action( 'wp_ajax_' . $action, array( $this, str_replace( 'kcp_', '', $action ) ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( $this, str_replace( 'kcp_', '', $action ) ) );
		}
	}

	/**
	 * Verifies the request and returns the sanitised cart item key.
	 *
	 * @return string
	 */
	private function verify(): string {
		check_ajax_referer( 'kcp_frontend', 'nonce' );

		if ( ! function_exists( 'WC' ) || ! \WC()->cart ) {
			wp_send_json_error( array( 'message' => __( 'The cart is not available right now.', 'kanzoo-commerce-pages' ) ), 400 );
		}

		// As in WooCommerce's own cart requests. Without it `is_cart()` says no here, and the totals
		// come back without the shipping calculator.
		wc_maybe_define_constant( 'WOOCOMMERCE_CART', true );

		$key = isset( $_POST['cart_item_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cart_item_key'] ) ) : '';

		if ( '' === $key || ! \WC()->cart->get_cart_item( $key ) ) {
			wp_send_json_error( array( 'message' => __( 'That item is no longer in your cart.', 'kanzoo-commerce-pages' ) ), 400 );
		}

		return $key;
	}

	/**
	 * Updates a cart item quantity.
	 *
	 * @return void
	 */
	public function update_quantity(): void {
		$key = $this->verify();

		$quantity = isset( $_POST['quantity'] ) ? wc_stock_amount( wp_unslash( (string) $_POST['quantity'] ) ) : 0;
		$quantity = max( 0, (float) $quantity );

		$item    = \WC()->cart->get_cart_item( $key );
		$product = $item['data'] ?? null;

		if ( $product instanceof \WC_Product ) {
			if ( $product->is_sold_individually() && $quantity > 1 ) {
				$quantity = 1;
			}

			if ( $quantity > 0 && ! $product->has_enough_stock( $quantity ) ) {
				$message = sprintf(
					/* translators: %s: product name. */
					__( 'There is not enough stock of %s to cover that quantity.', 'kanzoo-commerce-pages' ),
					$product->get_name()
				);

				// The script loads the page again, with the quantity as it was. This says why.
				wc_add_notice( $message, 'error' );
				wp_send_json_error( array( 'message' => $message ), 400 );
			}
		}

		\WC()->cart->set_quantity( $key, $quantity, true );
		\WC()->cart->calculate_totals();

		$this->send_cart_response( $key );
	}

	/**
	 * Removes a cart item.
	 *
	 * @return void
	 */
	public function remove_item(): void {
		$key = $this->verify();

		\WC()->cart->remove_cart_item( $key );
		\WC()->cart->calculate_totals();

		wc_add_notice( __( 'Item removed.', 'kanzoo-commerce-pages' ), 'success' );

		$this->send_cart_response();
	}

	/**
	 * Returns the current cart fragments.
	 *
	 * @return void
	 */
	public function cart_fragments(): void {
		check_ajax_referer( 'kcp_frontend', 'nonce' );

		if ( ! function_exists( 'WC' ) || ! \WC()->cart ) {
			wp_send_json_error( array( 'message' => __( 'The cart is not available right now.', 'kanzoo-commerce-pages' ) ), 400 );
		}

		// See verify().
		wc_maybe_define_constant( 'WOOCOMMERCE_CART', true );

		\WC()->cart->calculate_totals();

		$this->send_cart_response();
	}

	/**
	 * Sends the rendered cart fragments back to the browser.
	 *
	 * @param string $item_key Optional cart item whose line subtotal changed.
	 * @return void
	 */
	private function send_cart_response( string $item_key = '' ): void {
		$loader = Template_Loader::instance();
		$loader->activate( 'cart' );

		ob_start();
		\woocommerce_cart_totals();
		$totals = (string) ob_get_clean();

		ob_start();
		wc_print_notices();
		$notices = (string) ob_get_clean();

		$loader->deactivate( 'cart' );

		$item = array();
		if ( '' !== $item_key ) {
			$cart_item = \WC()->cart->get_cart_item( $item_key );

			if ( is_array( $cart_item ) && isset( $cart_item['data'] ) && $cart_item['data'] instanceof \WC_Product ) {
				$item = array(
					'key'      => $item_key,
					'quantity' => (float) $cart_item['quantity'],
					'subtotal' => apply_filters(
						'woocommerce_cart_item_subtotal',
						\WC()->cart->get_product_subtotal( $cart_item['data'], $cart_item['quantity'] ),
						$cart_item,
						$item_key
					),
				);
			}
		}

		wp_send_json_success(
			array(
				// The whole box, as the template prints it, also when the template is the theme's.
				'fragments' => array( '.kcp-cart .cart_totals' => trim( $totals ) ),
				'item'      => $item,
				'notices'   => $notices,
				'count'     => \WC()->cart->get_cart_contents_count(),
				'subtotal'  => \WC()->cart->get_cart_subtotal(),
				'isEmpty'   => \WC()->cart->is_empty(),
			)
		);
	}
}
