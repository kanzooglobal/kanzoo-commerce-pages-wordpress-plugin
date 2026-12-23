<?php
/**
 * My Account controller.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Account;

use Kanzoo\CommercePages\Settings;
use Kanzoo\CommercePages\Template_Loader;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Kanzoo My Account interface.
 *
 * All business logic — authentication, endpoints, address forms, downloads, payment
 * methods — is handled by WooCommerce. Custom endpoints registered by third parties
 * appear automatically because the navigation is built from
 * `wc_get_account_menu_items()`.
 */
final class Account {

	/**
	 * Registers persistent hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_account_menu_items', array( $this, 'filter_menu_labels' ), 20 );
	}

	/**
	 * Whether the account context is active.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return Template_Loader::instance()->is_active( 'account' );
	}

	/**
	 * Renders the account interface.
	 *
	 * @return string
	 */
	public function render(): string {
		if ( ! function_exists( 'WC' ) ) {
			return '';
		}

		$loader = Template_Loader::instance();
		$loader->activate( 'account' );

		ob_start();

		kcp_open_wrapper( 'account' );

		/**
		 * Fires before the Kanzoo account markup.
		 *
		 * @since 1.0.0
		 */
		do_action( 'kcp_before_account' );

		\WC_Shortcode_My_Account::output( array() );

		/**
		 * Fires after the Kanzoo account markup.
		 *
		 * @since 1.0.0
		 */
		do_action( 'kcp_after_account' );

		kcp_close_wrapper();

		$html = (string) ob_get_clean();

		$loader->deactivate( 'account' );

		return $html;
	}

	/**
	 * Applies administrator supplied navigation labels.
	 *
	 * @param array<string,string> $items Menu items.
	 * @return array<string,string>
	 */
	public function filter_menu_labels( $items ): array {
		$items = is_array( $items ) ? $items : array();

		if ( ! $this->is_active() ) {
			return $items;
		}

		$labels = Settings::get( 'account', 'nav_labels', array() );
		$labels = is_array( $labels ) ? $labels : array();

		foreach ( $items as $endpoint => $label ) {
			$key = sanitize_key( (string) $endpoint );
			if ( ! empty( $labels[ $key ] ) ) {
				$items[ $endpoint ] = (string) $labels[ $key ];
			}
		}

		return $items;
	}

	/**
	 * Returns the icon name for an account endpoint.
	 *
	 * @param string $endpoint Endpoint key.
	 * @return string
	 */
	public function endpoint_icon( string $endpoint ): string {
		$icons = array(
			'dashboard'         => 'sparkle',
			'orders'            => 'bag',
			'downloads'         => 'download',
			'edit-address'      => 'pin',
			'payment-methods'   => 'card',
			'edit-account'      => 'user',
			'customer-logout'   => 'logout',
			'subscriptions'     => 'refund',
			'view-order'        => 'box',
		);

		/**
		 * Filters the icon used for an account navigation item.
		 *
		 * @since 1.0.0
		 *
		 * @param string $icon     Icon name understood by kcp_icon().
		 * @param string $endpoint Endpoint key.
		 */
		return (string) apply_filters( 'kcp_account_endpoint_icon', $icons[ $endpoint ] ?? 'gear', $endpoint );
	}

	/**
	 * Returns the customer greeting.
	 *
	 * @return string
	 */
	public function greeting(): string {
		$user     = wp_get_current_user();
		$template = Settings::text( 'account', 'greeting_text' );
		$template = '' !== $template ? $template : __( 'Hello, %1$s', 'kanzoo-commerce-pages' );

		$name = $user->display_name ? $user->display_name : $user->user_login;

		return self::fill_greeting( $template, (string) $name );
	}

	/**
	 * Puts the customer's name into the greeting.
	 *
	 * The shop owner writes this text, so it is never used as a format: sprintf() stops the whole
	 * page at a text such as "100%", and eats the letters after the sign in "50% off".
	 *
	 * @since 1.5.0
	 *
	 * @param string $template Greeting with %1$s, %s or {name} in the place of the name.
	 * @param string $name     Name of the customer.
	 * @return string Plain text, to be escaped where it is printed.
	 */
	public static function fill_greeting( string $template, string $name ): string {
		// All at once, so that a name that looks like a placeholder is left alone.
		return strtr(
			$template,
			array(
				'%1$s'   => $name,
				'%s'     => $name,
				'{name}' => $name,
				'%%'     => '%',
			)
		);
	}

	/**
	 * Returns recent orders for the dashboard cards.
	 *
	 * Uses `wc_get_orders()` so it works with both post storage and HPOS.
	 *
	 * @param int $limit Number of orders.
	 * @return array<int,\WC_Order>
	 */
	public function recent_orders( int $limit ): array {
		if ( $limit < 1 || ! is_user_logged_in() ) {
			return array();
		}

		$orders = wc_get_orders(
			array(
				'customer_id' => get_current_user_id(),
				'limit'       => $limit,
				'orderby'     => 'date',
				'order'       => 'DESC',
				'status'      => array_keys( wc_get_order_statuses() ),
			)
		);

		return is_array( $orders ) ? array_filter( $orders, static fn( $order ) => $order instanceof \WC_Order ) : array();
	}

	/**
	 * Counts a customer's orders.
	 *
	 * @return int
	 */
	public function order_count(): int {
		if ( ! is_user_logged_in() ) {
			return 0;
		}

		$count = wc_get_customer_order_count( get_current_user_id() );

		return is_numeric( $count ) ? (int) $count : 0;
	}

	/**
	 * Counts the downloads available to the customer.
	 *
	 * @return int
	 */
	public function download_count(): int {
		if ( ! is_user_logged_in() ) {
			return 0;
		}

		$downloads = wc_get_customer_available_downloads( get_current_user_id() );

		return is_array( $downloads ) ? count( $downloads ) : 0;
	}

	/**
	 * Returns a CSS modifier for an order status.
	 *
	 * @param string $status Order status without the wc- prefix.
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
