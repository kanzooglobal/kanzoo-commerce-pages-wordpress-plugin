<?php
/**
 * Personal data requests.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

use Kanzoo\CommercePages\Checkout\Marketing;
use Kanzoo\CommercePages\Checkout\Name_Mode;

defined( 'ABSPATH' ) || exit;

/**
 * Makes what the plugin notes about a customer a part of WooCommerce's exports and erasures.
 *
 * WooCommerce runs its eraser for a request, and also for orders that are older than the shop wants
 * to keep. Both ask for the order meta of other plugins with the same filter.
 *
 * @since 1.5.1
 */
final class Privacy {

	/**
	 * Scheduled event that goes through orders that were erased before 1.5.1.
	 */
	public const CLEAN_HOOK = 'kcp_clean_erased_orders';

	/**
	 * Option with the next part of that work. It is there until the work is done.
	 */
	private const CLEAN_OPTION = 'kcp_clean_erased_orders';

	/**
	 * Where WooCommerce itself keeps the full name with the account of a customer who is logged in.
	 */
	private const NAMES_OF_ACCOUNT = array( Name_Mode::BILLING_FIELD, Name_Mode::SHIPPING_FIELD );

	/**
	 * Orders per run.
	 */
	private const BATCH = 50;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_privacy_remove_order_personal_data_meta', array( $this, 'order_meta_to_erase' ) );
		add_filter( 'woocommerce_privacy_export_order_personal_data', array( $this, 'export_order' ), 10, 2 );
		add_filter( 'woocommerce_privacy_export_customer_personal_data', array( $this, 'export_customer' ), 10, 2 );
		add_filter( 'woocommerce_privacy_erase_personal_data_customer', array( $this, 'erase_customer' ), 10, 2 );
		add_action( 'kcp_upgraded', array( $this, 'schedule_cleaning' ) );
		add_action( self::CLEAN_HOOK, array( $this, 'clean_erased_orders' ) );
	}

	/**
	 * Adds the full names to the order meta that WooCommerce makes unreadable.
	 *
	 * @param mixed $meta Meta key => type of data.
	 * @return array<string,string>
	 */
	public function order_meta_to_erase( $meta ): array {
		$meta = is_array( $meta ) ? $meta : array();

		$meta[ Name_Mode::BILLING_META ]  = 'text';
		$meta[ Name_Mode::SHIPPING_META ] = 'text';

		return $meta;
	}

	/**
	 * Adds the full names, the answer about news and the accepted policies to the export of an order.
	 *
	 * @param mixed $data  List of name and value pairs.
	 * @param mixed $order Order.
	 * @return array<int,array<string,string>>
	 */
	public function export_order( $data, $order ): array {
		$data = is_array( $data ) ? $data : array();

		if ( ! $order instanceof \WC_Order ) {
			return $data;
		}

		$rows = array(
			__( 'Full name for billing', 'kanzoo-commerce-pages' ) => $order->get_meta( Name_Mode::BILLING_META ),
			__( 'Full name for delivery', 'kanzoo-commerce-pages' ) => $order->get_meta( Name_Mode::SHIPPING_META ),
			__( 'News by email', 'kanzoo-commerce-pages' ) => $this->answer( $order->get_meta( Marketing::ORDER_META ) ),
		);

		$consent = $order->get_meta( Legal::CONSENT_META );

		if ( is_array( $consent ) && is_string( $consent['accepted_at'] ?? null ) ) {
			$rows[ __( 'Store policies accepted', 'kanzoo-commerce-pages' ) ] = trim( $consent['accepted_at'] . ' ' . implode( ' ', array_filter( (array) ( $consent['policies'] ?? array() ), 'is_string' ) ) );
		}

		return $this->append( $data, $rows );
	}

	/**
	 * Adds the full names and the answer that are noted with the account to the export of a customer.
	 *
	 * @param mixed $data     List of name and value pairs.
	 * @param mixed $customer Customer.
	 * @return array<int,array<string,string>>
	 */
	public function export_customer( $data, $customer ): array {
		$data = is_array( $data ) ? $data : array();

		if ( ! $customer instanceof \WC_Customer ) {
			return $data;
		}

		return $this->append(
			$data,
			array(
				__( 'Full name for billing', 'kanzoo-commerce-pages' )  => get_user_meta( $customer->get_id(), Name_Mode::BILLING_FIELD, true ),
				__( 'Full name for delivery', 'kanzoo-commerce-pages' ) => get_user_meta( $customer->get_id(), Name_Mode::SHIPPING_FIELD, true ),
				__( 'News by email', 'kanzoo-commerce-pages' )          => $this->answer( get_user_meta( $customer->get_id(), Marketing::USER_META, true ) ),
			)
		);
	}

	/**
	 * Removes the full names and the answer that are noted with the account.
	 *
	 * @param mixed $response Result of the eraser so far.
	 * @param mixed $customer Customer.
	 * @return mixed
	 */
	public function erase_customer( $response, $customer ) {
		if ( ! $customer instanceof \WC_Customer || ! is_array( $response ) ) {
			return $response;
		}

		if ( delete_user_meta( $customer->get_id(), Marketing::USER_META ) ) {
			$response['messages'][]    = __( 'Removed the answer about news by email.', 'kanzoo-commerce-pages' );
			$response['items_removed'] = true;
		}

		foreach ( self::NAMES_OF_ACCOUNT as $key ) {
			if ( delete_user_meta( $customer->get_id(), $key ) ) {
				$response['messages'][]    = __( 'Removed the full name from the account.', 'kanzoo-commerce-pages' );
				$response['items_removed'] = true;
			}
		}

		return $response;
	}

	/**
	 * Plans the cleaning of orders that were erased while the full name was left in them.
	 *
	 * @param mixed $from Version before the update.
	 * @return void
	 */
	public function schedule_cleaning( $from = '' ): void {
		if ( is_string( $from ) && '' !== $from && version_compare( $from, '1.5.1', '<' ) ) {
			update_option( self::CLEAN_OPTION, 1, false );
			self::go_on_cleaning();
		}
	}

	/**
	 * Plans the next part of the clean-up, also when the plugin was switched off before the end.
	 *
	 * @return void
	 */
	public static function go_on_cleaning(): void {
		$page = absint( get_option( self::CLEAN_OPTION, 0 ) );

		if ( $page > 0 && ! wp_next_scheduled( self::CLEAN_HOOK, array( $page ) ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CLEAN_HOOK, array( $page ) );
		}
	}

	/**
	 * Takes the full name out of orders that WooCommerce has erased already.
	 *
	 * @param mixed $page Which part of the orders.
	 * @return void
	 */
	public function clean_erased_orders( $page = 1 ): void {
		$page = max( 1, absint( $page ) );

		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}

		// Not with a meta query: without the new order tables WooCommerce leaves it out and returns
		// every order. For the same reason each order is asked again.
		$orders = wc_get_orders(
			array(
				'meta_key'   => '_anonymized', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'type'       => 'shop_order',
				// Also in the trash: an order can come back from there.
				'status'     => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ),
				'limit'      => self::BATCH,
				'paged'      => $page,
				'orderby'    => 'ID',
				'order'      => 'ASC',
			)
		);
		$orders = is_array( $orders ) ? $orders : array();

		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order || 'yes' !== $order->get_meta( '_anonymized' ) ) {
				continue;
			}

			$changed = false;

			foreach ( array( Name_Mode::BILLING_META, Name_Mode::SHIPPING_META ) as $key ) {
				$value = $order->get_meta( $key );
				$blank = wp_privacy_anonymize_data( 'text' );

				if ( is_string( $value ) && '' !== $value && $blank !== $value ) {
					$order->update_meta_data( $key, $blank );
					$changed = true;
				}
			}

			if ( $changed ) {
				$order->save_meta_data();
			}
		}

		if ( count( $orders ) >= self::BATCH ) {
			update_option( self::CLEAN_OPTION, $page + 1, false );
			self::go_on_cleaning();
		} else {
			delete_option( self::CLEAN_OPTION );
		}
	}

	/**
	 * Names a stored answer.
	 *
	 * @param mixed $stored Stored value.
	 * @return string Empty when nobody was asked.
	 */
	private function answer( $stored ): string {
		if ( 'yes' === $stored ) {
			return __( 'Opted in', 'kanzoo-commerce-pages' );
		}

		return 'no' === $stored ? __( 'Declined', 'kanzoo-commerce-pages' ) : '';
	}

	/**
	 * Appends rows that hold something.
	 *
	 * @param array<int,array<string,string>> $data List so far.
	 * @param array<string,mixed>             $rows Name => value.
	 * @return array<int,array<string,string>>
	 */
	private function append( array $data, array $rows ): array {
		foreach ( $rows as $name => $value ) {
			if ( is_string( $value ) && '' !== $value ) {
				$data[] = array(
					'name'  => $name,
					'value' => $value,
				);
			}
		}

		return $data;
	}
}
