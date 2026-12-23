<?php
/**
 * Tools screen.
 *
 * @package Kanzoo\CommercePages
 */

use Kanzoo\CommercePages\Admin\Settings_Page;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_renderer = new Settings_Page();
$kcp_backup   = Settings::backup();
$kcp_reasons  = array(
	'reset'  => __( 'before settings were reset', 'kanzoo-commerce-pages' ),
	'preset' => __( 'before a preset was applied', 'kanzoo-commerce-pages' ),
	'import' => __( 'before a settings file was imported', 'kanzoo-commerce-pages' ),
	'wizard' => __( 'before the setup wizard changed the design', 'kanzoo-commerce-pages' ),
	'undo'   => __( 'before the last time you used Undo', 'kanzoo-commerce-pages' ),
);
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
		<p class="description"><?php esc_html_e( 'Downloads a file with every design and behaviour setting. You can use it in another shop. That shop keeps its own cart, checkout and account pages, and its own pictures and policy pages.', 'kanzoo-commerce-pages' ); ?></p>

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

	<div class="kcp-panel" id="kcp-undo">
		<h2><?php esc_html_e( 'Undo the last large change', 'kanzoo-commerce-pages' ); ?></h2>

		<?php if ( null === $kcp_backup ) : ?>
			<p class="description"><?php esc_html_e( 'Before a reset, a preset, an import or the setup wizard, Kanzoo keeps a copy of all your settings. There is no copy yet.', 'kanzoo-commerce-pages' ); ?></p>
		<?php else : ?>
			<p>
				<?php
				printf(
					/* translators: 1: date and time, 2: reason, for example "before a preset was applied". */
					esc_html__( 'There is a copy of all your settings from %1$s, %2$s.', 'kanzoo-commerce-pages' ),
					'<strong>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $kcp_backup['time'] ) ) . '</strong>',
					esc_html( $kcp_reasons[ $kcp_backup['reason'] ] ?? __( 'before a large change', 'kanzoo-commerce-pages' ) )
				);
				?>
			</p>
			<p class="description"><?php esc_html_e( 'Undo puts that copy back. What you have changed since then goes with it, and is kept as the new copy, so you can also go back again. Which pages your shop uses is not part of it.', 'kanzoo-commerce-pages' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="kcp_undo_settings" />
				<input type="hidden" name="kcp_return" value="tools" />
				<input type="hidden" name="kcp_reason" value="<?php echo esc_attr( $kcp_backup['reason'] ); ?>" />
				<input type="hidden" name="kcp_copy" value="<?php echo esc_attr( $kcp_backup['id'] ); ?>" />
				<?php wp_nonce_field( 'kcp_undo_settings' ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Put these settings back', 'kanzoo-commerce-pages' ); ?></button>
			</form>
		<?php endif; ?>
	</div>

	<div class="kcp-panel">
		<h2><?php esc_html_e( 'Reset everything', 'kanzoo-commerce-pages' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Puts every Kanzoo setting back to its standard value, including the words you have written yourself and your own CSS. Your pages stay as they are. You can undo it afterwards.', 'kanzoo-commerce-pages' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="kcp_reset_settings" />
			<input type="hidden" name="kcp_group" value="all" />
			<input type="hidden" name="kcp_return" value="tools" />
			<?php wp_nonce_field( 'kcp_reset_settings' ); ?>
			<button type="submit" class="button" data-kcp-confirm><?php esc_html_e( 'Reset all Kanzoo settings', 'kanzoo-commerce-pages' ); ?></button>
		</form>
	</div>

</div>

<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" class="kcp-panel kcp-panel--narrow" novalidate data-kcp-settings="<?php echo esc_attr( (string) wp_json_encode( Settings_Page::script_data( 'advanced' ) ) ); ?>">
	<?php settings_fields( 'kcp_group_advanced' ); ?>

	<h2><?php esc_html_e( 'Advanced', 'kanzoo-commerce-pages' ); ?></h2>

	<?php
	$kcp_renderer->render_screen( 'advanced' );

	$group = 'advanced'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a local variable, this file is included inside a method.
	require __DIR__ . '/save-bar.php';
	?>
</form>
