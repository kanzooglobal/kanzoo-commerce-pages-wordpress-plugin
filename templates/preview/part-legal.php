<?php
/**
 * Legal area, as it appears in the admin preview.
 *
 * Uses the real Legal service so the preview shows the store's actual policy links and
 * consent wording rather than invented sample text. No form is submitted from the preview
 * frame, so the checkbox is inert.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.0
 */

use Kanzoo\CommercePages\Legal;
use Kanzoo\CommercePages\Plugin;

defined( 'ABSPATH' ) || exit;

$kcp_legal = Plugin::instance()->get( 'legal' );

if ( ! $kcp_legal instanceof Legal ) {
	return;
}

$kcp_message = $kcp_legal->message();
$kcp_consent = $kcp_legal->consent_required();

if ( '' === $kcp_message && ! $kcp_consent ) {
	return;
}
?>
<div class="kcp-legal">
	<?php if ( $kcp_consent ) : ?>
		<p class="kcp-legal__consent">
			<span class="kcp-checkbox">
				<input type="checkbox" class="kcp-checkbox__input" disabled />
				<span class="kcp-checkbox__label"><?php echo wp_kses_post( $kcp_legal->consent_label() ); ?></span>
			</span>
		</p>
	<?php endif; ?>

	<?php if ( '' !== $kcp_message ) : ?>
		<p class="kcp-legal__message"><?php echo wp_kses_post( $kcp_message ); ?></p>
	<?php endif; ?>
</div>
