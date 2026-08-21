<?php
/**
 * Checkout header: logo, heading and progress breadcrumb.
 *
 * Shared by both checkout layouts so the two never drift apart.
 *
 * @package Kanzoo\CommercePages
 * @version 1.3.0
 */

use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_settings = Settings::group( 'checkout' );
$kcp_heading  = Settings::text( 'checkout', 'heading_text' );
?>
<div class="kcp-checkout__header">
	<?php if ( ! empty( $kcp_settings['show_logo'] ) && ! empty( $kcp_settings['logo_id'] ) ) : ?>
		<div class="kcp-checkout__logo">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<?php echo wp_get_attachment_image( absint( $kcp_settings['logo_id'] ), 'medium', false, array( 'alt' => esc_attr( get_bloginfo( 'name' ) ) ) ); ?>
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
