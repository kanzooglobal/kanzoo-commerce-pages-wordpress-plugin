<?php
/**
 * Checkout empty cart state.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_url = (string) Settings::get( 'checkout', 'empty_cart_button_url', '' );

if ( '' === $kcp_url ) {
	$kcp_shop = wc_get_page_permalink( 'shop' );
	$kcp_url  = is_string( $kcp_shop ) ? $kcp_shop : home_url( '/' );
}
?>
<div class="kcp-empty kcp-empty--checkout">
	<?php wc_print_notices(); ?>

	<div class="kcp-empty__icon" aria-hidden="true">
		<?php echo kcp_icon( 'bag', 40 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
	</div>

	<h2 class="kcp-empty__title"><?php echo esc_html( Settings::text( 'checkout', 'empty_cart_text' ) ); ?></h2>

	<a class="kcp-button kcp-button--primary" href="<?php echo esc_url( $kcp_url ); ?>">
		<?php echo esc_html( Settings::text( 'checkout', 'empty_cart_button_text' ) ); ?>
	</a>
</div>
