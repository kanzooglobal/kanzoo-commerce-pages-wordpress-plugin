<?php
/**
 * Kanzoo checkout legal area.
 *
 * The single authoritative place where store policies are surfaced at checkout. There is
 * one consent control at most: when WooCommerce is configured to require terms acceptance
 * it renders its own checkbox from `checkout/terms.php` and this template renders none.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.0
 *
 * @var Kanzoo\CommercePages\Legal $legal Legal service.
 */

use Kanzoo\CommercePages\Legal;

defined( 'ABSPATH' ) || exit;

if ( ! isset( $legal ) || ! $legal instanceof Legal ) {
	return;
}

$kcp_message  = $legal->message();
$kcp_consent  = $legal->consent_required();
$kcp_checked  = false;

if ( $kcp_consent ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- repopulating the form after a failed submission; cast to bool only.
	$kcp_checked = ! empty( $_POST[ Legal::CONSENT_FIELD ] );
}

if ( '' === $kcp_message && ! $kcp_consent ) {
	return;
}
?>
<div class="kcp-legal">
	<?php if ( $kcp_consent ) : ?>
		<p class="kcp-legal__consent form-row validate-required">
			<label class="kcp-checkbox" for="<?php echo esc_attr( Legal::CONSENT_FIELD ); ?>">
				<input
					type="checkbox"
					class="kcp-checkbox__input"
					name="<?php echo esc_attr( Legal::CONSENT_FIELD ); ?>"
					id="<?php echo esc_attr( Legal::CONSENT_FIELD ); ?>"
					value="1"
					<?php checked( $kcp_checked ); ?>
				/>
				<span class="kcp-checkbox__box" aria-hidden="true"></span>
				<span class="kcp-checkbox__label"><?php echo wp_kses_post( $legal->consent_label() ); ?><span class="required" aria-hidden="true"> *</span></span>
			</label>
		</p>
	<?php endif; ?>

	<?php if ( '' !== $kcp_message ) : ?>
		<p class="kcp-legal__message"><?php echo wp_kses_post( $kcp_message ); ?></p>
	<?php endif; ?>
</div>
