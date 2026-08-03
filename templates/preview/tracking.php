<?php
/**
 * Order tracking preview with sample data.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 */

use Kanzoo\CommercePages\Preview;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_sample = Preview::sample_data();
$kcp_style  = (string) Settings::get( 'tracking', 'timeline_style', 'icons' );

$kcp_events = array(
	array( 'label' => __( 'Order placed', 'kanzoo-commerce-pages' ), 'icon' => 'bag', 'state' => 'done' ),
	array( 'label' => __( 'Payment confirmed', 'kanzoo-commerce-pages' ), 'icon' => 'card', 'state' => 'done' ),
	array( 'label' => __( 'Preparing your order', 'kanzoo-commerce-pages' ), 'icon' => 'box', 'state' => 'current' ),
	array( 'label' => __( 'On the way', 'kanzoo-commerce-pages' ), 'icon' => 'truck', 'state' => 'pending' ),
	array( 'label' => __( 'Completed', 'kanzoo-commerce-pages' ), 'icon' => 'check', 'state' => 'pending' ),
);
?>
<div class="<?php echo esc_attr( kcp_wrapper_classes( 'tracking' ) ); ?>">
	<div class="kcp-checkout__inner">

		<div class="kcp-tracking__form-wrap">
			<div class="kcp-tracking__intro">
				<div class="kcp-tracking__icon"><?php echo kcp_icon( 'truck', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></div>
				<h1 class="kcp-tracking__title"><?php echo esc_html( Settings::text( 'tracking', 'heading' ) ); ?></h1>
				<?php if ( '' !== Settings::text( 'tracking', 'instructions' ) ) : ?>
					<p class="kcp-tracking__instructions"><?php echo esc_html( Settings::text( 'tracking', 'instructions' ) ); ?></p>
				<?php endif; ?>
			</div>

			<div class="kcp-form kcp-tracking__form">
				<p class="form-row kcp-field">
					<label for="kcp-preview-orderid"><?php esc_html_e( 'Order ID', 'kanzoo-commerce-pages' ); ?></label>
					<input type="text" id="kcp-preview-orderid" value="1042" readonly />
				</p>
				<p class="form-row kcp-field">
					<label for="kcp-preview-order-email"><?php esc_html_e( 'Billing email', 'kanzoo-commerce-pages' ); ?></label>
					<input type="email" id="kcp-preview-order-email" value="customer@example.com" readonly />
				</p>
				<p class="form-row kcp-tracking__actions">
					<span class="kcp-button kcp-button--primary kcp-button--block"><?php echo esc_html( Settings::text( 'tracking', 'button_text' ) ); ?></span>
				</p>
			</div>
		</div>

		<div class="kcp-tracking__result" style="margin-top:32px">
			<div class="kcp-tracking__summary">
				<div class="kcp-tracking__summary-head">
					<h2 class="kcp-tracking__order"><?php esc_html_e( 'Order', 'kanzoo-commerce-pages' ); ?> <span class="kcp-tracking__number">#1042</span></h2>
					<span class="kcp-badge kcp-badge--info"><?php esc_html_e( 'Processing', 'kanzoo-commerce-pages' ); ?></span>
				</div>

				<dl class="kcp-tracking__meta">
					<div class="kcp-tracking__meta-item">
						<dt><?php esc_html_e( 'Order date', 'kanzoo-commerce-pages' ); ?></dt>
						<dd><?php echo esc_html( date_i18n( get_option( 'date_format' ) ) ); ?></dd>
					</div>
					<div class="kcp-tracking__meta-item">
						<dt><?php esc_html_e( 'Shipping method', 'kanzoo-commerce-pages' ); ?></dt>
						<dd><?php esc_html_e( 'Standard delivery', 'kanzoo-commerce-pages' ); ?></dd>
					</div>
					<div class="kcp-tracking__meta-item">
						<dt><?php esc_html_e( 'Total', 'kanzoo-commerce-pages' ); ?></dt>
						<dd><?php echo esc_html( (string) $kcp_sample['total'] ); ?></dd>
					</div>
				</dl>
			</div>

			<?php if ( Settings::flag( 'tracking', 'show_timeline' ) ) : ?>
				<section class="kcp-timeline kcp-timeline--<?php echo esc_attr( $kcp_style ); ?>">
					<ol class="kcp-timeline__list">
						<?php foreach ( $kcp_events as $kcp_index => $kcp_event ) : ?>
							<li class="kcp-timeline__item kcp-timeline__item--<?php echo esc_attr( (string) $kcp_event['state'] ); ?>">
								<span class="kcp-timeline__marker">
									<?php
									if ( 'numbers' === $kcp_style ) {
										echo esc_html( (string) ( $kcp_index + 1 ) );
									} elseif ( 'dots' === $kcp_style ) {
										echo '<span class="kcp-timeline__dot"></span>';
									} else {
										echo kcp_icon( (string) $kcp_event['icon'], 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
									}
									?>
								</span>
								<span class="kcp-timeline__body">
									<span class="kcp-timeline__label"><?php echo esc_html( (string) $kcp_event['label'] ); ?></span>
								</span>
							</li>
						<?php endforeach; ?>
					</ol>
				</section>
			<?php endif; ?>

			<section class="kcp-order-details">
				<h2 class="kcp-order-details__title"><?php esc_html_e( 'Order details', 'kanzoo-commerce-pages' ); ?></h2>
				<table class="kcp-order-details__table">
					<tbody>
						<?php foreach ( (array) $kcp_sample['items'] as $kcp_item ) : ?>
							<tr class="kcp-line">
								<td class="kcp-line__cell">
									<div class="kcp-line__inner">
										<?php if ( Settings::flag( 'tracking', 'show_images' ) ) : ?>
											<div class="kcp-line__media">
												<?php echo wp_kses_post( wc_placeholder_img( 'woocommerce_thumbnail', array( 'class' => 'kcp-line__image', 'alt' => '' ) ) ); ?>
												<span class="kcp-line__badge"><?php echo esc_html( (string) $kcp_item['qty'] ); ?></span>
											</div>
										<?php endif; ?>
										<div class="kcp-line__info">
											<span class="kcp-line__name"><?php echo esc_html( (string) $kcp_item['name'] ); ?></span>
											<span class="kcp-line__variation"><?php echo esc_html( (string) $kcp_item['variation'] ); ?></span>
										</div>
									</div>
								</td>
								<td class="kcp-line__total"><?php echo esc_html( (string) $kcp_item['price'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
					<tfoot>
						<?php foreach ( (array) $kcp_sample['totals'] as $kcp_label => $kcp_value ) : ?>
							<tr>
								<th scope="row"><?php echo esc_html( (string) $kcp_label ); ?></th>
								<td><?php echo esc_html( (string) $kcp_value ); ?></td>
							</tr>
						<?php endforeach; ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Total', 'kanzoo-commerce-pages' ); ?></th>
							<td><?php echo esc_html( (string) $kcp_sample['total'] ); ?></td>
						</tr>
					</tfoot>
				</table>
			</section>
		</div>

	</div>
</div>
