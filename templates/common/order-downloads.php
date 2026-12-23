<?php
/**
 * Kanzoo list of the files a customer can download.
 *
 * Overrides WooCommerce `order/order-downloads.php`, which is printed on the order received page,
 * in an order of the account and on the Downloads page. The columns and their filters are
 * WooCommerce's.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.1
 *
 * @var array $downloads  Files.
 * @var bool  $show_title Set when the list needs a title.
 */

defined( 'ABSPATH' ) || exit;

$kcp_columns = wc_get_account_downloads_columns();
?>
<section class="woocommerce-order-downloads kcp-order-details kcp-downloads">
	<?php if ( isset( $show_title ) ) : ?>
		<h2 class="woocommerce-order-downloads__title kcp-order-details__title"><?php esc_html_e( 'Downloads', 'kanzoo-commerce-pages' ); ?></h2>
	<?php endif; ?>

	<table class="woocommerce-table woocommerce-table--order-downloads shop_table shop_table_responsive order_details kcp-orders">
		<thead>
			<tr>
				<?php foreach ( $kcp_columns as $kcp_column_id => $kcp_column_name ) : ?>
					<th class="<?php echo esc_attr( $kcp_column_id ); ?>" scope="col"><span class="nobr"><?php echo esc_html( $kcp_column_name ); ?></span></th>
				<?php endforeach; ?>
			</tr>
		</thead>

		<tbody>
			<?php foreach ( $downloads as $kcp_download ) : ?>
				<tr>
					<?php foreach ( $kcp_columns as $kcp_column_id => $kcp_column_name ) : ?>
						<td class="<?php echo esc_attr( $kcp_column_id ); ?>" data-title="<?php echo esc_attr( $kcp_column_name ); ?>">
							<?php
							if ( has_action( 'woocommerce_account_downloads_column_' . $kcp_column_id ) ) {
								do_action( 'woocommerce_account_downloads_column_' . $kcp_column_id, $kcp_download );
							} elseif ( 'download-product' === $kcp_column_id ) {
								if ( $kcp_download['product_url'] ) {
									echo '<a href="' . esc_url( $kcp_download['product_url'] ) . '">' . esc_html( $kcp_download['product_name'] ) . '</a>';
								} else {
									echo esc_html( $kcp_download['product_name'] );
								}
							} elseif ( 'download-file' === $kcp_column_id ) {
								echo '<a href="' . esc_url( $kcp_download['download_url'] ) . '" class="woocommerce-MyAccount-downloads-file button alt kcp-button kcp-button--small">' . esc_html( $kcp_download['download_name'] ) . '</a>';
							} elseif ( 'download-remaining' === $kcp_column_id ) {
								echo is_numeric( $kcp_download['downloads_remaining'] ) ? esc_html( $kcp_download['downloads_remaining'] ) : '&infin;';
							} elseif ( 'download-expires' === $kcp_column_id ) {
								if ( ! empty( $kcp_download['access_expires'] ) ) {
									$kcp_expires = strtotime( $kcp_download['access_expires'] );
									echo '<time datetime="' . esc_attr( gmdate( 'Y-m-d', $kcp_expires ) ) . '">' . esc_html( date_i18n( get_option( 'date_format' ), $kcp_expires ) ) . '</time>';
								} else {
									esc_html_e( 'Never', 'kanzoo-commerce-pages' );
								}
							}
							?>
						</td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</section>
