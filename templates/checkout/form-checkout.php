<?php
/**
 * Kanzoo checkout form.
 *
 * Overrides WooCommerce `checkout/form-checkout.php` while the Kanzoo checkout renders.
 * Every WooCommerce action fired by the original template is fired here too, in the same
 * order, so third-party extensions keep working.
 *
 * This template can be overridden by copying it to
 * `yourtheme/kanzoo-commerce-pages/checkout/form-checkout.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var WC_Checkout $checkout Checkout instance supplied by WooCommerce.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_controller = kcp_controller( 'checkout' );
$kcp_settings   = Settings::group( 'checkout' );
$kcp_layout     = 'single' === ( $kcp_settings['layout'] ?? 'split' ) ? 'single' : 'split';
$kcp_heading    = Settings::text( 'checkout', 'heading_text' );

do_action( 'woocommerce_before_checkout_form', $checkout );

// Registration is required and the visitor is not logged in: WooCommerce blocks checkout.
if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) {
	echo wp_kses_post(
		kcp_notice(
			esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to check out.', 'woocommerce' ) ) ),
			'warning'
		)
	);
	return;
}
?>

<div class="kcp-checkout__header">
	<?php if ( ! empty( $kcp_settings['show_logo'] ) && ! empty( $kcp_settings['logo_id'] ) ) : ?>
		<div class="kcp-checkout__logo">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<?php echo wp_get_attachment_image( absint( $kcp_settings['logo_id'] ), 'medium', false, array( 'alt' => esc_attr( get_bloginfo( 'name' ) ) ) ); ?>
			</a>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $kcp_heading ) : ?>
		<h1 class="kcp-checkout__title"><?php echo esc_html( $kcp_heading ); ?></h1>
	<?php endif; ?>

	<?php if ( ! empty( $kcp_settings['show_breadcrumb'] ) ) : ?>
		<nav class="kcp-breadcrumb" aria-label="<?php esc_attr_e( 'Checkout progress', 'kanzoo-commerce-pages' ); ?>">
			<ol class="kcp-breadcrumb__list">
				<li class="kcp-breadcrumb__item">
					<a href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php esc_html_e( 'Cart', 'kanzoo-commerce-pages' ); ?></a>
				</li>
				<li class="kcp-breadcrumb__item kcp-breadcrumb__item--current" aria-current="step">
					<?php esc_html_e( 'Details', 'kanzoo-commerce-pages' ); ?>
				</li>
				<li class="kcp-breadcrumb__item"><?php esc_html_e( 'Payment', 'kanzoo-commerce-pages' ); ?></li>
			</ol>
		</nav>
	<?php endif; ?>
</div>

<form name="checkout" method="post" class="checkout woocommerce-checkout kcp-checkout__form" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" aria-label="<?php esc_attr_e( 'Checkout', 'kanzoo-commerce-pages' ); ?>">

	<div class="kcp-checkout__grid kcp-checkout__grid--<?php echo esc_attr( $kcp_layout ); ?>">

		<div class="kcp-checkout__main">

			<?php if ( $checkout->get_checkout_fields() ) : ?>

				<?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>

				<div class="kcp-customer-details" id="customer_details">

					<?php
					if ( $kcp_controller instanceof \Kanzoo\CommercePages\Checkout\Checkout ) {
						$kcp_controller->render_contact_section( $checkout );
					}

					/**
					 * Renders the delivery section.
					 *
					 * Kanzoo replaces the stock `checkout_form_shipping` callback with its own
					 * renderer, so third-party callbacks on this action still run here.
					 */
					do_action( 'woocommerce_checkout_shipping' );
					?>

					<div class="kcp-shipping-methods-wrap">
						<?php
						if ( $kcp_controller instanceof \Kanzoo\CommercePages\Checkout\Checkout ) {
							$kcp_controller->render_shipping_methods_section();
						}
						?>
					</div>

					<?php
					/**
					 * Renders the billing section.
					 *
					 * Kanzoo replaces the stock `checkout_form_billing` callback with its own
					 * renderer, so third-party callbacks on this action still run here.
					 */
					do_action( 'woocommerce_checkout_billing' );

					kcp_get_template( 'checkout/section-notes', array( 'checkout' => $checkout ) );
					?>

				</div>

				<?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>

			<?php endif; ?>

			<?php do_action( 'kcp_before_payment_methods' ); ?>

			<section class="kcp-section kcp-section--payment" aria-labelledby="kcp-payment-heading">
				<div class="kcp-section__head">
					<h2 class="kcp-section__title" id="kcp-payment-heading"><?php echo esc_html( Settings::text( 'checkout', 'payment_title' ) ); ?></h2>
					<?php if ( '' !== Settings::text( 'checkout', 'payment_help' ) ) : ?>
						<p class="kcp-section__help"><?php echo esc_html( Settings::text( 'checkout', 'payment_help' ) ); ?></p>
					<?php endif; ?>
				</div>
				<?php woocommerce_checkout_payment(); ?>
			</section>

			<?php do_action( 'kcp_after_payment_methods' ); ?>

		</div>

		<div class="kcp-checkout__aside">
			<?php do_action( 'kcp_before_order_summary' ); ?>

			<?php do_action( 'woocommerce_checkout_before_order_review_heading' ); ?>

			<?php
			$kcp_mobile_mode = (string) ( $kcp_settings['mobile_summary'] ?? 'collapsed' );

			// The collapsed state is expressed as a class and only takes effect below the
			// mobile breakpoint. The content is never marked hidden server-side, because on
			// desktop the reveal button is display:none and the summary would be
			// unreachable.
			$kcp_classes = array( 'kcp-summary' );

			if ( ! empty( $kcp_settings['sticky_summary'] ) ) {
				$kcp_classes[] = 'kcp-summary--sticky';
			}

			if ( 'collapsed' === $kcp_mobile_mode ) {
				$kcp_classes[] = 'kcp-summary--collapsed';
			}
			?>
			<div class="<?php echo esc_attr( implode( ' ', $kcp_classes ) ); ?>" data-kcp-summary data-kcp-summary-mode="<?php echo esc_attr( $kcp_mobile_mode ); ?>">
				<button type="button"
					class="kcp-summary__toggle"
					aria-expanded="<?php echo 'collapsed' === $kcp_mobile_mode ? 'false' : 'true'; ?>"
					aria-controls="kcp-summary-body"
					data-kcp-summary-toggle>
					<span class="kcp-summary__toggle-label">
						<?php echo kcp_icon( 'bag', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
						<span class="kcp-summary__toggle-text"><?php esc_html_e( 'Show order summary', 'kanzoo-commerce-pages' ); ?></span>
						<?php echo kcp_icon( 'chevron', 18, 'kcp-summary__chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
					</span>
					<span class="kcp-summary__toggle-total" data-kcp-summary-total><?php echo wp_kses_post( WC()->cart->get_total() ); ?></span>
				</button>

				<h2 id="order_review_heading" class="kcp-summary__title"><?php echo esc_html( Settings::text( 'checkout', 'summary_title' ) ); ?></h2>

				<div class="kcp-summary__content" id="kcp-summary-body">

				<?php do_action( 'woocommerce_checkout_before_order_review' ); ?>

				<div id="order_review" class="woocommerce-checkout-review-order kcp-summary__body">
					<?php
					/**
					 * Renders the order review table.
					 *
					 * The stock `woocommerce_checkout_payment` callback is detached while the
					 * Kanzoo checkout renders because the payment box lives in the left column;
					 * it is called directly there instead.
					 */
					do_action( 'woocommerce_checkout_order_review' );
					?>
				</div>

				<?php do_action( 'woocommerce_checkout_after_order_review' ); ?>

				<?php if ( ! empty( $kcp_settings['show_trust'] ) && '' !== Settings::text( 'checkout', 'trust_text' ) ) : ?>
					<p class="kcp-summary__trust">
						<?php echo kcp_icon( 'lock', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
						<?php echo esc_html( Settings::text( 'checkout', 'trust_text' ) ); ?>
					</p>
				<?php endif; ?>

				</div><!-- .kcp-summary__content -->
			</div>

			<?php do_action( 'kcp_after_order_summary' ); ?>
		</div>

	</div>

</form>

<?php do_action( 'woocommerce_after_checkout_form', $checkout ); ?>
