<?php
/**
 * Tools screen.
 *
 * @package Kanzoo\CommercePages
 */

use Kanzoo\CommercePages\Admin\Settings_Page;

defined( 'ABSPATH' ) || exit;

$kcp_renderer = new Settings_Page();
?>
<div class="kcp-admin__grid">

	<div class="kcp-panel">
		<h2><?php esc_html_e( 'Pages', 'kanzoo-commerce-pages' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Recreates any Kanzoo page that has been deleted and puts the shortcode back if it was removed from the page content.', 'kanzoo-commerce-pages' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="kcp_regenerate" />
			<?php wp_nonce_field( 'kcp_regenerate' ); ?>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Regenerate missing pages', 'kanzoo-commerce-pages' ); ?></button>
		</form>
	</div>

	<div class="kcp-panel">
		<h2><?php esc_html_e( 'Generated CSS', 'kanzoo-commerce-pages' ); ?></h2>
		<p class="description"><?php esc_html_e( 'The design stylesheet is cached in the uploads directory and rebuilt automatically on save. Clear it if a caching layer is serving an old version.', 'kanzoo-commerce-pages' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="kcp_clear_css" />
			<?php wp_nonce_field( 'kcp_clear_css' ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Clear generated CSS cache', 'kanzoo-commerce-pages' ); ?></button>
		</form>
	</div>

	<div class="kcp-panel">
		<h2><?php esc_html_e( 'Export settings', 'kanzoo-commerce-pages' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Downloads a JSON file with every design and behaviour setting. Page ids are intentionally excluded so an export can be moved between sites safely.', 'kanzoo-commerce-pages' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="kcp_export_settings" />
			<?php wp_nonce_field( 'kcp_export_settings' ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Export settings', 'kanzoo-commerce-pages' ); ?></button>
		</form>
	</div>

	<div class="kcp-panel">
		<h2><?php esc_html_e( 'Import settings', 'kanzoo-commerce-pages' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Upload a Kanzoo export file. Every value is validated against the settings schema and anything unknown is discarded.', 'kanzoo-commerce-pages' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="kcp_import_settings" />
			<?php wp_nonce_field( 'kcp_import_settings' ); ?>
			<p><input type="file" name="kcp_import_file" accept="application/json,.json" required /></p>
			<button type="submit" class="button"><?php esc_html_e( 'Import settings', 'kanzoo-commerce-pages' ); ?></button>
		</form>
	</div>

	<div class="kcp-panel">
		<h2><?php esc_html_e( 'Reset styles', 'kanzoo-commerce-pages' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Restores every design and interface setting to the Kanzoo defaults. Page assignments and the replacement mode are not touched.', 'kanzoo-commerce-pages' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="kcp_reset_settings" />
			<input type="hidden" name="kcp_group" value="all" />
			<input type="hidden" name="kcp_return" value="tools" />
			<?php wp_nonce_field( 'kcp_reset_settings' ); ?>
			<button type="submit" class="button" data-kcp-confirm><?php esc_html_e( 'Reset all styles to defaults', 'kanzoo-commerce-pages' ); ?></button>
		</form>
	</div>

</div>

<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" class="kcp-panel">
	<?php settings_fields( 'kcp_group_advanced' ); ?>

	<h2><?php esc_html_e( 'Advanced', 'kanzoo-commerce-pages' ); ?></h2>

	<?php $kcp_renderer->render_group( 'advanced' ); ?>

	<?php submit_button( __( 'Save advanced settings', 'kanzoo-commerce-pages' ) ); ?>
</form>
