<?php
/**
 * Turns a signed front-end request into a harmless preview of the real page.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Preview;

use Kanzoo\CommercePages\Preview;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the page a customer sees, with sample contents and without consequences.
 *
 * The page is made harmless in layers, so that one failing layer is not enough:
 *
 * 1. WooCommerce gets a session, cart and customer that exist only in memory.
 * 2. No cookie is sent, and the database refuses writes while the page is built.
 * 3. In the browser, links, forms, scripted requests and cookie changes are switched off,
 *    by a script that keeps the page's own scripts going and by a security policy.
 * 4. A request that still gets out names the preview page as its referrer. It is refused
 *    here, before WooCommerce has loaded the shop manager's own cart.
 *
 * For everyone without a valid signature, nothing in this class does anything.
 */
final class Real_Page {

	/**
	 * Request argument with the signature.
	 */
	public const NONCE_ARG = 'kcp_nonce';

	/**
	 * Nonce action.
	 */
	private const NONCE = 'kcp_preview_page';

	/**
	 * View being shown, or an empty string outside a preview.
	 *
	 * @var string
	 */
	private static string $showing = '';

	/**
	 * User to return to after a part of the page was built for a visitor.
	 *
	 * @var int
	 */
	private int $user = 0;

	/**
	 * Registers the detection.
	 *
	 * WooCommerce starts its session on `init` at priority 0, and the current user is known
	 * from just before `init`. This is the only moment that suits both.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'detect' ), PHP_INT_MIN );
	}

	/**
	 * Whether this request previews the given view on the real page.
	 *
	 * @param string $view View key.
	 * @return bool
	 */
	public static function is_showing( string $view ): bool {
		return '' !== $view && $view === self::$showing;
	}

	/**
	 * Signs the address of a page.
	 *
	 * @param string $url  Page address.
	 * @param string $view View key.
	 * @return string
	 */
	public static function sign( string $url, string $view ): string {
		return add_query_arg(
			array(
				Preview::QUERY_VAR => $view,
				self::NONCE_ARG    => wp_create_nonce( self::NONCE ),
			),
			$url
		);
	}

	/**
	 * Recognises a preview page, and any request made by one.
	 *
	 * @return void
	 */
	public function detect(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed_view() verifies the nonce.
		$view = self::signed_view( $_GET );

		if ( '' !== $view ) {
			if ( $this->is_plain_page_request() ) {
				$this->start( $view );
			} elseif ( ! is_admin() || wp_doing_ajax() ) {
				$this->refuse();
			}

			return;
		}

		// An old link must not turn into the manager's own live page inside the settings screen.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nothing is done but refusing.
		if ( isset( $_GET[ Preview::QUERY_VAR ], $_GET[ self::NONCE_ARG ] ) && ! is_admin() && current_user_can( 'manage_woocommerce' ) ) {
			$this->refuse( __( 'This preview link has expired. Reload the settings screen.', 'kanzoo-commerce-pages' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only parsed; signed_view() validates what is used.
		$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) : '';

		if ( ! str_contains( $referrer, Preview::QUERY_VAR . '=' ) ) {
			return;
		}

		$args = array();
		wp_parse_str( (string) wp_parse_url( $referrer, PHP_URL_QUERY ), $args );

		if ( '' === self::signed_view( $args ) ) {
			// A preview that has been open since yesterday must not reach the manager's own cart either.
			if ( isset( $args[ Preview::QUERY_VAR ], $args[ self::NONCE_ARG ] ) && ( ! is_admin() || wp_doing_ajax() ) && ! $this->is_page_asset() && current_user_can( 'manage_woocommerce' ) ) {
				$this->refuse();
			}

			return;
		}

		if ( $this->is_page_asset() ) {
			$this->isolate();
			add_action( 'wp_loaded', array( Read_Only::class, 'start' ), PHP_INT_MAX );
			return;
		}

		$this->refuse();
	}

	/**
	 * Returns the view when the arguments carry a valid signature of the current user.
	 *
	 * @param array<string,mixed> $args Request arguments.
	 * @return string View key, or an empty string.
	 */
	private static function signed_view( array $args ): string {
		$view  = $args[ Preview::QUERY_VAR ] ?? '';
		$nonce = $args[ self::NONCE_ARG ] ?? '';

		if ( ! is_string( $view ) || ! is_string( $nonce ) || '' === $nonce || ! isset( Preview::views()[ $view ] ) ) {
			return '';
		}

		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( sanitize_key( $nonce ), self::NONCE ) ) {
			return '';
		}

		return $view;
	}

	/**
	 * Whether this request loads a page, rather than sending data or calling an endpoint.
	 *
	 * @return bool
	 */
	private function is_plain_page_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		return $this->is_read_method() && ! is_admin() && ! isset( $_GET['wc-ajax'] ) && ! isset( $_GET['rest_route'] );
	}

