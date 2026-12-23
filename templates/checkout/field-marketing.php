<?php
/**
 * Marketing consent checkbox.
 *
 * Shared by every checkout layout. Never pre-ticked and never required. The hidden field says
 * that the box was on the form: a box that is not ticked is not sent at all.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.0
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! Settings::flag( 'checkout', 'show_marketing' ) ) {
	return;
}
?>
<p class="form-row kcp-field kcp-field--checkbox kcp-col-12">
	<label class="woocommerce-form__label woocommerce-form__label-for-checkbox kcp-checkbox" for="kcp_marketing_optin">
		<input class="woocommerce-form__input woocommerce-form__input-checkbox kcp-checkbox__input"
			type="checkbox"
			name="kcp_marketing_optin"
			id="kcp_marketing_optin"
			value="1"
			<?php checked( ! empty( $_POST['kcp_marketing_optin'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- repopulating a non-authoritative checkbox after a failed submission. ?> />
		<span class="kcp-checkbox__label"><?php echo esc_html( Settings::text( 'checkout', 'marketing_label' ) ); ?></span>
	</label>
	<input type="hidden" name="kcp_marketing_shown" value="1" />
</p>
