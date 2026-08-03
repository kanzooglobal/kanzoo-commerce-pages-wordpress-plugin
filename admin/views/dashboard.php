<?php
/**
 * Dashboard screen.
 *
 * @package Kanzoo\CommercePages
 */

use Kanzoo\CommercePages\Admin\Admin;
use Kanzoo\CommercePages\Admin\Presets;
use Kanzoo\CommercePages\Compatibility;
use Kanzoo\CommercePages\Page_Manager;
use Kanzoo\CommercePages\System_Status;

defined( 'ABSPATH' ) || exit;

$kcp_pages    = Page_Manager::pages();
$kcp_contexts = Page_Manager::contexts();
$kcp_warnings = System_Status::warnings();
?>
<div class="kcp-admin__intro">
	<p><?php esc_html_e( 'Kanzoo Commerce Pages replaces the WooCommerce cart, checkout, account and order tracking designs with a modern split layout — without changing WooCommerce, your theme or any other plugin.', 'kanzoo-commerce-pages' ); ?></p>
</div>

<div class="kcp-admin__grid">

	<div class="kcp-panel">
		<h2><?php esc_html_e( 'Status', 'kanzoo-commerce-pages' ); ?></h2>
		<ul class="kcp-status-list">
			<li>
				<span class="kcp-status-list__label"><?php esc_html_e( 'WooCommerce', 'kanzoo-commerce-pages' ); ?></span>
				<span class="kcp-status-list__value"><?php echo esc_html( defined( 'WC_VERSION' ) ? WC_VERSION : __( 'Not active', 'kanzoo-commerce-pages' ) ); ?></span>
			</li>
			<li>
				<span class="kcp-status-list__label"><?php esc_html_e( 'High-Performance Order Storage', 'kanzoo-commerce-pages' ); ?></span>
				<span class="kcp-status-list__value"><?php echo esc_html( Compatibility::hpos_enabled() ? __( 'Enabled', 'kanzoo-commerce-pages' ) : __( 'Disabled', 'kanzoo-commerce-pages' ) ); ?></span>
			</li>
			<li>
				<span class="kcp-status-list__label"><?php esc_html_e( 'Kanzoo pages active', 'kanzoo-commerce-pages' ); ?></span>
				<span class="kcp-status-list__value"><?php echo esc_html( Page_Manager::is_assigned() ? __( 'Yes', 'kanzoo-commerce-pages' ) : __( 'No', 'kanzoo-commerce-pages' ) ); ?></span>
			</li>
			<li>
				<span class="kcp-status-list__label"><?php esc_html_e( 'Active preset', 'kanzoo-commerce-pages' ); ?></span>
				<span class="kcp-status-list__value"><?php echo esc_html( (string) ( Presets::all()[ Presets::active() ]['label'] ?? '' ) ); ?></span>
			</li>
		</ul>

		<p>
			<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::MENU_SLUG . '-wizard' ) ); ?>">
				<?php esc_html_e( 'Run the setup wizard', 'kanzoo-commerce-pages' ); ?>
			</a>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::MENU_SLUG . '-design' ) ); ?>">
				<?php esc_html_e( 'Customise the design', 'kanzoo-commerce-pages' ); ?>
			</a>
		</p>
	</div>

	<div class="kcp-panel">
		<h2><?php esc_html_e( 'Your pages', 'kanzoo-commerce-pages' ); ?></h2>
		<table class="widefat striped kcp-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Interface', 'kanzoo-commerce-pages' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Page', 'kanzoo-commerce-pages' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Shortcode', 'kanzoo-commerce-pages' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $kcp_contexts as $kcp_key => $kcp_config ) : ?>
					<?php $kcp_id = $kcp_pages[ $kcp_key ] ?? 0; ?>
					<tr>
						<td><?php echo esc_html( $kcp_config['label'] ); ?></td>
						<td>
							<?php if ( $kcp_id > 0 ) : ?>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $kcp_id ) ); ?>"><?php echo esc_html( get_the_title( $kcp_id ) ); ?></a>
							<?php else : ?>
								<span class="kcp-muted"><?php esc_html_e( 'Not set', 'kanzoo-commerce-pages' ); ?></span>
							<?php endif; ?>
						</td>
						<td><code>[<?php echo esc_html( $kcp_config['shortcode'] ); ?>]</code></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<div class="kcp-panel">
		<h2><?php esc_html_e( 'Things to check', 'kanzoo-commerce-pages' ); ?></h2>

		<?php if ( ! empty( $kcp_warnings['rows'] ) ) : ?>
			<ul class="kcp-warning-list">
				<?php foreach ( (array) $kcp_warnings['rows'] as $kcp_warning ) : ?>
					<li><?php echo esc_html( (string) $kcp_warning ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p><?php esc_html_e( 'Everything looks healthy. No warnings to report.', 'kanzoo-commerce-pages' ); ?></p>
		<?php endif; ?>
	</div>

</div>
