<?php
/**
 * Sample cart, customer and order for the real page preview.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Preview;

defined( 'ABSPATH' ) || exit;

/**
 * Builds believable content without saving anything.
 */
final class Sample {

	/**
	 * Id of the sample order.
	 *
	 * It has to be a number no real order can have. With 0, WooCommerce lists the notes of
	 * every order in the shop; with a small number it would load a real order's data.
	 */
	private const ORDER_ID = PHP_INT_MAX;

	/**
	 * Products chosen for this request, with their quantity.
	 *
	 * @var array<int,array{product:\WC_Product,quantity:int}>|null
	 */
	private static ?array $lines = null;

	/**
	 * Replaces the customer of this request with a visitor from the shop's own area.
	 *
	 * The location is filled in so that delivery options and taxes can be worked out. The
	 * name, street and email stay empty, as they are for a new customer.
	 *
	 * @return void
	 */
	public static function load_customer(): void {
		$countries = \WC()->countries;
		$country   = (string) $countries->get_base_country();
		$state     = (string) $countries->get_base_state();
		$postcode  = (string) $countries->get_base_postcode();
		$city      = (string) $countries->get_base_city();
		$allowed   = array_intersect_key( (array) $countries->get_allowed_countries(), (array) $countries->get_shipping_countries() );
		$allowed   = $allowed ? $allowed : (array) $countries->get_allowed_countries();

		if ( $allowed && ! isset( $allowed[ $country ] ) ) {
			$country  = (string) array_key_first( $allowed );
			$state    = '';
			$postcode = '';
			$city     = '';
		}

		$customer = new \WC_Customer( 0, true );
		$customer->set_billing_location( $country, $state, $postcode, $city );
		$customer->set_shipping_location( $country, $state, $postcode, $city );
		$customer->set_calculated_shipping( true );

		// WooCommerce fills in the email of the signed-in user, which here is the shop owner.
		$customer->set_billing_email( '' );

		\WC()->customer = $customer;
	}

	/**
	 * Puts the sample products in the cart of this request.
	 *
	 * The usual way in, `WC_Cart::add_to_cart()`, fires `woocommerce_add_to_cart`, which
	 * advertising and email plugins report to their services as a real event. Real products
	 * are therefore loaded the way WooCommerce loads a returning customer's cart.
	 *
	 * @return void
	 */
	public static function fill_cart(): void {
		$cart  = \WC()->cart;
		$items = array();
		$real  = true;

		foreach ( self::lines() as $index => $line ) {
			$product   = $line['product'];
			$real      = $real && $product->get_id() > 0;
			$variation = $product instanceof \WC_Product_Variation;
			$options   = $variation ? $product->get_variation_attributes() : array();
			$id        = $variation ? $product->get_parent_id() : $product->get_id();
			$key       = $real ? $cart->generate_cart_id( $id, $variation ? $product->get_id() : 0, $options ) : md5( 'kcp-preview-' . $index );

			$items[ $key ] = array(
				'key'          => $key,
				'product_id'   => $id,
				'variation_id' => $variation ? $product->get_id() : 0,
				'variation'    => $options,
				'quantity'     => $line['quantity'],
				'data_hash'    => wc_get_cart_item_data_hash( $product ),
			);

			if ( ! $real ) {
				$items[ $key ]['data'] = $product;
			}
		}

		if ( $real ) {
			\WC()->session->set( 'cart', $items );
			\WC()->session->set( 'cart_totals', null );
			$cart->get_cart_from_session();
		} else {
			$cart->set_cart_contents( $items );
		}

		$cart->calculate_totals();
	}

