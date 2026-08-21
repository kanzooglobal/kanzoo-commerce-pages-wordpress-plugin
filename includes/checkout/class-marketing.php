<?php
/**
 * Marketing consent capture.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Checkout;

use Kanzoo\CommercePages\Settings;
use Kanzoo\CommercePages\Template_Loader;

defined( 'ABSPATH' ) || exit;

/**
 * Records the optional marketing opt in against the order.
 *
 * This deliberately integrates with no external service. It captures consent, stores it
 * where a shop owner and any mailing list plugin can read it, and stops there — sending
 * customer data to a third party is a decision for the shop, not for this plugin.
 *
 * The checkbox is never pre-checked and never required.
 */
final class Marketing {

	/**
	 * Request field name.
	 */
	public const FIELD = 'kcp_marketing_optin';

	/**
	 * Order meta key.
	 */
	public const ORDER_META = '_kcp_marketing_optin';

	/**
	 * User meta key.
	 */
	public const USER_META = 'kcp_marketing_optin';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_checkout_create_order', array( $this, 'record' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'render_admin_note' ) );
	}

	/**
	 * Whether the checkbox is being shown.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return Template_Loader::instance()->is_active( 'checkout' ) && Settings::flag( 'checkout', 'show_marketing' );
	}

	/**
	 * Stores the consent on the order, and optionally on the customer account.
	 *
	 * Both outcomes are recorded. "No" is as meaningful as "yes" when a shop later needs to
	 * prove a customer was asked and declined.
	 *
	 * @param \WC_Order           $order Order being created.
	 * @param array<string,mixed> $data  Posted checkout data.
	 * @return void
	 */
	public function record( $order, $data ): void {
		unset( $data );

		if ( ! $order instanceof \WC_Order || ! $this->is_active() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout nonce before this action fires.
		$opted_in = ! empty( $_POST[ self::FIELD ] );

		/**
		 * Filters the captured marketing consent.
		 *
		 * @since 1.3.0
		 *
		 * @param bool      $opted_in Whether the customer opted in.
		 * @param \WC_Order $order    Order being created.
		 */
		$opted_in = (bool) apply_filters( 'kcp_marketing_optin', $opted_in, $order );

		$order->update_meta_data( self::ORDER_META, $opted_in ? 'yes' : 'no' );

		$customer_id = (int) $order->get_customer_id();

		if ( $customer_id > 0 && Settings::flag( 'checkout', 'marketing_save_user' ) ) {
			update_user_meta( $customer_id, self::USER_META, $opted_in ? 'yes' : 'no' );
		}

		/**
		 * Fires once marketing consent has been captured.
		 *
		 * Mailing list integrations belong here rather than inside this plugin.
		 *
		 * @since 1.3.0
		 *
		 * @param bool      $opted_in Whether the customer opted in.
		 * @param \WC_Order $order    Order being created.
		 */
		do_action( 'kcp_marketing_optin_recorded', $opted_in, $order );
	}

	/**
	 * Shows the captured consent on the admin order screen.
	 *
	 * A consent that cannot be read by the shop owner is not consent management.
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	public function render_admin_note( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$stored = $order->get_meta( self::ORDER_META );

		if ( '' === $stored || null === $stored ) {
			return;
		}

		printf(
			'<p class="form-field form-field-wide"><strong>%1$s</strong> %2$s</p>',
			esc_html__( 'Marketing consent:', 'kanzoo-commerce-pages' ),
			'yes' === $stored ? esc_html__( 'Opted in', 'kanzoo-commerce-pages' ) : esc_html__( 'Declined', 'kanzoo-commerce-pages' )
		);
	}
}
