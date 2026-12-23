<?php
/**
 * Dashboard screen.
 *
 * @package Kanzoo\CommercePages
 */

use Kanzoo\CommercePages\Admin\Admin;
use Kanzoo\CommercePages\Admin\Presets;
use Kanzoo\CommercePages\Admin\Settings_Layout;
use Kanzoo\CommercePages\Compatibility;
use Kanzoo\CommercePages\Page_Manager;
use Kanzoo\CommercePages\System_Status;

defined( 'ABSPATH' ) || exit;

$kcp_contexts = Page_Manager::contexts();
$kcp_warnings = System_Status::warnings();

// What shop owners most often come for, with the setting that does it.
$kcp_tasks = array(
	array( __( 'Choose between the two checkout designs', 'kanzoo-commerce-pages' ), 'checkout', 'checkout.layout_mode' ),
	array( __( 'Change the color of the buttons', 'kanzoo-commerce-pages' ), 'design', 'design.color_button_bg' ),
	array( __( 'Change the words on the order button', 'kanzoo-commerce-pages' ), 'checkout', 'checkout.button_text' ),
	array( __( 'Show your payment logos', 'kanzoo-commerce-pages' ), 'checkout', 'legal.secure_enable' ),
	array( __( 'Add your logo to the checkout', 'kanzoo-commerce-pages' ), 'checkout', 'checkout.show_logo' ),
	array( __( 'Decide what customers must fill in', 'kanzoo-commerce-pages' ), 'checkout', 'checkout.name_mode' ),
	array( __( 'Set your privacy, terms and return pages', 'kanzoo-commerce-pages' ), 'legal', 'legal.privacy_source' ),
	array( __( 'Write the texts in your own language', 'kanzoo-commerce-pages' ), 'checkout', 'checkout.contact_title' ),
);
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
				<span class="kcp-status-list__value"><?php echo esc_html( Page_Manager::shop_shows_kanzoo() ? __( 'Yes', 'kanzoo-commerce-pages' ) : __( 'No', 'kanzoo-commerce-pages' ) ); ?></span>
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
		<h2><?php esc_html_e( 'Common tasks', 'kanzoo-commerce-pages' ); ?></h2>
		<ul class="kcp-tasks">
			<?php foreach ( $kcp_tasks as $kcp_task ) : ?>
				<li><a href="<?php echo esc_url( Settings_Layout::field_url( $kcp_task[1], $kcp_task[2] ) ); ?>"><?php echo esc_html( $kcp_task[0] ); ?></a></li>
			<?php endforeach; ?>
		</ul>
	</div>

	<div class="kcp-panel">
		<h2><?php esc_html_e( 'Your pages', 'kanzoo-commerce-pages' ); ?></h2>
		<table class="widefat striped kcp-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Shortcode', 'kanzoo-commerce-pages' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Page', 'kanzoo-commerce-pages' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $kcp_contexts as $kcp_key => $kcp_config ) : ?>
					<?php $kcp_id = Page_Manager::chosen_page( $kcp_key ); ?>
					<tr>
						<td><?php echo esc_html( $kcp_config['label'] ); ?><br /><code>[<?php echo esc_html( $kcp_config['shortcode'] ); ?>]</code></td>
						<td>
							<?php if ( $kcp_id > 0 ) : ?>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $kcp_id ) ); ?>"><?php echo esc_html( get_the_title( $kcp_id ) ); ?></a>
							<?php else : ?>
								<span class="kcp-muted"><?php esc_html_e( 'Not set', 'kanzoo-commerce-pages' ); ?></span>
							<?php endif; ?>
						</td>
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
