<?php
/**
 * Kanzoo order details line item.
 *
 * Overrides WooCommerce `order/order-details-item.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var WC_Order            $order              Order.
 * @var int                 $item_id            Item id.
 * @var WC_Order_Item       $item               Order item.
 * @var bool                $show_purchase_note Whether to show the purchase note.
 * @var string              $purchase_note      Purchase note.
 * @var WC_Product|false    $product            Product.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! apply_filters( 'woocommerce_order_item_visible', true, $item ) ) {
	return;
}

$kcp_show_image = Settings::flag( 'tracking', 'show_images' );
$kcp_thumbnail  = ( $kcp_show_image && $product instanceof WC_Product )
	? $product->get_image( 'woocommerce_thumbnail', array( 'class' => 'kcp-line__image', 'alt' => '' ) )
	: '';
?>
<tr class="<?php echo esc_attr( apply_filters( 'woocommerce_order_item_class', 'woocommerce-table__line-item order_item kcp-line', $item, $order ) ); ?>">
	<td class="woocommerce-table__product-name product-name kcp-line__cell">
		<div class="kcp-line__inner">
			<?php if ( '' !== $kcp_thumbnail ) : ?>
				<div class="kcp-line__media">
					<?php echo wp_kses_post( $kcp_thumbnail ); ?>
					<span class="kcp-line__badge" aria-hidden="true"><?php echo esc_html( (string) ( $item->get_quantity() + $order->get_qty_refunded_for_item( $item_id ) ) ); ?></span>
				</div>
			<?php endif; ?>

			<div class="kcp-line__info">
				<span class="kcp-line__name">
					<?php
					$kcp_is_visible = $product instanceof WC_Product && $product->is_visible();
					$kcp_permalink  = $kcp_is_visible ? $product->get_permalink( (array) $item ) : '';

					echo wp_kses_post(
						apply_filters(
							'woocommerce_order_item_name',
							$kcp_permalink ? '<a href="' . esc_url( $kcp_permalink ) . '">' . esc_html( $item->get_name() ) . '</a>' : esc_html( $item->get_name() ),
							$item,
							$kcp_is_visible
						)
					);
					?>
				</span>

				<span class="kcp-line__qty product-quantity">
					<?php
					$kcp_quantity = esc_html( (string) $item->get_quantity() );
					$kcp_refunded = $order->get_qty_refunded_for_item( $item_id );

					if ( $kcp_refunded ) {
						// A refunded quantity is negative.
						$kcp_quantity = '<del>' . $kcp_quantity . '</del> <ins>' . esc_html( (string) ( $item->get_quantity() + $kcp_refunded ) ) . '</ins>';
					}

					echo wp_kses_post(
						apply_filters(
							'woocommerce_order_item_quantity_html',
							' <strong class="product-quantity">' . sprintf( '&times;&nbsp;%s', $kcp_quantity ) . '</strong>',
							$item
						)
					);
					?>
				</span>

				<?php do_action( 'woocommerce_order_item_meta_start', $item_id, $item, $order, false ); ?>

				<span class="kcp-line__variation">
					<?php wc_display_item_meta( $item ); ?>
				</span>

				<?php do_action( 'woocommerce_order_item_meta_end', $item_id, $item, $order, false ); ?>
			</div>
		</div>
	</td>

	<td class="woocommerce-table__product-total product-total kcp-line__total">
		<?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?>
	</td>
</tr>

<?php if ( $show_purchase_note && $purchase_note ) : ?>
	<tr class="woocommerce-table__product-purchase-note product-purchase-note kcp-line__note">
		<td colspan="2"><?php echo wp_kses_post( wpautop( do_shortcode( wp_kses_post( $purchase_note ) ) ) ); ?></td>
	</tr>
<?php endif; ?>
