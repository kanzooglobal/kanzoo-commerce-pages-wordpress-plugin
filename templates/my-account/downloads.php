<?php
/**
 * Kanzoo My Account downloads.
 *
 * Overrides WooCommerce `myaccount/downloads.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var array $downloads Available downloads.
 * @var bool  $has_downloads Whether the customer has downloads.
 */

defined( 'ABSPATH' ) || exit;

$kcp_downloads = wc_get_customer_available_downloads( get_current_user_id() );

do_action( 'woocommerce_before_account_downloads', (bool) $kcp_downloads );
?>

<?php if ( $kcp_downloads ) : ?>

	<?php do_action( 'woocommerce_before_available_downloads' ); ?>

	<?php do_action( 'woocommerce_available_downloads', $kcp_downloads ); ?>

	<?php do_action( 'woocommerce_after_available_downloads' ); ?>

<?php else : ?>

	<div class="kcp-empty kcp-empty--downloads woocommerce-Message woocommerce-Message--info woocommerce-info">
		<div class="kcp-empty__icon" aria-hidden="true">
			<?php echo kcp_icon( 'download', 36 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
		</div>
		<h2 class="kcp-empty__title"><?php esc_html_e( 'No downloads available yet', 'kanzoo-commerce-pages' ); ?></h2>
		<p class="kcp-empty__text"><?php esc_html_e( 'Downloadable products you purchase will appear here.', 'kanzoo-commerce-pages' ); ?></p>
		<a class="woocommerce-Button button kcp-button kcp-button--primary" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">
			<?php esc_html_e( 'Browse products', 'kanzoo-commerce-pages' ); ?>
		</a>
	</div>

<?php endif; ?>

<?php do_action( 'woocommerce_after_account_downloads', (bool) $kcp_downloads ); ?>
