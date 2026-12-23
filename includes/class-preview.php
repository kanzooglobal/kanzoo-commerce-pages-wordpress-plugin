<?php
/**
 * Admin live preview endpoint.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Finds what the settings screens show as preview, and serves the sample version.
 *
 * The preview is the shop's real page, made harmless by {@see Preview\Real_Page}. When that
 * page cannot be shown, the settings screen falls back to the sample frame served here: a
 * document outside the theme with hand-written contents. Neither one touches the cart or
 * can create an order, and both are only for users who can manage WooCommerce.
 */
final class Preview {

	/**
	 * Query var that marks a preview request.
	 */
	public const QUERY_VAR = 'kcp_preview';

	/**
	 * Nonce action.
	 */
	public const NONCE = 'kcp_preview_frame';

	/**
	 * Nonce action for sending unsaved settings.
	 */
	public const NONCE_DRAFT = 'kcp_preview_draft';

	/**
	 * Whether the current request is a preview request.
	 */
	private static bool $active = false;

	/**
	 * Registers the endpoints and the detection of preview requests.
	 *
	 * @return void
	 */
	public function register(): void {
		( new Preview\Real_Page() )->register();

		if ( is_admin() ) {
			add_action( 'admin_post_kcp_preview', array( $this, 'render_frame' ) );
			add_action( 'wp_ajax_kcp_preview_draft', array( $this, 'receive_draft' ) );
		}
	}

	/**
	 * Marks the current request as a preview.
	 *
	 * @return void
	 */
	public static function activate(): void {
		self::$active = true;
	}

	/**
	 * Returns everything that can be previewed.
	 *
	 * `page` is the page type of the Page Manager, `context` names the wrapper class and the
	 * hooks, and `sample` is the template of the sample frame.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function views(): array {
		$views = array(
			'checkout'        => array( 'checkout', 'checkout', 'checkout' ),
			'cart'            => array( 'cart', 'cart', 'cart' ),
			'cart-empty'      => array( 'cart', 'cart', 'cart' ),
			'account'         => array( 'myaccount', 'account', 'account' ),
			'account-login'   => array( 'myaccount', 'account', 'account' ),
			'tracking'        => array( 'tracking', 'tracking', 'tracking' ),
			'tracking-result' => array( 'tracking', 'tracking', 'tracking' ),
		);

		return array_map( static fn( array $view ): array => array_combine( array( 'page', 'context', 'sample' ), $view ), $views );
	}

	/**
	 * Returns the name of a view.
	 *
	 * @param string $view View key.
	 * @return string
	 */
	public static function label( string $view ): string {
		$labels = array(
			'checkout'        => __( 'Checkout', 'kanzoo-commerce-pages' ),
			'cart'            => __( 'Cart', 'kanzoo-commerce-pages' ),
			'cart-empty'      => __( 'Cart, empty', 'kanzoo-commerce-pages' ),
			'account'         => __( 'My Account, signed in', 'kanzoo-commerce-pages' ),
			'account-login'   => __( 'My Account, sign in', 'kanzoo-commerce-pages' ),
			'tracking'        => __( 'Order tracking, form', 'kanzoo-commerce-pages' ),
			'tracking-result' => __( 'Order tracking, result', 'kanzoo-commerce-pages' ),
		);

		return $labels[ $view ] ?? '';
	}

	/**
	 * Returns the views offered on a settings screen.
	 *
	 * @param string $group Settings screen.
	 * @return array<int,string>
	 */
	public static function views_for( string $group ): array {
		$groups = array(
			'design'   => array_keys( self::views() ),
			'checkout' => array( 'checkout' ),
			'legal'    => array( 'checkout' ),
			'cart'     => array( 'cart', 'cart-empty' ),
			'account'  => array( 'account', 'account-login' ),
			'tracking' => array( 'tracking', 'tracking-result' ),
		);

		return $groups[ $group ] ?? array();
	}