	/**
	 * Builds an order that is never saved.
	 *
	 * @return \WC_Order
	 */
	public static function order(): \WC_Order {
		$order = new \WC_Order();
		$order->set_defaults();

		$now   = time();
		$total = 0.0;

		$order->set_currency( get_woocommerce_currency() );
		$order->set_date_created( $now - 2 * DAY_IN_SECONDS );
		$order->set_date_paid( $now - 2 * DAY_IN_SECONDS + 5 * MINUTE_IN_SECONDS );
		$order->set_date_modified( $now - DAY_IN_SECONDS );
		$order->set_status( 'processing' );
		$order->set_customer_id( get_current_user_id() );
		$order->set_customer_note( __( 'Please leave the parcel with a neighbour if I am not home.', 'kanzoo-commerce-pages' ) );
		$order->set_payment_method_title( __( 'Cash on delivery', 'kanzoo-commerce-pages' ) );

		$countries = \WC()->countries;
		$address   = array(
			'first_name' => __( 'Sample', 'kanzoo-commerce-pages' ),
			'last_name'  => __( 'Customer', 'kanzoo-commerce-pages' ),
			'address_1'  => __( '12 Example Street', 'kanzoo-commerce-pages' ),
			'city'       => (string) $countries->get_base_city(),
			'state'      => (string) $countries->get_base_state(),
			'postcode'   => (string) $countries->get_base_postcode(),
			'country'    => (string) $countries->get_base_country(),
		);

		$order->set_address( $address + array( 'email' => 'customer@example.com' ), 'billing' );
		$order->set_address( $address, 'shipping' );

		// Not earlier: set_address() writes post meta for any order that has an id.
		$order->set_id( self::ORDER_ID );

		foreach ( self::lines() as $line ) {
			$product = $line['product'];
			$price   = (float) wc_get_price_to_display( $product, array( 'qty' => $line['quantity'] ) );
			$item    = new \WC_Order_Item_Product();

			if ( $product->get_id() > 0 ) {
				$item->set_product( $product );
			} else {
				$item->set_name( $product->get_name() );
			}

			$item->set_quantity( $line['quantity'] );
			$item->set_subtotal( (string) $price );
			$item->set_total( (string) $price );
			$order->add_item( $item );

			$total += $price;
		}

		$delivery = new \WC_Order_Item_Shipping();
		$delivery->set_method_title( __( 'Standard delivery', 'kanzoo-commerce-pages' ) );
		$delivery->set_total( '0' );
		$order->add_item( $delivery );
		$order->set_total( (string) $total );

		add_filter( 'woocommerce_order_number', array( self::class, 'order_number' ), PHP_INT_MAX, 2 );

		return $order;
	}

	/**
	 * Whether an order is the sample one.
	 *
	 * @param mixed $order Order.
	 * @return bool
	 */
	public static function is_sample( $order ): bool {
		return $order instanceof \WC_Order && self::ORDER_ID === $order->get_id();
	}

	/**
	 * Gives the sample order a normal looking number.
	 *
	 * @param string    $number Order number.
	 * @param \WC_Order $order  Order.
	 * @return string
	 */
	public static function order_number( $number, $order = null ) {
		return self::is_sample( $order ) ? '1042' : $number;
	}

	/**
	 * Prints the tracking result for the sample order.
	 *
	 * `woocommerce_view_order` hands over an order id, and WooCommerce then loads that order
	 * from the database. The sample order is not there, so its details are printed from the
	 * object instead.
	 *
	 * @return void
	 */
	public static function render_tracking_result(): void {
		$order   = self::order();
		$details = static function () use ( $order ): void {
			wc_get_template(
				'order/order-details.php',
				array(
					'order_id'       => $order->get_id(),
					'order'          => $order,
					'show_downloads' => false,
				)
			);
		};

		$stock = has_action( 'woocommerce_view_order', 'woocommerce_order_details_table' );

		if ( false !== $stock ) {
			remove_action( 'woocommerce_view_order', 'woocommerce_order_details_table', $stock );
		}

		add_action( 'woocommerce_view_order', $details );
		wc_get_template( 'order/tracking.php', array( 'order' => $order ) );
		remove_action( 'woocommerce_view_order', $details );

		if ( false !== $stock ) {
			add_action( 'woocommerce_view_order', 'woocommerce_order_details_table', $stock );
		}
	}

	/**
	 * Returns a sample message from the shop, in the shape wc_get_order_notes() uses.
	 *
	 * @return array<int,object>
	 */
	public static function notes(): array {
		return array(
			(object) array(
				'id'            => 0,
				'date_created'  => new \WC_DateTime( '@' . ( time() - DAY_IN_SECONDS ) ),
				'content'       => __( 'Your order is packed and will be handed to the courier tomorrow.', 'kanzoo-commerce-pages' ),
				'customer_note' => true,
				'added_by'      => '',
			),
		);
	}

