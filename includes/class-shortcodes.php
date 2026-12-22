<?php
/**
 * Shortcode registration.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

use Kanzoo\CommercePages\Account\Account;
use Kanzoo\CommercePages\Cart\Cart;
use Kanzoo\CommercePages\Checkout\Checkout;
use Kanzoo\CommercePages\Tracking\Tracking;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the five public shortcodes and validates their attributes.
 */
final class Shortcodes {

	/**
	 * Contexts already rendered during this request, used to block duplicates.
	 *
	 * @var array<string,int>
	 */
	private array $rendered = array();

	/**
	 * Checkout controller.
	 */
	private Checkout $checkout;

	/**
	 * Cart controller.
	 */
	private Cart $cart;

	/**
	 * Account controller.
	 */
	private Account $account;

	/**
	 * Tracking controller.
	 */
	private Tracking $tracking;

	/**
	 * Constructor.
	 *
	 * @param Checkout $checkout Checkout controller.
	 * @param Cart     $cart     Cart controller.
	 * @param Account  $account  Account controller.
	 * @param Tracking $tracking Tracking controller.
	 */
	public function __construct( Checkout $checkout, Cart $cart, Account $account, Tracking $tracking ) {
		$this->checkout = $checkout;
		$this->cart     = $cart;
		$this->account  = $account;
		$this->tracking = $tracking;
	}

	/**
	 * Registers the shortcodes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( 'kanzoo_checkout', array( $this, 'checkout' ) );
		add_shortcode( 'kanzoo_cart', array( $this, 'cart' ) );
		add_shortcode( 'kanzoo_my_account', array( $this, 'my_account' ) );
		add_shortcode( 'kanzoo_order_tracking', array( $this, 'order_tracking' ) );
		add_shortcode( 'kanzoo_mini_cart', array( $this, 'mini_cart' ) );
	}

	/**
	 * [kanzoo_checkout] handler.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function checkout( array|string $atts = array() ): string {
		$guard = $this->guard( 'checkout' );
		if ( null !== $guard ) {
			return $guard;
		}

		$atts = shortcode_atts(
			array(
				'layout'         => '',
				'sticky_summary' => '',
				'show_coupon'    => '',
				'button_text'    => '',
				'mobile_summary' => '',
			),
			$this->normalise( $atts ),
			'kanzoo_checkout'
		);

		$overrides = array_filter(
			array(
				'layout'         => $this->enum( $atts['layout'], array( 'split', 'single' ) ),
				'sticky_summary' => $this->tri_state( $atts['sticky_summary'] ),
				'show_coupon'    => $this->tri_state( $atts['show_coupon'] ),
				'button_text'    => '' !== $atts['button_text'] ? sanitize_text_field( $atts['button_text'] ) : null,
				'mobile_summary' => $this->enum( $atts['mobile_summary'], array( 'collapsed', 'expanded', 'static' ) ),
			),
			static fn( $value ) => null !== $value
		);

		Template_Loader::instance()->keep_options( $overrides );

		return $this->render( 'checkout', $overrides, fn(): string => $this->checkout->render() );
	}

	/**
	 * [kanzoo_cart] handler.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function cart( array|string $atts = array() ): string {
		$guard = $this->guard( 'cart' );
		if ( null !== $guard ) {
			return $guard;
		}

		$atts = shortcode_atts(
			array(
				'layout'           => '',
				'show_coupon'      => '',
				'sticky_totals'    => '',
				'show_cross_sells' => '',
				'show_shipping_calculator' => '',
			),
			$this->normalise( $atts ),
			'kanzoo_cart'
		);

		$overrides = array_filter(
			array(
				'layout'           => $this->enum( $atts['layout'], array( 'split', 'stacked' ) ),
				'show_coupon'      => $this->tri_state( $atts['show_coupon'] ),
				'sticky_totals'    => $this->tri_state( $atts['sticky_totals'] ),
				'show_cross_sells' => $this->tri_state( $atts['show_cross_sells'] ),
				'show_shipping_calculator' => $this->tri_state( $atts['show_shipping_calculator'] ),
			),
			static fn( $value ) => null !== $value
		);

		return $this->render( 'cart', $overrides, fn(): string => $this->cart->render() );
	}

	/**
	 * [kanzoo_my_account] handler.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function my_account( array|string $atts = array() ): string {
		$guard = $this->guard( 'account' );
		if ( null !== $guard ) {
			return $guard;
		}

		$atts = shortcode_atts(
			array(
				'navigation'      => '',
				'sidebar'         => '',
				'dashboard_cards' => '',
				'recent_orders'   => '',
			),
			$this->normalise( $atts ),
			'kanzoo_my_account'
		);

		$overrides = array_filter(
			array(
				'nav_style'            => $this->enum( $atts['navigation'], array( 'sidebar', 'tabs' ) ),
				'sidebar_position'     => $this->enum( $atts['sidebar'], array( 'left', 'right' ) ),
				'show_dashboard_cards' => $this->tri_state( $atts['dashboard_cards'] ),
				'recent_orders'        => '' !== $atts['recent_orders'] ? max( 0, min( 20, absint( $atts['recent_orders'] ) ) ) : null,
			),
			static fn( $value ) => null !== $value
		);

		return $this->render( 'account', $overrides, fn(): string => $this->account->render() );
	}

	/**
	 * [kanzoo_order_tracking] handler.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function order_tracking( array|string $atts = array() ): string {
		$guard = $this->guard( 'tracking' );
		if ( null !== $guard ) {
			return $guard;
		}

		$atts = shortcode_atts(
			array(
				'show_timeline'  => '',
				'show_images'    => '',
				'show_addresses' => '',
				'heading'        => '',
			),
			$this->normalise( $atts ),
			'kanzoo_order_tracking'
		);

		$overrides = array_filter(
			array(
				'show_timeline'  => $this->tri_state( $atts['show_timeline'] ),
				'show_images'    => $this->tri_state( $atts['show_images'] ),
				'show_addresses' => $this->tri_state( $atts['show_addresses'] ),
				'heading'        => '' !== $atts['heading'] ? sanitize_text_field( $atts['heading'] ) : null,
			),
			static fn( $value ) => null !== $value
		);

		return $this->render( 'tracking', $overrides, fn(): string => $this->tracking->render() );
	}

	/**
	 * [kanzoo_mini_cart] handler.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function mini_cart( array|string $atts = array() ): string {
		$guard = $this->guard( 'minicart' );
		if ( null !== $guard ) {
			return $guard;
		}

		$atts = shortcode_atts(
			array(
				'show_buttons' => 'yes',
				'title'        => '',
			),
			$this->normalise( $atts ),
			'kanzoo_mini_cart'
		);

		Assets::force( 'minicart' );

		return $this->cart->render_mini_cart(
			'no' !== strtolower( (string) $atts['show_buttons'] ),
			sanitize_text_field( (string) $atts['title'] )
		);
	}

	/**
	 * Shared rendering wrapper: duplicate guard, overrides, asset loading.
	 *
	 * @param string               $context   Context key.
	 * @param array<string,mixed>  $overrides Settings overrides for this instance.
	 * @param callable():string    $renderer  Renderer callback.
	 * @return string
	 */
	private function render( string $context, array $overrides, callable $renderer ): string {
		$this->rendered[ $context ] = ( $this->rendered[ $context ] ?? 0 ) + 1;

		$group = 'account' === $context ? 'account' : $context;

		Assets::force( $context );
		Settings::push_overrides( $group, $overrides );

		try {
			$html = $renderer();
		} finally {
			Settings::clear_overrides( $group );
		}

		return $html;
	}

