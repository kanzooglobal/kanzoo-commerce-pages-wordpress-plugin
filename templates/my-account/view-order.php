<?php
/**
 * Kanzoo view order.
 *
 * Overrides WooCommerce `myaccount/view-order.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var int      $order_id Order id.
 * @var WC_Order $order    Order.
 */

defined( 'ABSPATH' ) || exit;

$kcp_account = kcp_controller( 'account' );
$kcp_notes   = $order->get_customer_order_notes();
?>
<div class="kcp-view-order">
	<div class="kcp-view-order__head">
		<h2 class="kcp-view-order__title">
			<?php
			printf(
				/* translators: %s: order number. */
				esc_html__( 'Order %s', 'kanzoo-commerce-pages' ),
				'<span class="kcp-view-order__number">#' . esc_html( $order->get_order_number() ) . '</span>'
			);
			?>
		</h2>

		<span class="kcp-badge kcp-badge--<?php echo esc_attr( $kcp_account instanceof \Kanzoo\CommercePages\Account\Account ? $kcp_account->status_modifier( $order->get_status() ) : 'info' ); ?>">
			<?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?>
		</span>
	</div>

	<p class="kcp-view-order__meta">
		<?php
		printf(
			/* translators: %s: order date. */
			esc_html__( 'Placed on %s', 'kanzoo-commerce-pages' ),
			'<time datetime="' . esc_attr( $order->get_date_created()->date( 'c' ) ) . '">' . esc_html( wc_format_datetime( $order->get_date_created() ) ) . '</time>'
		);
		?>
	</p>

	<?php if ( $kcp_notes ) : ?>
		<section class="kcp-view-order__notes">
			<h3 class="kcp-view-order__subtitle"><?php esc_html_e( 'Order updates', 'kanzoo-commerce-pages' ); ?></h3>
			<ol class="woocommerce-OrderUpdates commentlist notes kcp-notes">
				<?php foreach ( $kcp_notes as $kcp_note ) : ?>
					<li class="woocommerce-OrderUpdate comment note kcp-notes__item">
						<div class="woocommerce-OrderUpdate-inner comment_container">
							<div class="woocommerce-OrderUpdate-text comment-text">
								<p class="woocommerce-OrderUpdate-meta meta kcp-notes__date"><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $kcp_note->comment_date ) ) ); ?></p>
								<div class="woocommerce-OrderUpdate-description description kcp-notes__text">
									<?php echo wpautop( wptexturize( wp_kses_post( $kcp_note->comment_content ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitised above. ?>
								</div>
							</div>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
	<?php endif; ?>

	<?php do_action( 'woocommerce_view_order', $order_id ); ?>
</div>
