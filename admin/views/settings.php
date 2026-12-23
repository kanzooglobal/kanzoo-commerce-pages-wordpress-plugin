<?php
/**
 * Settings screen with live preview.
 *
 * @package Kanzoo\CommercePages
 *
 * @var string        $group    Settings screen, also the option group it is saved with.
 * @var string        $title    Screen title.
 * @var \Kanzoo\CommercePages\Admin\Settings_Page $renderer Field renderer.
 */

use Kanzoo\CommercePages\Admin\Settings_Layout;
use Kanzoo\CommercePages\Preview;

defined( 'ABSPATH' ) || exit;

$kcp_views  = Preview::views_for( $group );
$kcp_config = $kcp_views ? Preview::config( $group ) : array();
?>
<?php foreach ( Settings_Layout::screen_notices( $group ) as $kcp_notice ) : ?>
	<div class="notice notice-<?php echo esc_attr( $kcp_notice['type'] ); ?> inline kcp-notice"><p>
		<?php
		echo wp_kses(
			$kcp_notice['html'],
			array(
				'a'    => array( 'href' => true ),
				'code' => array(),
			)
		);
		?>
	</p></div>
<?php endforeach; ?>

<div class="kcp-settings">

	<div class="kcp-settings__form">
		<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" class="kcp-panel" id="kcp-form" novalidate data-kcp-settings="<?php echo esc_attr( (string) wp_json_encode( $renderer::script_data( $group ) ) ); ?>">
			<?php settings_fields( 'kcp_group_' . $group ); ?>

			<h2 class="kcp-screen__title"><?php echo esc_html( $title ); ?></h2>

			<?php
			if ( 'legal' === $group ) {
				require __DIR__ . '/legal-status.php';
			}

			$renderer->render_screen( $group );
			?>

			<?php require __DIR__ . '/save-bar.php'; ?>
		</form>

		<details class="kcp-panel kcp-reset">
			<summary><?php esc_html_e( 'Start again', 'kanzoo-commerce-pages' ); ?></summary>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="kcp_reset_settings" />
				<input type="hidden" name="kcp_group" value="<?php echo esc_attr( $group ); ?>" />
				<input type="hidden" name="kcp_return" value="<?php echo esc_attr( $group ); ?>" />
				<?php wp_nonce_field( 'kcp_reset_settings' ); ?>

				<p>
					<?php
					echo 'design' === $group
						? esc_html__( 'Puts every setting on this screen back to its standard value. Your own CSS and your pages stay as they are. You can undo it afterwards.', 'kanzoo-commerce-pages' )
						: esc_html__( 'Puts every setting on this screen back to its standard value, including the words you have written yourself. Your pages stay as they are. You can undo it afterwards.', 'kanzoo-commerce-pages' );
					?>
				</p>
				<button type="submit" class="button" data-kcp-confirm>
					<?php
					/* translators: %s: name of the settings screen. */
					echo esc_html( sprintf( __( 'Reset all settings of “%s”', 'kanzoo-commerce-pages' ), $title ) );
					?>
				</button>
			</form>
		</details>
	</div>

	<?php if ( $kcp_views ) : ?>
		<div class="kcp-settings__preview kcp-panel" id="kcp-preview" data-kcp-preview="<?php echo esc_attr( (string) wp_json_encode( $kcp_config ) ); ?>">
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
				<a class="kcp-preview__back" href="#kcp-form"><?php esc_html_e( 'Back to the settings', 'kanzoo-commerce-pages' ); ?></a>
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
