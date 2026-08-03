<?php
/**
 * Kanzoo My Account shell.
 *
 * Overrides WooCommerce `myaccount/my-account.php`. The endpoint content is still
 * rendered by `WC_Shortcode_My_Account`, so custom endpoints registered by third-party
 * plugins appear automatically.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 *
 * @var string $current_user Current user login supplied by WooCommerce.
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_account   = kcp_controller( 'account' );
$kcp_nav_style = (string) Settings::get( 'account', 'nav_style', 'sidebar' );
$kcp_position  = (string) Settings::get( 'account', 'sidebar_position', 'left' );
$kcp_endpoint  = WC()->query ? WC()->query->get_current_endpoint() : '';
?>
<div class="kcp-account__grid kcp-account__grid--<?php echo esc_attr( $kcp_nav_style ); ?> kcp-account__grid--<?php echo esc_attr( $kcp_position ); ?>">

	<div class="kcp-account__nav">
		<div class="kcp-account__identity">
			<span class="kcp-account__avatar" aria-hidden="true"><?php echo get_avatar( get_current_user_id(), 44, '', '', array( 'class' => 'kcp-account__avatar-img' ) ); ?></span>
			<span class="kcp-account__greeting">
				<?php echo esc_html( $kcp_account instanceof \Kanzoo\CommercePages\Account\Account ? $kcp_account->greeting() : '' ); ?>
			</span>
		</div>

		<?php do_action( 'woocommerce_account_navigation' ); ?>
	</div>

	<div class="kcp-account__content woocommerce-MyAccount-content" id="kcp-account-content">
		<?php
		/**
		 * Renders the current endpoint. WooCommerce dispatches to the right callback,
		 * including callbacks registered by other plugins.
		 */
		do_action( 'woocommerce_account_content' );
		?>
	</div>

</div>
<?php
unset( $kcp_endpoint );
