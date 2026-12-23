<?php
/**
 * Checkout preview with sample data.
 *
 * Rendered only inside the admin preview frame. No WooCommerce cart, session or order is
 * touched: every value below is static sample content.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 */

use Kanzoo\CommercePages\Preview;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( 'classic' === Settings::get( 'checkout', 'layout_mode', 'modern' ) ) {
	kcp_get_template( 'preview/checkout-classic' );
	return;
}

$kcp_sample   = Preview::sample_data();
$kcp_settings = Settings::group( 'checkout' );
$kcp_layout   = 'single' === ( $kcp_settings['layout'] ?? 'split' ) ? 'single' : 'split';
$kcp_full_name = 'full' === ( $kcp_settings['name_mode'] ?? 'first_last' );
?>
<?php kcp_open_wrapper( 'checkout' ); ?>
	<div class="kcp-checkout__inner">

		<div class="kcp-checkout__header">
			<?php if ( '' !== Settings::text( 'checkout', 'heading_text' ) ) : ?>
				<h1 class="kcp-checkout__title"><?php echo esc_html( Settings::text( 'checkout', 'heading_text' ) ); ?></h1>
			<?php endif; ?>

			<?php if ( ! empty( $kcp_settings['show_breadcrumb'] ) ) : ?>
				<nav class="kcp-breadcrumb" aria-label="<?php esc_attr_e( 'Checkout progress', 'kanzoo-commerce-pages' ); ?>">
					<ol class="kcp-breadcrumb__list">
						<li class="kcp-breadcrumb__item"><?php esc_html_e( 'Cart', 'kanzoo-commerce-pages' ); ?></li>
						<li class="kcp-breadcrumb__item kcp-breadcrumb__item--current"><?php esc_html_e( 'Details', 'kanzoo-commerce-pages' ); ?></li>
						<li class="kcp-breadcrumb__item"><?php esc_html_e( 'Payment', 'kanzoo-commerce-pages' ); ?></li>
					</ol>
				</nav>
			<?php endif; ?>
		</div>

		<div class="kcp-checkout__grid kcp-checkout__grid--<?php echo esc_attr( $kcp_layout ); ?>">

			<div class="kcp-checkout__main">

				<section class="kcp-section kcp-section--contact">
					<div class="kcp-section__head">
						<h2 class="kcp-section__title"><?php echo esc_html( Settings::text( 'checkout', 'contact_title' ) ); ?></h2>
						<?php if ( ! empty( $kcp_settings['show_signin'] ) ) : ?>
							<span class="kcp-link"><?php echo esc_html( Settings::text( 'checkout', 'signin_text' ) ); ?></span>
						<?php endif; ?>
					</div>

					<div class="kcp-fields">
						<p class="form-row kcp-field kcp-col-12">
							<label for="kcp-preview-email"><?php esc_html_e( 'Email address', 'kanzoo-commerce-pages' ); ?></label>
							<input type="email" id="kcp-preview-email" value="customer@example.com" readonly />
						</p>
					</div>

					<?php if ( ! empty( $kcp_settings['show_marketing'] ) ) : ?>
						<p class="form-row kcp-field kcp-col-12">
							<label class="kcp-checkbox">
								<input type="checkbox" class="kcp-checkbox__input" disabled />
								<span class="kcp-checkbox__label"><?php echo esc_html( Settings::text( 'checkout', 'marketing_label' ) ); ?></span>
							</label>
						</p>
					<?php endif; ?>
				</section>

				<section class="kcp-section kcp-section--delivery">
					<div class="kcp-section__head">
						<h2 class="kcp-section__title"><?php echo esc_html( Settings::text( 'checkout', 'delivery_title' ) ); ?></h2>
					</div>

					<div class="kcp-fields">
						<p class="form-row kcp-field kcp-field--select kcp-col-12">
							<label for="kcp-preview-country"><?php esc_html_e( 'Country / region', 'kanzoo-commerce-pages' ); ?></label>
							<select id="kcp-preview-country" disabled>
								<option><?php echo esc_html( function_exists( 'WC' ) && WC()->countries ? ( WC()->countries->countries[ WC()->countries->get_base_country() ] ?? '' ) : '' ); ?></option>
							</select>
						</p>
						<?php if ( $kcp_full_name ) : ?>
							<p class="form-row kcp-field kcp-col-12">
								<label for="kcp-preview-name"><?php esc_html_e( 'Full name', 'kanzoo-commerce-pages' ); ?></label>
								<input type="text" id="kcp-preview-name" value="Alex Morgan" readonly />
							</p>
						<?php else : ?>
							<p class="form-row kcp-field kcp-col-6">
								<label for="kcp-preview-first"><?php esc_html_e( 'First name', 'kanzoo-commerce-pages' ); ?></label>
								<input type="text" id="kcp-preview-first" value="Alex" readonly />
							</p>
							<p class="form-row kcp-field kcp-col-6">
								<label for="kcp-preview-last"><?php esc_html_e( 'Last name', 'kanzoo-commerce-pages' ); ?></label>
								<input type="text" id="kcp-preview-last" value="Morgan" readonly />
							</p>
						<?php endif; ?>
						<p class="form-row kcp-field kcp-col-12">
							<label for="kcp-preview-address"><?php esc_html_e( 'Address', 'kanzoo-commerce-pages' ); ?></label>
							<input type="text" id="kcp-preview-address" value="12 Sample Street" readonly />
						</p>
						<p class="form-row kcp-field kcp-col-12">
							<label for="kcp-preview-address2"><?php esc_html_e( 'Apartment, suite, etc. (optional)', 'kanzoo-commerce-pages' ); ?></label>
							<input type="text" id="kcp-preview-address2" value="" readonly />
						</p>
						<p class="form-row kcp-field kcp-col-4">
							<label for="kcp-preview-city"><?php esc_html_e( 'City', 'kanzoo-commerce-pages' ); ?></label>
							<input type="text" id="kcp-preview-city" value="Springfield" readonly />
						</p>
						<p class="form-row kcp-field kcp-field--select kcp-col-4">
							<label for="kcp-preview-state"><?php esc_html_e( 'State / region', 'kanzoo-commerce-pages' ); ?></label>
							<select id="kcp-preview-state" disabled><option><?php esc_html_e( 'Select an option', 'kanzoo-commerce-pages' ); ?></option></select>
						</p>
						<p class="form-row kcp-field kcp-col-4">
							<label for="kcp-preview-post"><?php esc_html_e( 'Postal code', 'kanzoo-commerce-pages' ); ?></label>
							<input type="text" id="kcp-preview-post" value="12345" readonly />
						</p>
					</div>
				</section>

				<section class="kcp-section kcp-section--shipping">
					<div class="kcp-section__head">
						<h2 class="kcp-section__title"><?php echo esc_html( Settings::text( 'checkout', 'shipping_title' ) ); ?></h2>
					</div>

					<fieldset class="kcp-radio-group kcp-radio-group--shipping">
						<legend class="screen-reader-text"><?php esc_html_e( 'Shipping method', 'kanzoo-commerce-pages' ); ?></legend>
						<?php foreach ( (array) $kcp_sample['shipping'] as $kcp_index => $kcp_rate ) : ?>
							<label class="kcp-radio-card kcp-radio-card--shipping" for="kcp-preview-ship-<?php echo esc_attr( (string) $kcp_index ); ?>">
								<input type="radio" class="kcp-radio-card__input" name="kcp_preview_shipping" id="kcp-preview-ship-<?php echo esc_attr( (string) $kcp_index ); ?>" <?php checked( 0, $kcp_index ); ?> disabled />
								<span class="kcp-radio-card__body">
									<span class="kcp-radio-card__title"><?php echo esc_html( (string) $kcp_rate['label'] ); ?></span>
									<span class="kcp-radio-card__meta"><span class="kcp-radio-card__meta-item"><?php echo esc_html( (string) $kcp_rate['desc'] ); ?></span></span>
								</span>
								<span class="kcp-radio-card__price"><?php echo esc_html( (string) $kcp_rate['cost'] ); ?></span>
							</label>
						<?php endforeach; ?>
					</fieldset>
				</section>

				<section class="kcp-section kcp-section--billing">
					<div class="kcp-section__head">
						<h2 class="kcp-section__title"><?php echo esc_html( Settings::text( 'checkout', 'billing_title' ) ); ?></h2>
					</div>

					<fieldset class="kcp-radio-group kcp-radio-group--billing">
						<legend class="screen-reader-text"><?php esc_html_e( 'Billing address', 'kanzoo-commerce-pages' ); ?></legend>
						<label class="kcp-radio-card" for="kcp-preview-billing-same">
							<input type="radio" class="kcp-radio-card__input" name="kcp_preview_billing" id="kcp-preview-billing-same" checked disabled />
							<span class="kcp-radio-card__body"><span class="kcp-radio-card__title"><?php esc_html_e( 'Same as delivery address', 'kanzoo-commerce-pages' ); ?></span></span>
						</label>
						<label class="kcp-radio-card" for="kcp-preview-billing-other">
							<input type="radio" class="kcp-radio-card__input" name="kcp_preview_billing" id="kcp-preview-billing-other" disabled />
							<span class="kcp-radio-card__body"><span class="kcp-radio-card__title"><?php esc_html_e( 'Use a different billing address', 'kanzoo-commerce-pages' ); ?></span></span>
						</label>
					</fieldset>
				</section>

				<section class="kcp-section kcp-section--payment">
					<div class="kcp-section__head">
						<h2 class="kcp-section__title"><?php echo esc_html( Settings::text( 'checkout', 'payment_title' ) ); ?></h2>
						<?php if ( Settings::flag( 'checkout', 'show_payment_help' ) && '' !== Settings::text( 'checkout', 'payment_help' ) ) : ?>
							<p class="kcp-section__help"><?php echo esc_html( Settings::text( 'checkout', 'payment_help' ) ); ?></p>
						<?php endif; ?>
					</div>

					<div class="kcp-payment">
						<ul class="kcp-payment__methods">
							<?php foreach ( (array) $kcp_sample['gateways'] as $kcp_index => $kcp_gateway ) : ?>
								<li class="kcp-gateway">
									<label class="kcp-radio-card kcp-radio-card--gateway" for="kcp-preview-gateway-<?php echo esc_attr( (string) $kcp_index ); ?>">
										<input type="radio" class="kcp-radio-card__input" name="kcp_preview_gateway" id="kcp-preview-gateway-<?php echo esc_attr( (string) $kcp_index ); ?>" <?php checked( 0, $kcp_index ); ?> disabled />
										<span class="kcp-radio-card__body"><span class="kcp-radio-card__title"><?php echo esc_html( (string) $kcp_gateway['label'] ); ?></span></span>
									</label>
									<?php if ( 0 === $kcp_index ) : ?>
										<div class="kcp-gateway__fields"><p><?php echo esc_html( (string) $kcp_gateway['desc'] ); ?></p></div>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>

						<div class="kcp-place-order">
							<?php kcp_get_template( 'preview/part-legal' ); ?>

							<button type="button" class="kcp-button kcp-button--primary kcp-place-order__button"<?php echo empty( $kcp_settings['button_show_total'] ) ? '' : ' data-kcp-total="' . esc_attr( (string) $kcp_sample['total'] ) . '"'; ?> aria-disabled="true" tabindex="-1"><?php echo esc_html( Settings::text( 'checkout', 'button_text' ) ); ?></button>
						</div>
					</div>
				</section>

			</div>

			<?php $kcp_mobile_mode = (string) ( $kcp_settings['mobile_summary'] ?? 'collapsed' ); ?>
			<div class="kcp-checkout__aside<?php echo 'static' === $kcp_mobile_mode ? '' : ' kcp-checkout__aside--top'; ?>">
				<div class="kcp-summary<?php echo ! empty( $kcp_settings['sticky_summary'] ) ? ' kcp-summary--sticky' : ''; ?><?php echo 'static' === $kcp_mobile_mode ? '' : ' kcp-summary--collapsed'; ?><?php echo 'expanded' === $kcp_mobile_mode ? ' is-open' : ''; ?>">
					<div class="kcp-summary__toggle" aria-hidden="true">
						<span class="kcp-summary__toggle-label">
							<?php echo kcp_icon( 'bag', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
							<span class="kcp-summary__toggle-text"><?php 'collapsed' === $kcp_mobile_mode ? esc_html_e( 'Show order summary', 'kanzoo-commerce-pages' ) : esc_html_e( 'Hide order summary', 'kanzoo-commerce-pages' ); ?></span>
							<?php echo kcp_icon( 'chevron', 18, 'kcp-summary__chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
						</span>
					</div>
					<h2 class="kcp-summary__title"><?php echo esc_html( Settings::text( 'checkout', 'summary_title' ) ); ?></h2>

					<div class="kcp-summary__content">
						<table class="shop_table kcp-summary__table">
							<tbody>
								<?php foreach ( (array) $kcp_sample['items'] as $kcp_item ) : ?>
									<tr class="cart_item kcp-line">
										<td class="product-name kcp-line__cell">
											<div class="kcp-line__inner">
												<?php if ( ! empty( $kcp_settings['show_thumbnails'] ) ) : ?>
													<div class="kcp-line__media">
														<?php echo wp_kses_post( wc_placeholder_img( 'woocommerce_thumbnail', array( 'class' => 'kcp-line__image', 'alt' => '' ) ) ); ?>
														<?php if ( ! empty( $kcp_settings['show_qty_badge'] ) ) : ?>
															<span class="kcp-line__badge"><?php echo esc_html( (string) $kcp_item['qty'] ); ?></span>
														<?php endif; ?>
													</div>
												<?php endif; ?>
												<div class="kcp-line__info">
													<span class="kcp-line__name"><?php echo esc_html( (string) $kcp_item['name'] ); ?></span>
													<span class="kcp-line__variation"><?php echo esc_html( (string) $kcp_item['variation'] ); ?></span>
												</div>
											</div>
										</td>
										<td class="product-total kcp-line__total"><?php echo esc_html( (string) $kcp_item['price'] ); ?></td>
									</tr>
								<?php endforeach; ?>

								<?php if ( ! empty( $kcp_settings['show_coupon'] ) ) : ?>
									<tr class="kcp-coupon-row">
										<td class="kcp-coupon-cell" colspan="2">
											<div class="kcp-coupon">
												<div class="kcp-coupon__row">
													<input type="text" class="kcp-coupon__input" placeholder="<?php esc_attr_e( 'Discount code', 'kanzoo-commerce-pages' ); ?>" disabled />
													<button type="button" class="kcp-button kcp-button--secondary kcp-coupon__apply" aria-disabled="true" tabindex="-1"><?php esc_html_e( 'Apply', 'kanzoo-commerce-pages' ); ?></button>
												</div>
											</div>
										</td>
									</tr>
								<?php endif; ?>
							</tbody>

							<tfoot>
								<?php foreach ( (array) $kcp_sample['totals'] as $kcp_label => $kcp_value ) : ?>
									<tr>
										<th scope="row"><?php echo esc_html( (string) $kcp_label ); ?></th>
										<td><?php echo esc_html( (string) $kcp_value ); ?></td>
									</tr>
								<?php endforeach; ?>
								<tr class="order-total kcp-summary__total">
									<th scope="row"><?php esc_html_e( 'Total', 'kanzoo-commerce-pages' ); ?></th>
									<td><?php echo esc_html( (string) $kcp_sample['total'] ); ?></td>
								</tr>
							</tfoot>
						</table>

						<?php if ( ! empty( $kcp_settings['show_trust'] ) && '' !== Settings::text( 'checkout', 'trust_text' ) ) : ?>
							<p class="kcp-summary__trust">
								<?php echo kcp_icon( 'lock', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
								<?php echo esc_html( Settings::text( 'checkout', 'trust_text' ) ); ?>
							</p>
						<?php endif; ?>

						<?php kcp_get_template( 'checkout/section-secure' ); ?>
					</div>
				</div>
			</div>

		</div>
	</div>
<?php kcp_close_wrapper(); ?>
