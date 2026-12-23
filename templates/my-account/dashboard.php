<?php
/**
 * Kanzoo My Account dashboard.
 *
 * Overrides WooCommerce `myaccount/dashboard.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.1
 *
 * @var string $current_user Current user display name supplied by WooCommerce.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_account = kcp_controller( 'account' );
$kcp_cards   = Settings::flag( 'account', 'show_dashboard_cards' );
$kcp_recent  = (int) Settings::get( 'account', 'recent_orders', 3 );
$kcp_orders  = $kcp_account instanceof \Kanzoo\CommercePages\Account\Account ? $kcp_account->recent_orders( $kcp_recent ) : array();
$kcp_customer = new WC_Customer( get_current_user_id() );

// A page that the shop switched off in WooCommerce has no address to link to.
$kcp_has_page = static fn( string $name ): bool => '' !== (string) get_option( 'woocommerce_myaccount_' . $name . '_endpoint', 'on' );
?>
<div class="woocommerce-MyAccount-dashboard kcp-dashboard">

	<p class="kcp-dashboard__intro">
		<?php
		printf(
			/* translators: 1: user display name, 2: logout url. */
			wp_kses_post( __( 'Not %1$s? <a href="%2$s">Sign out</a>', 'kanzoo-commerce-pages' ) ),
			esc_html( wp_get_current_user()->display_name ),
			esc_url( wc_logout_url() )
		);
		?>
	</p>

	<?php if ( $kcp_cards && $kcp_account instanceof \Kanzoo\CommercePages\Account\Account ) : ?>
		<div class="kcp-dashboard__cards">
			<?php if ( $kcp_has_page( 'orders' ) ) : ?>
			<div class="kcp-card kcp-card--stat">
				<span class="kcp-card__icon"><?php echo kcp_icon( 'bag', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				<span class="kcp-card__value"><?php echo esc_html( (string) $kcp_account->order_count() ); ?></span>
				<span class="kcp-card__label"><?php esc_html_e( 'Orders placed', 'kanzoo-commerce-pages' ); ?></span>
				<a class="kcp-card__link" href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>"><?php esc_html_e( 'View orders', 'kanzoo-commerce-pages' ); ?></a>
			</div>
			<?php endif; ?>

			<?php if ( $kcp_has_page( 'downloads' ) ) : ?>
			<div class="kcp-card kcp-card--stat">
				<span class="kcp-card__icon"><?php echo kcp_icon( 'download', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				<span class="kcp-card__value"><?php echo esc_html( (string) $kcp_account->download_count() ); ?></span>
				<span class="kcp-card__label"><?php esc_html_e( 'Downloads available', 'kanzoo-commerce-pages' ); ?></span>
				<a class="kcp-card__link" href="<?php echo esc_url( wc_get_account_endpoint_url( 'downloads' ) ); ?>"><?php esc_html_e( 'View downloads', 'kanzoo-commerce-pages' ); ?></a>
			</div>
			<?php endif; ?>

			<?php if ( $kcp_has_page( 'edit_address' ) ) : ?>
			<div class="kcp-card kcp-card--address">
				<span class="kcp-card__icon"><?php echo kcp_icon( 'pin', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				<span class="kcp-card__label"><?php esc_html_e( 'Shipping address', 'kanzoo-commerce-pages' ); ?></span>
				<address class="kcp-card__address">
					<?php
					$kcp_shipping = $kcp_customer->get_shipping();
					$kcp_formatted = WC()->countries->get_formatted_address( $kcp_shipping );
					echo $kcp_formatted ? wp_kses_post( $kcp_formatted ) : esc_html__( 'No shipping address saved yet.', 'kanzoo-commerce-pages' );
					?>
				</address>
				<a class="kcp-card__link" href="<?php echo esc_url( wc_get_endpoint_url( 'edit-address', 'shipping' ) ); ?>"><?php esc_html_e( 'Edit address', 'kanzoo-commerce-pages' ); ?></a>
			</div>
			<?php endif; ?>

			<?php if ( $kcp_has_page( 'edit_account' ) ) : ?>
			<div class="kcp-card kcp-card--account">
				<span class="kcp-card__icon"><?php echo kcp_icon( 'user', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				<span class="kcp-card__label"><?php esc_html_e( 'Account details', 'kanzoo-commerce-pages' ); ?></span>
				<span class="kcp-card__text"><?php echo esc_html( wp_get_current_user()->user_email ); ?></span>
				<a class="kcp-card__link" href="<?php echo esc_url( wc_get_account_endpoint_url( 'edit-account' ) ); ?>"><?php esc_html_e( 'Edit details', 'kanzoo-commerce-pages' ); ?></a>
			</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $kcp_orders ) : ?>
		<section class="kcp-dashboard__recent">
			<h2 class="kcp-dashboard__subtitle"><?php esc_html_e( 'Recent orders', 'kanzoo-commerce-pages' ); ?></h2>

			<ul class="kcp-order-list">
				<?php foreach ( $kcp_orders as $kcp_order ) : ?>
					<li class="kcp-order-list__item">
						<span class="kcp-order-list__number">
							<a href="<?php echo esc_url( $kcp_order->get_view_order_url() ); ?>"><?php echo esc_html( '#' . $kcp_order->get_order_number() ); ?></a>
						</span>
						<span class="kcp-order-list__date"><?php echo esc_html( wc_format_datetime( $kcp_order->get_date_created() ) ); ?></span>
						<span class="kcp-badge kcp-badge--<?php echo esc_attr( $kcp_account instanceof \Kanzoo\CommercePages\Account\Account ? $kcp_account->status_modifier( $kcp_order->get_status() ) : 'info' ); ?>">
							<?php echo esc_html( wc_get_order_status_name( $kcp_order->get_status() ) ); ?>
						</span>
						<span class="kcp-order-list__total"><?php echo wp_kses_post( $kcp_order->get_formatted_order_total() ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<?php
	/**
	 * WooCommerce core hook: `woocommerce_account_dashboard`.
	 */
	do_action( 'woocommerce_account_dashboard' );

	/**
	 * Deprecated WooCommerce hook kept for backwards compatibility.
	 */
	do_action( 'woocommerce_before_my_account' );
	do_action( 'woocommerce_after_my_account' );
	?>
</div>
