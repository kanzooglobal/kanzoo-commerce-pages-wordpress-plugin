<?php
/**
 * Uninstall routine.
 *
 * Deleting the plugin never removes pages, orders, customers or WooCommerce settings.
 * Plugin options are only removed when the shop owner explicitly opted in on the
 * Tools screen ("Delete plugin settings when the plugin is deleted").
 *
 * @package Kanzoo\CommercePages
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the plugin data for a single site.
 *
 * @return void
 */
function kcp_uninstall_site(): void {
	$settings = get_option( 'kcp_settings', array() );
	$optin    = is_array( $settings ) && in_array( $settings['advanced']['remove_data_on_uninstall'] ?? false, array( true, 1, '1', 'yes', 'on', 'true' ), true );

	// Always clean up the generated stylesheet cache — it is a derived artefact.
	$uploads = wp_get_upload_dir();

	if ( empty( $uploads['error'] ) ) {
		$dir   = trailingslashit( $uploads['basedir'] ) . 'kanzoo-commerce-pages';
		$files = glob( trailingslashit( $dir ) . 'kcp-design-*' );

		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				wp_delete_file( $file );
			}
		}
	}

	wp_unschedule_hook( 'kcp_clean_erased_orders' );

	if ( ! $optin ) {
		return;
	}

	$options = array(
		'kcp_settings',
		'kcp_settings_backup',
		'kcp_pages',
		'kcp_original_pages',
		'kcp_page_mode',
		'kcp_content_paused',
		'kcp_clean_erased_orders',
		'kcp_left_pages',
		'kcp_css_version',
		'kcp_version',
		'kcp_db_version',
		'kcp_installed_at',
		'kcp_wizard_complete',
		'kcp_activation_redirect',
		'kcp_pages_assigned',
		'kcp_flush_rewrite_rules',
		'kcp_active_preset',
		'kcp_mini_cart_used',
	);

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Remove the marker meta from plugin created pages. The pages themselves are kept.
	delete_post_meta_by_key( '_kcp_page' );
	delete_post_meta_by_key( '_kcp_lent' );

	// `_kcp_before` stays: deactivation has put that content back and removed it. Where it could not,
	// this is the only copy of what the owner had on the page.
}

if ( is_multisite() ) {
	$kcp_sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );

	foreach ( $kcp_sites as $kcp_site_id ) {
		switch_to_blog( (int) $kcp_site_id );
		kcp_uninstall_site();
		restore_current_blog();
	}
} else {
	kcp_uninstall_site();
}
