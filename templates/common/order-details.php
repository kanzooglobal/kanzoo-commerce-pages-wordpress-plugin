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
 * @var WC_Order|null $order Order that is not in the database, used by the admin preview.
 */

defined( 'ABSPATH' ) || exit;

$kcp_order = isset( $order ) && \Kanzoo\CommercePages\Preview\Sample::is_sample( $order ) ? $order : wc_get_order( $order_id );

if ( ! $kcp_order instanceof WC_Order ) {
	return;
}

// The address and the action links are only for the customer who owns the order: this template also
// serves the public tracking page, and the links carry the order key.
$kcp_is_owner = is_user_logged_in() && $kcp_order->get_user_id() === get_current_user_id();

// A guest proves with the secret key in the link that the order is theirs, as in WooCommerce.
$kcp_key      = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- compared with the order key, changes nothing.
$kcp_is_guest = ! is_user_logged_in() && 0 === $kcp_order->get_user_id() && '' !== $kcp_key && hash_equals( $kcp_order->get_order_key(), $kcp_key );

$kcp_actions = $kcp_is_owner || $kcp_is_guest ? array_diff_key( wc_get_account_orders_actions( $kcp_order ), array( 'view' => true ) ) : array();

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

// On the tracking page a setting decides about the customer's note, and the page has a block for it.
$kcp_note     = $kcp_order->get_customer_note();
$kcp_tracking = \Kanzoo\CommercePages\Template_Loader::instance()->is_active( 'tracking' ) ? kcp_controller( 'tracking' ) : null;

if ( $kcp_tracking instanceof \Kanzoo\CommercePages\Tracking\Tracking && ! $kcp_tracking->note_belongs_in_table( $kcp_order ) ) {
	$kcp_note = '';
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

			<?php if ( $kcp_note ) : ?>
				<tr class="kcp-order-details__note">
					<th scope="row"><?php esc_html_e( 'Note', 'kanzoo-commerce-pages' ); ?></th>
					<td><?php echo wp_kses_post( nl2br( wptexturize( $kcp_note ) ) ); ?></td>
				</tr>
			<?php endif; ?>

			<?php if ( $kcp_actions ) : ?>
				<tr class="kcp-order-details__actions">
					<th scope="row" class="order-actions--heading"><?php esc_html_e( 'Actions', 'kanzoo-commerce-pages' ); ?></th>
					<td>
						<?php foreach ( $kcp_actions as $kcp_key => $kcp_action ) : ?>
							<a href="<?php echo esc_url( $kcp_action['url'] ); ?>" class="woocommerce-button button kcp-button kcp-button--secondary <?php echo esc_attr( sanitize_html_class( (string) $kcp_key ) ); ?> order-actions-button"><?php echo esc_html( $kcp_action['name'] ); ?></a>
						<?php endforeach; ?>
					</td>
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

// On the tracking page the shop owner can hide the address block entirely.
$kcp_show_customer_details = $kcp_is_owner || $kcp_is_guest;

if ( \Kanzoo\CommercePages\Template_Loader::instance()->is_active( 'tracking' ) && ! \Kanzoo\CommercePages\Settings::flag( 'tracking', 'show_addresses' ) ) {
	$kcp_show_customer_details = false;
}

if ( $kcp_show_customer_details ) {
	wc_get_template( 'order/order-details-customer.php', array( 'order' => $kcp_order ) );
}
