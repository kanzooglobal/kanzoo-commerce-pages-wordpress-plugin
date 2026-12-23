<?php
/**
 * Shipping rates for one package, rendered as selectable cards.
 *
 * Overrides WooCommerce `cart/cart-shipping.php`. The row keeps the WooCommerce class
 * names, the `shipping_method[index]` input names and the `woocommerce_after_shipping_rate`
 * action so the stock checkout and cart scripts, and shipping extensions, keep working.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.1
 *
 * @var array               $package                  Shipping package.
 * @var bool                $show_package_details     Whether to show the package contents.
 * @var string              $package_details          Package contents summary.
 * @var string              $package_name             Package name.
 * @var int                 $index                    Package index.
 * @var WC_Shipping_Rate[]  $available_methods        Available rates.
 * @var string              $chosen_method            Chosen rate id.
 * @var string              $formatted_destination    Formatted destination.
 * @var bool                $has_calculated_shipping  Whether shipping has been calculated.
 * @var bool                $show_shipping_calculator Whether to show the calculator.
 */

defined( 'ABSPATH' ) || exit;

$kcp_available = isset( $available_methods ) && is_array( $available_methods ) ? $available_methods : array();
$kcp_index     = isset( $index ) ? (int) $index : 0;
$kcp_chosen    = isset( $chosen_method ) ? (string) $chosen_method : '';
$kcp_packages  = function_exists( 'WC' ) && WC()->shipping() ? count( WC()->shipping()->get_packages() ) : 1;

/*
 * WooCommerce stores the contents of the package on every rate, for the order screen in the
 * admin. The shopper already sees the products, so that one line is left out. It is found by its
 * value, written the way WooCommerce writes it: its name depends on the language of the visit
 * in which the rate was calculated.
 */
$kcp_contents = array();

foreach ( (array) ( $package['contents'] ?? array() ) as $kcp_item ) {
	if ( isset( $kcp_item['data'], $kcp_item['quantity'] ) && $kcp_item['data'] instanceof WC_Product ) {
		$kcp_contents[] = $kcp_item['data']->get_name() . ' &times; ' . $kcp_item['quantity'];
	}
}

$kcp_contents = wc_clean( implode( ', ', $kcp_contents ) );

/**
 * Formats the cost of a shipping rate, respecting the store tax display settings.
 *
 * @param WC_Shipping_Rate $rate Rate.
 * @return string
 */
