<?php
/**
 * Kanzoo My Account addresses.
 *
 * Overrides WooCommerce `myaccount/my-address.php`.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

$kcp_customer_id = get_current_user_id();

if ( ! wc_ship_to_billing_address_only() && wc_shipping_enabled() ) {
	$kcp_addresses = apply_filters(
		'woocommerce_my_account_get_addresses',
		array(
			'billing'  => __( 'Billing address', 'kanzoo-commerce-pages' ),
			'shipping' => __( 'Shipping address', 'kanzoo-commerce-pages' ),
		),
		$kcp_customer_id
	);
} else {
	$kcp_addresses = apply_filters(
		'woocommerce_my_account_get_addresses',
		array( 'billing' => __( 'Billing address', 'kanzoo-commerce-pages' ) ),
		$kcp_customer_id
	);
}

$kcp_formatted = array();

foreach ( array_keys( $kcp_addresses ) as $kcp_name ) {
	$kcp_formatted[ $kcp_name ] = wc_get_account_formatted_address( $kcp_name );
}

$kcp_copy_from = array(
	'billing'  => 'shipping',
	'shipping' => 'billing',
);

$kcp_columns = 1 === count( $kcp_addresses ) ? 1 : 2;
?>
<p class="kcp-addresses__intro">
	<?php echo esc_html( apply_filters( 'woocommerce_my_account_my_address_description', __( 'The following addresses will be used on the checkout page by default.', 'kanzoo-commerce-pages' ) ) ); ?>
</p>

<div class="woocommerce-Addresses u-columns woocommerce-Addresses col<?php echo esc_attr( (string) $kcp_columns ); ?>-set addresses kcp-addresses">
	<?php foreach ( $kcp_addresses as $kcp_name => $kcp_title ) : ?>
		<?php
		$kcp_address = $kcp_formatted[ $kcp_name ];
		$kcp_source  = $kcp_copy_from[ $kcp_name ] ?? '';

		// WooCommerce 11.4 added a link that copies the other address into an empty one.
		$kcp_can_copy = ! $kcp_address && $kcp_source && ! empty( $kcp_formatted[ $kcp_source ] ) && is_callable( array( 'WC_Form_Handler', 'get_copy_address_url' ) );
		?>
		<div class="woocommerce-Address kcp-card kcp-card--address">
			<header class="woocommerce-Address-title title kcp-card__head">
				<h3 class="kcp-card__title"><?php echo esc_html( $kcp_title ); ?></h3>
				<a href="<?php echo esc_url( wc_get_endpoint_url( 'edit-address', $kcp_name ) ); ?>" class="edit kcp-card__link">
					<?php
					echo $kcp_address ? esc_html__( 'Edit', 'kanzoo-commerce-pages' ) : esc_html__( 'Add', 'kanzoo-commerce-pages' );
					?>
				</a>
			</header>

			<?php if ( $kcp_can_copy ) : ?>
				<p class="woocommerce-Address-copy">
					<a href="<?php echo esc_url( WC_Form_Handler::get_copy_address_url( $kcp_name ) ); ?>" class="copy no-prefetch kcp-link" rel="nofollow">
						<?php
						/* translators: %s: title of the address being copied, e.g. "Billing address". */
						printf( esc_html__( 'Copy %s', 'kanzoo-commerce-pages' ), esc_html( $kcp_addresses[ $kcp_source ] ) );
						?>
					</a>
				</p>
			<?php endif; ?>

			<address class="kcp-card__address">
				<?php
				echo $kcp_address // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce escapes the formatted address.
					? wp_kses_post( $kcp_address )
					: esc_html__( 'You have not set up this type of address yet.', 'kanzoo-commerce-pages' );

				do_action( 'woocommerce_my_account_after_my_address', $kcp_name );
				?>
			</address>
		</div>
	<?php endforeach; ?>
</div>
