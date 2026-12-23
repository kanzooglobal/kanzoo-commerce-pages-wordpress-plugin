<?php
/**
 * Scoped WooCommerce template overrides and plugin template rendering.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Swaps WooCommerce templates for Kanzoo designs while a context is active.
 *
 * Overrides are deliberately scoped. Outside an active context WooCommerce resolves
 * templates exactly as it normally would, so emails, product pages and other plugins
 * are never affected.
 */
final class Template_Loader {

	/**
	 * Session key used to remember which contexts a customer is currently using.
	 */
	private const SESSION_KEY = 'kcp_active_contexts';

	/**
	 * Session key used to remember the options given in a shortcode.
	 */
	private const OPTIONS_KEY = 'kcp_shortcode_options';

	/**
	 * Hidden field that marks a checkout form as Kanzoo's.
	 */
	private const FORM_FIELD = 'kcp_checkout';

	/**
	 * WooCommerce templates that only work as a set on the checkout page.
	 *
	 * The Kanzoo checkout form moves the payment box and the delivery options out of the
	 * order review, so mixing one of these with a theme's version of another loses or
	 * repeats part of the checkout.
	 */
	private const CHECKOUT_FORM_TEMPLATES = array(
		'checkout/form-checkout.php',
		'checkout/review-order.php',
		'checkout/payment.php',
		'checkout/payment-method.php',
		'checkout/form-coupon.php',
		'cart/cart-shipping.php',
	);

	/**
	 * Active context stack.
	 *
	 * @var array<string,int>
	 */
	private array $active = array();

	/**
	 * Mark of the checkout form: which shortcode options belong to it.
	 */
	private string $form_key = 'default';

	/**
	 * Whether the checkout form that is being printed has its mark.
	 */
	private bool $form_marked = false;

