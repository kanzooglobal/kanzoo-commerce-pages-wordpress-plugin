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
	 * Fields that together make up an address, without their billing_ or shipping_ prefix.
	 */
	private const PLACE_PARTS = array( 'country', 'address_1', 'address_2', 'city', 'state', 'postcode' );

	/**
	 * The parts of an address, with the name of the person.
	 */
	private const ADDRESS_PARTS = array( 'first_name', 'last_name', 'full_name', 'company', 'country', 'address_1', 'address_2', 'city', 'state', 'postcode' );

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
		add_filter( 'woocommerce_checkout_fields', array( $this, 'note_early_fields' ), PHP_INT_MAX );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'mirror_billing_from_delivery' ), 20 );
		add_action( 'woocommerce_before_checkout_process', array( $this, 'mirror_billing_country' ), 5 );
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'mirror_billing_for_order_review' ), 5 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'report_copied_fields_once' ), 5, 2 );
		add_filter( 'gettext_with_context_woocommerce', array( $this, 'name_fields_as_on_page' ), 10, 4 );
		add_filter( 'woocommerce_ship_to_different_address_checked', array( $this, 'force_ship_to_different_address' ) );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_review_fragments' ) );
		add_filter( 'woocommerce_checkout_show_terms', array( $this, 'show_terms' ) );
		add_filter( 'woocommerce_order_button_text', array( $this, 'filter_order_button_text' ), 20 );
		add_filter( 'woocommerce_country_locale_field_selectors', array( $this, 'keep_country_first' ) );
		add_filter( 'default_checkout_shipping_phone', array( $this, 'default_delivery_phone' ) );
		add_action( 'woocommerce_before_checkout_form', array( $this, 'render_required_login' ) );

		// Right after Template_Loader has found out that the request belongs to this checkout.
		add_action( 'wp_loaded', array( $this, 'renew_fields' ), 6 );
		add_action( 'wp', array( $this, 'renew_fields' ), 2 );

		foreach ( self::PLACE_PARTS as $part ) {
			add_filter( 'default_checkout_shipping_' . $part, array( $this, 'default_delivery_address' ), 5, 2 );
		}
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
	 * Whether every part of the order has a delivery method, so a delivery price can be shown.
	 *
	 * @since 1.4.0
	 *
	 * @return bool
	 */
	public function has_chosen_rate(): bool {
		$packages = \WC()->shipping() ? \WC()->shipping()->get_packages() : array();
		$chosen   = \WC()->session ? (array) \WC()->session->get( 'chosen_shipping_methods', array() ) : array();

		foreach ( $packages as $index => $package ) {
			if ( ! isset( $package['rates'][ $chosen[ $index ] ?? '' ] ) ) {
				return false;
			}
		}

		return (bool) $packages;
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
	 * Returns the configured checkout layout.
	 *
	 * @return string `modern` or `classic`.
	 */
	public function layout_mode(): string {
		$mode = 'classic' === Settings::get( 'checkout', 'layout_mode', 'modern' ) ? 'classic' : 'modern';

		/**
		 * Filters the checkout layout.
		 *
		 * @since 1.3.0
		 *
		 * @param string $mode `modern` or `classic`.
		 */
		$mode = (string) apply_filters( 'kcp_checkout_layout_mode', $mode );

		return 'classic' === $mode ? 'classic' : 'modern';
	}

	/**
	 * Whether the classic two column layout is in use.
	 *
	 * @return bool
	 */
	public function is_classic_layout(): bool {
		return 'classic' === $this->layout_mode();
	}

	/**
	 * Lets WooCommerce make the list of fields again, now with this checkout's settings.
	 *
	 * Payment plugins, or a shop that hides its shipping costs until there is an address, can ask
	 * for the fields before this checkout is known, and WooCommerce keeps its first answer. Only
	 * then: a few old plugins write their fields into that list themselves.
	 *
	 * @since 1.5.1
	 *
	 * @return void
	 */
	public function renew_fields(): void {
		if ( $this->fields_read_early && $this->is_active() && function_exists( 'WC' ) ) {
			$this->fields_read_early = false;

			$checkout = \WC()->checkout();
			$fields   = $checkout->checkout_fields;

			// What a plugin has written into the list is in no filter. A new list would lose it, but
			// the request that places the order would still ask for it.
			$checkout->checkout_fields = is_array( $fields ) && $this->is_written_into( $fields )
				? ( new Name_Mode() )->filter_fields( $this->filter_checkout_fields( $fields ) )
				: null;
		}
	}

	/**
	 * Remembers the list of fields as WooCommerce's filters made it, before this checkout was active.
	 *
	 * @since 1.5.1
	 *
	 * @param mixed $fields Checkout fields.
	 * @return mixed
	 */
	public function note_early_fields( $fields ) {
		if ( ! $this->is_active() ) {
			$this->early_fields = is_array( $fields ) ? $fields : array();
		}

		return $fields;
	}

	/**
	 * Whether somebody has written into the list of fields since the filters made it.
	 *
	 * @since 1.5.1
	 *
	 * @param array<string,mixed> $fields The list as it is now.
	 * @return bool
	 */
	private function is_written_into( array $fields ): bool {
		$made = $this->early_fields;

		// WooCommerce itself gives a field without a label its placeholder as one.
		foreach ( $made as $set => $group ) {
			foreach ( (array) $group as $key => $field ) {
				if ( empty( $field['label'] ) && ! empty( $field['placeholder'] ) ) {
					$made[ $set ][ $key ]['label']       = $field['placeholder'];
					$made[ $set ][ $key ]['label_class'] = array( 'screen-reader-text' );
				}
			}
		}

		// Not strict: WooCommerce has sorted the fields since.
		return $made != $fields; // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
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

		$this->renew_fields();
		$this->prepare_hooks();

		ob_start();

		kcp_open_wrapper( 'checkout' );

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

		kcp_close_wrapper();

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
	 * Whether WooCommerce made its list of fields while this checkout was not active.
	 *
	 * @var bool
	 */
	private bool $fields_read_early = false;

	/**
	 * That list, as the filters made it.
	 *
	 * @var array<string,mixed>
	 */
	private array $early_fields = array();

	/**
	 * What was taken off for this checkout: hook, callback and priority.
	 *
	 * @var array<int,array{0:string,1:callable,2:int}>
	 */
	private array $detached = array();

	/**
	 * Detaches the WooCommerce callbacks that Kanzoo replaces, and attaches its own.
	 *
	 * The actions themselves keep firing, so third-party callbacks are untouched — only
	 * the stock presentation callbacks are swapped for the Kanzoo equivalents.
	 *
	 * @return void
	 */
	private function prepare_hooks(): void {
		if ( $this->hooks_prepared || Template_Loader::instance()->theme_owns_checkout() ) {
			// The theme's checkout form relies on WooCommerce's own callbacks, including the
			// payment box and the place order button.
			return;
		}

		$checkout = \WC()->checkout();

		$this->detach( 'woocommerce_checkout_payment' );

		// A shop that has switched Kanzoo's own form off keeps the one its theme has moved elsewhere.
		$this->detach( 'woocommerce_checkout_login_form', Settings::flag( 'checkout', 'show_signin' ) ? '' : 'woocommerce_before_checkout_form' );
		$this->detach( 'woocommerce_checkout_coupon_form', Settings::flag( 'checkout', 'show_coupon' ) ? '' : 'woocommerce_before_checkout_form' );

		if ( ! $this->uses_woocommerce_addresses() ) {
			$this->detach( array( $checkout, 'checkout_form_billing' ) );
			$this->detach( array( $checkout, 'checkout_form_shipping' ) );

			add_action( 'woocommerce_checkout_billing', array( $this, 'render_billing_section' ), 10 );
			add_action( 'woocommerce_checkout_shipping', array( $this, 'render_delivery_section' ), 10 );
		}

		$this->hooks_prepared      = true;
		$this->billing_hooks_fired = false;
	}

	/**
	 * Takes one of WooCommerce's parts off the checkout, wherever a theme has moved it. The page
	 * would have it twice.
	 *
	 * @since 1.5.1
	 *
	 * @param string|array<int,mixed> $callback Function that prints the part.
	 * @param string                  $only     The only place to look at. Empty for everywhere.
	 * @return void
	 */
	private function detach( string|array $callback, string $only = '' ): void {
		$hooks = '' === $only ? array_keys( (array) ( $GLOBALS['wp_filter'] ?? array() ) ) : array( $only );

		foreach ( $hooks as $hook ) {
			$priority = has_action( (string) $hook, $callback );

			if ( false !== $priority && ( '' === $only || 10 === $priority ) ) {
				remove_action( (string) $hook, $callback, $priority );
				$this->detached[] = array( (string) $hook, $callback, $priority );
			}
		}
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

		remove_action( 'woocommerce_checkout_billing', array( $this, 'render_billing_section' ), 10 );
		remove_action( 'woocommerce_checkout_shipping', array( $this, 'render_delivery_section' ), 10 );

		foreach ( $this->detached as list( $hook, $callback, $priority ) ) {
			add_action( $hook, $callback, $priority );
		}

		$this->detached       = array();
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
	 * Billing fields that the delivery address cannot fill in, such as a tax number.
	 *
	 * They stay on screen while the billing address itself is a hidden copy. Otherwise a shop
	 * that asks for one could not receive orders: the customer would be told to fill in a
	 * field that is nowhere to be seen.
	 *
	 * @since 1.4.0
	 *
	 * @param \WC_Checkout $checkout Checkout instance.
	 * @return array<int,string>
	 */
	public function billing_only_keys( \WC_Checkout $checkout ): array {
		if ( ! $this->delivery_uses_shipping() || $this->billing_entered_directly() || 'always_full' === $this->billing_mode() ) {
			return array();
		}

		$delivery  = (array) $checkout->get_checkout_fields( 'shipping' );
		$elsewhere = array_merge( $this->contact_field_keys(), $this->delivery_extra_billing_keys( $checkout ) );
		$keys      = array();

		foreach ( (array) $checkout->get_checkout_fields( 'billing' ) as $key => $field ) {
			$part = str_starts_with( (string) $key, 'billing_' ) ? substr( (string) $key, 8 ) : (string) $key;

			if ( in_array( $key, $elsewhere, true ) || isset( $delivery[ 'shipping_' . $part ] ) ) {
				continue;
			}

			// A shop that took an optional part of the address, such as the company, out of the
			// delivery form has no wish to see it appear here.
			if ( empty( $field['required'] ) && in_array( $part, self::ADDRESS_PARTS, true ) ) {
				continue;
			}

			$keys[] = (string) $key;
		}

		return $keys;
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
			$this->is_classic_layout() ? 'checkout/classic-shipping' : 'checkout/section-delivery',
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
			$this->is_classic_layout() ? 'checkout/classic-billing' : 'checkout/section-billing',
			array(
				'checkout'   => $checkout,
				'controller' => $this,
			)
		);
	}

	/**
	 * Renders the inline sign in panel used by the classic layout.
	 *
	 * The classic layout has no separate contact section, so the "already have an
	 * account?" affordance is rendered on its own above the billing block.
	 *
	 * @return void
	 */
	public function render_classic_login(): void {
		kcp_get_template( 'checkout/classic-login' );
	}

	/**
	 * Prints the login form with the theme's own checkout form when nobody can order without it.
	 *
	 * WooCommerce prints none while its login reminder is off, and only says that the customer must
	 * be logged in. `checkout/form-checkout.php` takes care of the Kanzoo form.
	 *
	 * @since 1.5.0
	 *
	 * @return void
	 */
	public function render_required_login(): void {
		if ( ! $this->is_active() || ! Template_Loader::instance()->theme_owns_checkout() || 'yes' === get_option( 'woocommerce_enable_checkout_login_reminder' ) ) {
			return;
		}

		$checkout = \WC()->checkout();

		if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() ) {
			kcp_get_template( 'checkout/section-login', array( 'required' => true ) );
		}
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
		$own = isset( $fields['billing_address_1'] ) && $this->delivery_uses_shipping() ? $this->saved_billing() : array();

		foreach ( $fields as $key => $field ) {
			if ( $only && ! in_array( $key, $only, true ) ) {
				continue;
			}
			if ( $skip && in_array( $key, $skip, true ) ) {
				continue;
			}

			if ( 'billing_state' === $key && isset( $own['billing_country'] ) ) {
				// Otherwise the list has the states of the country in the session.
				$field['country'] = $own['billing_country'];
			}

			woocommerce_form_field( $key, $field, $own[ $key ] ?? $checkout->get_value( $key ) );
		}
	}

	/**
	 * The billing address saved in the customer's account, when the checkout is about to hide it.
	 *
	 * With "same as delivery" preselected, WooCommerce's session soon holds the delivery address
	 * for both. A customer who then picks "use a different billing address" expects to find the
	 * one from the account, not a copy of the delivery address to type over.
	 *
	 * @since 1.4.0
	 *
	 * @return array<string,string> Field values keyed by field id, empty when there is nothing to add.
	 */
	private function saved_billing(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only decides which values are shown; what was just posted always wins.
		if ( ! empty( $_POST ) || ! is_user_logged_in() || $this->billing_entered_directly() || $this->billing_is_separate() ) {
			return array();
		}

		$current = \WC()->customer;
		$account = new \WC_Customer( get_current_user_id() );

		if ( ! $current || '' === (string) $account->get_billing_address_1() ) {
			return array();
		}

		$saved = array();

		foreach ( $account->get_billing() as $part => $value ) {
			if ( ! in_array( $part, self::ADDRESS_PARTS, true ) ) {
				continue;
			}

			$typed    = (string) $current->{"get_billing_$part"}();
			$delivery = (string) $current->{"get_shipping_$part"}();

			// WooCommerce fills an empty billing state with the shop's own, so there it means nothing.
			$is_filler = 'state' === $part && '' === $delivery;

			if ( $typed !== (string) $value && $typed !== $delivery && ! $is_filler ) {
				// Another billing address was entered during this visit, which is newer.
				return array();
			}

			$saved[ 'billing_' . $part ] = (string) $value;
		}

		$saved[ Name_Mode::BILLING_FIELD ] = Name_Mode::combine( (string) $account->get_billing_first_name(), (string) $account->get_billing_last_name() );

		return $saved;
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
	 * Returns the configured billing address behaviour.
	 *
	 * @return string same_default|different_default|always_full|hidden_same|wc_default
	 */
	public function billing_mode(): string {
		$mode  = (string) Settings::get( 'checkout', 'billing_mode', 'same_default' );
		$valid = array( 'same_default', 'different_default', 'always_full', 'hidden_same', 'wc_default' );

		if ( ! in_array( $mode, $valid, true ) ) {
			$mode = 'same_default';
		}

		/**
		 * Filters the resolved billing address behaviour.
		 *
		 * @since 1.1.0
		 *
		 * @param string $mode Billing mode.
		 */
		return (string) apply_filters( 'kcp_checkout_billing_mode', $mode );
	}

	/**
	 * Whether WooCommerce renders the address forms itself.
	 *
	 * In `wc_default` mode Kanzoo genuinely steps aside: WooCommerce's own billing form,
	 * its native "Ship to a different address?" checkbox and its shipping form all render
	 * exactly as they do on a stock checkout. The Kanzoo delivery and billing sections,
	 * and the Kanzoo billing selector, are not used at all — which is what the setting
	 * says, so it is what it now does.
	 *
	 * @return bool
	 */
	public function uses_woocommerce_addresses(): bool {
		return ! $this->is_classic_layout() && 'wc_default' === $this->billing_mode();
	}

	/**
	 * Whether billing is collected directly rather than mirrored from a delivery address.
	 *
	 * True for the classic layout, for WooCommerce-default billing mode and for a theme's own
	 * checkout form: in each the customer types the billing address themselves, so nothing is
	 * copied into it.
	 *
	 * @return bool
	 */
	public function billing_entered_directly(): bool {
		return $this->is_classic_layout() || $this->uses_woocommerce_addresses() || Template_Loader::instance()->theme_owns_checkout();
	}

	/**
	 * Whether the "same as delivery / different billing" selector should be rendered.
	 *
	 * The selector only makes sense when WooCommerce is actually collecting a delivery
	 * address to be "the same as". When it is not — a virtual cart, shipping switched off,
	 * no shipping methods reachable, or "force shipping to the customer billing address" —
	 * a single billing section is shown instead.
	 *
	 * @return bool
	 */
	public function billing_selector_visible(): bool {
		if ( $this->is_classic_layout() || $this->uses_woocommerce_addresses() ) {
			// Classic collects billing directly and offers WooCommerce's own
			// "Ship to a different address?" checkbox instead.
			return false;
		}

		if ( ! $this->delivery_uses_shipping() ) {
			return false;
		}

		$visible = in_array( $this->billing_mode(), array( 'same_default', 'different_default' ), true );

		/**
		 * Filters whether the billing address selector is rendered.
		 *
		 * @since 1.1.0
		 *
		 * @param bool     $visible Whether to render the selector.
		 * @param Checkout $this    Checkout controller.
		 */
		return (bool) apply_filters( 'kcp_checkout_show_billing_selector', $visible, $this );
	}

	/**
	 * Whether the billing fieldset should be rendered at all in the billing section.
	 *
	 * @return bool
	 */
	public function billing_fields_visible(): bool {
		if ( $this->uses_woocommerce_addresses() ) {
			// WooCommerce renders its own billing fieldset in this mode.
			return false;
		}

		if ( ! $this->delivery_uses_shipping() ) {
			// The delivery section already rendered the billing fieldset.
			return false;
		}

		if ( 'hidden_same' === $this->billing_mode() ) {
			return false;
		}

		return true;
	}

	/**
	 * Explains why the billing selector is not being shown, for the System Status screen.
	 *
	 * @return string Empty string when the selector is visible.
	 */
	public function billing_selector_reason(): string {
		if ( $this->billing_selector_visible() ) {
			return '';
		}

		if ( ! function_exists( 'WC' ) || ! \WC()->cart ) {
			return __( 'The cart is not available.', 'kanzoo-commerce-pages' );
		}

		if ( $this->is_classic_layout() ) {
			return __( 'Classic Checkout collects the billing address directly and offers a “Ship to a different address?” checkbox instead, so this setting does not apply.', 'kanzoo-commerce-pages' );
		}

		if ( ! wc_shipping_enabled() ) {
			return __( 'Shipping is disabled in WooCommerce, so only one address is collected.', 'kanzoo-commerce-pages' );
		}

		if ( function_exists( 'wc_get_shipping_method_count' ) && 0 === wc_get_shipping_method_count( true ) ) {
			return __( 'No enabled shipping methods exist in any shipping zone, so WooCommerce does not collect a delivery address. Add a shipping method under WooCommerce → Settings → Shipping.', 'kanzoo-commerce-pages' );
		}

		if ( function_exists( 'wc_ship_to_billing_address_only' ) && wc_ship_to_billing_address_only() ) {
			return __( 'WooCommerce → Settings → Shipping → Shipping destination is set to “Force shipping to the customer billing address”, so only one address is collected.', 'kanzoo-commerce-pages' );
		}

		if ( ! \WC()->cart->needs_shipping() ) {
			return __( 'The cart contains no items that need shipping, so only a billing address is collected.', 'kanzoo-commerce-pages' );
		}

		$mode = $this->billing_mode();

		if ( 'always_full' === $mode ) {
			return __( 'The billing address behaviour is set to “always show the full billing form”.', 'kanzoo-commerce-pages' );
		}

		if ( 'hidden_same' === $mode ) {
			return __( 'The billing address behaviour is set to “always use the delivery address”.', 'kanzoo-commerce-pages' );
		}

		if ( 'wc_default' === $mode ) {
			return __( 'The billing address behaviour is set to “use WooCommerce default behaviour”, so WooCommerce renders its own billing form and its own “Ship to a different address?” checkbox.', 'kanzoo-commerce-pages' );
		}

		return __( 'The selector was hidden by a kcp_checkout_show_billing_selector filter.', 'kanzoo-commerce-pages' );
	}

	/**
	 * Whether the customer is entering a separate billing address.
	 *
	 * The posted value wins so the choice survives validation errors and AJAX refreshes;
	 * otherwise the configured default applies. "Same as delivery" is no default for a customer
	 * whose account has another billing address: the order and the account would lose it.
	 *
	 * @return bool
	 */
	public function billing_is_separate(): bool {
		$mode = $this->billing_mode();

		if ( 'always_full' === $mode ) {
			return true;
		}

		if ( 'hidden_same' === $mode ) {
			return false;
		}

		$posted = $this->posted_billing_choice();

		if ( null !== $posted ) {
			return $posted;
		}

		return 'different_default' === $mode || $this->has_other_billing_address();
	}

	/**
	 * Whether a signed in customer has a billing address that is not the delivery address.
	 *
	 * @return bool
	 */
	private function has_other_billing_address(): bool {
		$current = \WC()->customer;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- a form that was sent carries the choice itself.
		if ( ! empty( $_POST ) || ! is_user_logged_in() || ! $current || ! $this->billing_selector_visible() ) {
			return false;
		}

		if ( '' === (string) $current->get_billing_address_1() || '' === (string) $current->get_shipping_address_1() ) {
			return false;
		}

		if ( self::addresses_differ( $current, self::PLACE_PARTS ) ) {
			return true;
		}

		// WooCommerce keeps the place in the session as it is typed, but not the names. After
		// "same as delivery" was chosen in this visit, only the account still knows both.
		$account = new \WC_Customer( get_current_user_id() );
		$names   = Settings::flag( 'checkout', 'show_company' ) ? array( 'first_name', 'last_name', 'company' ) : array( 'first_name', 'last_name' );

		return ! self::addresses_differ( $account, self::PLACE_PARTS ) && self::addresses_differ( $account, $names );
	}

	/**
	 * Whether a customer's billing and delivery address are different.
	 *
	 * @param \WC_Customer      $customer Customer.
	 * @param array<int,string> $parts    Address parts to compare.
	 * @return bool
	 */
	private static function addresses_differ( \WC_Customer $customer, array $parts ): bool {
		foreach ( $parts as $part ) {
			$billing  = trim( (string) $customer->{"get_billing_$part"}() );
			$delivery = trim( (string) $customer->{"get_shipping_$part"}() );

			// WooCommerce fills an empty billing state with the shop's own, so there it means nothing.
			if ( 0 !== strcasecmp( $billing, $delivery ) && ! ( 'state' === $part && '' === $delivery ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Keeps the delivery address that a signed in customer typed earlier in this visit.
	 *
	 * When both addresses are the same, WooCommerce takes the delivery address for a copy of the
	 * billing address and shows the one from the account again. In the Modern layout it is the other
	 * way round. The order would go to the old address.
	 *
	 * @since 1.4.0
	 *
	 * @param mixed  $value Value WooCommerce is about to show.
	 * @param string $input Field id, such as `shipping_city`.
	 * @return mixed
	 */
	public function default_delivery_address( $value, $input = '' ) {
		$current = \WC()->customer;
		$part    = substr( (string) $input, 9 );

		if ( ! $current || ! in_array( $part, self::PLACE_PARTS, true ) || ! is_user_logged_in() || ! Template_Loader::instance()->is_active( 'checkout' ) ) {
			return $value;
		}

		if ( ! $this->delivery_uses_shipping() || $this->billing_entered_directly() || '' === (string) $current->get_shipping_country() || self::addresses_differ( $current, self::PLACE_PARTS ) ) {
			return $value;
		}

		$account = new \WC_Customer( get_current_user_id() );
		$is_copy = true;

		foreach ( self::PLACE_PARTS as $name ) {
			$is_copy = $is_copy && (string) $current->{"get_shipping_$name"}() === (string) $account->{"get_billing_$name"}();
		}

		// The billing address from the account: WooCommerce's own checkout or cart copied it.
		return $is_copy ? $value : $current->{"get_shipping_$part"}();
	}

	/**
	 * Offers the phone number from the customer's billing address for the delivery.
	 *
	 * The Modern layout asks for one number. WooCommerce saves it with the billing address, and
	 * most accounts have none for delivery.
	 *
	 * @since 1.4.0
	 *
	 * @param mixed $value Saved delivery phone.
	 * @return mixed
	 */
	public function default_delivery_phone( $value ) {
		if ( ( is_string( $value ) && '' !== trim( $value ) ) || ! Template_Loader::instance()->is_active( 'checkout' ) ) {
			return $value;
		}

		if ( ! \WC()->customer || ! $this->delivery_uses_shipping() || $this->billing_entered_directly() || $this->billing_is_separate() ) {
			return $value;
		}

		return \WC()->customer->get_billing_phone();
	}

	/**
	 * Reads the billing choice from the request, including the serialised post_data that
	 * WooCommerce sends during an order review refresh.
	 *
	 * @return bool|null True for a separate billing address, null when not posted.
	 */
	private function posted_billing_choice(): ?bool {
		// phpcs:disable WordPress.Security.NonceVerification -- presentation state only. WooCommerce verifies its own checkout nonce before any of this data is processed into an order.
		if ( isset( $_POST['kcp_billing_same'] ) && is_scalar( $_POST['kcp_billing_same'] ) ) {
			return '0' === sanitize_text_field( wp_unslash( (string) $_POST['kcp_billing_same'] ) );
		}

		// woocommerce_update_order_review posts the serialised form as `post_data`.
		if ( isset( $_POST['post_data'] ) && is_scalar( $_POST['post_data'] ) ) {
			$parsed = array();
			parse_str( sanitize_text_field( wp_unslash( (string) $_POST['post_data'] ) ), $parsed );

			if ( isset( $parsed['kcp_billing_same'] ) && is_scalar( $parsed['kcp_billing_same'] ) ) {
				return '0' === (string) $parsed['kcp_billing_same'];
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification

		return null;
	}

	/**
	 * Reorders and restyles the checkout fields.
	 *
	 * @param array<string,array<string,array<string,mixed>>> $fields Checkout fields.
	 * @return array<string,array<string,array<string,mixed>>>
	 */
	public function filter_checkout_fields( $fields ): array {
		// Untyped: WooCommerce is not the only caller of this filter.
		$fields = is_array( $fields ) ? $fields : array();

		if ( ! $this->is_active() ) {
			$this->fields_read_early = true;

			return $fields;
		}

		$show_company = Settings::flag( 'checkout', 'show_company' );
		$classic      = $this->is_classic_layout();

		$grid = $classic
			? array(
				'first_name' => 'kcp-col-6',
				'last_name'  => 'kcp-col-6',
				'state'      => 'kcp-col-6',
				'postcode'   => 'kcp-col-6',
			)
			: array(
				'first_name' => 'kcp-col-6',
				'last_name'  => 'kcp-col-6',
				'city'       => 'kcp-col-4',
				'state'      => 'kcp-col-4',
				'postcode'   => 'kcp-col-4',
			);

		/**
		 * Classic field order, as a shop owner reads the form top to bottom:
		 * name, company, country, street, town/city, state, postcode, email, phone.
		 *
		 * Nothing here is locale specific — the country field decides which of these
		 * WooCommerce actually shows, what it calls them, and in which order the street,
		 * city, state and postcode come. That order is WooCommerce's own unless the
		 * country has another one, such as postcode before city in Germany.
		 */
		$priorities = $classic
			? array(
				'first_name' => 10,
				'last_name'  => 20,
				'company'    => 30,
				'country'    => 40,
				'email'      => 100,
				'phone'      => 110,
			)
			: array( 'country' => 5 );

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

				if ( isset( $priorities[ $suffix ] ) ) {
					$field['priority'] = $priorities[ $suffix ];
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
			// Older versions of WooCommerce ask this only in the template that ours replaces.
			$wanted = apply_filters( 'woocommerce_enable_order_notes_field', 'yes' === get_option( 'woocommerce_enable_order_comments', 'yes' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.

			if ( ! $wanted || ! Settings::flag( 'checkout', 'show_order_notes' ) ) {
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
	 * Lets WooCommerce's script sort an address for its country without moving the country.
	 *
	 * The Modern layout asks for the country first, because the other fields depend on it. The
	 * script would put it back in its usual place after the names as soon as it is changed.
	 *
	 * @since 1.4.0
	 *
	 * @param mixed $selectors Fields the script changes, and how to find them.
	 * @return mixed
	 */
	public function keep_country_first( $selectors ) {
		if ( is_array( $selectors ) && ! $this->is_classic_layout() && Assets::is_kanzoo_request( 'checkout' ) ) {
			unset( $selectors['country'] );
		}

		return $selectors;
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
	public function mirror_billing_from_delivery( $data ): array {
		// Untyped: see filter_checkout_fields().
		$data = is_array( $data ) ? $data : array();

		if ( ! $this->billing_is_copied() ) {
			return $data;
		}

		$skip = $this->contact_field_keys();

		foreach ( $data as $key => $value ) {
			if ( ! is_string( $key ) || ! str_starts_with( $key, 'billing_' ) || in_array( $key, $skip, true ) ) {
				continue;
			}

			$shipping_key = 'shipping_' . substr( $key, 8 );

			if ( ! array_key_exists( $shipping_key, $data ) ) {
				continue;
			}

			// An empty part of the address is copied too: an apartment number from an earlier
			// order must not stay behind. Other details, such as a phone number, are kept.
			if ( '' !== (string) $data[ $shipping_key ] || in_array( substr( $key, 8 ), self::ADDRESS_PARTS, true ) ) {
				$data[ $key ] = $data[ $shipping_key ];
			}
		}

		return $data;
	}

	/**
	 * Uses the delivery country as the billing country before WooCommerce reads an order.
	 *
	 * The country decides which billing fields are required. Without JavaScript the hidden one is
	 * still the country of an earlier address, and a state could be asked for that is not on the page.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public function mirror_billing_country(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- WC_Checkout verified the nonce before this action, and sanitises the value when it reads it.
		if ( isset( $_POST['shipping_country'] ) && $this->billing_is_copied() ) {
			$_POST['billing_country'] = $_POST['shipping_country'];
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
	}

	/**
	 * Whether the billing address is a copy of the delivery address.
	 *
	 * @return bool
	 */
	private function billing_is_copied(): bool {
		return $this->is_active() && $this->delivery_uses_shipping() && ! $this->billing_entered_directly() && ! $this->billing_is_separate();
	}

	/**
	 * Keeps a missing delivery field from being reported a second time as a billing field.
	 *
	 * WooCommerce checks the billing address as well, which is right, but here it is a copy
	 * the customer cannot see. Its messages would link to fields that are hidden.
	 *
	 * @param array<string,mixed> $data   Posted data.
	 * @param mixed               $errors Validation errors.
	 * @return void
	 */
	public function report_copied_fields_once( $data, $errors ): void {
		// Untyped: see filter_checkout_fields().
		unset( $data );

		if ( ! $errors instanceof \WP_Error || ! $this->billing_is_copied() ) {
			return;
		}

		$checkout = \WC()->checkout();
		$delivery = (array) $checkout->get_checkout_fields( 'shipping' );
		$visible  = array_merge( $this->contact_field_keys(), $this->delivery_extra_billing_keys( $checkout ) );

		foreach ( $errors->get_error_codes() as $code ) {
			if ( ! is_string( $code ) || ! preg_match( '/^billing_(.+)_(?:required|validation)$/', $code, $match ) || ! isset( $delivery[ 'shipping_' . $match[1] ] ) ) {
				continue;
			}

			if ( in_array( 'billing_' . $match[1], $visible, true ) ) {
				// No copy: the customer fills in this one, such as the email address.
				continue;
			}

			$twin    = 'shipping_' . substr( $code, 8 );
			$message = $errors->get_error_message( $code );
			$errors->remove( $code );

			if ( ! $errors->get_error_messages( $twin ) ) {
				// Only the billing address needs it, but the field to fill in is this one.
				$errors->add( $twin, $message, array( 'id' => 'shipping_' . $match[1] ) );
			}
		}
	}

	/**
	 * Calls a field in an error message what it is called on the page.
	 *
	 * WooCommerce puts "Billing" or "Shipping" before the name, after the two parts of its own
	 * form. Here the customer has filled in one address, and no part of the page has these names.
	 *
	 * @since 1.5.1
	 *
	 * @param string $translation Translated text.
	 * @param string $text        Text in English.
	 * @param string $context     What the text is for.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public function name_fields_as_on_page( $translation, $text = '', $context = '', $domain = '' ): string {
		unset( $domain );

		if ( 'checkout-validation' !== $context || ! in_array( $text, array( 'Billing %s', 'Shipping %s' ), true ) || ! $this->billing_is_copied() ) {
			return (string) $translation;
		}

		return '%s';
	}

	/**
	 * Uses the delivery address as the billing address while totals are refreshed.
	 *
	 * WooCommerce reads the billing address for the refresh from the billing inputs. While
	 * "same as delivery" is chosen those inputs are only a hidden copy, and a copied state
	 * can be missing when the country has just changed, so the delivery values WooCommerce
	 * was sent in the same request are used instead. Taxes based on the billing address
	 * depend on this.
	 *
	 * @return void
	 */
	public function mirror_billing_for_order_review(): void {
		if ( ! $this->billing_is_copied() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- WC_AJAX verified the nonce before this action, and sanitises these values when it reads them.
		foreach ( array( 'country', 'state', 'postcode', 'city', 'address', 'address_2' ) as $key ) {
			if ( isset( $_POST[ 's_' . $key ] ) ) {
				$_POST[ $key ] = $_POST[ 's_' . $key ];
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
	}

	/**
	 * Keeps the shipping fieldset active because the delivery section renders it.
	 *
	 * @param bool $checked Current value.
	 * @return bool
	 */
	public function force_ship_to_different_address( $checked ): bool {
		if ( ! $this->is_active() || $this->billing_entered_directly() ) {
			// A real checkbox is on screen; the customer owns this value.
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

		if ( ! $this->is_active() || Template_Loader::instance()->theme_owns_checkout() ) {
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