	/**
	 * Returns what a settings screen needs to show its previews.
	 *
	 * @param string $group Settings screen.
	 * @return array<string,mixed>
	 */
	public static function config( string $group ): array {
		$views = array();

		foreach ( self::views_for( $group ) as $view ) {
			$views[ $view ] = array( 'label' => self::label( $view ) ) + self::real_url( $view ) + array( 'sample' => self::url( $view ) );
		}

		return array(
			'group'   => $group,
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( self::NONCE_DRAFT ),
			'option'  => Settings::OPTION,
			'views'   => $views,
			'show'    => 'legal' === $group ? '.kcp-legal, .kcp-place-order' : '',
			'cssVars' => self::css_variables(),
			'i18n'    => array(
				'loading'  => __( 'Loading the preview…', 'kanzoo-commerce-pages' ),
				'updating' => __( 'Updating the preview…', 'kanzoo-commerce-pages' ),
				'ready'    => __( 'This is your real page, with sample contents. Unsaved changes are included.', 'kanzoo-commerce-pages' ),
				'inert'    => __( 'This is a preview: links, forms and orders are switched off.', 'kanzoo-commerce-pages' ),
				'unsent'   => __( 'Your latest changes could not be sent to the preview. Reload this screen if this keeps happening.', 'kanzoo-commerce-pages' ),
				/* translators: 1: page name, 2: device name, 3: width in pixels. */
				'title'    => __( 'Preview: %1$s, %2$s, %3$s pixels wide', 'kanzoo-commerce-pages' ),
				/* translators: %s: reason. */
				'sample'   => __( 'This is a sample, not your real page. %s', 'kanzoo-commerce-pages' ),
				'reasons'  => array(
					'no_page' => __( 'There is no page for it yet. Create one under Pages.', 'kanzoo-commerce-pages' ),
					'origin'  => __( 'Your shop and this dashboard have different web addresses, so the browser cannot show the page here.', 'kanzoo-commerce-pages' ),
					'refused' => __( 'Your site or its server does not allow the page to be shown in a frame (X-Frame-Options).', 'kanzoo-commerce-pages' ),
					'error'   => __( 'The page stopped with an error. Open it in a new tab, or look in the error log.', 'kanzoo-commerce-pages' ),
					'missing' => __( 'The page opened, but the Kanzoo shortcode is not on it.', 'kanzoo-commerce-pages' ),
					'ignored' => __( 'Something else answered instead of the page, such as a “coming soon” screen or a page cache. Reload this screen if it has been open for a day or more.', 'kanzoo-commerce-pages' ),
					'timeout' => __( 'The page did not finish loading within 15 seconds.', 'kanzoo-commerce-pages' ),
				),
			),
		);
	}

	/**
	 * Returns the custom property that each field sets, by the id of the field.
	 *
	 * The preview shows these at once, without loading the page again.
	 *
	 * @return array<string,array{name:string,unit:string}>
	 */
	private static function css_variables(): array {
		$variables = array();

		foreach ( Defaults::schema() as $group => $fields ) {
			foreach ( $fields as $key => $field ) {
				if ( isset( $field['css_var'] ) ) {
					$variables[ 'kcp-' . $group . '-' . $key ] = array(
						'name' => $field['css_var'],
						'unit' => (string) ( $field['unit'] ?? '' ),
					);
				}
			}
		}

		return $variables;
	}

	/**
	 * Returns the signed address of the real page, or the reason there is none.
	 *
	 * @param string $view View key.
	 * @return array{url:string,reason:string}
	 */
	private static function real_url( string $view ): array {
		$page_id = self::page_id( self::views()[ $view ]['page'] );
		$link    = $page_id > 0 ? (string) get_permalink( $page_id ) : '';

		if ( '' === $link ) {
			return array(
				'url'    => '',
				'reason' => 'no_page',
			);
		}

		if ( self::origin( $link ) !== self::origin( admin_url() ) ) {
			return array(
				'url'    => '',
				'reason' => 'origin',
			);
		}

		return array(
			'url'    => Preview\Real_Page::sign( $link, $view ),
			'reason' => '',
		);
	}

