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
 * Serves a sandboxed preview of each interface inside the admin customiser.
 *
 * The preview always renders sample data. It never touches the cart, never creates an
 * order and is only reachable by users who can manage WooCommerce.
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
	 * Whether the current request is a preview request.
	 */
	private static bool $active = false;

	/**
	 * Registers the endpoint.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_kcp_preview', array( $this, 'render_frame' ) );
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
	 * Builds the preview URL for a view.
	 *
	 * @param string $view checkout|cart|account|tracking.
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
	 * Renders the preview document.
	 *
	 * @return void
	 */
	public function render_frame(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to preview the Kanzoo interfaces.', 'kanzoo-commerce-pages' ), 403 );
		}

		check_admin_referer( self::NONCE );

		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( (string) $_GET['view'] ) ) : 'checkout';

		if ( ! in_array( $view, array( 'checkout', 'cart', 'account', 'tracking' ), true ) ) {
			$view = 'checkout';
		}

		self::$active = true;

		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Robots-Tag: noindex, nofollow' );

		$css_url   = CSS_Generator::cached_url();
		$inline_css = '' === $css_url ? CSS_Generator::build() : '';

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
	<?php if ( '' !== $css_url ) : ?>
		<link rel="stylesheet" id="kcp-design-css" href="<?php echo esc_url( $css_url ); ?>">
	<?php else : ?>
		<style id="kcp-design-inline"><?php echo wp_strip_all_tags( $inline_css ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- generated stylesheet, sanitised on save. ?></style>
	<?php endif; ?>
	<style id="kcp-preview-live"></style>
</head>
<body class="kcp-preview-body kcp-active">
	<div class="kcp-preview-banner" role="status">
		<?php esc_html_e( 'Preview with sample data — no order can be placed from this screen.', 'kanzoo-commerce-pages' ); ?>
	</div>
		<?php kcp_get_template( 'preview/' . $view ); ?>
	<script src="<?php echo esc_url( KCP_PLUGIN_URL . 'admin/js/kcp-preview-frame.js?ver=' . KCP_VERSION ); ?>"></script>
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
