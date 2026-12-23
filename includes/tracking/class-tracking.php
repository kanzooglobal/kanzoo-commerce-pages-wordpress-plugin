<?php
/**
 * Order tracking controller.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Tracking;

use Kanzoo\CommercePages\Preview\Real_Page;
use Kanzoo\CommercePages\Preview\Sample;
use Kanzoo\CommercePages\Settings;
use Kanzoo\CommercePages\Template_Loader;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Kanzoo order tracking interface.
 *
 * Lookup and authorisation are delegated to `WC_Shortcode_Order_Tracking`, which pairs
 * the submitted order id with the billing email before any order data is exposed.
 */
final class Tracking {

	/**
	 * Whether the tracking context is active.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return Template_Loader::instance()->is_active( 'tracking' );
	}

	/**
	 * Renders the tracking interface.
	 *
	 * @return string
	 */
	public function render(): string {
		if ( ! function_exists( 'WC' ) ) {
			return '';
		}

		$loader = Template_Loader::instance();
		$loader->activate( 'tracking' );

		ob_start();

		kcp_open_wrapper( 'tracking' );

		/**
		 * Fires before the Kanzoo order tracking markup.
		 *
		 * @since 1.0.0
		 */
		do_action( 'kcp_before_order_tracking' );

		if ( Real_Page::is_showing( 'tracking-result' ) ) {
			Sample::render_tracking_result();
		} else {
			\WC_Shortcode_Order_Tracking::output( array() );
		}

		/**
		 * Fires after the Kanzoo order tracking markup.
		 *
		 * @since 1.0.0
		 */
		do_action( 'kcp_after_order_tracking' );

		kcp_close_wrapper();

		$html = (string) ob_get_clean();

		$loader->deactivate( 'tracking' );

		return $html;
	}

	/**
	 * Builds the timeline for an order.
	 *
	 * Each event is an array with `key`, `label`, `icon`, `state` (done|current|pending)
	 * and an optional `date`.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<int,array<string,mixed>>
	 */
	public function timeline( \WC_Order $order ): array {
		$status = $order->get_status();

		$terminal = array(
			'cancelled' => array(
				'label' => __( 'Cancelled', 'kanzoo-commerce-pages' ),
				'icon'  => 'x',
			),
			'failed'    => array(
				'label' => __( 'Payment failed', 'kanzoo-commerce-pages' ),
				'icon'  => 'alert',
			),
			'refunded'  => array(
				'label' => __( 'Refunded', 'kanzoo-commerce-pages' ),
				'icon'  => 'refund',
			),
		);

		$created  = $order->get_date_created();
		$paid     = $order->get_date_paid();
		$modified = $order->get_date_modified();

		if ( isset( $terminal[ $status ] ) ) {
			$events = array(
				array(
					'key'   => 'placed',
					'label' => __( 'Order placed', 'kanzoo-commerce-pages' ),
					'icon'  => 'bag',
					'state' => 'done',
					'date'  => $created,
				),
				array(
					'key'   => $status,
					'label' => $terminal[ $status ]['label'],
					'icon'  => $terminal[ $status ]['icon'],
					'state' => 'current',
					'date'  => 'refunded' === $status ? $this->refund_date( $order ) : $modified,
				),
			);

			/** This filter is documented below. */
			return (array) apply_filters( 'kcp_order_tracking_timeline_events', $events, $order );
		}

		$steps = array(
			'placed'     => array(
				'label' => __( 'Order placed', 'kanzoo-commerce-pages' ),
				'icon'  => 'bag',
				'date'  => $created,
			),
			'confirmed'  => array(
				'label' => __( 'Payment confirmed', 'kanzoo-commerce-pages' ),
				'icon'  => 'card',
				'date'  => $paid,
			),
			'processing' => array(
				'label' => __( 'Preparing your order', 'kanzoo-commerce-pages' ),
				'icon'  => 'box',
				'date'  => null,
			),
			'shipped'    => array(
				'label' => __( 'On the way', 'kanzoo-commerce-pages' ),
				'icon'  => 'truck',
				'date'  => null,
			),
			'completed'  => array(
				'label' => __( 'Completed', 'kanzoo-commerce-pages' ),
				'icon'  => 'check',
				'date'  => 'completed' === $status ? ( $order->get_date_completed() ?? $modified ) : null,
			),
		);

		$waiting = in_array( $status, array( 'pending', 'on-hold' ), true );
		$current = $status;

		if ( $waiting ) {
			$current = $paid ? 'confirmed' : 'placed';
		} elseif ( ! in_array( $status, array( 'processing', 'completed' ), true ) && has_filter( 'kcp_order_tracking_timeline_events' ) ) {
			// Code of the shop was written for the list as it has always been, and changes it itself.
			$current = 'confirmed';
		} elseif ( ! in_array( $status, array( 'processing', 'completed' ), true ) ) {
			// A status of the shop's own. Its name says more than a guess at the steps before it.
			unset( $steps['processing'], $steps['shipped'] );

			$steps = array_merge(
				array_slice( $steps, 0, 2, true ),
				array(
					$status => array(
						'label' => wc_get_order_status_name( $status ),
						'icon'  => 'box',
						'date'  => null,
					),
				),
				array_slice( $steps, 2, null, true )
			);
		}

		if ( ! $paid && ! $waiting ) {
			// Paid on delivery: the shop goes on with the order and has no money yet.
			$steps['confirmed']['label'] = __( 'Order confirmed', 'kanzoo-commerce-pages' );
			$steps['confirmed']['icon']  = 'check';
		}

		$sequence = array();
		$state    = 'done';

		foreach ( $steps as $key => $step ) {
			if ( $key === $current ) {
				$sequence[] = array_merge( array( 'key' => $key ), $step, array( 'state' => 'current' ) );
				$state      = 'pending';
				continue;
			}

			$sequence[] = array_merge( array( 'key' => (string) $key ), $step, array( 'state' => $state ) );
		}

		/**
		 * Filters the order tracking timeline events.
		 *
		 * Shipment tracking plugins can append their own steps, for example a
		 * "Handed to carrier" event including a tracking number.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int,array<string,mixed>> $sequence Timeline events.
		 * @param \WC_Order                      $order    Order.
		 */
		return (array) apply_filters( 'kcp_order_tracking_timeline_events', $sequence, $order );
	}

