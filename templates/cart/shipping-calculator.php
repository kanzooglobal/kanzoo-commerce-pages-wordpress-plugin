<?php
/**
 * Kanzoo shipping calculator.
 *
 * Overrides WooCommerce `cart/shipping-calculator.php`. Field names, the nonce and the
 * `calc_shipping` submit name are preserved so WooCommerce processes the form exactly as
 * it normally would.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.1
 *
 * @var string $button_text Button label.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! Settings::flag( 'cart', 'show_shipping_calculator' ) ) {
	return;
}

$kcp_link = isset( $button_text ) && '' !== (string) $button_text ? (string) $button_text : __( 'Estimate shipping', 'kanzoo-commerce-pages' );
?>
<?php // Not `shipping-calculator-form`: WooCommerce hides that when the page loads, and the button is in here too. ?>
<div class="kcp-shipping-calc" id="kcp-shipping-calculator">
	<button type="button" class="kcp-link shipping-calculator-button" aria-expanded="false" aria-controls="kcp-shipping-calculator-fields" data-kcp-calc-toggle>
		<?php echo esc_html( $kcp_link ); ?>
	</button>

	<form class="woocommerce-shipping-calculator kcp-shipping-calc__fields" id="kcp-shipping-calculator-fields" action="<?php echo esc_url( wc_get_cart_url() ); ?>" method="post" hidden>
		<?php do_action( 'woocommerce_before_shipping_calculator' ); ?>

		<?php if ( apply_filters( 'woocommerce_shipping_calculator_enable_country', true ) ) : ?>
		<p class="form-row form-row-wide kcp-field" id="calc_shipping_country_field">
			<label for="calc_shipping_country"><?php esc_html_e( 'Country / region', 'kanzoo-commerce-pages' ); ?></label>
			<select name="calc_shipping_country" id="calc_shipping_country" class="country_to_state country_select" rel="calc_shipping_state">
				<option value=""><?php esc_html_e( 'Select a country / region…', 'kanzoo-commerce-pages' ); ?></option>
				<?php foreach ( WC()->countries->get_shipping_countries() as $kcp_key => $kcp_value ) : ?>
					<option value="<?php echo esc_attr( $kcp_key ); ?>" <?php selected( WC()->customer->get_shipping_country(), $kcp_key ); ?>><?php echo esc_html( $kcp_value ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php endif; ?>

		<?php if ( apply_filters( 'woocommerce_shipping_calculator_enable_state', true ) ) : ?>
		<p class="form-row form-row-wide kcp-field" id="calc_shipping_state_field">
			<?php
			$kcp_country = WC()->customer->get_shipping_country();
			$kcp_states  = WC()->countries->get_states( $kcp_country );
			$kcp_current = WC()->customer->get_shipping_state();

			if ( is_array( $kcp_states ) && empty( $kcp_states ) ) {
				?>
				<input type="hidden" name="calc_shipping_state" id="calc_shipping_state" />
				<?php
			} elseif ( is_array( $kcp_states ) ) {
				?>
				<label for="calc_shipping_state"><?php esc_html_e( 'State / County', 'kanzoo-commerce-pages' ); ?></label>
				<select name="calc_shipping_state" class="state_select" id="calc_shipping_state" data-placeholder="<?php esc_attr_e( 'State / County', 'kanzoo-commerce-pages' ); ?>">
					<option value=""><?php esc_html_e( 'Select an option…', 'kanzoo-commerce-pages' ); ?></option>
					<?php foreach ( $kcp_states as $kcp_state_key => $kcp_state_value ) : ?>
						<option value="<?php echo esc_attr( $kcp_state_key ); ?>" <?php selected( $kcp_current, $kcp_state_key ); ?>><?php echo esc_html( $kcp_state_value ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php
			} else {
				?>
				<label for="calc_shipping_state"><?php esc_html_e( 'State / County', 'kanzoo-commerce-pages' ); ?></label>
				<input type="text" class="input-text" value="<?php echo esc_attr( $kcp_current ); ?>" name="calc_shipping_state" id="calc_shipping_state" />
				<?php
			}
			?>
		</p>
		<?php endif; ?>

		<?php if ( apply_filters( 'woocommerce_shipping_calculator_enable_city', true ) ) : ?>
			<p class="form-row form-row-wide kcp-field" id="calc_shipping_city_field">
				<label for="calc_shipping_city"><?php esc_html_e( 'City', 'kanzoo-commerce-pages' ); ?></label>
				<input type="text" class="input-text" value="<?php echo esc_attr( WC()->customer->get_shipping_city() ); ?>" name="calc_shipping_city" id="calc_shipping_city" />
			</p>
		<?php endif; ?>

		<?php if ( apply_filters( 'woocommerce_shipping_calculator_enable_postcode', true ) ) : ?>
			<p class="form-row form-row-wide kcp-field" id="calc_shipping_postcode_field">
				<label for="calc_shipping_postcode"><?php esc_html_e( 'Postcode / ZIP', 'kanzoo-commerce-pages' ); ?></label>
				<input type="text" class="input-text" value="<?php echo esc_attr( WC()->customer->get_shipping_postcode() ); ?>" name="calc_shipping_postcode" id="calc_shipping_postcode" />
			</p>
		<?php endif; ?>

		<p class="kcp-shipping-calc__actions">
			<button type="submit" name="calc_shipping" value="1" class="button kcp-button kcp-button--secondary"><?php esc_html_e( 'Update', 'kanzoo-commerce-pages' ); ?></button>
		</p>

		<?php wp_nonce_field( 'woocommerce-shipping-calculator', 'woocommerce-shipping-calculator-nonce' ); ?>

		<?php do_action( 'woocommerce_after_shipping_calculator' ); ?>
	</form>
</div>
