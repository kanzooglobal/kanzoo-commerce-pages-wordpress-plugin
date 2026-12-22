<?php
/**
 * Kanzoo My Account navigation.
 *
 * Overrides WooCommerce `myaccount/navigation.php`. Menu items come from
 * `wc_get_account_menu_items()`, so endpoints added by other plugins are included and
 * keep working.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_account    = kcp_controller( 'account' );
$kcp_items      = wc_get_account_menu_items();
$kcp_show_icons = Settings::flag( 'account', 'nav_icons' );
$kcp_mobile_nav = (string) Settings::get( 'account', 'mobile_nav', 'dropdown' );

do_action( 'woocommerce_before_account_navigation' );
?>
<nav class="woocommerce-MyAccount-navigation kcp-account-nav kcp-account-nav--<?php echo esc_attr( $kcp_mobile_nav ); ?>" aria-label="<?php esc_attr_e( 'Account pages', 'kanzoo-commerce-pages' ); ?>">

	<?php if ( 'dropdown' === $kcp_mobile_nav ) : ?>
		<button type="button" class="kcp-account-nav__toggle" aria-expanded="false" aria-controls="kcp-account-nav-list" data-kcp-account-nav-toggle>
			<span class="kcp-account-nav__toggle-text"><?php esc_html_e( 'Account menu', 'kanzoo-commerce-pages' ); ?></span>
			<?php echo kcp_icon( 'chevron', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
		</button>
	<?php endif; ?>

	<ul class="kcp-account-nav__list" id="kcp-account-nav-list">
		<?php foreach ( $kcp_items as $kcp_endpoint => $kcp_label ) : ?>
			<?php $kcp_is_active = function_exists( 'wc_is_current_account_menu_item' ) ? wc_is_current_account_menu_item( $kcp_endpoint ) : str_contains( wc_get_account_menu_item_classes( $kcp_endpoint ), 'is-active' ); ?>
			<li class="woocommerce-MyAccount-navigation-link woocommerce-MyAccount-navigation-link--<?php echo esc_attr( $kcp_endpoint ); ?> kcp-account-nav__item<?php echo $kcp_is_active ? ' is-active' : ''; ?>">
				<a class="kcp-account-nav__link" href="<?php echo esc_url( wc_get_account_endpoint_url( $kcp_endpoint ) ); ?>"<?php echo $kcp_is_active ? ' aria-current="page"' : ''; ?>>
					<?php if ( $kcp_show_icons && $kcp_account instanceof \Kanzoo\CommercePages\Account\Account ) : ?>
						<span class="kcp-account-nav__icon"><?php echo kcp_icon( $kcp_account->endpoint_icon( (string) $kcp_endpoint ), 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
					<?php endif; ?>
					<span class="kcp-account-nav__label"><?php echo esc_html( $kcp_label ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</nav>
<?php
do_action( 'woocommerce_after_account_navigation' );