	/**
	 * Returns when the money was given back.
	 *
	 * @param \WC_Order $order Order.
	 * @return \WC_DateTime|null
	 */
	private function refund_date( \WC_Order $order ): ?\WC_DateTime {
		$refunds = $order->get_refunds();
		$last    = $refunds ? reset( $refunds ) : null;

		return $last instanceof \WC_Order_Refund ? $last->get_date_created() : $order->get_date_modified();
	}

	/**
	 * Returns shipment tracking rows supplied by third-party plugins.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<int,array<string,string>>
	 */
	public function tracking_details( \WC_Order $order ): array {
		$details = array();

		/**
		 * Filters the shipment tracking rows shown on the tracking page.
		 *
		 * Each row supports `carrier`, `number`, `url` and `date` keys.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int,array<string,string>> $details Tracking rows.
		 * @param \WC_Order                       $order   Order.
		 */
		$details = (array) apply_filters( 'kcp_order_tracking_details', $details, $order );

		$clean = array();
		foreach ( $details as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$clean[] = array(
				'carrier' => isset( $row['carrier'] ) ? sanitize_text_field( (string) $row['carrier'] ) : '',
				'number'  => isset( $row['number'] ) ? sanitize_text_field( (string) $row['number'] ) : '',
				'url'     => isset( $row['url'] ) ? esc_url_raw( (string) $row['url'] ) : '',
				'date'    => isset( $row['date'] ) ? sanitize_text_field( (string) $row['date'] ) : '',
			);
		}

		return $clean;
	}

	/**
	 * Returns the customer facing notes for an order.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<int,\WP_Comment>
	 */
	public function customer_notes( \WC_Order $order ): array {
		if ( ! Settings::flag( 'tracking', 'show_notes' ) ) {
			return array();
		}

		if ( Sample::is_sample( $order ) ) {
			return Sample::notes();
		}

		$notes = wc_get_order_notes(
			array(
				'order_id' => $order->get_id(),
				'type'     => 'customer',
				'orderby'  => 'date_created',
				'order'    => 'DESC',
			)
		);

		return is_array( $notes ) ? $notes : array();
	}

	/**
	 * Whether the visitor may read the note the customer wrote at checkout.
	 *
	 * Somebody who knows the number and the email address of an order need not be the customer, and
	 * notes hold things like the code of a front door. Newer versions of WooCommerce have the same
	 * rule; this makes it true with the older ones as well.
	 *
	 * @since 1.5.0
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	public function shows_customer_note( \WC_Order $order ): bool {
		if ( ! Settings::flag( 'tracking', 'show_customer_note' ) ) {
			return false;
		}

		return Sample::is_sample( $order ) || ( is_user_logged_in() && $order->get_customer_id() === get_current_user_id() );
	}

	/**
	 * Whether the order table has to show the note the customer wrote at checkout.
	 *
	 * The tracking page prints that note in a block of its own, above the table. A template from a
	 * theme or another plugin may have no such block, and then the table is the only place for the
	 * note. So this looks at what the page has printed so far, not at which template is in use.
	 *
	 * @since 1.5.0
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	public function note_belongs_in_table( \WC_Order $order ): bool {
		return $this->shows_customer_note( $order ) && ! str_contains( (string) ob_get_contents(), 'kcp-tracking__customer-note' );
	}

	/**
	 * Returns the CSS modifier for an order status badge.
	 *
	 * @param string $status Order status.
	 * @return string
	 */
	public function status_modifier( string $status ): string {
		$map = array(
			'completed'  => 'success',
			'processing' => 'info',
			'on-hold'    => 'warning',
			'pending'    => 'warning',
			'cancelled'  => 'muted',
			'refunded'   => 'muted',
			'failed'     => 'error',
		);

		return $map[ $status ] ?? 'info';
	}
}
