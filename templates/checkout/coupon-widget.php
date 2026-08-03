<?php
/**
 * Discount code widget for the checkout summary.
 *
 * This is not a `<form>` element because it renders inside the WooCommerce checkout form
 * and nested forms are invalid HTML. It posts to the standard WooCommerce
 * `apply_coupon` / `remove_coupon` AJAX endpoints with their own nonces, so coupon
 * validation, notices and totals stay entirely with WooCommerce.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

if ( ! wc_coupons_enabled() ) {
	return;
}

$kcp_applied = WC()->cart ? WC()->cart->get_applied_coupons() : array();
?>
<div class="kcp-coupon" data-kcp-coupon>
	<div class="kcp-coupon__row">
		<label class="screen-reader-text" for="kcp_coupon_code"><?php esc_html_e( 'Discount code or gift card', 'kanzoo-commerce-pages' ); ?></label>
		<input type="text"
			id="kcp_coupon_code"
			class="kcp-coupon__input"
			placeholder="<?php esc_attr_e( 'Discount code', 'kanzoo-commerce-pages' ); ?>"
			autocomplete="off"
			data-kcp-coupon-input />
		<button type="button"
			class="kcp-button kcp-button--secondary kcp-coupon__apply"
			data-kcp-coupon-apply
			data-nonce="<?php echo esc_attr( wp_create_nonce( 'apply-coupon' ) ); ?>">
			<?php esc_html_e( 'Apply', 'kanzoo-commerce-pages' ); ?>
		</button>
	</div>

	<div class="kcp-coupon__feedback" role="status" aria-live="polite" data-kcp-coupon-feedback></div>

	<?php if ( $kcp_applied ) : ?>
		<ul class="kcp-coupon__list">
			<?php foreach ( $kcp_applied as $kcp_code ) : ?>
				<li class="kcp-coupon__item">
					<span class="kcp-coupon__tag">
						<?php echo kcp_icon( 'tag', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
						<?php echo esc_html( wc_format_coupon_code( $kcp_code ) ); ?>
					</span>
					<button type="button"
						class="kcp-coupon__remove"
						data-kcp-coupon-remove="<?php echo esc_attr( $kcp_code ); ?>"
						data-nonce="<?php echo esc_attr( wp_create_nonce( 'remove-coupon' ) ); ?>"
						aria-label="
						<?php
						/* translators: %s: coupon code. */
						echo esc_attr( sprintf( __( 'Remove discount code %s', 'kanzoo-commerce-pages' ), wc_format_coupon_code( $kcp_code ) ) );
						?>
						">
						<?php echo kcp_icon( 'x', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
					</button>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
