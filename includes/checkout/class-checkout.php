<?php
/**
 * Checkout controller.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Checkout;

use Kanzoo\CommercePages\Assets;
use Kanzoo\CommercePages\Settings;
use Kanzoo\CommercePages\Template_Loader;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Kanzoo checkout on top of the real WooCommerce checkout.
 *
 * Order creation, validation, gateways, sessions and nonces are all handled by
 * WooCommerce. This class only rearranges presentation and adds the design layer.
 */
final class Checkout {

	/**
	 * Whether the default WooCommerce callbacks are currently detached.
	 */
	private bool $hooks_prepared = false;

	/**
	 * Tracks whether the billing form hooks have already been fired this request.
	 */
	private bool $billing_hooks_fired = false;

	/**
	 * Registers the persistent filters.
	 *
	 * Every callback bails out unless the Kanzoo checkout context is active, so nothing
	 * changes for other pages, other plugins or the REST API.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( $this, 'filter_checkout_fields' ), 20 );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'mirror_billing_from_delivery' ), 20 );
		add_filter( 'woocommerce_ship_to_different_address_checked', array( $this, 'force_ship_to_different_address' ) );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_review_fragments' ) );
		add_filter( 'woocommerce_checkout_show_terms', array( $this, 'show_terms' ) );
		add_filter( 'woocommerce_order_button_text', array( $this, 'filter_order_button_text' ), 20 );
	}

	/**
	 * Applies the configured place order button text.
	 *
	 * @param string $text Current text.
	 * @return string
	 */
	public function filter_order_button_text( $text ): string {
		return $this->is_active() ? $this->button_text() : (string) $text;
	}

	/**
	 * Returns a short summary of the chosen shipping method for the order summary.
	 *
	 * @return string Escaped HTML.
	 */
	public function chosen_shipping_summary(): string {
		if ( ! \WC()->cart || ! \WC()->cart->needs_shipping() ) {
			return '';
		}

		$packages = \WC()->shipping() ? \WC()->shipping()->get_packages() : array();
		$chosen   = \WC()->session ? (array) \WC()->session->get( 'chosen_shipping_methods', array() ) : array();
		$labels   = array();

		foreach ( $packages as $index => $package ) {
			$rate_id = $chosen[ $index ] ?? '';
			$rate    = $rate_id && isset( $package['rates'][ $rate_id ] ) ? $package['rates'][ $rate_id ] : null;

			if ( $rate instanceof \WC_Shipping_Rate ) {
				$labels[] = esc_html( $rate->get_label() );
			}
		}

		if ( ! $labels ) {
			return esc_html__( 'Enter your address to see available options', 'kanzoo-commerce-pages' );
		}

		return implode( ', ', $labels );
	}

	/**
	 * Whether the Kanzoo checkout is currently rendering.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return Template_Loader::instance()->is_active( 'checkout' );
	}

	/**
	 * Renders the checkout.
	 *
	 * @return string
	 */
	public function render(): string {
		if ( ! function_exists( 'WC' ) || ! \WC()->cart ) {
			return '';
		}

		$loader = Template_Loader::instance();
		$loader->activate( 'checkout' );
		$this->prepare_hooks();

		ob_start();

		printf( '<div class="%s">', esc_attr( kcp_wrapper_classes( 'checkout' ) ) );

		/**
		 * Fires before the Kanzoo checkout markup.
		 *
		 * @since 1.0.0
		 */
		do_action( 'kcp_before_checkout' );

		if ( $this->is_empty_cart_view() ) {
			kcp_get_template( 'checkout/empty-cart' );
		} else {
			echo '<div class="kcp-checkout__inner">';
			\WC_Shortcode_Checkout::output( array() );
			echo '</div>';
		}

		/**
		 * Fires after the Kanzoo checkout markup.
		 *
		 * @since 1.0.0
		 */
		do_action( 'kcp_after_checkout' );

		echo '</div>';

		$html = (string) ob_get_clean();

		$this->restore_hooks();
		$loader->deactivate( 'checkout' );

		return $html;
	}

