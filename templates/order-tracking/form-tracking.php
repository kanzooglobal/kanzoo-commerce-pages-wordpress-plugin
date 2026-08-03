<?php
/**
 * Kanzoo order tracking form.
 *
 * Overrides WooCommerce `order/form-tracking.php`. Field names and the WooCommerce nonce
 * are preserved, so `WC_Shortcode_Order_Tracking` performs the lookup and validates the
 * order id against the billing email exactly as it normally does.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;
?>
<div class="kcp-tracking__form-wrap">
	<div class="kcp-tracking__intro">
		<div class="kcp-tracking__icon" aria-hidden="true">
			<?php echo kcp_icon( 'truck', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
		</div>

		<h1 class="kcp-tracking__title"><?php echo esc_html( Settings::text( 'tracking', 'heading' ) ); ?></h1>

		<?php if ( '' !== Settings::text( 'tracking', 'instructions' ) ) : ?>
			<p class="kcp-tracking__instructions"><?php echo esc_html( Settings::text( 'tracking', 'instructions' ) ); ?></p>
		<?php endif; ?>
	</div>

	<form action="" method="post" class="woocommerce-form woocommerce-form-track-order track_order kcp-form kcp-tracking__form">

		<p class="form-row form-row-wide kcp-field">
			<label for="orderid"><?php esc_html_e( 'Order ID', 'kanzoo-commerce-pages' ); ?></label>
			<input class="input-text" type="text" name="orderid" id="orderid" autocomplete="off" placeholder="<?php esc_attr_e( 'Found in your order confirmation email', 'kanzoo-commerce-pages' ); ?>" value="<?php echo isset( $_REQUEST['orderid'] ) ? esc_attr( sanitize_text_field( wp_unslash( (string) $_REQUEST['orderid'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- repopulating a public lookup field. ?>" />
		</p>

		<p class="form-row form-row-wide kcp-field">
			<label for="order_email"><?php esc_html_e( 'Billing email', 'kanzoo-commerce-pages' ); ?></label>
			<input class="input-text" type="email" name="order_email" id="order_email" autocomplete="email" placeholder="<?php esc_attr_e( 'Email you used during checkout', 'kanzoo-commerce-pages' ); ?>" value="<?php echo isset( $_REQUEST['order_email'] ) ? esc_attr( sanitize_email( wp_unslash( (string) $_REQUEST['order_email'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- repopulating a public lookup field. ?>" />
		</p>

		<div class="clear"></div>

		<p class="form-row kcp-tracking__actions">
			<button type="submit" class="button kcp-button kcp-button--primary kcp-button--block" name="track" value="<?php echo esc_attr( Settings::text( 'tracking', 'button_text' ) ); ?>">
				<?php echo esc_html( Settings::text( 'tracking', 'button_text' ) ); ?>
			</button>
			<?php wp_nonce_field( 'woocommerce-order_tracking', 'woocommerce-order-tracking-nonce' ); ?>
		</p>

	</form>
</div>
