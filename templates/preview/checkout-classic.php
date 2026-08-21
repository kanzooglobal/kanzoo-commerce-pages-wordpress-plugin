<?php
/**
 * Classic checkout preview with sample data.
 *
 * Rendered only inside the admin preview frame. No WooCommerce cart, session or order is
 * touched: every value below is static sample content, and no control is operable.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.0
 */

use Kanzoo\CommercePages\Preview;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_sample    = Preview::sample_data();
$kcp_settings  = Settings::group( 'checkout' );
$kcp_full_name = 'full' === ( $kcp_settings['name_mode'] ?? 'first_last' );
$kcp_country   = function_exists( 'WC' ) && WC()->countries
	? ( WC()->countries->countries[ WC()->countries->get_base_country() ] ?? '' )
	: '';
?>
<div class="<?php echo esc_attr( kcp_wrapper_classes( 'checkout' ) ); ?>">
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

		<div class="kcp-checkout__grid kcp-checkout__grid--classic">

			<div class="kcp-checkout__main kcp-classic__main">

				<?php if ( ! empty( $kcp_settings['show_signin'] ) ) : ?>
					<div class="kcp-classic__login">
						<p class="kcp-classic__login-prompt">
							<?php esc_html_e( 'Returning customer?', 'kanzoo-commerce-pages' ); ?>
							<span class="kcp-link"><?php echo esc_html( Settings::text( 'checkout', 'signin_text' ) ); ?></span>
						</p>
					</div>
				<?php endif; ?>

				<section class="kcp-section kcp-section--billing kcp-classic__billing">
					<div class="kcp-section__head">
						<h2 class="kcp-section__title"><?php echo esc_html( Settings::text( 'checkout', 'billing_title' ) ); ?></h2>
					</div>

					<div class="kcp-fields">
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

						<?php if ( ! empty( $kcp_settings['show_company'] ) ) : ?>
							<p class="form-row kcp-field kcp-col-12">
								<label for="kcp-preview-company"><?php esc_html_e( 'Company name (optional)', 'kanzoo-commerce-pages' ); ?></label>
								<input type="text" id="kcp-preview-company" value="" readonly />
							</p>
						<?php endif; ?>

						<p class="form-row kcp-field kcp-field--select kcp-col-12">
							<label for="kcp-preview-country"><?php esc_html_e( 'Country / region', 'kanzoo-commerce-pages' ); ?></label>
							<select id="kcp-preview-country" disabled><option><?php echo esc_html( $kcp_country ); ?></option></select>
						</p>
						<p class="form-row kcp-field kcp-col-12">
							<label for="kcp-preview-address"><?php esc_html_e( 'Street address', 'kanzoo-commerce-pages' ); ?></label>
							<input type="text" id="kcp-preview-address" value="12 Sample Street" readonly />
						</p>
						<p class="form-row kcp-field kcp-col-12">
							<label for="kcp-preview-city"><?php esc_html_e( 'Town / city', 'kanzoo-commerce-pages' ); ?></label>
							<input type="text" id="kcp-preview-city" value="Springfield" readonly />
						</p>
						<p class="form-row kcp-field kcp-field--select kcp-col-6">
							<label for="kcp-preview-state"><?php esc_html_e( 'State / district', 'kanzoo-commerce-pages' ); ?></label>
							<select id="kcp-preview-state" disabled><option><?php esc_html_e( 'Select an option', 'kanzoo-commerce-pages' ); ?></option></select>
						</p>
						<p class="form-row kcp-field kcp-col-6">
							<label for="kcp-preview-post"><?php esc_html_e( 'Postcode', 'kanzoo-commerce-pages' ); ?></label>
							<input type="text" id="kcp-preview-post" value="12345" readonly />
						</p>
						<p class="form-row kcp-field kcp-col-12">
							<label for="kcp-preview-email"><?php esc_html_e( 'Email address', 'kanzoo-commerce-pages' ); ?></label>
							<input type="email" id="kcp-preview-email" value="customer@example.com" readonly />
						</p>
						<p class="form-row kcp-field kcp-col-12">
							<label for="kcp-preview-phone"><?php esc_html_e( 'Phone', 'kanzoo-commerce-pages' ); ?></label>
							<input type="tel" id="kcp-preview-phone" value="555 0100" readonly />
						</p>
					</div>

					<?php if ( ! empty( $kcp_settings['show_marketing'] ) ) : ?>
						<p class="form-row kcp-field kcp-col-12">
							<span class="kcp-checkbox">
								<input type="checkbox" class="kcp-checkbox__input" disabled />
								<span class="kcp-checkbox__label"><?php echo esc_html( Settings::text( 'checkout', 'marketing_label' ) ); ?></span>
							</span>
						</p>
					<?php endif; ?>
				</section>

				<section class="kcp-section kcp-section--delivery kcp-classic__delivery">
					<div class="kcp-section__head">
						<h2 class="kcp-section__title kcp-section__title--toggle">
							<span class="kcp-checkbox kcp-checkbox--heading">
								<input type="checkbox" class="kcp-checkbox__input" disabled />
								<span class="kcp-checkbox__label"><?php echo esc_html( Settings::text( 'checkout', 'ship_different_label' ) ); ?></span>
							</span>
						</h2>
					</div>
				</section>

				<?php if ( ! empty( $kcp_settings['show_order_notes'] ) ) : ?>
					<section class="kcp-section kcp-section--notes">
						<div class="kcp-section__head">
							<h2 class="kcp-section__title"><?php echo esc_html( Settings::text( 'checkout', 'notes_title' ) ); ?></h2>
						</div>
						<div class="kcp-fields">
							<p class="form-row kcp-field kcp-col-12">
								<label for="kcp-preview-notes"><?php esc_html_e( 'Notes about your order, e.g. special notes for delivery.', 'kanzoo-commerce-pages' ); ?></label>
								<textarea id="kcp-preview-notes" rows="3" readonly></textarea>
							</p>
						</div>
					</section>
				<?php endif; ?>

			</div>

			<div class="kcp-checkout__aside kcp-classic__aside">
				<div class="kcp-classic__panel">

					<div class="kcp-classic__panel-head">
						<h2 class="kcp-classic__panel-title"><?php echo esc_html( Settings::text( 'checkout', 'summary_title' ) ); ?></h2>
						<?php if ( ! empty( $kcp_settings['show_edit_cart'] ) ) : ?>
							<span class="kcp-link kcp-classic__edit-cart"><?php echo esc_html( Settings::text( 'checkout', 'edit_cart_text' ) ); ?></span>
						<?php endif; ?>
					</div>

					<div class="kcp-classic__review">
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
													<span class="kcp-line__qty">
														<?php
														printf(
															/* translators: %s: quantity. */
															esc_html__( 'Qty %s', 'kanzoo-commerce-pages' ),
															esc_html( (string) $kcp_item['qty'] )
														);
														?>
													</span>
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
					</div>

					<div class="kcp-classic__shipping">
						<div class="kcp-section__head">
							<h2 class="kcp-section__title"><?php echo esc_html( Settings::text( 'checkout', 'shipping_title' ) ); ?></h2>
						</div>
						<fieldset class="kcp-radio-group kcp-radio-group--shipping">
							<legend class="screen-reader-text"><?php esc_html_e( 'Shipping method', 'kanzoo-commerce-pages' ); ?></legend>
							<?php foreach ( (array) $kcp_sample['shipping'] as $kcp_index => $kcp_rate ) : ?>
								<span class="kcp-radio-card kcp-radio-card--shipping">
									<input type="radio" class="kcp-radio-card__input" name="kcp_preview_shipping_classic" <?php checked( 0, $kcp_index ); ?> disabled />
									<span class="kcp-radio-card__body">
										<span class="kcp-radio-card__title"><?php echo esc_html( (string) $kcp_rate['label'] ); ?></span>
										<span class="kcp-radio-card__meta"><span class="kcp-radio-card__meta-item"><?php echo esc_html( (string) $kcp_rate['desc'] ); ?></span></span>
									</span>
									<span class="kcp-radio-card__price"><?php echo esc_html( (string) $kcp_rate['cost'] ); ?></span>
								</span>
							<?php endforeach; ?>
						</fieldset>
					</div>

					<section class="kcp-section kcp-section--payment kcp-classic__payment">
						<div class="kcp-section__head">
							<h2 class="kcp-section__title"><?php echo esc_html( Settings::text( 'checkout', 'payment_title' ) ); ?></h2>
							<?php if ( '' !== Settings::text( 'checkout', 'payment_help' ) ) : ?>
								<p class="kcp-section__help"><?php echo esc_html( Settings::text( 'checkout', 'payment_help' ) ); ?></p>
							<?php endif; ?>
						</div>

						<div class="kcp-payment">
							<ul class="kcp-payment__methods">
								<?php foreach ( (array) $kcp_sample['gateways'] as $kcp_index => $kcp_gateway ) : ?>
									<li class="kcp-gateway">
										<span class="kcp-radio-card kcp-radio-card--gateway">
											<input type="radio" class="kcp-radio-card__input" name="kcp_preview_gateway_classic" <?php checked( 0, $kcp_index ); ?> disabled />
											<span class="kcp-radio-card__body"><span class="kcp-radio-card__title"><?php echo esc_html( (string) $kcp_gateway['label'] ); ?></span></span>
										</span>
										<?php if ( 0 === $kcp_index ) : ?>
											<div class="kcp-gateway__fields"><p><?php echo esc_html( (string) $kcp_gateway['desc'] ); ?></p></div>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ul>

							<div class="kcp-place-order">
								<?php kcp_get_template( 'preview/part-legal' ); ?>

								<button type="button" class="kcp-button kcp-button--primary kcp-place-order__button" aria-disabled="true" tabindex="-1">
									<span class="kcp-button__label"><?php echo esc_html( Settings::text( 'checkout', 'button_text' ) ); ?></span>
									<?php if ( ! empty( $kcp_settings['button_show_total'] ) ) : ?>
										<span class="kcp-button__total"><?php echo esc_html( (string) $kcp_sample['total'] ); ?></span>
									<?php endif; ?>
								</button>
							</div>
						</div>
					</section>

					<?php kcp_get_template( 'checkout/section-secure' ); ?>

				</div>
			</div>

		</div>
	</div>
</div>