	/**
	 * Whether the empty cart state should be shown instead of the form.
	 *
	 * @return bool
	 */
	private function is_empty_cart_view(): bool {
		if ( function_exists( 'is_wc_endpoint_url' ) && ( is_wc_endpoint_url( 'order-pay' ) || is_wc_endpoint_url( 'order-received' ) ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only endpoint detection.
		if ( isset( $_GET['key'] ) || isset( $_GET['order_pay'] ) || isset( $_GET['order-pay'] ) ) {
			return false;
		}

		return \WC()->cart->is_empty();
	}

	/**
	 * Detaches the WooCommerce callbacks that Kanzoo replaces, and attaches its own.
	 *
	 * The actions themselves keep firing, so third-party callbacks are untouched — only
	 * the stock presentation callbacks are swapped for the Kanzoo equivalents.
	 *
	 * @return void
	 */
	private function prepare_hooks(): void {
		if ( $this->hooks_prepared ) {
			return;
		}

		$checkout = \WC()->checkout();

		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 );
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
		remove_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );
		remove_action( 'woocommerce_checkout_billing', array( $checkout, 'checkout_form_billing' ), 10 );
		remove_action( 'woocommerce_checkout_shipping', array( $checkout, 'checkout_form_shipping' ), 10 );

		add_action( 'woocommerce_checkout_billing', array( $this, 'render_billing_section' ), 10 );
		add_action( 'woocommerce_checkout_shipping', array( $this, 'render_delivery_section' ), 10 );

		$this->hooks_prepared      = true;
		$this->billing_hooks_fired = false;
	}

