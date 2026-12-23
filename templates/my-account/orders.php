<?php
/**
 * Kanzoo My Account orders.
 *
 * Overrides WooCommerce `myaccount/orders.php`. The WooCommerce class names and actions
 * are preserved so order action buttons added by other plugins keep working.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.1
 *
 * @var WC_Order_Query|stdClass $customer_orders Orders result set.
 * @var bool                    $has_orders      Whether there are orders.
 * @var int                     $current_page    Current page.
 * @var int                     $wp_button_class Theme button class.
 */

defined( 'ABSPATH' ) || exit;

$kcp_account = kcp_controller( 'account' );

do_action( 'woocommerce_before_account_orders', $has_orders );
?>

<?php if ( $has_orders ) : ?>

	<table class="woocommerce-orders-table woocommerce-MyAccount-orders shop_table shop_table_responsive my_account_orders account-orders-table kcp-orders">
		<caption class="screen-reader-text"><?php esc_html_e( 'Your orders', 'kanzoo-commerce-pages' ); ?></caption>
		<thead>
			<tr>
				<?php foreach ( wc_get_account_orders_columns() as $kcp_column_id => $kcp_column_name ) : ?>
					<th class="woocommerce-orders-table__header woocommerce-orders-table__header-<?php echo esc_attr( $kcp_column_id ); ?>" scope="col">
						<span class="nobr"><?php echo esc_html( $kcp_column_name ); ?></span>
					</th>
				<?php endforeach; ?>
			</tr>
		</thead>

		<tbody>
			<?php foreach ( $customer_orders->orders as $kcp_order ) : ?>
				<tr class="woocommerce-orders-table__row woocommerce-orders-table__row--status-<?php echo esc_attr( $kcp_order->get_status() ); ?> order kcp-orders__row">
					<?php foreach ( wc_get_account_orders_columns() as $kcp_column_id => $kcp_column_name ) : ?>
						<td class="woocommerce-orders-table__cell woocommerce-orders-table__cell-<?php echo esc_attr( $kcp_column_id ); ?>" data-title="<?php echo esc_attr( $kcp_column_name ); ?>">
							<?php if ( has_action( 'woocommerce_my_account_my_orders_column_' . $kcp_column_id ) ) : ?>
								<?php do_action( 'woocommerce_my_account_my_orders_column_' . $kcp_column_id, $kcp_order ); ?>

							<?php elseif ( 'order-number' === $kcp_column_id ) : ?>
								<?php /* translators: %s: order number. */ ?>
								<a href="<?php echo esc_url( $kcp_order->get_view_order_url() ); ?>" class="kcp-orders__number" aria-label="<?php echo esc_attr( sprintf( __( 'View order number %s', 'kanzoo-commerce-pages' ), $kcp_order->get_order_number() ) ); ?>">
									<?php echo esc_html( _x( '#', 'hash before order number', 'kanzoo-commerce-pages' ) . $kcp_order->get_order_number() ); ?>
								</a>

							<?php elseif ( 'order-date' === $kcp_column_id ) : ?>
								<time datetime="<?php echo esc_attr( $kcp_order->get_date_created()->date( 'c' ) ); ?>"><?php echo esc_html( wc_format_datetime( $kcp_order->get_date_created() ) ); ?></time>

							<?php elseif ( 'order-status' === $kcp_column_id ) : ?>
								<span class="kcp-badge kcp-badge--<?php echo esc_attr( $kcp_account instanceof \Kanzoo\CommercePages\Account\Account ? $kcp_account->status_modifier( $kcp_order->get_status() ) : 'info' ); ?>">
									<?php echo esc_html( wc_get_order_status_name( $kcp_order->get_status() ) ); ?>
								</span>

							<?php elseif ( 'order-total' === $kcp_column_id ) : ?>
								<?php
								$kcp_count = $kcp_order->get_item_count() - $kcp_order->get_item_count_refunded();
								printf(
									/* translators: 1: formatted order total, 2: item count. */
									esc_html( _n( '%1$s for %2$s item', '%1$s for %2$s items', (int) ceil( $kcp_count ), 'kanzoo-commerce-pages' ) ),
									wp_kses_post( $kcp_order->get_formatted_order_total() ),
									esc_html( (string) $kcp_count )
								);
								?>

							<?php elseif ( 'order-actions' === $kcp_column_id ) : ?>
								<?php
								$kcp_actions = wc_get_account_orders_actions( $kcp_order );

								if ( ! empty( $kcp_actions ) ) {
									foreach ( $kcp_actions as $kcp_key => $kcp_action ) {
										$kcp_classes = 'woocommerce-button button kcp-button kcp-button--small ' . sanitize_html_class( $kcp_key );
										$kcp_label   = ! empty( $kcp_action['aria-label'] )
											? (string) $kcp_action['aria-label']
											/* translators: 1: what the button does, for example "View" or "Cancel", 2: order number. */
											: sprintf( __( '%1$s order %2$s', 'kanzoo-commerce-pages' ), $kcp_action['name'], $kcp_order->get_order_number() );
										echo '<a href="' . esc_url( $kcp_action['url'] ) . '" class="' . esc_attr( $kcp_classes ) . '" aria-label="' . esc_attr( $kcp_label ) . '">' . esc_html( $kcp_action['name'] ) . '</a>';
									}
								}
								?>
							<?php endif; ?>
						</td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php do_action( 'woocommerce_before_account_orders_pagination' ); ?>

	<?php if ( 1 < $customer_orders->max_num_pages ) : ?>
		<nav class="woocommerce-pagination kcp-pagination" aria-label="<?php esc_attr_e( 'Orders pagination', 'kanzoo-commerce-pages' ); ?>">
			<?php if ( 1 !== $current_page ) : ?>
				<a class="woocommerce-button button kcp-button kcp-button--secondary" href="<?php echo esc_url( wc_get_endpoint_url( 'orders', $current_page - 1 ) ); ?>"><?php esc_html_e( 'Previous', 'kanzoo-commerce-pages' ); ?></a>
			<?php endif; ?>

			<?php if ( intval( $customer_orders->max_num_pages ) !== $current_page ) : ?>
				<a class="woocommerce-button button kcp-button kcp-button--secondary" href="<?php echo esc_url( wc_get_endpoint_url( 'orders', $current_page + 1 ) ); ?>"><?php esc_html_e( 'Next', 'kanzoo-commerce-pages' ); ?></a>
			<?php endif; ?>
		</nav>
	<?php endif; ?>

<?php else : ?>

	<div class="kcp-empty kcp-empty--orders woocommerce-message woocommerce-message--info woocommerce-Message woocommerce-Message--info woocommerce-info">
		<div class="kcp-empty__icon" aria-hidden="true">
			<?php echo kcp_icon( 'box', 36 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
		</div>
		<h2 class="kcp-empty__title"><?php esc_html_e( 'No orders yet', 'kanzoo-commerce-pages' ); ?></h2>
		<p class="kcp-empty__text"><?php esc_html_e( 'When you place an order it will appear here.', 'kanzoo-commerce-pages' ); ?></p>
		<a class="woocommerce-Button button kcp-button kcp-button--primary" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">
			<?php esc_html_e( 'Browse products', 'kanzoo-commerce-pages' ); ?>
		</a>
	</div>

<?php endif; ?>

<?php do_action( 'woocommerce_after_account_orders', $has_orders ); ?>