	/**
	 * Returns the products to show.
	 *
	 * @return array<int,array{product:\WC_Product,quantity:int}>
	 */
	private static function lines(): array {
		if ( null !== self::$lines ) {
			return self::$lines;
		}

		/**
		 * Filters the products shown in the preview.
		 *
		 * Return product or variation ids to choose them yourself. With an empty list the
		 * newest products that can be bought are used.
		 *
		 * @since 1.4.0
		 *
		 * @param array<int,int> $ids Product ids.
		 */
		$ids      = array_filter( array_map( 'absint', (array) apply_filters( 'kcp_preview_products', array() ) ) );
		$products = array_filter( array_map( 'wc_get_product', $ids ) );

		if ( ! $products ) {
			$products = wc_get_products(
				array(
					'status'       => 'publish',
					'type'         => array( 'simple', 'variable' ),
					'stock_status' => 'instock',
					'visibility'   => 'visible',
					'limit'        => 12,
					'orderby'      => 'date',
					'order'        => 'DESC',
				)
			);
		}

		$usable = array_values( array_filter( array_map( array( self::class, 'buyable' ), $products ) ) );

		// Products that are delivered and have a picture show the most of the design.
		usort( $usable, static fn( $a, $b ): int => self::score( $b ) <=> self::score( $a ) );

		$usable = array_slice( $usable, 0, 2 );

		if ( ! $usable ) {
			$usable = array(
				self::unsaved_product( __( 'Sample hooded sweatshirt', 'kanzoo-commerce-pages' ), '49' ),
				self::unsaved_product( __( 'Sample canvas tote', 'kanzoo-commerce-pages' ), '24' ),
			);
		}

		self::$lines = array();

		foreach ( $usable as $index => $product ) {
			$two = 1 === $index && ! $product->is_sold_individually() && $product->has_enough_stock( 2 );

			self::$lines[] = array(
				'product'  => $product,
				'quantity' => $two ? 2 : 1,
			);
		}

		return self::$lines;
	}

	/**
	 * Returns the product, or a variation of it, when a customer could buy it as it is.
	 *
	 * @param mixed $product Product.
	 * @return \WC_Product|null
	 */
	private static function buyable( mixed $product ): ?\WC_Product {
		if ( ! $product instanceof \WC_Product ) {
			return null;
		}

		if ( $product->is_type( 'variable' ) ) {
			foreach ( array_slice( $product->get_children(), 0, 10 ) as $id ) {
				$variation = self::buyable( wc_get_product( $id ) );

				if ( null !== $variation ) {
					return $variation;
				}
			}

			return null;
		}

		// An empty attribute means "any": the customer still has to choose.
		if ( $product instanceof \WC_Product_Variation && in_array( '', $product->get_variation_attributes(), true ) ) {
			return null;
		}

		$ok = $product->is_type( array( 'simple', 'variation' ) )
			&& 'publish' === $product->get_status()
			&& '' === (string) $product->get_post_password()
			&& $product->is_purchasable()
			&& $product->is_in_stock()
			&& $product->has_enough_stock( 1 );

		return $ok ? $product : null;
	}

	/**
	 * Ranks a product by how much of the page it brings to life.
	 *
	 * @param \WC_Product $product Product.
	 * @return int
	 */
	private static function score( \WC_Product $product ): int {
		return ( $product->needs_shipping() ? 4 : 0 ) + ( $product->get_image_id() ? 2 : 0 ) + ( (float) $product->get_price() > 0 ? 1 : 0 );
	}

	/**
	 * Builds a product that exists only in memory.
	 *
	 * @param string $name  Name.
	 * @param string $price Price.
	 * @return \WC_Product
	 */
	private static function unsaved_product( string $name, string $price ): \WC_Product {
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_regular_price( $price );
		$product->set_price( $price );
		$product->set_stock_status( 'instock' );

		// Hidden from the catalogue, so templates print the name without a link.
		$product->set_catalog_visibility( 'hidden' );

		return $product;
	}
}