	/**
	 * Restores the WooCommerce callbacks.
	 *
	 * @return void
	 */
	private function restore_hooks(): void {
		if ( ! $this->hooks_prepared ) {
			return;
		}

		$checkout = \WC()->checkout();

		remove_action( 'woocommerce_checkout_billing', array( $this, 'render_billing_section' ), 10 );
		remove_action( 'woocommerce_checkout_shipping', array( $this, 'render_delivery_section' ), 10 );

		add_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 );
		add_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
		add_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );
		add_action( 'woocommerce_checkout_billing', array( $checkout, 'checkout_form_billing' ), 10 );
		add_action( 'woocommerce_checkout_shipping', array( $checkout, 'checkout_form_shipping' ), 10 );

		$this->hooks_prepared = false;
	}

	/**
	 * Whether the delivery section collects the shipping address.
	 *
	 * @return bool
	 */
	public function delivery_uses_shipping(): bool {
		return (bool) \WC()->cart && \WC()->cart->needs_shipping_address();
	}

	/**
	 * Field keys rendered inside the contact section.
	 *
	 * @return array<int,string>
	 */
	public function contact_field_keys(): array {
		/**
		 * Filters the billing field keys rendered inside the contact section.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int,string> $keys Field keys.
		 */
		return (array) apply_filters( 'kcp_checkout_contact_fields', array( 'billing_email' ) );
	}

	/**
	 * Billing field keys that are rendered inside the delivery section instead.
	 *
	 * Phone is a contact detail in this layout, so it is moved next to the address when
	 * the shipping fieldset does not provide one of its own.
	 *
	 * @param \WC_Checkout $checkout Checkout instance.
	 * @return array<int,string>
	 */
	public function delivery_extra_billing_keys( \WC_Checkout $checkout ): array {
		$keys = array();

		if ( $this->delivery_uses_shipping() ) {
			$shipping = (array) $checkout->get_checkout_fields( 'shipping' );
			$billing  = (array) $checkout->get_checkout_fields( 'billing' );

			if ( ! isset( $shipping['shipping_phone'] ) && isset( $billing['billing_phone'] ) ) {
				$keys[] = 'billing_phone';
			}
		}

		/**
		 * Filters the billing fields rendered inside the delivery section.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int,string> $keys     Field keys.
		 * @param \WC_Checkout      $checkout Checkout instance.
		 */
		return (array) apply_filters( 'kcp_checkout_delivery_extra_fields', $keys, $checkout );
	}

	/**
	 * Renders the contact section.
	 *
	 * @param \WC_Checkout $checkout Checkout instance.
	 * @return void
	 */
	public function render_contact_section( \WC_Checkout $checkout ): void {
		kcp_get_template(
			'checkout/section-contact',
			array(
				'checkout'   => $checkout,
				'controller' => $this,
			)
		);
	}

	/**
	 * Renders the delivery section. Hooked to `woocommerce_checkout_shipping`.
	 *
	 * @return void
	 */
	public function render_delivery_section(): void {
		$checkout = \WC()->checkout();

		kcp_get_template(
			'checkout/section-delivery',
			array(
				'checkout'   => $checkout,
				'controller' => $this,
			)
		);
	}

	/**
	 * Renders the billing section. Hooked to `woocommerce_checkout_billing`.
	 *
	 * @return void
	 */
	public function render_billing_section(): void {
		$checkout = \WC()->checkout();

		kcp_get_template(
			'checkout/section-billing',
			array(
				'checkout'   => $checkout,
				'controller' => $this,
			)
		);
	}

	/**
	 * Renders a list of checkout fields.
	 *
	 * @param array<string,array<string,mixed>> $fields   Field definitions keyed by field id.
	 * @param \WC_Checkout                      $checkout Checkout instance.
	 * @param array<int,string>                 $only     Optional allow list of keys.
	 * @param array<int,string>                 $skip     Optional deny list of keys.
	 * @return void
	 */
	public function render_fields( array $fields, \WC_Checkout $checkout, array $only = array(), array $skip = array() ): void {
		foreach ( $fields as $key => $field ) {
			if ( $only && ! in_array( $key, $only, true ) ) {
				continue;
			}
			if ( $skip && in_array( $key, $skip, true ) ) {
				continue;
			}

			woocommerce_form_field( $key, $field, $checkout->get_value( $key ) );
		}
	}

	/**
	 * Marks the billing form hooks as fired so they never run twice.
	 *
	 * @return bool True the first time it is called for a request.
	 */
	public function claim_billing_hooks(): bool {
		if ( $this->billing_hooks_fired ) {
			return false;
		}

		$this->billing_hooks_fired = true;

		return true;
	}

	/**
	 * Whether billing form hooks have already fired.
	 *
	 * @return bool
	 */
	public function billing_hooks_fired(): bool {
		return $this->billing_hooks_fired;
	}

	/**
	 * Whether the customer asked for a separate billing address.
	 *
	 * @return bool
	 */
	public function billing_is_separate(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- presentation state only; WooCommerce verifies its own checkout nonce before processing.
		$posted = isset( $_POST['kcp_billing_same'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['kcp_billing_same'] ) ) : null;

		if ( null !== $posted ) {
			return '0' === $posted;
		}

		return false;
	}

	/**
	 * Reorders and restyles the checkout fields.
	 *
	 * @param array<string,array<string,array<string,mixed>>> $fields Checkout fields.
	 * @return array<string,array<string,array<string,mixed>>>
	 */
	public function filter_checkout_fields( array $fields ): array {
		if ( ! $this->is_active() ) {
			return $fields;
		}

		$show_company = Settings::flag( 'checkout', 'show_company' );
		$grid         = array(
			'first_name' => 'kcp-col-6',
			'last_name'  => 'kcp-col-6',
			'city'       => 'kcp-col-4',
			'state'      => 'kcp-col-4',
			'postcode'   => 'kcp-col-4',
		);

		foreach ( array( 'billing', 'shipping' ) as $set ) {
			if ( ! isset( $fields[ $set ] ) || ! is_array( $fields[ $set ] ) ) {
				continue;
			}

			foreach ( $fields[ $set ] as $key => $field ) {
				$suffix = substr( $key, strlen( $set ) + 1 );

				if ( 'company' === $suffix && ! $show_company ) {
					unset( $fields[ $set ][ $key ] );
					continue;
				}

				$classes = isset( $field['class'] ) ? (array) $field['class'] : array();
				$classes[] = 'kcp-field';
				$classes[] = 'kcp-field--' . sanitize_html_class( $suffix );
				$classes[] = $grid[ $suffix ] ?? 'kcp-col-12';

				if ( in_array( $suffix, array( 'country', 'state' ), true ) ) {
					$classes[] = 'kcp-field--select';
				}

				$field['class'] = array_values( array_unique( array_filter( $classes ) ) );

				// Country first, mirroring the reference layout.
				if ( 'country' === $suffix ) {
					$field['priority'] = 5;
				}

				$fields[ $set ][ $key ] = $field;
			}

			if ( function_exists( 'wc_checkout_fields_uasort_comparison' ) ) {
				uasort( $fields[ $set ], 'wc_checkout_fields_uasort_comparison' );
			}
		}

		if ( isset( $fields['account'] ) && is_array( $fields['account'] ) ) {
			foreach ( $fields['account'] as $key => $field ) {
				$classes                    = isset( $field['class'] ) ? (array) $field['class'] : array();
				$classes[]                  = 'kcp-field';
				$classes[]                  = 'kcp-col-12';
				$field['class']             = array_values( array_unique( $classes ) );
				$fields['account'][ $key ]  = $field;
			}
		}

		if ( isset( $fields['order']['order_comments'] ) ) {
			if ( ! Settings::flag( 'checkout', 'show_order_notes' ) ) {
				unset( $fields['order']['order_comments'] );
			} else {
				$classes                                 = isset( $fields['order']['order_comments']['class'] ) ? (array) $fields['order']['order_comments']['class'] : array();
				$classes[]                               = 'kcp-field';
				$classes[]                               = 'kcp-col-12';
				$fields['order']['order_comments']['class'] = array_values( array_unique( $classes ) );
			}
		}

		if ( isset( $fields['billing']['billing_email'] ) ) {
			$fields['billing']['billing_email']['class'][] = 'kcp-field--email';
		}

		return $fields;
	}

	/**
	 * Copies the delivery address into the billing fields when they are the same.
	 *
	 * Runs inside `WC_Checkout::get_posted_data()`, after WooCommerce has verified the
	 * checkout nonce and before validation, so required billing fields validate correctly
	 * even when the customer never saw them.
	 *
	 * @param array<string,mixed> $data Posted data.
	 * @return array<string,mixed>
	 */
	public function mirror_billing_from_delivery( array $data ): array {
		if ( ! $this->is_active() || ! $this->delivery_uses_shipping() ) {
			return $data;
		}

		if ( $this->billing_is_separate() ) {
			return $data;
		}

		$skip = $this->contact_field_keys();

		foreach ( $data as $key => $value ) {
			if ( ! is_string( $key ) || ! str_starts_with( $key, 'billing_' ) || in_array( $key, $skip, true ) ) {
				continue;
			}

			$shipping_key = 'shipping_' . substr( $key, 8 );

			if ( array_key_exists( $shipping_key, $data ) && '' !== (string) $data[ $shipping_key ] ) {
				$data[ $key ] = $data[ $shipping_key ];
			}
		}

		return $data;
	}

	/**
	 * Keeps the shipping fieldset active because the delivery section renders it.
	 *
	 * @param bool $checked Current value.
	 * @return bool
	 */
	public function force_ship_to_different_address( $checked ): bool {
		if ( ! $this->is_active() ) {
			return (bool) $checked;
		}

		return $this->delivery_uses_shipping() ? true : (bool) $checked;
	}

	/**
	 * Whether WooCommerce should render its terms checkbox.
	 *
	 * @param bool $show Current value.
	 * @return bool
	 */
	public function show_terms( $show ): bool {
		return (bool) $show;
	}

	/**
	 * Adds the Kanzoo specific AJAX fragments.
	 *
	 * @param array<string,string> $fragments Fragments keyed by CSS selector.
	 * @return array<string,string>
	 */
	public function add_review_fragments( $fragments ): array {
		$fragments = is_array( $fragments ) ? $fragments : array();

		if ( ! $this->is_active() ) {
			return $fragments;
		}

		ob_start();
		$this->render_shipping_methods_section();
		$fragments['.kcp-shipping-methods'] = (string) ob_get_clean();

		return $fragments;
	}

	/**
	 * Renders the shipping methods section.
	 *
	 * WooCommerce renders shipping packages as table rows, so the section keeps a table
	 * wrapper. That preserves the `cart/cart-shipping.php` template contract used by
	 * shipping extensions while the Kanzoo template restyles it as selectable cards.
	 *
	 * @return void
	 */
	public function render_shipping_methods_section(): void {
		kcp_get_template( 'checkout/section-shipping-methods', array( 'controller' => $this ) );
	}

	/**
	 * Returns the resolved place order button text.
	 *
	 * @return string
	 */
	public function button_text(): string {
		$text = Settings::text( 'checkout', 'button_text' );
		$text = '' !== $text ? $text : __( 'Pay now', 'kanzoo-commerce-pages' );

		/**
		 * Filters the checkout submit button text.
		 *
		 * @since 1.0.0
		 *
		 * @param string $text Button label.
		 */
		return (string) apply_filters( 'kcp_checkout_button_text', $text );
	}

	/**
	 * Returns the gateway icon markup for a payment method.
	 *
	 * @param \WC_Payment_Gateway $gateway Gateway.
	 * @return string
	 */
	public function gateway_icon( \WC_Payment_Gateway $gateway ): string {
		if ( ! Settings::flag( 'checkout', 'show_payment_icons' ) ) {
			return '';
		}

		$icon = $gateway->get_icon();

		return is_string( $icon ) ? $icon : '';
	}

	/**
	 * Ensures the checkout assets are present when the form renders.
	 *
	 * @return void
	 */
	public function ensure_assets(): void {
		Assets::force( 'checkout' );
	}
}
