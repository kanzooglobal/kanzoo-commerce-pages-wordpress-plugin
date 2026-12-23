<?php
/**
 * Setup wizard screen.
 *
 * @package Kanzoo\CommercePages
 *
 * @var array<string,array<string,string>> $contexts   Page contexts.
 * @var array<string,int>                  $pages      Current Kanzoo page ids.
 * @var WP_Post[]                          $candidates Existing pages.
 * @var array<string,array<string,mixed>>  $presets    Design presets.
 * @var array<int,array<string,mixed>>     $blocks     Pages using WooCommerce blocks.
 * @var bool                               $ready      Whether WooCommerce is active.
 * @var bool                               $again      Whether there is a design to keep.
 */

use Kanzoo\CommercePages\Admin\Admin;
use Kanzoo\CommercePages\Admin\Presets;
use Kanzoo\CommercePages\Page_Manager;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap kcp-admin kcp-wizard">
	<div class="kcp-top">
		<?php Admin::render_brand( __( 'Kanzoo Commerce Pages setup', 'kanzoo-commerce-pages' ) ); ?>
	</div>
	<hr class="wp-header-end">

	<?php if ( ! $ready ) : ?>
		<div class="notice notice-error">
			<p><?php esc_html_e( 'WooCommerce is not active, so pages cannot be configured yet. Activate WooCommerce and come back.', 'kanzoo-commerce-pages' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( $blocks ) : ?>
		<div class="notice notice-warning">
			<p><strong><?php esc_html_e( 'Block based pages detected', 'kanzoo-commerce-pages' ); ?></strong></p>
			<ul style="list-style:disc;margin-left:20px">
				<?php foreach ( $blocks as $kcp_block ) : ?>
					<li>
						<?php
						printf(
							/* translators: 1: page label, 2: page title, 3: block name. */
							esc_html__( '%1$s → “%2$s” uses the %3$s block.', 'kanzoo-commerce-pages' ),
							esc_html( (string) $kcp_block['label'] ),
							esc_html( (string) $kcp_block['title'] ),
							esc_html( (string) $kcp_block['block'] )
						);
						?>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><?php esc_html_e( 'Kanzoo renders the classic WooCommerce interfaces. If you assign Kanzoo pages, the block based cart or checkout is no longer used — but the original page is kept and you can go back to it on the Pages screen at any time.', 'kanzoo-commerce-pages' ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kcp-steps">
		<input type="hidden" name="action" value="kcp_wizard" />
		<?php wp_nonce_field( 'kcp_wizard' ); ?>

		<div class="kcp-panel">
			<h2><?php esc_html_e( '1. Choose your pages', 'kanzoo-commerce-pages' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Create a new page for each interface, or point Kanzoo at a page you already have. Existing pages are never duplicated: if a Kanzoo page already exists it is reused.', 'kanzoo-commerce-pages' ); ?></p>

			<table class="form-table kcp-form-table" role="presentation">
				<tbody>
					<?php foreach ( $contexts as $kcp_key => $kcp_config ) : ?>
						<?php $kcp_current = Page_Manager::chosen_page( $kcp_key ); ?>
						<tr>
							<th scope="row">
								<label for="kcp-wizard-<?php echo esc_attr( $kcp_key ); ?>"><?php echo esc_html( $kcp_config['label'] ); ?></label>
							</th>
							<td>
								<select id="kcp-wizard-<?php echo esc_attr( $kcp_key ); ?>" name="kcp_page_<?php echo esc_attr( $kcp_key ); ?>">
									<option value="create" <?php selected( 0, $kcp_current ); ?>><?php esc_html_e( 'Create a new page', 'kanzoo-commerce-pages' ); ?></option>
									<option value="skip"><?php esc_html_e( 'Skip for now', 'kanzoo-commerce-pages' ); ?></option>
									<?php foreach ( $candidates as $kcp_candidate ) : ?>
										<option value="<?php echo esc_attr( (string) $kcp_candidate->ID ); ?>" <?php selected( $kcp_current, $kcp_candidate->ID ); ?>>
											<?php
											printf(
												/* translators: %s: page title and number. */
												esc_html__( 'Use %s', 'kanzoo-commerce-pages' ),
												esc_html( Page_Manager::choice_label( $kcp_candidate ) )
											);
											?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description"><code>[<?php echo esc_html( $kcp_config['shortcode'] ); ?>]</code></p>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

		</div>

		<div class="kcp-panel">
			<h2><?php esc_html_e( '2. Pick a starting design', 'kanzoo-commerce-pages' ); ?></h2>

			<fieldset class="kcp-radio-list kcp-radio-list--drawn">
				<legend class="screen-reader-text"><?php esc_html_e( 'Design preset', 'kanzoo-commerce-pages' ); ?></legend>

				<?php if ( $again ) : ?>
					<label class="kcp-radio-list__wide">
						<input type="radio" name="kcp_preset" value="" checked />
						<strong><?php esc_html_e( 'Keep my present design', 'kanzoo-commerce-pages' ); ?></strong>
						<span class="description"><?php esc_html_e( 'Changes no color, size or layout. Choose one of the designs below only if you want to replace yours.', 'kanzoo-commerce-pages' ); ?></span>
					</label>
				<?php endif; ?>

				<?php foreach ( $presets as $kcp_key => $kcp_preset ) : ?>
					<label>
						<input type="radio" name="kcp_preset" value="<?php echo esc_attr( (string) $kcp_key ); ?>" <?php checked( ! $again && Presets::default_key() === $kcp_key ); ?> />
						<?php echo Presets::drawing( $kcp_preset ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is made. ?>
						<strong><?php echo esc_html( (string) $kcp_preset['label'] ); ?></strong>
						<span class="description"><?php echo esc_html( (string) $kcp_preset['description'] ); ?></span>
					</label>
				<?php endforeach; ?>
			</fieldset>

		</div>

		<div class="kcp-panel">
			<h2><?php esc_html_e( '3. Activate', 'kanzoo-commerce-pages' ); ?></h2>

			<p>
				<label>
					<input type="checkbox" name="kcp_assign" value="1" <?php checked( ! $again || Page_Manager::uses_all_chosen() ); ?> />
					<?php esc_html_e( 'Use the Kanzoo pages as the WooCommerce cart, checkout and account pages', 'kanzoo-commerce-pages' ); ?>
				</label>
			</p>
			<p class="description"><?php esc_html_e( 'Your current WooCommerce page settings are saved first, so you can restore them with one click from the Pages screen.', 'kanzoo-commerce-pages' ); ?></p>
			<p class="description"><?php esc_html_e( 'To look at the pages first, untick the box. Your shop then stays as it is until you choose “Use the Kanzoo pages in the shop” on the Pages screen.', 'kanzoo-commerce-pages' ); ?></p>

		</div>

		<p class="submit">
			<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Finish setup', 'kanzoo-commerce-pages' ); ?></button>
		</p>
	</form>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="kcp_wizard_skip" />
		<?php wp_nonce_field( 'kcp_wizard_skip' ); ?>
		<button type="submit" class="button-link">
			<?php esc_html_e( 'Skip the wizard and configure everything manually', 'kanzoo-commerce-pages' ); ?>
		</button>
	</form>

	<p>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::MENU_SLUG ) ); ?>">
			<?php esc_html_e( 'Back to the Kanzoo dashboard', 'kanzoo-commerce-pages' ); ?>
		</a>
	</p>
</div>