	/**
	 * Returns early output when the shortcode must not render.
	 *
	 * @param string $context Context key.
	 * @return string|null Null when rendering may continue.
	 */
	private function guard( string $context ): ?string {
		if ( ! Requirements::woocommerce_active() ) {
			return $this->admin_only_warning(
				__( 'Kanzoo Commerce Pages needs WooCommerce to be installed and active before this shortcode can render.', 'kanzoo-commerce-pages' )
			);
		}

		if ( $this->is_disallowed_request() ) {
			return '';
		}

		if ( 'checkout' === $context && ( $this->rendered['checkout'] ?? 0 ) > 0 ) {
			return $this->admin_only_warning(
				__( 'Only one checkout form can run on a page. The additional [kanzoo_checkout] shortcode was skipped.', 'kanzoo-commerce-pages' )
			);
		}

		if ( in_array( $context, array( 'cart', 'account', 'tracking' ), true ) && ( $this->rendered[ $context ] ?? 0 ) > 0 ) {
			return '';
		}

		return null;
	}

	/**
	 * Whether the shortcode should stay silent for this request type.
	 *
	 * @return bool
	 */
	private function is_disallowed_request(): bool {
		if ( is_admin() && ! wp_doing_ajax() && ! Preview::is_preview() ) {
			return true;
		}

		if ( is_feed() ) {
			return true;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && ! Preview::is_preview() ) {
			return true;
		}

		return false;
	}

	/**
	 * Renders a message that only shop managers can see.
	 *
	 * @param string $message Translated message.
	 * @return string
	 */
	private function admin_only_warning( string $message ): string {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return '';
		}

		return '<div class="kcp-admin-warning">' . kcp_notice( esc_html( $message ), 'warning' ) . '</div>';
	}

	/**
	 * Normalises shortcode attributes into an array of strings.
	 *
	 * @param array<string,string>|string $atts Raw attributes.
	 * @return array<string,string>
	 */
	private function normalise( array|string $atts ): array {
		if ( ! is_array( $atts ) ) {
			return array();
		}

		$clean = array();
		foreach ( $atts as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$clean[ sanitize_key( (string) $key ) ] = trim( (string) $value );
		}

		return $clean;
	}

	/**
	 * Validates an attribute against an allow list.
	 *
	 * @param string             $value   Raw value.
	 * @param array<int,string>  $allowed Allowed values.
	 * @return string|null
	 */
	private function enum( string $value, array $allowed ): ?string {
		$value = strtolower( trim( $value ) );

		return in_array( $value, $allowed, true ) ? $value : null;
	}

	/**
	 * Reads a yes/no attribute, returning null when it was not supplied.
	 *
	 * @param string $value Raw value.
	 * @return bool|null
	 */
	private function tri_state( string $value ): ?bool {
		$value = strtolower( trim( $value ) );

		if ( in_array( $value, array( 'yes', 'true', '1', 'on' ), true ) ) {
			return true;
		}

		if ( in_array( $value, array( 'no', 'false', '0', 'off' ), true ) ) {
			return false;
		}

		return null;
	}
}
