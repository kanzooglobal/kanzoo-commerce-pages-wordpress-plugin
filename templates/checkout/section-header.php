<?php
/**
 * Checkout header: logo, heading and progress breadcrumb.
 *
 * Shared by both checkout layouts so the two never drift apart.
 *
 * @package Kanzoo\CommercePages
 * @version 1.5.0
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_settings = Settings::group( 'checkout' );
$kcp_heading  = Settings::text( 'checkout', 'heading_text' );
?>
<div class="kcp-checkout__header">
	<?php if ( Settings::flag( 'checkout', 'show_logo' ) && ! empty( $kcp_settings['logo_id'] ) ) : ?>
		<?php
		$kcp_logo_id     = absint( $kcp_settings['logo_id'] );
		$kcp_logo_file   = wp_get_attachment_image_src( $kcp_logo_id, 'full' );
		$kcp_logo_medium = wp_get_attachment_image_src( $kcp_logo_id, 'medium' );
		$kcp_logo_thumb  = image_get_intermediate_size( $kcp_logo_id, 'thumbnail' );

		/*
		 * Asked for a width, WordPress picks a file that is large enough and never enlarges a smaller
		 * one. The stylesheet sets the limit, so the request may be wider than the setting: as wide as
		 * the medium file of up to 1.4.0, for shops whose own CSS shows a larger logo, and wider than
		 * the thumbnail, because WordPress may pick that one otherwise and it is cropped. A file
		 * without size data, such as an SVG, would become one pixel wide.
		 */
		$kcp_logo_size = empty( $kcp_logo_file[1] )
			? 'full'
			: array( max( absint( $kcp_settings['logo_width'] ?? 0 ), absint( $kcp_logo_medium[1] ?? 0 ), absint( $kcp_logo_thumb['width'] ?? 0 ) + 1 ), 0 );
		?>
		<div class="kcp-checkout__logo">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<?php echo wp_get_attachment_image( $kcp_logo_id, $kcp_logo_size, false, array( 'alt' => esc_attr( get_bloginfo( 'name' ) ) ) ); ?>
			</a>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $kcp_heading ) : ?>
		<h1 class="kcp-checkout__title"><?php echo esc_html( $kcp_heading ); ?></h1>
	<?php endif; ?>

	<?php if ( ! empty( $kcp_settings['show_breadcrumb'] ) ) : ?>
		<nav class="kcp-breadcrumb" aria-label="<?php esc_attr_e( 'Checkout progress', 'kanzoo-commerce-pages' ); ?>">
			<ol class="kcp-breadcrumb__list">
				<li class="kcp-breadcrumb__item">
					<a href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php esc_html_e( 'Cart', 'kanzoo-commerce-pages' ); ?></a>
				</li>
				<li class="kcp-breadcrumb__item kcp-breadcrumb__item--current" aria-current="step">
					<?php esc_html_e( 'Details', 'kanzoo-commerce-pages' ); ?>
				</li>
				<li class="kcp-breadcrumb__item"><?php esc_html_e( 'Payment', 'kanzoo-commerce-pages' ); ?></li>
			</ol>
		</nav>
	<?php endif; ?>
</div>
