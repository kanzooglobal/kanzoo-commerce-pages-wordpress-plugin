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
			$callback = array( $this, str_replace( 'kcp_', '', $action ) );

			// The way WooCommerce's own cart requests go: as a visit to the shop, not to its admin.
			// Payment plugins only add their buttons to the totals there.
			add_action( 'wc_ajax_' . $action, $callback );

			// For pages from before 1.5.1 that a cache still serves.
			add_action( 'wp_ajax_' . $action, $callback );
			add_action( 'wp_ajax_nopriv_' . $action, $callback );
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

		$key = isset( $_POST['cart_item_key'] ) && is_scalar( $_POST['cart_item_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cart_item_key'] ) ) : '';

		if ( '' === $key || ! \WC()->cart->get_cart_item( $key ) ) {
			wp_send_json_error( array( 'message' => __( 'That item is no longer in your cart.', 'kanzoo-commerce-pages' ) ), 400 );
		}

		return $key;
	}

	/**
	 * Updates a cart item quantity, by the rules of WooCommerce's own "Update cart".
	 *
	 * @return void
	 */
	public function update_quantity(): void {
		$key   = $this->verify();
		$typed = isset( $_POST['quantity'] ) && is_scalar( $_POST['quantity'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['quantity'] ) ) ) : '';
		$item  = \WC()->cart->get_cart_item( $key );

		// An empty box or a word is not a wish to take the product out of the cart.
		if ( ! is_numeric( $typed ) || (float) $typed < 0 ) {
			wc_add_notice( __( 'Please enter a quantity as a number.', 'kanzoo-commerce-pages' ), 'error' );
			$this->send_cart_response();
		}

		$quantity = apply_filters( 'woocommerce_stock_amount_cart_item', wc_stock_amount( $typed ), $key );

		if ( (float) $quantity !== (float) $item['quantity'] && $this->may_have( $key, $item, $quantity ) ) {
			\WC()->cart->set_quantity( $key, $quantity, true );
		}

		$this->check_cart();
		$this->send_cart_response();
	}

	/**
	 * Whether the customer may have this many of a product. Says why when not.
	 *
	 * @param string              $key      Cart item key.
	 * @param array<string,mixed> $item     Cart item.
	 * @param int|float           $quantity Wanted quantity.
	 * @return bool
	 */
	private function may_have( string $key, array $item, $quantity ): bool {
		// Plugins with rules of their own, such as a minimum or a pack size, add their own message.
		if ( ! apply_filters( 'woocommerce_update_cart_validation', true, $key, $item, $quantity ) ) {
			return false;
		}

		$product = $item['data'] ?? null;

		if ( ! $product instanceof \WC_Product || $quantity <= 0 ) {
			return true;
		}

		if ( $product->is_sold_individually() && $quantity > 1 ) {
			/* translators: %s: product name. */
			wc_add_notice( sprintf( __( 'You can only have one %s in your cart.', 'kanzoo-commerce-pages' ), $product->get_name() ), 'error' );
			return false;
		}

		if ( ! $product->has_enough_stock( $quantity ) ) {
			/* translators: %s: product name. */
			wc_add_notice( sprintf( __( 'There is not enough stock of %s to cover that quantity.', 'kanzoo-commerce-pages' ), $product->get_name() ), 'error' );
			return false;
		}

		return true;
	}

	/**
	 * Calculates the cart and looks through it, as WooCommerce does before it shows the cart page.
	 *
	 * This is what takes out a coupon that no longer counts and says so.
	 *
	 * @return void
	 */
	private function check_cart(): void {
		\WC()->cart->calculate_totals();

		if ( \WC()->cart->is_empty() ) {
			return;
		}

		$coupons = \WC()->cart->get_applied_coupons();

		do_action( 'woocommerce_check_cart_items' );

		if ( \WC()->cart->get_applied_coupons() !== $coupons ) {
			\WC()->cart->calculate_totals();
		}
	}

	/**
	 * Removes a cart item.
	 *
	 * @return void
	 */
	public function remove_item(): void {
		$key = $this->verify();

		\WC()->cart->remove_cart_item( $key );

		wc_add_notice( __( 'Item removed.', 'kanzoo-commerce-pages' ), 'success' );

		$this->check_cart();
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
	 * Sends the cart as it is now back to the browser.
	 *
	 * @return void
	 */
	private function send_cart_response(): void {
		$loader = Template_Loader::instance();
		$loader->activate( 'cart' );

		ob_start();
		\woocommerce_cart_totals();
		$totals = (string) ob_get_clean();

		$items   = $this->rows();
		$empty   = \WC()->cart->is_empty();
		$notices = '';

		// An emptied cart is loaded again as a page. The messages wait for it.
		if ( ! $empty ) {
			ob_start();
			wc_print_notices();
			$notices = (string) ob_get_clean();
		}

		$loader->deactivate( 'cart' );

		wp_send_json_success(
			array(
				// The whole box, as the template prints it, also when the template is the theme's.
				'fragments' => array( '.kcp-cart .cart_totals' => trim( $totals ) ),
				'items'     => $items,
				'notices'   => trim( $notices ),
				'count'     => \WC()->cart->get_cart_contents_count(),
				'subtotal'  => \WC()->cart->get_cart_subtotal(),
				'isEmpty'   => $empty,
			)
		);
	}

	/**
	 * Returns what a change can alter in the rows of the cart: one change may give every product
	 * another price, for example with a quantity discount.
	 *
	 * @return array<string,array<string,mixed>> Quantity, price and subtotal by cart item key.
	 */
	private function rows(): array {
		$rows = array();

		foreach ( \WC()->cart->get_cart() as $key => $item ) {
			$product = apply_filters( 'woocommerce_cart_item_product', $item['data'], $item, $key );

			// The same products as in templates/cart/cart.php.
			if ( ! $product instanceof \WC_Product || ! $product->exists() || $item['quantity'] <= 0 || ! apply_filters( 'woocommerce_cart_item_visible', true, $item, $key ) ) {
				continue;
			}

			$rows[ $key ] = array(
				'quantity' => $item['quantity'],
				'price'    => wp_kses_post( apply_filters( 'woocommerce_cart_item_price', \WC()->cart->get_product_price( $product ), $item, $key ) ),
				'subtotal' => wp_kses_post( apply_filters( 'woocommerce_cart_item_subtotal', \WC()->cart->get_product_subtotal( $product, $item['quantity'] ), $item, $key ) ),
			);
		}

		return $rows;
	}
}
