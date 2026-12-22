<?php
/**
 * Kanzoo cart cross-sells.
 *
 * Overrides WooCommerce `cart/cross-sells.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var WC_Product[] $cross_sells Cross-sell products.
 * @var int          $columns     Column count.
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $cross_sells ) ) {
	return;
}

wc_set_loop_prop( 'name', 'cross-sells' );
wc_set_loop_prop( 'columns', apply_filters( 'woocommerce_cross_sells_columns', isset( $columns ) ? (int) $columns : 4 ) );

$kcp_heading = apply_filters( 'woocommerce_product_cross_sells_products_heading', __( 'You may also like', 'kanzoo-commerce-pages' ) );
?>
<section class="cross-sells kcp-cross-sells">
	<?php if ( $kcp_heading ) : ?>
		<h2 class="kcp-cross-sells__title"><?php echo esc_html( $kcp_heading ); ?></h2>
	<?php endif; ?>

	<?php woocommerce_product_loop_start(); ?>

	<?php foreach ( $cross_sells as $kcp_cross_sell ) : ?>
		<?php
		$post_object = get_post( $kcp_cross_sell->get_id() );

		if ( ! $post_object ) {
			continue;
		}

		setup_postdata( $GLOBALS['post'] = $post_object ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, Squiz.PHP.DisallowMultipleAssignments.Found -- mirrors the WooCommerce core template.

		wc_get_template_part( 'content', 'product' );
		?>
	<?php endforeach; ?>

	<?php woocommerce_product_loop_end(); ?>
</section>
<?php
wp_reset_postdata();