	/**
	 * Singleton instance so template helpers can reach the loader.
	 */
	private static ?self $instance = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		self::$instance = $this;
	}

	/**
	 * Returns the shared instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers the WooCommerce template filters.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wc_get_template', array( $this, 'filter_template' ), 20, 5 );
		add_filter( 'wc_get_template_part', array( $this, 'filter_template_part' ), 20, 3 );
		add_action( 'wp', array( $this, 'maybe_activate_for_ajax' ), 1 );
		add_action( 'wp_loaded', array( $this, 'maybe_activate_for_checkout_post' ), 5 );
		add_filter( 'woocommerce_checkout_fields', array( $this, 'follow_posted_form' ), PHP_INT_MIN );

		// The first of these that a theme's own form has. All of them are inside the form.
		add_action( 'woocommerce_checkout_before_customer_details', array( $this, 'mark_form' ), 0 );
		add_action( 'woocommerce_checkout_billing', array( $this, 'mark_form' ), 0 );
		add_action( 'woocommerce_checkout_order_review', array( $this, 'mark_form' ), 0 );
	}

	/**
	 * Continues the Kanzoo checkout when a payment plugin checks its form in a request of its own.
	 *
	 * WooCommerce's own requests are known by name. Others, such as the one that starts a PayPal
	 * payment, bring the same form with Kanzoo's mark in it, and expect the fields that are on the
	 * page.
	 *
	 * @since 1.5.1
	 *
	 * @param array<string,mixed> $fields Checkout fields.
	 * @return array<string,mixed>
	 */
	public function follow_posted_form( $fields ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing check only; the payment plugin verifies its own request.
		if ( isset( $_POST[ self::FORM_FIELD ] ) && ! $this->is_active( 'checkout' ) && $this->is_ajax_request() && function_exists( 'WC' ) && WC()->session ) {
			$this->resume_checkout( array() );
		}

		return $fields;
	}

	/**
	 * Marks the checkout form as Kanzoo's.
	 *
	 * WooCommerce sends the whole form with every request, so the mark tells later requests which
	 * checkout they come from, also when a shop has WooCommerce's own checkout on another page and
	 * the customer has both open.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public function mark_form(): void {
		if ( $this->form_marked || ! $this->is_active( 'checkout' ) ) {
			return;
		}

		printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( self::FORM_FIELD ), esc_attr( $this->form_key ) );
		$this->form_marked = true;
	}

	/**
	 * Reads the mark from the checkout form in the current request.
	 *
	 * @return string|null Null when the request brings no checkout form, '' when the form has no mark.
	 */
	private function posted_mark(): ?string {
		$form = null;

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- routing check only; WooCommerce verifies its nonce when it processes the request.
		if ( isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ) {
			wp_parse_str( wp_unslash( $_POST['post_data'] ), $form );
		} elseif ( isset( $_POST[ self::FORM_FIELD ] ) || isset( $_POST['woocommerce-process-checkout-nonce'] ) || isset( $_POST['_wpnonce'], $_POST['payment_method'] ) ) {
			$form = wp_unslash( $_POST );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( ! is_array( $form ) ) {
			return null;
		}

		$mark = $form[ self::FORM_FIELD ] ?? '';

		return is_string( $mark ) ? sanitize_key( $mark ) : '';
	}

	/**
	 * Returns the override map.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function map(): array {
		$map = array(
			'checkout' => array(
				'checkout/form-checkout.php'   => 'checkout/form-checkout',
				'checkout/review-order.php'    => 'checkout/review-order',
				'checkout/payment.php'         => 'checkout/payment',
				'checkout/payment-method.php'  => 'checkout/payment-method',
				'checkout/form-coupon.php'     => 'checkout/form-coupon',
				'checkout/cart-errors.php'     => 'checkout/cart-errors',
				'checkout/thankyou.php'        => 'checkout/thankyou',
				'cart/cart-shipping.php'       => 'common/cart-shipping',
				'order/order-details.php'      => 'common/order-details',
				'order/order-details-item.php' => 'common/order-details-item',
				'order/order-downloads.php'    => 'common/order-downloads',
			),
			'cart'     => array(
				'cart/cart.php'                 => 'cart/cart',
				'cart/cart-empty.php'           => 'cart/cart-empty',
				'cart/cart-totals.php'          => 'cart/cart-totals',
				'cart/cart-shipping.php'        => 'common/cart-shipping',
				'cart/shipping-calculator.php'  => 'cart/shipping-calculator',
				'cart/cross-sells.php'          => 'cart/cross-sells',
				'cart/proceed-to-checkout-button.php' => 'cart/proceed-to-checkout-button',
			),
			'minicart' => array(
				'cart/mini-cart.php' => 'cart/mini-cart',
			),
			'account'  => array(
				'myaccount/my-account.php'    => 'my-account/my-account',
				'myaccount/navigation.php'    => 'my-account/navigation',
				'myaccount/dashboard.php'     => 'my-account/dashboard',
				'myaccount/orders.php'        => 'my-account/orders',
				'myaccount/form-login.php'    => 'my-account/form-login',
				'myaccount/my-address.php'    => 'my-account/my-address',
				'myaccount/downloads.php'     => 'my-account/downloads',
				'myaccount/view-order.php'    => 'my-account/view-order',
				'order/order-details.php'     => 'common/order-details',
				'order/order-details-item.php' => 'common/order-details-item',
				'order/order-downloads.php'    => 'common/order-downloads',
				'cart/cart-shipping.php'      => 'common/cart-shipping',
			),
			'tracking' => array(
				'order/form-tracking.php'      => 'order-tracking/form-tracking',
				'order/tracking.php'           => 'order-tracking/tracking',
				'order/order-details.php'      => 'common/order-details',
				'order/order-details-item.php' => 'common/order-details-item',
				'order/order-downloads.php'    => 'common/order-downloads',
			),
		);

		/**
		 * Filters the WooCommerce template override map.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string,array<string,string>> $map Context => [ WooCommerce template => Kanzoo template ].
		 */
		return (array) apply_filters( 'kcp_template_override_map', $map );
	}

	/**
	 * Activates a context.
	 *
	 * @param string $context Context key.
	 * @return void
	 */
	public function activate( string $context ): void {
		$this->active[ $context ] = ( $this->active[ $context ] ?? 0 ) + 1;

		if ( 'checkout' === $context ) {
			$this->form_marked = false;
		}

		$this->remember( $context );
	}

	/**
	 * Deactivates a context.
	 *
	 * @param string $context Context key.
	 * @return void
	 */
	public function deactivate( string $context ): void {
		if ( ! isset( $this->active[ $context ] ) ) {
			return;
		}

		--$this->active[ $context ];

		if ( $this->active[ $context ] < 1 ) {
			unset( $this->active[ $context ] );
		}
	}

	/**
	 * Whether a context is currently active.
	 *
	 * @param string|null $context Context key or null for any.
	 * @return bool
	 */
	public function is_active( ?string $context = null ): bool {
		if ( null === $context ) {
			return (bool) $this->active;
		}

		return isset( $this->active[ $context ] );
	}

	/**
	 * Stores the context in the WooCommerce session so later AJAX requests are recognised.
	 *
	 * @param string $context Context key.
	 * @return void
	 */
	private function remember( string $context ): void {
		if ( ! function_exists( 'WC' ) || ! WC()->session || ! WC()->session->has_session() ) {
			return;
		}

		$stored = WC()->session->get( self::SESSION_KEY );
		$stored = is_array( $stored ) ? $stored : array();

		if ( in_array( $context, $stored, true ) ) {
			return;
		}

		$stored[] = $context;
		WC()->session->set( self::SESSION_KEY, array_values( array_unique( $stored ) ) );
	}

	/**
	 * Keeps what a checkout shortcode was told, such as another button text, for the requests that
	 * follow.
	 *
	 * WooCommerce prints the order review and the payment box again after every change on the
	 * checkout. Those requests know the settings, but not the shortcode in the page.
	 *
	 * @since 1.4.0
	 *
	 * @param array<string,mixed> $options Checked options of the shortcode.
	 * @return void
	 */
	public function keep_options( array $options ): void {
		$this->form_key = $options ? substr( md5( (string) wp_json_encode( $options ) ), 0, 12 ) : 'default';

		if ( ! $options || ! function_exists( 'WC' ) || ! WC()->session || ! WC()->session->has_session() ) {
			return;
		}

		$stored = WC()->session->get( self::OPTIONS_KEY );
		$stored = is_array( $stored ) ? $stored : array();

		if ( isset( $stored[ $this->form_key ] ) ) {
			return;
		}

		$stored[ $this->form_key ] = $options;

		// A shop has one or two of these. The limit keeps a session from growing.
		WC()->session->set( self::OPTIONS_KEY, array_slice( $stored, -5, null, true ) );
	}

	/**
	 * Continues the checkout the current request comes from, when that is a Kanzoo one.
	 *
	 * @param array<int,string> $remembered Contexts the customer has seen.
	 * @return void
	 */
	private function resume_checkout( array $remembered ): void {
		$mark = $this->posted_mark();

		// Some requests, such as those for a discount code, bring no form.
		if ( '' === $mark || ( null === $mark && ! in_array( 'checkout', $remembered, true ) ) ) {
			return;
		}

		$this->activate( 'checkout' );

		if ( ! $mark ) {
			return;
		}

		$this->form_key = $mark;
		$stored         = WC()->session->get( self::OPTIONS_KEY );

		if ( is_array( $stored ) && isset( $stored[ $mark ] ) && is_array( $stored[ $mark ] ) ) {
			Settings::push_overrides( 'checkout', $stored[ $mark ] );
		}
	}

	/**
	 * Re-activates contexts for the WooCommerce AJAX endpoints our pages talk to.
	 *
	 * @return void
	 */
	public function maybe_activate_for_ajax(): void {
		if ( ! $this->is_ajax_request() ) {
			return;
		}

		$action = $this->current_ajax_action();
		if ( '' === $action ) {
			return;
		}

		$checkout_actions = array( 'update_order_review', 'checkout', 'apply_coupon', 'remove_coupon' );
		$cart_actions     = array( 'apply_coupon', 'remove_coupon', 'update_shipping_method', 'get_cart_totals', 'remove_from_cart' );

		$remembered = array();
		if ( function_exists( 'WC' ) && WC()->session ) {
			$stored     = WC()->session->get( self::SESSION_KEY );
			$remembered = is_array( $stored ) ? $stored : array();
		}

		if ( in_array( $action, $checkout_actions, true ) && function_exists( 'WC' ) && WC()->session ) {
			$this->resume_checkout( $remembered );
		}

		if ( in_array( $action, $cart_actions, true ) && in_array( 'cart', $remembered, true ) ) {
			$this->activate( 'cart' );
		}
	}

	/**
	 * Re-activates the checkout context for a non AJAX checkout submission.
	 *
	 * When JavaScript is unavailable WooCommerce processes the order from
	 * `WC_Form_Handler::checkout_action()` on `wp_loaded`, long before any shortcode has
	 * rendered. Without this the checkout filters would silently do nothing for those
	 * customers, so the context is restored from the mark in the form.
	 *
	 * @return void
	 */
	public function maybe_activate_for_checkout_post(): void {
		if ( $this->is_active( 'checkout' ) || $this->is_ajax_request() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing check only; WooCommerce verifies the checkout nonce when it processes the post.
		if ( empty( $_POST['woocommerce_checkout_place_order'] ) && empty( $_POST['woocommerce_checkout_update_totals'] ) ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}

		$this->resume_checkout( array() );
	}

	/**
	 * Whether the current request is an AJAX request.
	 *
	 * @return bool
	 */
	private function is_ajax_request(): bool {
		if ( wp_doing_ajax() ) {
			return true;
		}

		return function_exists( 'WC' ) && defined( 'WC_DOING_AJAX' ) && WC_DOING_AJAX;
	}

	/**
	 * Returns the WooCommerce or WordPress AJAX action name.
	 *
	 * Read-only inspection of the request; nothing is persisted from it.
	 *
	 * @return string
	 */
	private function current_ajax_action(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only routing check, the endpoints verify their own nonces.
		if ( isset( $_GET['wc-ajax'] ) ) {
			return sanitize_key( wp_unslash( $_GET['wc-ajax'] ) );
		}
		if ( isset( $_REQUEST['action'] ) ) {
			$action = sanitize_key( wp_unslash( $_REQUEST['action'] ) );
			return str_starts_with( $action, 'woocommerce_' ) ? substr( $action, 12 ) : $action;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return '';
	}

	/**
	 * Whether the theme's own checkout form is used instead of the Kanzoo one.
	 *
	 * True only when the shop chose to let theme templates win and the theme really ships a
	 * checkout form.
	 *
	 * @return bool
	 */
	public function theme_owns_checkout(): bool {
		if ( ! Settings::flag( 'advanced', 'respect_theme_templates' ) || ! function_exists( 'wc_locate_template' ) ) {
			return false;
		}

		return $this->is_theme_override( (string) wc_locate_template( 'checkout/form-checkout.php' ), 'checkout/form-checkout.php' );
	}

	/**
	 * Swaps a WooCommerce template for the Kanzoo equivalent.
	 *
	 * @param string               $template      Resolved template path.
	 * @param string               $template_name Template name.
	 * @param array<string,mixed>  $args          Template args.
	 * @param string               $template_path Theme template path.
	 * @param string               $default_path  Plugin default path.
	 * @return string
	 */
	public function filter_template( $template, $template_name = '', $args = array(), $template_path = '', $default_path = '' ): string {
		// Untyped for the same reason as filter_template_part() above: this filter is fired
		// by third party code that owes us nothing about argument types.
		unset( $args, $template_path, $default_path );

		$template      = is_string( $template ) ? $template : '';
		$template_name = is_scalar( $template_name ) ? (string) $template_name : '';

		if ( ! $this->active || '' === $template_name ) {
			return $template;
		}

		$override = $this->find_override( $template_name );
		if ( null === $override ) {
			return $template;
		}

		if ( $this->is_active( 'checkout' ) && in_array( $template_name, self::CHECKOUT_FORM_TEMPLATES, true ) ) {
			// All or nothing: the theme's checkout form, or Kanzoo's, but never a mixture.
			if ( $this->theme_owns_checkout() ) {
				return $template;
			}
		} elseif ( Settings::flag( 'advanced', 'respect_theme_templates' ) && $this->is_theme_override( $template, $template_name ) ) {
			return $template;
		}

		$file = $this->locate( $override );

		return '' !== $file ? $file : $template;
	}

	/**
	 * Swaps template parts (content-*.php) when required.
	 *
	 * @param string $template Resolved path.
	 * @param string $slug     Slug.
	 * @param string $name     Name.
	 * @return string
	 */
	public function filter_template_part( $template, $slug = '', $name = '' ): string {
		/*
		 * Deliberately untyped. WordPress hooks are duck typed and any theme or plugin can
		 * fire this filter with whatever it happens to hold — `wc_get_template_part(
		 * 'content', get_post_type() )` passes false when the post type cannot be resolved,
		 * and a null slips through just as easily. A typed signature turns that into an
		 * uncaught TypeError, which takes the whole page down.
		 */
		$template = is_string( $template ) ? $template : '';
		$slug     = is_scalar( $slug ) ? (string) $slug : '';
		$name     = is_scalar( $name ) ? (string) $name : '';

		if ( ! $this->active || '' === $slug ) {
			return $template;
		}

		$key      = '' !== $name ? $slug . '-' . $name . '.php' : $slug . '.php';
		$override = $this->find_override( $key );

		if ( null === $override ) {
			return $template;
		}

		$file = $this->locate( $override );

		return '' !== $file ? $file : $template;
	}

	/**
	 * Finds an override for a template name in any active context.
	 *
	 * @param string $template_name WooCommerce template name.
	 * @return string|null
	 */
	private function find_override( string $template_name ): ?string {
		$map = self::map();

		foreach ( array_keys( $this->active ) as $context ) {
			if ( isset( $map[ $context ][ $template_name ] ) ) {
				return $map[ $context ][ $template_name ];
			}
		}

		return null;
	}

	/**
	 * Detects whether the resolved path comes from a theme.
	 *
	 * @param string $template      Resolved path.
	 * @param string $template_name Template name.
	 * @return bool
	 */
	private function is_theme_override( string $template, string $template_name ): bool {
		unset( $template_name );

		$stylesheet = wp_normalize_path( get_stylesheet_directory() );
		$parent     = wp_normalize_path( get_template_directory() );
		$template   = wp_normalize_path( $template );

		return str_starts_with( $template, $stylesheet ) || str_starts_with( $template, $parent );
	}

	/**
	 * Resolves a Kanzoo template name to a readable file.
	 *
	 * Child themes may override any Kanzoo template by placing a file at
	 * `yourtheme/kanzoo-commerce-pages/{name}.php`.
	 *
	 * @param string $name Template name without extension, relative to templates/.
	 * @return string Absolute path, or an empty string when nothing was found.
	 */
	public static function locate( string $name ): string {
		$name = ltrim( str_replace( array( '..', "\0" ), '', $name ), '/' );
		$file = $name . '.php';

		$candidates = array(
			trailingslashit( get_stylesheet_directory() ) . 'kanzoo-commerce-pages/' . $file,
			trailingslashit( get_template_directory() ) . 'kanzoo-commerce-pages/' . $file,
			KCP_PLUGIN_DIR . 'templates/' . $file,
		);

		$path = '';
		foreach ( $candidates as $candidate ) {
			if ( is_readable( $candidate ) ) {
				$path = $candidate;
				break;
			}
		}

		/**
		 * Filters the resolved Kanzoo template path.
		 *
		 * @since 1.0.0
		 *
		 * @param string $path Absolute path or empty string.
		 * @param string $name Template name without extension.
		 */
		return (string) apply_filters( 'kcp_template_path', $path, $name );
	}

	/**
	 * Renders a Kanzoo template part.
	 *
	 * @param string              $name Template name without extension.
	 * @param array<string,mixed> $args Variables made available to the template.
	 * @return void
	 */
	public static function render( string $name, array $args = array() ): void {
		$file = self::locate( $name );

		if ( '' === $file ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				/* translators: %s: template name. */
				wc_get_logger()->warning( sprintf( 'Kanzoo Commerce Pages: template "%s" was not found.', $name ), array( 'source' => 'kanzoo-commerce-pages' ) );
			}
			return;
		}

		if ( $args ) {
			// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- controlled, plugin supplied keys only.
			extract( $args, EXTR_SKIP );
		}

		include $file;
	}

	/**
	 * WooCommerce template versions the Kanzoo overrides were written against.
	 *
	 * Used by the System Status screen to warn when WooCommerce ships a newer template.
	 *
	 * @return array<string,string>
	 */
	public static function template_versions(): array {
		return array(
			'checkout/form-checkout.php'   => '9.4.0',
			'checkout/review-order.php'    => '11.4.0',
			'checkout/payment.php'         => '11.4.0',
			'checkout/payment-method.php'  => '3.5.3',
			'checkout/form-coupon.php'     => '9.8.0',
			'checkout/cart-errors.php'     => '3.5.0',
			'checkout/thankyou.php'        => '11.2.0',
			'cart/cart.php'                => '11.4.0',
			'cart/cart-empty.php'          => '7.0.1',
			'cart/cart-totals.php'         => '2.3.6',
			'cart/cart-shipping.php'       => '11.2.0',
			'cart/shipping-calculator.php' => '9.7.0',
			'cart/cross-sells.php'         => '9.6.0',
			'cart/mini-cart.php'           => '11.4.0',
			'cart/proceed-to-checkout-button.php' => '8.0.0',
			'myaccount/my-account.php'     => '9.5.0',
			'myaccount/navigation.php'     => '9.3.0',
			'myaccount/dashboard.php'      => '4.4.0',
			'myaccount/orders.php'         => '9.6.0',
			'myaccount/form-login.php'     => '9.9.0',
			'myaccount/my-address.php'     => '11.4.0',
			'myaccount/downloads.php'      => '9.3.0',
			'myaccount/view-order.php'     => '10.6.0',
			'order/form-tracking.php'      => '9.5.0',
			'order/tracking.php'           => '10.6.0',
			'order/order-details.php'      => '11.3.1',
			'order/order-details-item.php' => '9.4.0',
		);
	}
}