	/**
	 * Returns the scheme, host and port of an address.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function origin( string $url ): string {
		$parts  = wp_parse_url( $url );
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );

		return $scheme . '://' . strtolower( (string) ( $parts['host'] ?? '' ) ) . ':' . ( $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );
	}

	/**
	 * Finds the page that shows an interface.
	 *
	 * The page chosen in the plugin comes first, then WooCommerce's own page, then any page
	 * with the shortcode. A page known to show the interface is preferred over one that may
	 * not, such as a WooCommerce page that still holds a block.
	 *
	 * @param string $context Page Manager context.
	 * @return int Page id, or 0.
	 */
	public static function page_id( string $context ): int {
		$config = Page_Manager::contexts()[ $context ] ?? null;

		if ( null === $config ) {
			return 0;
		}

		$possible   = 0;
		$found      = 0;
		$candidates = array( Page_Manager::page_id( $context ) );

		if ( '' !== $config['wc_option'] ) {
			$candidates[] = absint( get_option( $config['wc_option'], 0 ) );
		}

		foreach ( array_filter( $candidates ) as $candidate ) {
			if ( ! Page_Manager::page_exists( $candidate ) ) {
				continue;
			}

			if ( Page_Manager::shows_kanzoo( $candidate, $context ) ) {
				$found = $candidate;
				break;
			}

			$possible = $possible > 0 ? $possible : $candidate;
		}

		if ( $found < 1 ) {
			$found = Assets::find_page_with_shortcode( $config['shortcode'] );
		}

		/**
		 * Filters the page shown in the preview.
		 *
		 * @since 1.4.0
		 *
		 * @param int    $page_id Page id, or 0 when there is none.
		 * @param string $context cart|checkout|myaccount|tracking.
		 */
		return absint( apply_filters( 'kcp_preview_page_id', $found > 0 ? $found : $possible, $context ) );
	}

	/**
	 * Receives the unsaved values of a settings screen.
	 *
	 * @return void
	 */
	public function receive_draft(): void {
		check_ajax_referer( self::NONCE_DRAFT, 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( null, 403 );
		}

		$group = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( (string) $_POST['group'] ) ) : '';
		$token = Preview\Draft::token( $_POST );
		$form  = isset( $_POST[ Settings::OPTION ] ) && is_array( $_POST[ Settings::OPTION ] ) ? wp_unslash( $_POST[ Settings::OPTION ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Draft::store() sanitises it against the settings schema.

		if ( '' === $token || ! self::views_for( $group ) || ! Preview\Draft::store( $token, $form ) ) {
			wp_send_json_error( null, 400 );
		}

		wp_send_json_success();
	}

	/**
	 * Returns the address of one of the scripts that run inside the preview.
	 *
	 * @param string $name guard|frame.
	 * @return string
	 */
	public static function script_url( string $name ): string {
		$file = 'admin/js/kcp-preview-' . $name;
		$min  = ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) && is_readable( KCP_PLUGIN_DIR . $file . '.min.js' );

		return add_query_arg( 'ver', KCP_VERSION, KCP_PLUGIN_URL . $file . ( $min ? '.min.js' : '.js' ) );
	}

	/**
	 * Whether the current request renders the preview.
	 *
	 * @return bool
	 */
	public static function is_preview(): bool {
		return self::$active;
	}

