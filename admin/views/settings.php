<?php
/**
 * Settings screen with live preview.
 *
 * @package Kanzoo\CommercePages
 *
 * @var string        $group    Settings group key.
 * @var string        $title    Screen title.
 * @var \Kanzoo\CommercePages\Admin\Settings_Page $renderer Field renderer.
 */

use Kanzoo\CommercePages\Preview;

defined( 'ABSPATH' ) || exit;

$kcp_views  = Preview::views_for( $group );
$kcp_config = $kcp_views ? Preview::config( $group ) : array();
?>
<div class="kcp-settings">

	<div class="kcp-settings__form">
		<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" class="kcp-panel">
			<?php settings_fields( 'kcp_group_' . $group ); ?>

			<h2><?php echo esc_html( $title ); ?></h2>

			<?php
			if ( 'legal' === $group ) {
				require __DIR__ . '/legal-status.php';
			}
			?>

			<?php $renderer->render_group( $group ); ?>

			<?php submit_button( __( 'Save changes', 'kanzoo-commerce-pages' ) ); ?>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kcp-panel kcp-panel--reset">
			<input type="hidden" name="action" value="kcp_reset_settings" />
			<input type="hidden" name="kcp_group" value="<?php echo esc_attr( $group ); ?>" />
			<input type="hidden" name="kcp_return" value="<?php echo esc_attr( $group ); ?>" />
			<?php wp_nonce_field( 'kcp_reset_settings' ); ?>

			<h2><?php esc_html_e( 'Reset', 'kanzoo-commerce-pages' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Restores every field on this screen to its default value. Page assignments are never affected.', 'kanzoo-commerce-pages' ); ?></p>
			<button type="submit" class="button" data-kcp-confirm><?php esc_html_e( 'Reset this section', 'kanzoo-commerce-pages' ); ?></button>
		</form>
	</div>

	<?php if ( $kcp_views ) : ?>
		<div class="kcp-settings__preview kcp-panel" data-kcp-preview="<?php echo esc_attr( (string) wp_json_encode( $kcp_config ) ); ?>">
			<div class="kcp-preview__bar">
				<h2><?php esc_html_e( 'Preview', 'kanzoo-commerce-pages' ); ?></h2>

				<?php if ( count( $kcp_views ) > 1 ) : ?>
					<label class="kcp-preview__view">
						<span class="screen-reader-text"><?php esc_html_e( 'Page to preview', 'kanzoo-commerce-pages' ); ?></span>
						<select data-kcp-preview-view>
							<?php foreach ( $kcp_views as $kcp_view ) : ?>
								<option value="<?php echo esc_attr( $kcp_view ); ?>"><?php echo esc_html( Preview::label( $kcp_view ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				<?php endif; ?>

				<div class="kcp-preview__devices" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'kanzoo-commerce-pages' ); ?>">
					<button type="button" class="button is-active" aria-pressed="true" data-kcp-preview-width="1280"><?php esc_html_e( 'Desktop', 'kanzoo-commerce-pages' ); ?></button>
					<button type="button" class="button" aria-pressed="false" data-kcp-preview-width="820"><?php esc_html_e( 'Tablet', 'kanzoo-commerce-pages' ); ?></button>
					<button type="button" class="button" aria-pressed="false" data-kcp-preview-width="390"><?php esc_html_e( 'Mobile', 'kanzoo-commerce-pages' ); ?></button>
				</div>

				<button type="button" class="button" data-kcp-preview-refresh><?php esc_html_e( 'Refresh', 'kanzoo-commerce-pages' ); ?></button>
			</div>

			<p class="description kcp-preview__status" role="status" data-kcp-preview-status></p>

			<p class="kcp-preview__links">
				<a href="<?php echo esc_url( Preview::url( $kcp_views[0] ) ); ?>" target="_blank" rel="noopener" data-kcp-preview-open><?php esc_html_e( 'Open in a new tab', 'kanzoo-commerce-pages' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'kanzoo-commerce-pages' ); ?></span></a>
				<a class="kcp-preview__skip" href="#kcp-preview-end"><?php esc_html_e( 'Skip the preview', 'kanzoo-commerce-pages' ); ?></a>
			</p>

			<div class="kcp-preview__frame" data-kcp-preview-stage>
				<noscript>
					<iframe title="<?php esc_attr_e( 'Kanzoo interface preview', 'kanzoo-commerce-pages' ); ?>" src="<?php echo esc_url( Preview::url( $kcp_views[0] ) ); ?>"></iframe>
				</noscript>
			</div>

			<span id="kcp-preview-end" tabindex="-1"></span>
		</div>
	<?php endif; ?>

</div>
