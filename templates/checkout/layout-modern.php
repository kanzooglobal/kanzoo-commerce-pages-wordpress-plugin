<?php
/**
 * Modern checkout layout.
 *
 * A split arrangement: customer details and payment on the left, a sticky order summary on
 * the right. This is the historic Kanzoo layout and remains the default, so an existing
 * store sees no change when it updates.
 *
 * This template can be overridden by copying it to
 * `yourtheme/kanzoo-commerce-pages/checkout/layout-modern.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.1
 *
 * @var WC_Checkout                                 $checkout   Checkout instance.
 * @var Kanzoo\CommercePages\Checkout\Checkout|null $controller Checkout controller.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! isset( $checkout ) || ! $checkout instanceof WC_Checkout ) {
	return;
}

$kcp_controller = $controller ?? kcp_controller( 'checkout' );
$kcp_settings   = Settings::group( 'checkout' );
$kcp_layout     = 'single' === ( $kcp_settings['layout'] ?? 'split' ) ? 'single' : 'split';
$kcp_wc_address = $kcp_controller instanceof \Kanzoo\CommercePages\Checkout\Checkout && $kcp_controller->uses_woocommerce_addresses();
?>

<?php kcp_get_template( 'checkout/section-header' ); ?>

<?php kcp_get_template( 'checkout/section-login' ); ?>

<form name="checkout" method="post" class="checkout woocommerce-checkout kcp-checkout__form" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" aria-label="<?php esc_attr_e( 'Checkout', 'kanzoo-commerce-pages' ); ?>">

	<div class="kcp-checkout__grid kcp-checkout__grid--<?php echo esc_attr( $kcp_layout ); ?>">

		<div class="kcp-checkout__main">

			<?php if ( $checkout->get_checkout_fields() ) : ?>

				<?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>

				<div class="kcp-customer-details" id="customer_details">

					<?php
					if ( $kcp_wc_address ) {
						// WooCommerce's own forms below include the email and account fields.
						kcp_get_template( 'checkout/classic-login' );
					} elseif ( $kcp_controller instanceof \Kanzoo\CommercePages\Checkout\Checkout ) {
						$kcp_controller->render_contact_section( $checkout );
					}

					/**
					 * Renders the address forms.
					 *
					 * Kanzoo normally replaces the stock `checkout_form_billing` and
					 * `checkout_form_shipping` callbacks with its own renderers. In
					 * WooCommerce-default billing mode it does not, and the two actions fire
					 * in WooCommerce's own order — billing first, then the shipping form
					 * behind WooCommerce's native "Ship to a different address?" checkbox.
					 * Either way both actions fire exactly once, so third-party callbacks on
					 * them keep working.
					 */
					if ( $kcp_wc_address ) {
						do_action( 'woocommerce_checkout_billing' );
					}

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
					if ( $kcp_wc_address ) {
						// WooCommerce's shipping form already printed the order notes.
						kcp_get_template( 'checkout/field-marketing' );
					} else {
						do_action( 'woocommerce_checkout_billing' );
						kcp_get_template( 'checkout/section-notes', array( 'checkout' => $checkout ) );
					}
					?>

				</div>

				<?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>

			<?php endif; ?>

			<?php do_action( 'kcp_before_payment_methods' ); ?>

			<section class="kcp-section kcp-section--payment" aria-labelledby="kcp-payment-heading">
				<div class="kcp-section__head">
					<h2 class="kcp-section__title" id="kcp-payment-heading"><?php echo esc_html( Settings::text( 'checkout', 'payment_title' ) ); ?></h2>
					<?php if ( Settings::flag( 'checkout', 'show_payment_help' ) && '' !== Settings::text( 'checkout', 'payment_help' ) ) : ?>
						<p class="kcp-section__help"><?php echo esc_html( Settings::text( 'checkout', 'payment_help' ) ); ?></p>
					<?php endif; ?>
				</div>
				<?php woocommerce_checkout_payment(); ?>

				<?php
				// On a narrow page the summary starts closed and stands far above. The panel with the
				// payment logos belongs next to the button there. The stylesheet shows one of the two.
				if ( 'static' !== (string) ( $kcp_settings['mobile_summary'] ?? 'collapsed' ) ) {
					echo '<div class="kcp-secure-narrow">';
					kcp_get_template( 'checkout/section-secure' );
					echo '</div>';
				}
				?>
			</section>

			<?php do_action( 'kcp_after_payment_methods' ); ?>

		</div>

		<?php
		// On a narrow page the summary shoppers can open sits above the form. The one that is
		// always visible stays below it.
		$kcp_mobile_mode = (string) ( $kcp_settings['mobile_summary'] ?? 'collapsed' );
		?>
		<div class="kcp-checkout__aside<?php echo 'static' === $kcp_mobile_mode ? '' : ' kcp-checkout__aside--top'; ?>">
			<?php do_action( 'kcp_before_order_summary' ); ?>

			<?php do_action( 'woocommerce_checkout_before_order_review_heading' ); ?>

			<?php
			// The collapsed state is expressed as a class and only takes effect below the
			// mobile breakpoint. The content is never marked hidden server-side, because on
			// desktop the reveal button is display:none and the summary would be
			// unreachable.
			$kcp_classes = array( 'kcp-summary' );

			if ( ! empty( $kcp_settings['sticky_summary'] ) ) {
				$kcp_classes[] = 'kcp-summary--sticky';
			}

			// Both can be opened and closed. They differ in how they start.
			if ( 'static' !== $kcp_mobile_mode ) {
				$kcp_classes[] = 'kcp-summary--collapsed';
			}

			if ( 'expanded' === $kcp_mobile_mode ) {
				$kcp_classes[] = 'is-open';
			}
			?>
			<noscript><style>.kcp-page .kcp-summary__content{display:block!important}</style></noscript>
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

				<?php
				/*
				 * The Secure Checkout block carries its own caption, so showing the older
				 * trust message as well stacks two sentences that say the same thing.
				 */
				$kcp_secure_on = Settings::flag( 'legal', 'secure_enable' ) && '' !== Settings::text( 'legal', 'secure_caption' );
				?>

				<?php if ( ! $kcp_secure_on && ! empty( $kcp_settings['show_trust'] ) && '' !== Settings::text( 'checkout', 'trust_text' ) ) : ?>
					<p class="kcp-summary__trust">
						<?php echo kcp_icon( 'lock', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
						<?php echo esc_html( Settings::text( 'checkout', 'trust_text' ) ); ?>
					</p>
				<?php endif; ?>

				<?php kcp_get_template( 'checkout/section-secure' ); ?>

				</div><!-- .kcp-summary__content -->
			</div>

			<?php do_action( 'kcp_after_order_summary' ); ?>
		</div>

	</div>

</form>
