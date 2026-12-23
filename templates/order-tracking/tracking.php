<?php
/**
 * Kanzoo order tracking result.
 *
 * Overrides WooCommerce `order/tracking.php`. This template is only reached after
 * `WC_Shortcode_Order_Tracking` has matched the submitted order id with the billing email,
 * so no order data is exposed without that check.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.1
 *
 * @var WC_Order $order Verified order.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_tracking = kcp_controller( 'tracking' );
$kcp_timeline = ( $kcp_tracking instanceof \Kanzoo\CommercePages\Tracking\Tracking && Settings::flag( 'tracking', 'show_timeline' ) )
	? $kcp_tracking->timeline( $order )
	: array();
$kcp_style    = (string) Settings::get( 'tracking', 'timeline_style', 'icons' );
$kcp_details  = $kcp_tracking instanceof \Kanzoo\CommercePages\Tracking\Tracking ? $kcp_tracking->tracking_details( $order ) : array();
$kcp_notes    = $kcp_tracking instanceof \Kanzoo\CommercePages\Tracking\Tracking ? $kcp_tracking->customer_notes( $order ) : array();
$kcp_status   = $kcp_tracking instanceof \Kanzoo\CommercePages\Tracking\Tracking ? $kcp_tracking->status_modifier( $order->get_status() ) : 'info';
?>
<div class="kcp-tracking__result">

	<div class="kcp-tracking__summary">
		<div class="kcp-tracking__summary-head">
			<h2 class="kcp-tracking__order">
				<?php
				printf(
					/* translators: %s: order number. */
					esc_html__( 'Order %s', 'kanzoo-commerce-pages' ),
					'<span class="kcp-tracking__number">#' . esc_html( $order->get_order_number() ) . '</span>'
				);
				?>
			</h2>
			<span class="kcp-badge kcp-badge--<?php echo esc_attr( $kcp_status ); ?>">
				<?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?>
			</span>
		</div>

		<dl class="kcp-tracking__meta">
			<div class="kcp-tracking__meta-item">
				<dt><?php esc_html_e( 'Order date', 'kanzoo-commerce-pages' ); ?></dt>
				<dd><?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?></dd>
			</div>

			<?php if ( $order->get_date_paid() ) : ?>
				<div class="kcp-tracking__meta-item">
					<dt><?php esc_html_e( 'Paid on', 'kanzoo-commerce-pages' ); ?></dt>
					<dd><?php echo esc_html( wc_format_datetime( $order->get_date_paid() ) ); ?></dd>
				</div>
			<?php endif; ?>

			<?php if ( $order->get_shipping_method() ) : ?>
				<div class="kcp-tracking__meta-item">
					<dt><?php esc_html_e( 'Shipping method', 'kanzoo-commerce-pages' ); ?></dt>
					<dd><?php echo esc_html( $order->get_shipping_method() ); ?></dd>
				</div>
			<?php endif; ?>

			<div class="kcp-tracking__meta-item">
				<dt><?php esc_html_e( 'Total', 'kanzoo-commerce-pages' ); ?></dt>
				<dd><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></dd>
			</div>
		</dl>
	</div>

	<?php
	// Kanzoo shows the status as a badge, so WooCommerce's sentence is only printed when an
	// extension changed it through this filter.
	$kcp_sentence = sprintf(
		/* translators: 1: order number, 2: order date, 3: order status. */
		esc_html__( 'Order #%1$s was placed on %2$s and is currently %3$s.', 'kanzoo-commerce-pages' ),
		'<mark class="order-number">' . esc_html( $order->get_order_number() ) . '</mark>',
		'<mark class="order-date">' . esc_html( wc_format_datetime( $order->get_date_created() ) ) . '</mark>',
		'<mark class="order-status">' . esc_html( wc_get_order_status_name( $order->get_status() ) ) . '</mark>'
	);
	$kcp_filtered = (string) apply_filters( 'woocommerce_order_tracking_status', $kcp_sentence, $order );

	if ( $kcp_filtered !== $kcp_sentence ) {
		echo '<p class="order-info kcp-tracking__status">' . wp_kses_post( $kcp_filtered ) . '</p>';
	}
	?>

	<?php if ( $kcp_timeline ) : ?>
		<section class="kcp-timeline kcp-timeline--<?php echo esc_attr( $kcp_style ); ?>" aria-label="<?php esc_attr_e( 'Order progress', 'kanzoo-commerce-pages' ); ?>">
			<ol class="kcp-timeline__list">
				<?php foreach ( $kcp_timeline as $kcp_position => $kcp_event ) : ?>
					<?php
					$kcp_state = isset( $kcp_event['state'] ) ? (string) $kcp_event['state'] : 'pending';
					$kcp_date  = $kcp_event['date'] ?? null;
					?>
					<li class="kcp-timeline__item kcp-timeline__item--<?php echo esc_attr( $kcp_state ); ?>">
						<span class="kcp-timeline__marker" aria-hidden="true">
							<?php
							if ( 'numbers' === $kcp_style ) {
								echo esc_html( (string) ( (int) $kcp_position + 1 ) );
							} elseif ( 'dots' === $kcp_style ) {
								echo '<span class="kcp-timeline__dot"></span>';
							} else {
								echo kcp_icon( isset( $kcp_event['icon'] ) ? (string) $kcp_event['icon'] : 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
							}
							?>
						</span>
						<span class="kcp-timeline__body">
							<span class="kcp-timeline__label"><?php echo esc_html( isset( $kcp_event['label'] ) ? (string) $kcp_event['label'] : '' ); ?></span>
							<?php if ( $kcp_date instanceof WC_DateTime ) : ?>
								<span class="kcp-timeline__date"><?php echo esc_html( wc_format_datetime( $kcp_date ) ); ?></span>
							<?php endif; ?>
							<span class="screen-reader-text">
								<?php
								if ( 'done' === $kcp_state ) {
									esc_html_e( 'Completed', 'kanzoo-commerce-pages' );
								} elseif ( 'current' === $kcp_state ) {
									esc_html_e( 'Current step', 'kanzoo-commerce-pages' );
								} else {
									esc_html_e( 'Upcoming', 'kanzoo-commerce-pages' );
								}
								?>
							</span>
						</span>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
	<?php endif; ?>

	<?php if ( $kcp_details ) : ?>
		<section class="kcp-tracking__shipments">
			<h3 class="kcp-tracking__subtitle"><?php esc_html_e( 'Shipment tracking', 'kanzoo-commerce-pages' ); ?></h3>
			<ul class="kcp-tracking__shipment-list">
				<?php foreach ( $kcp_details as $kcp_row ) : ?>
					<li class="kcp-tracking__shipment">
						<?php if ( '' !== $kcp_row['carrier'] ) : ?>
							<span class="kcp-tracking__carrier"><?php echo esc_html( $kcp_row['carrier'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $kcp_row['number'] ) : ?>
							<span class="kcp-tracking__code"><?php echo esc_html( $kcp_row['number'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $kcp_row['url'] ) : ?>
							<a class="kcp-link" href="<?php echo esc_url( $kcp_row['url'] ); ?>" rel="nofollow noopener" target="_blank">
								<?php esc_html_e( 'Track shipment', 'kanzoo-commerce-pages' ); ?>
							</a>
						<?php endif; ?>
						<?php if ( '' !== $kcp_row['date'] ) : ?>
							<span class="kcp-tracking__date"><?php echo esc_html( $kcp_row['date'] ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<?php if ( $kcp_notes ) : ?>
		<section class="kcp-tracking__notes">
			<h3 class="kcp-tracking__subtitle"><?php esc_html_e( 'Order updates', 'kanzoo-commerce-pages' ); ?></h3>
			<ol class="kcp-notes">
				<?php foreach ( $kcp_notes as $kcp_note ) : ?>
					<li class="kcp-notes__item">
						<p class="kcp-notes__date"><?php echo esc_html( wc_format_datetime( wc_string_to_datetime( (string) $kcp_note->date_created ), get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></p>
						<div class="kcp-notes__text"><?php echo wp_kses_post( wpautop( wptexturize( $kcp_note->content ) ) ); ?></div>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
	<?php endif; ?>

	<?php if ( $kcp_tracking instanceof \Kanzoo\CommercePages\Tracking\Tracking && $kcp_tracking->shows_customer_note( $order ) && $order->get_customer_note() ) : ?>
		<section class="kcp-tracking__customer-note">
			<h3 class="kcp-tracking__subtitle"><?php esc_html_e( 'Your note', 'kanzoo-commerce-pages' ); ?></h3>
			<p><?php echo wp_kses_post( nl2br( wptexturize( $order->get_customer_note() ) ) ); ?></p>
		</section>
	<?php endif; ?>

	<?php
	/**
	 * WooCommerce core hook: renders the order items, totals and — only for the customer
	 * who owns the order — the addresses.
	 */
	do_action( 'woocommerce_view_order', $order->get_id() );
	?>
</div>