$kcp_format_cost = static function ( WC_Shipping_Rate $rate ): string {
	$cost = (float) $rate->get_cost();
	$tax  = (float) $rate->get_shipping_tax();

	if ( $cost <= 0 ) {
		return '<span class="kcp-radio-card__free">' . esc_html__( 'Free', 'kanzoo-commerce-pages' ) . '</span>';
	}

	if ( WC()->cart && WC()->cart->display_prices_including_tax() ) {
		$html = wc_price( $cost + $tax );
		if ( $tax > 0 && ! wc_prices_include_tax() ) {
			$html .= ' <small class="tax_label">' . WC()->countries->inc_tax_or_vat() . '</small>';
		}

		return $html;
	}

	$html = wc_price( $cost );
	if ( $tax > 0 && wc_prices_include_tax() ) {
		$html .= ' <small class="tax_label">' . WC()->countries->ex_tax_or_vat() . '</small>';
	}

	return $html;
};
?>
<tr class="woocommerce-shipping-totals shipping kcp-shipping-row">
	<td class="kcp-shipping-cell" colspan="2">

		<?php if ( $kcp_packages > 1 && ! empty( $package_name ) ) : ?>
			<p class="kcp-shipping__package"><?php echo esc_html( (string) $package_name ); ?></p>
		<?php endif; ?>

		<?php if ( $kcp_available ) : ?>

			<fieldset class="kcp-radio-group kcp-radio-group--shipping" data-kcp-shipping-package="<?php echo esc_attr( (string) $kcp_index ); ?>">
				<legend class="screen-reader-text"><?php esc_html_e( 'Shipping method', 'kanzoo-commerce-pages' ); ?></legend>

				<?php foreach ( $kcp_available as $kcp_method ) : ?>
					<?php
					$kcp_slug = sanitize_title( $kcp_method->id );
					$kcp_id   = 'shipping_method_' . $kcp_index . '_' . $kcp_slug;
					$kcp_meta = array_diff( array_filter( (array) $kcp_method->get_meta_data(), 'is_scalar' ), array( '', $kcp_contents ) );
					$kcp_note = kcp_shipping_method_note( $kcp_method );
					?>
					<label class="kcp-radio-card kcp-radio-card--shipping" for="<?php echo esc_attr( $kcp_id ); ?>">
						<input type="radio"
							name="shipping_method[<?php echo esc_attr( (string) $kcp_index ); ?>]"
							data-index="<?php echo esc_attr( (string) $kcp_index ); ?>"
							id="<?php echo esc_attr( $kcp_id ); ?>"
							value="<?php echo esc_attr( $kcp_method->id ); ?>"
							class="shipping_method kcp-radio-card__input"
							<?php checked( $kcp_chosen, $kcp_method->id ); ?> />
						<span class="kcp-radio-card__body">
							<span class="kcp-radio-card__title"><?php echo wp_kses_post( $kcp_method->get_label() ); ?></span>
							<?php if ( '' !== $kcp_note ) : ?>
								<span class="kcp-radio-card__meta"><?php echo wp_kses_post( $kcp_note ); ?></span>
							<?php endif; ?>
							<?php if ( $kcp_meta ) : ?>
								<span class="kcp-radio-card__meta">
									<?php foreach ( $kcp_meta as $kcp_meta_key => $kcp_meta_value ) : ?>
										<span class="kcp-radio-card__meta-item"><?php echo wp_kses_post( wp_strip_all_tags( (string) $kcp_meta_key ) . ': ' . wp_strip_all_tags( (string) $kcp_meta_value ) ); ?></span>
									<?php endforeach; ?>
								</span>
							<?php endif; ?>
						</span>
						<span class="kcp-radio-card__price"><?php echo wp_kses_post( $kcp_format_cost( $kcp_method ) ); ?></span>
					</label>
					<?php do_action( 'woocommerce_after_shipping_rate', $kcp_method, $kcp_index ); ?>
				<?php endforeach; ?>
			</fieldset>

		<?php elseif ( ! empty( $has_calculated_shipping ) && ! empty( $formatted_destination ) ) : ?>

			<?php
			$kcp_none = sprintf(
				/* translators: %s: shipping destination. */
				esc_html__( 'No shipping options are available for %s. Please check the address, or contact us if you need help.', 'kanzoo-commerce-pages' ),
				'<strong>' . esc_html( (string) $formatted_destination ) . '</strong>'
			);

			// WooCommerce uses a different filter on the cart page than at checkout.
			$kcp_none = is_cart()
				? apply_filters( 'woocommerce_cart_no_shipping_available_html', $kcp_none, $formatted_destination )
				: apply_filters( 'woocommerce_no_shipping_available_html', $kcp_none );

			echo wp_kses_post( kcp_notice( $kcp_none, 'warning' ) );
			?>

		<?php elseif ( is_cart() && 'no' === get_option( 'woocommerce_enable_shipping_calc' ) ) : ?>

			<p class="kcp-shipping__prompt"><?php echo wp_kses_post( apply_filters( 'woocommerce_shipping_not_enabled_on_cart_html', esc_html__( 'Shipping costs are calculated during checkout.', 'kanzoo-commerce-pages' ) ) ); ?></p>

		<?php else : ?>

			<p class="kcp-shipping__prompt">
				<?php
				echo wp_kses_post(
					apply_filters(
						'woocommerce_shipping_may_be_available_html',
						esc_html__( 'Enter your delivery address to see the available shipping options.', 'kanzoo-commerce-pages' )
					)
				);
				?>
			</p>

		<?php endif; ?>

		<?php if ( ! empty( $show_package_details ) && ! empty( $package_details ) ) : ?>
			<p class="kcp-shipping__details"><small><?php echo esc_html( (string) $package_details ); ?></small></p>
		<?php endif; ?>

		<?php
		$kcp_calculated = ! empty( $has_calculated_shipping ) && ! empty( $formatted_destination );

		if ( $kcp_available && $kcp_calculated && is_cart() ) {
			// On the checkout page the address is right there.
			printf(
				'<p class="woocommerce-shipping-destination kcp-shipping__destination">%s</p>',
				wp_kses_post(
					sprintf(
						/* translators: %s: the place the delivery price is for. */
						esc_html__( 'Shipping to %s.', 'kanzoo-commerce-pages' ),
						'<strong>' . esc_html( (string) $formatted_destination ) . '</strong>'
					)
				)
			);
		} elseif ( $kcp_available && is_cart() ) {
			/** This filter is documented in WooCommerce: templates/cart/cart-shipping.php. */
			$kcp_estimate = (string) apply_filters( 'woocommerce_shipping_estimate_html', '' );

			if ( '' !== $kcp_estimate ) {
				echo '<p class="woocommerce-shipping-destination kcp-shipping__destination">' . wp_kses_post( $kcp_estimate ) . '</p>';
			}
		}

		if ( ! empty( $show_shipping_calculator ) ) {
			woocommerce_shipping_calculator( $kcp_calculated ? __( 'Change address', 'kanzoo-commerce-pages' ) : '' );
		}
		?>
	</td>
</tr>