	/**
	 * Builds the address of the sample frame for a view.
	 *
	 * @param string $view View key.
	 * @return string
	 */
	public static function url( string $view ): string {
		return add_query_arg(
			array(
				'action'   => 'kcp_preview',
				'view'     => sanitize_key( $view ),
				'_wpnonce' => wp_create_nonce( self::NONCE ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Renders the sample document.
	 *
	 * @return void
	 */
	public function render_frame(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to preview the Kanzoo interfaces.', 'kanzoo-commerce-pages' ), 403 );
		}

		check_admin_referer( self::NONCE );

		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( (string) $_GET['view'] ) ) : 'checkout';
		$view = isset( self::views()[ $view ] ) ? $view : 'checkout';

		self::activate();
		Preview\Draft::apply( Preview\Draft::token( $_GET ) );

		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Robots-Tag: noindex, nofollow' );

		// Printed in the page, never cached: the public stylesheet must not hold unsaved settings.
		$inline_css = CSS_Generator::build();
		$font_url   = Assets::google_font_url();

		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php esc_html_e( 'Kanzoo preview', 'kanzoo-commerce-pages' ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( KCP_PLUGIN_URL . 'public/css/kcp-frontend.css?ver=' . KCP_VERSION ); ?>">
		<?php if ( is_rtl() ) : ?>
		<link rel="stylesheet" href="<?php echo esc_url( KCP_PLUGIN_URL . 'public/css/kcp-frontend-rtl.css?ver=' . KCP_VERSION ); ?>">
	<?php endif; ?>
		<?php if ( '' !== $font_url ) : ?>
		<link rel="stylesheet" id="kcp-webfont-css" href="<?php echo esc_url( $font_url ); ?>"><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- this document has no wp_head(). ?>
	<?php endif; ?>
	<style id="kcp-design-inline"><?php echo wp_strip_all_tags( $inline_css ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- generated stylesheet, sanitised on save. ?></style>
	<style id="kcp-preview-live"></style>
</head>
<body class="kcp-preview-body kcp-active">
	<div class="kcp-preview-banner" role="status">
		<?php esc_html_e( 'Preview with sample data — no order can be placed from this screen.', 'kanzoo-commerce-pages' ); ?>
	</div>
		<?php kcp_get_template( 'preview/' . self::views()[ $view ]['sample'] ); ?>
		<?php wp_print_script_tag( array( 'src' => self::script_url( 'frame' ) ) ); ?>
</body>
</html>
		<?php

		self::$active = false;
		exit;
	}

	/**
	 * Sample data used by the preview templates.
	 *
	 * @return array<string,mixed>
	 */
	public static function sample_data(): array {
		$currency = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';

		$data = array(
			'currency' => $currency,
			'items'    => array(
				array(
					'name'      => __( 'Sample hooded sweatshirt', 'kanzoo-commerce-pages' ),
					'variation' => __( 'Colour: Charcoal / Size: M', 'kanzoo-commerce-pages' ),
					'qty'       => 1,
					'price'     => $currency . '49.00',
				),
				array(
					'name'      => __( 'Sample canvas tote', 'kanzoo-commerce-pages' ),
					'variation' => __( 'Colour: Natural', 'kanzoo-commerce-pages' ),
					'qty'       => 2,
					'price'     => $currency . '24.00',
				),
			),
			'totals'   => array(
				__( 'Subtotal', 'kanzoo-commerce-pages' ) => $currency . '97.00',
				__( 'Discount', 'kanzoo-commerce-pages' ) => '−' . $currency . '10.00',
				__( 'Shipping', 'kanzoo-commerce-pages' ) => $currency . '5.00',
				__( 'Taxes', 'kanzoo-commerce-pages' )    => $currency . '4.60',
			),
			'total'    => $currency . '96.60',
			'shipping' => array(
				array(
					'label' => __( 'Standard delivery', 'kanzoo-commerce-pages' ),
					'cost'  => $currency . '5.00',
					'desc'  => __( '3 to 5 business days', 'kanzoo-commerce-pages' ),
				),
				array(
					'label' => __( 'Express delivery', 'kanzoo-commerce-pages' ),
					'cost'  => $currency . '12.00',
					'desc'  => __( 'Next business day', 'kanzoo-commerce-pages' ),
				),
			),
			'gateways' => array(
				array(
					'label' => __( 'Card payment', 'kanzoo-commerce-pages' ),
					'desc'  => __( 'Pay securely with your debit or credit card.', 'kanzoo-commerce-pages' ),
				),
				array(
					'label' => __( 'Cash on delivery', 'kanzoo-commerce-pages' ),
					'desc'  => __( 'Pay with cash when your order arrives.', 'kanzoo-commerce-pages' ),
				),
			),
		);

		/**
		 * Filters the sample data used by the admin preview.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string,mixed> $data Sample data.
		 */
		return (array) apply_filters( 'kcp_preview_sample_data', $data );
	}
}
