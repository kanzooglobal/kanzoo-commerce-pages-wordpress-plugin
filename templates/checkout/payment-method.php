<?php
/**
 * Kanzoo payment method card.
 *
 * Overrides WooCommerce `checkout/payment-method.php`. Gateway ids are never hardcoded:
 * the card is built entirely from the gateway object, so redirect gateways, hosted field
 * gateways, cash on delivery and any third-party gateway all render the same way and keep
 * their own scripts, fields and tokenisation intact.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var WC_Payment_Gateway $gateway Gateway.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_has_box = $gateway->has_fields() || $gateway->get_description();
$kcp_icon    = Settings::flag( 'checkout', 'show_payment_icons' ) ? $gateway->get_icon() : '';
$kcp_id      = 'payment_method_' . $gateway->id;
?>
<li class="wc_payment_method payment_method_<?php echo esc_attr( $gateway->id ); ?> kcp-gateway">
	<label class="kcp-radio-card kcp-radio-card--gateway" for="<?php echo esc_attr( $kcp_id ); ?>">
		<input id="<?php echo esc_attr( $kcp_id ); ?>"
			type="radio"
			class="input-radio kcp-radio-card__input"
			name="payment_method"
			value="<?php echo esc_attr( $gateway->id ); ?>"
			<?php checked( $gateway->chosen, true ); ?>
			data-order_button_text="<?php echo esc_attr( (string) $gateway->order_button_text ); ?>" />
		<span class="kcp-radio-card__body">
			<span class="kcp-radio-card__title"><?php echo kcp_breakable( wp_kses_post( $gateway->get_title() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped first, only <wbr> is added. ?></span>
		</span>
		<?php if ( $kcp_icon ) : ?>
			<span class="kcp-radio-card__icon"><?php echo $kcp_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Made by the gateway, printed as WooCommerce prints it. Many logos are inline SVG or data images, which wp_kses_post() breaks. ?></span>
		<?php endif; ?>
	</label>

	<?php if ( $kcp_has_box ) : ?>
		<div class="payment_box payment_method_<?php echo esc_attr( $gateway->id ); ?> kcp-gateway__fields"<?php echo $gateway->chosen ? '' : ' style="display:none;"'; ?>>
			<?php $gateway->payment_fields(); ?>
		</div>
	<?php endif; ?>
</li>
