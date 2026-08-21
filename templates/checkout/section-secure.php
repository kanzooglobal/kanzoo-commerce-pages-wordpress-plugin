<?php
/**
 * Secure checkout reassurance block.
 *
 * The image is whatever the shop owner selected in the media library. No payment marks
 * are bundled with the plugin, because which cards or wallets a store genuinely accepts is
 * decided by its gateways, not by us.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.0
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! Settings::flag( 'legal', 'secure_enable' ) ) {
	return;
}

$kcp_heading  = Settings::text( 'legal', 'secure_heading' );
$kcp_caption  = Settings::text( 'legal', 'secure_caption' );
$kcp_image_id = absint( Settings::get( 'legal', 'secure_image_id', 0 ) );
$kcp_width    = absint( Settings::get( 'legal', 'secure_image_width', 320 ) );
$kcp_image    = $kcp_image_id > 0
	? wp_get_attachment_image(
		$kcp_image_id,
		'large',
		false,
		array(
			'class'   => 'kcp-secure__image',
			'alt'     => '',
			'loading' => 'lazy',
		)
	)
	: '';

if ( '' === $kcp_heading && '' === $kcp_caption && '' === $kcp_image ) {
	return;
}
?>
<div class="kcp-secure">
	<?php if ( '' !== $kcp_heading ) : ?>
		<p class="kcp-secure__heading">
			<span class="kcp-secure__rule" aria-hidden="true"></span>
			<span class="kcp-secure__heading-text"><?php echo esc_html( $kcp_heading ); ?></span>
			<span class="kcp-secure__rule" aria-hidden="true"></span>
		</p>
	<?php endif; ?>

	<?php if ( '' !== $kcp_image ) : ?>
		<div class="kcp-secure__media" style="max-width:<?php echo esc_attr( (string) max( 80, $kcp_width ) ); ?>px">
			<?php echo wp_kses_post( $kcp_image ); ?>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $kcp_caption ) : ?>
		<p class="kcp-secure__caption">
			<?php echo kcp_icon( 'lock', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
			<?php echo esc_html( $kcp_caption ); ?>
		</p>
	<?php endif; ?>
</div>
