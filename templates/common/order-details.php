<?php
/**
 * Kanzoo order details table.
 *
 * Overrides WooCommerce `order/order-details.php`. Used by the order received page, the
 * My Account view-order endpoint and the order tracking result, so all three share one
 * design. Every WooCommerce hook from the original template is fired.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var int  $order_id       Order id.
 * @var bool $show_downloads Whether downloads should be listed.
 */

defined( 'ABSPATH' ) || exit;

$kcp_order = wc_get_order( $order_id );

if ( ! $kcp_order instanceof WC_Order ) {
	return;
}

$kcp_items = $kcp_order->get_items( apply_filters( 'woocommerce_purchase_order_item_types', 'line_item' ) );

$kcp_show_purchase_note = $kcp_order->has_status( apply_filters( 'woocommerce_purchase_note_order_statuses', array( 'completed', 'processing' ) ) );
$kcp_downloads          = $kcp_order->get_downloadable_items();
$kcp_show_downloads     = $kcp_order->has_downloadable_item() && $kcp_order->is_download_permitted() && ( ! isset( $show_downloads ) || $show_downloads );

if ( $kcp_show_downloads ) {
	wc_get_template(
		'order/order-downloads.php',
		array(
			'downloads'  => $kcp_downloads,
			'show_title' => true,
		)
	);
}
?>
<section class="woocommerce-order-details kcp-order-details">
	<?php do_action( 'woocommerce_order_details_before_order_table', $kcp_order ); ?>

	<h2 class="woocommerce-order-details__title kcp-order-details__title"><?php esc_html_e( 'Order details', 'kanzoo-commerce-pages' ); ?></h2>

	<table class="woocommerce-table woocommerce-table--order-details shop_table order_details kcp-order-details__table">
		<thead>
			<tr>
				<th class="woocommerce-table__product-name product-name" scope="col"><?php esc_html_e( 'Product', 'kanzoo-commerce-pages' ); ?></th>
				<th class="woocommerce-table__product-table product-total" scope="col"><?php esc_html_e( 'Total', 'kanzoo-commerce-pages' ); ?></th>
			</tr>
		</thead>

		<tbody>
			<?php
			do_action( 'woocommerce_order_details_before_order_table_items', $kcp_order );

			foreach ( $kcp_items as $kcp_item_id => $kcp_item ) {
				$kcp_product = $kcp_item->get_product();

				wc_get_template(
					'order/order-details-item.php',
					array(
						'order'              => $kcp_order,
						'item_id'            => $kcp_item_id,
						'item'               => $kcp_item,
						'show_purchase_note' => $kcp_show_purchase_note,
						'purchase_note'      => $kcp_product ? $kcp_product->get_purchase_note() : '',
						'product'            => $kcp_product,
					)
				);
			}

			do_action( 'woocommerce_order_details_after_order_table_items', $kcp_order );
			?>
		</tbody>

		<tfoot>
			<?php foreach ( $kcp_order->get_order_item_totals() as $kcp_key => $kcp_total ) : ?>
				<tr class="kcp-order-details__total kcp-order-details__total--<?php echo esc_attr( sanitize_html_class( (string) $kcp_key ) ); ?>">
					<th scope="row"><?php echo esc_html( (string) $kcp_total['label'] ); ?></th>
					<td><?php echo wp_kses_post( (string) $kcp_total['value'] ); ?></td>
				</tr>
			<?php endforeach; ?>

			<?php if ( $kcp_order->get_customer_note() ) : ?>
				<tr class="kcp-order-details__note">
					<th scope="row"><?php esc_html_e( 'Note', 'kanzoo-commerce-pages' ); ?></th>
					<td><?php echo wp_kses_post( nl2br( wptexturize( $kcp_order->get_customer_note() ) ) ); ?></td>
				</tr>
			<?php endif; ?>
		</tfoot>
	</table>

	<?php do_action( 'woocommerce_order_details_after_order_table', $kcp_order ); ?>
</section>

<?php
/**
 * Renders the customer address blocks.
 *
 * @since 1.0.0
 */
do_action( 'woocommerce_after_order_details', $kcp_order );

// Mirrors WooCommerce: addresses are only shown to the customer who owns the order.
$kcp_show_customer_details = is_user_logged_in() && $kcp_order->get_user_id() === get_current_user_id();

// On the tracking page the shop owner can hide the address block entirely.
if ( \Kanzoo\CommercePages\Template_Loader::instance()->is_active( 'tracking' ) && ! \Kanzoo\CommercePages\Settings::flag( 'tracking', 'show_addresses' ) ) {
	$kcp_show_customer_details = false;
}

if ( $kcp_show_customer_details ) {
	wc_get_template( 'order/order-details-customer.php', array( 'order' => $kcp_order ) );
}
