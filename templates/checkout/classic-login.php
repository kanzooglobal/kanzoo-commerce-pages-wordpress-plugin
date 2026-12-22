<?php
/**
 * Classic checkout sign in affordance.
 *
 * Opens the sign in panel from `checkout/section-login.php`, which sits above the checkout
 * form so returning customers do not have to leave the page.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.5
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( is_user_logged_in() || ! Settings::flag( 'checkout', 'show_signin' ) ) {
	return;
}
?>
<div class="kcp-classic__login">
	<p class="kcp-classic__login-prompt">
		<?php esc_html_e( 'Returning customer?', 'kanzoo-commerce-pages' ); ?>
		<button type="button" class="kcp-link kcp-signin-toggle" aria-expanded="false" aria-controls="kcp-login-panel" data-kcp-login-toggle>
			<?php echo esc_html( Settings::text( 'checkout', 'signin_text' ) ); ?>
		</button>
	</p>
</div>