	/**
	 * Whether the request method only reads.
	 *
	 * @return bool
	 */
	private function is_read_method(): bool {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		return in_array( $method, array( 'GET', 'HEAD' ), true );
	}

	/**
	 * Whether a preview page asks for a stylesheet, script, picture or font.
	 *
	 * Some themes serve these through WordPress. Browsers name the kind of request in
	 * `Sec-Fetch-Dest`, but only on secure sites, so `Accept` is the fallback.
	 *
	 * @return bool
	 */
	private function is_page_asset(): bool {
		if ( ! $this->is_read_method() || ( is_admin() && ! wp_doing_ajax() ) ) {
			return false;
		}

		$kind = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? sanitize_key( wp_unslash( (string) $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) : '';

		if ( '' !== $kind ) {
			return in_array( $kind, array( 'style', 'script', 'image', 'font', 'audio', 'video', 'track', 'manifest' ), true );
		}

		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? strtolower( sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_ACCEPT'] ) ) ) : '';

		if ( str_starts_with( $accept, 'text/css' ) || str_starts_with( $accept, 'image/' ) ) {
			return true;
		}

		// Scripts and fonts say "anything", and so does fetch(). Leave out what answers fetch().
		// It is too early for WordPress to know that this is a REST request, so look at the address.
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		return '*/*' === $accept && ! is_admin() && ! isset( $_GET['wc-ajax'] ) && ! isset( $_GET['rest_route'] ) && ! str_contains( $path . '/', '/' . rest_get_url_prefix() . '/' );
	}

	/**
	 * Answers a request that a preview page should not have made.
	 *
	 * @param string $message Explanation, when it is not the usual one.
	 * @return void
	 */
	private function refuse( string $message = '' ): void {
		$message = '' !== $message ? $message : __( 'This came from a Kanzoo preview, so nothing was changed.', 'kanzoo-commerce-pages' );
		$accept  = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_ACCEPT'] ) ) : '';

		nocache_headers();

		if ( str_contains( $accept, 'text/html' ) && ! wp_doing_ajax() ) {
			wp_die( esc_html( $message ), esc_html__( 'Kanzoo preview', 'kanzoo-commerce-pages' ), array( 'response' => 403 ) );
		}

		wp_send_json_error( array( 'message' => $message ), 403 );
	}

	/**
	 * Turns this request into a preview.
	 *
	 * @param string $view View key.
	 * @return void
	 */
	private function start( string $view ): void {
		self::$showing = $view;

		Preview::activate();
		$this->isolate();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed_view() verified the nonce.
		Draft::apply( Draft::token( $_GET ) );

		foreach ( array( 'DONOTCACHEPAGE', 'DONOTCDN', 'DONOTROCKETOPTIMIZE', 'DONOTMINIFY' ) as $constant ) {
			if ( ! defined( $constant ) ) {
				define( $constant, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- names shared by the caching plugins.
			}
		}

		// The cached stylesheet is a public file. Unsaved settings must not end up in it.
		add_filter( 'kcp_design_settings', array( $this, 'print_css_inline' ), PHP_INT_MAX );
		Settings::forget();

		add_action( 'woocommerce_init', array( $this, 'check_session' ), PHP_INT_MAX );
		add_action( 'wp', array( $this, 'load_sample' ), PHP_INT_MIN );
		add_action( 'template_redirect', array( $this, 'send_headers' ), PHP_INT_MAX );
		add_action( 'wp_head', array( $this, 'print_guard' ), PHP_INT_MIN );
		add_action( 'wp_head', array( $this, 'print_live_style' ), PHP_INT_MAX );
		add_filter( 'wp_redirect', array( $this, 'keep_signature' ), PHP_INT_MAX );
		add_filter( 'show_admin_bar', '__return_false', PHP_INT_MAX );
		add_filter( 'woocommerce_get_script_data', array( $this, 'skip_cart_fragments' ), PHP_INT_MAX, 2 );
		add_filter( 'pre_option_kcp_mini_cart_used', array( $this, 'mini_cart_used' ) );
		add_filter( 'pre_option_elementor_element_cache_ttl', array( $this, 'no_element_cache' ), PHP_INT_MAX );

		$context = Preview::views()[ $view ]['context'];

		if ( 'account-login' === $view || 'checkout' === $context ) {
			add_action( 'kcp_before_' . $context, array( $this, 'become_visitor' ), PHP_INT_MIN );
			add_action( 'kcp_after_' . $context, array( $this, 'become_manager' ), PHP_INT_MAX );
		}
	}

	/**
	 * Cuts this request off from the shop manager's own cart, session, cookies and account.
	 *
	 * @return void
	 */
	private function isolate(): void {
		add_filter( 'woocommerce_session_handler', array( $this, 'session_class' ), PHP_INT_MAX );
		add_filter( 'woocommerce_persistent_cart_enabled', '__return_false', PHP_INT_MAX );
		add_filter( 'woocommerce_set_cookie_enabled', '__return_false', PHP_INT_MAX );
		add_filter( 'woocommerce_create_order', array( $this, 'refuse_order' ), PHP_INT_MAX );
		add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );

		foreach ( array( 'add', 'update', 'delete' ) as $change ) {
			add_filter( $change . '_user_metadata', array( $this, 'keep_user_meta' ), PHP_INT_MAX, 3 );
		}

		// Runs at the moment the headers leave, after everything that can add a cookie.
		header_register_callback( array( $this, 'drop_cookies' ) );
		add_action( 'shutdown', array( $this, 'drop_cookies' ), PHP_INT_MAX );

		// Plugins that follow a customer's cart hear about the empty one in memory.
		add_action( 'woocommerce_load_cart_from_session', array( Read_Only::class, 'start_for_cart' ), PHP_INT_MIN );
		add_action( 'woocommerce_cart_loaded_from_session', array( Read_Only::class, 'end_for_cart' ), PHP_INT_MAX );
	}

	/**
	 * Names the in-memory session class.
	 *
	 * @return string
	 */
	public function session_class(): string {
		return Session::class;
	}

	/**
	 * Stops an order from being created, whoever asks for it.
	 *
	 * @return \WP_Error
	 */
	public function refuse_order(): \WP_Error {
		return new \WP_Error( 'kcp_preview', __( 'No order can be placed from a preview.', 'kanzoo-commerce-pages' ) );
	}

	/**
	 * Leaves the shop's own notes about a user as they are.
	 *
	 * WooCommerce changes these before the database guard starts. Loading a cart deletes
	 * `_woocommerce_load_saved_cart_after_login`, for example. If the preview did that, the
	 * manager's saved cart would no longer come back after signing in.
	 *
	 * @param mixed  $check    Null to let the change happen.
	 * @param int    $user_id  User id.
	 * @param string $meta_key Meta key.
	 * @return mixed
	 */
	public function keep_user_meta( $check, $user_id, $meta_key = '' ) {
		unset( $user_id );

		return is_string( $meta_key ) && preg_match( '/^(?:_?woocommerce_|_?wc_|billing_|shipping_|paying_customer$|_order_count$|_money_spent$|last_update$)/', $meta_key ) ? true : $check;
	}

	/**
	 * Stops the preview when another plugin insisted on its own session.
	 *
	 * Without the in-memory session the page would show, and change, the manager's own cart.
	 *
	 * @return void
	 */
	public function check_session(): void {
		if ( ! \WC()->session instanceof Session ) {
			$this->refuse( __( 'Another plugin keeps the cart in its own way, so the preview cannot use sample products without touching your own cart.', 'kanzoo-commerce-pages' ) );
		}
	}

	/**
	 * Puts the sample customer and products in place.
	 *
	 * @return void
	 */
	public function load_sample(): void {
		Read_Only::start();

		if ( ! \WC()->cart instanceof \WC_Cart ) {
			return;
		}

		Sample::load_customer();

		if ( ! str_ends_with( self::$showing, '-empty' ) ) {
			Sample::fill_cart();
		}
	}

	/**
	 * Sends the headers of a private, inert page.
	 *
	 * Whether the page may be shown in a frame is for the shop to say. If it may not, the
	 * settings screen notices and shows the sample instead. Do not add `frame-ancestors` to
	 * the policy below: browsers then ignore an `X-Frame-Options` header the shop has set.
	 *
	 * @return void
	 */
	public function send_headers(): void {
		if ( headers_sent() ) {
			return;
		}

		$this->drop_cookies();
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );

		// The referrer is how a request from this page is recognised.
		header( 'Referrer-Policy: same-origin' );

		// Added to, not instead of, a policy the shop may have. The browser enforces it, also in
		// the empty frames scripts create to get hold of an untouched fetch(). Those send no
		// referrer, so neither the script in this page nor detect() would catch them.
		header(
			sprintf(
				"Content-Security-Policy: form-action 'none'; worker-src blob:; connect-src blob: data: %s",
				implode( ' ', array_map( array( $this, 'policy_source' ), $this->file_folders() ) )
			),
			false
		);
	}

	/**
	 * Returns the addresses that hold plain files, which scripts may still read.
	 *
	 * @return array<int,string>
	 */
	private function file_folders(): array {
		return array( content_url( '/' ), includes_url() );
	}

	/**
	 * Makes an address safe to put in a security policy.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private function policy_source( string $url ): string {
		return str_replace( array( ';', ',', ' ', "'" ), array( '%3B', '%2C', '%20', '%27' ), esc_url_raw( strtok( $url, '?#' ) ) );
	}

	/**
	 * Removes every cookie from the response.
	 *
	 * @return void
	 */
	public function drop_cookies(): void {
		if ( ! headers_sent() ) {
			header_remove( 'Set-Cookie' );
		}
	}

	/**
	 * Prints the script that switches the page off, before any other script.
	 *
	 * @return void
	 */
	public function print_guard(): void {
		$view = Preview::views()[ self::$showing ];

		wp_print_inline_script_tag(
			'window.KanzooPreview = ' . wp_json_encode(
				array(
					'view'     => self::$showing,
					'selector' => '.kcp-page.kcp-' . $view['context'],
					'files'    => $this->file_folders(),
					'message'  => __( 'This is a preview, so nothing was changed.', 'kanzoo-commerce-pages' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';'
		);

		foreach ( array( 'guard', 'frame' ) as $script ) {
			wp_print_script_tag(
				array(
					'src'              => Preview::script_url( $script ),
					// Keeps script optimisers from delaying it until after the page's own scripts.
					'data-cfasync'     => 'false',
					'data-no-optimize' => '1',
					'data-no-defer'    => '1',
				)
			);
		}
	}

	/**
	 * Prints the element that receives custom CSS while it is being typed.
	 *
	 * @return void
	 */
	public function print_live_style(): void {
		echo '<style id="kcp-preview-live"></style>' . "\n";
	}

	/**
	 * Keeps the preview going when the shop redirects, for example to a translated page.
	 *
	 * @param string $location Address.
	 * @return string
	 */
	public function keep_signature( $location ) {
		if ( ! is_string( $location ) || str_contains( $location, Preview::QUERY_VAR . '=' ) ) {
			return $location;
		}

		$host = wp_parse_url( $location, PHP_URL_HOST );

		if ( $host && wp_parse_url( home_url(), PHP_URL_HOST ) !== $host ) {
			return $location;
		}

		$location = self::sign( $location, self::$showing );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed_view() verified the nonce.
		$token = Draft::token( $_GET );

		return '' !== $token ? add_query_arg( Draft::ARG, $token, $location ) : $location;
	}

	/**
	 * Prints the generated CSS in the page instead of linking to the cached file.
	 *
	 * @param array<string,array<string,mixed>> $settings Settings tree.
	 * @return array<string,array<string,mixed>>
	 */
	public function print_css_inline( $settings ) {
		$settings['advanced']['css_mode'] = 'inline';

		return $settings;
	}

	/**
	 * Keeps WooCommerce from replacing the sample mini cart with the manager's real one.
	 *
	 * Its script takes the last cart it saw from the browser's storage, which the preview
	 * shares with the dashboard. Without parameters the script stops by itself.
	 *
	 * @param mixed  $data   Script parameters.
	 * @param string $handle Script handle.
	 * @return mixed
	 */
	public function skip_cart_fragments( $data, $handle = '' ) {
		return 'wc-cart-fragments' === $handle ? false : $data;
	}

	/**
	 * Says the mini cart is known to be in use, so showing one here is not recorded.
	 *
	 * @return string
	 */
	public function mini_cart_used(): string {
		return 'yes';
	}

	/**
	 * Switches off Elementor's cache of finished HTML.
	 *
	 * All visitors share it, so nothing built for a preview should end up in it.
	 *
	 * @return string
	 */
	public function no_element_cache(): string {
		return 'disable';
	}

	/**
	 * Builds the next part of the page as a visitor sees it.
	 *
	 * Only this part: the page itself may be a draft, and a "coming soon" screen lets the
	 * manager through but not a visitor.
	 *
	 * @return void
	 */
	public function become_visitor(): void {
		if ( 'account-login' !== self::$showing ) {
			$checkout = \WC()->checkout();

			// A visitor would only see "please log in" here.
			if ( $checkout->is_registration_required() && ! $checkout->is_registration_enabled() ) {
				return;
			}
		}

		$this->user = get_current_user_id();
		wp_set_current_user( 0 );
	}

	/**
	 * Returns to the shop manager.
	 *
	 * @return void
	 */
	public function become_manager(): void {
		if ( $this->user > 0 ) {
			wp_set_current_user( $this->user );
			$this->user = 0;
		}
	}
}
