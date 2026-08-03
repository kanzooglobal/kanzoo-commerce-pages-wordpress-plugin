<?php
/**
 * Page assignment screen.
 *
 * @package Kanzoo\CommercePages
 */

use Kanzoo\CommercePages\Page_Manager;

defined( 'ABSPATH' ) || exit;

$kcp_contexts   = Page_Manager::contexts();
$kcp_pages      = Page_Manager::pages();
$kcp_mode       = Page_Manager::mode();
$kcp_candidates = get_pages( array( 'post_status' => array( 'publish', 'draft', 'private' ) ) );
$kcp_original   = Page_Manager::original_pages();
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kcp-panel">
	<input type="hidden" name="action" value="kcp_save_pages" />
	<?php wp_nonce_field( 'kcp_save_pages' ); ?>

	<h2><?php esc_html_e( 'Replacement method', 'kanzoo-commerce-pages' ); ?></h2>

	<fieldset class="kcp-radio-list">
		<legend class="screen-reader-text"><?php esc_html_e( 'Replacement method', 'kanzoo-commerce-pages' ); ?></legend>

		<label>
			<input type="radio" name="kcp_mode" value="assign" <?php checked( 'assign', $kcp_mode ); ?> />
			<strong><?php esc_html_e( 'Page assignment (recommended)', 'kanzoo-commerce-pages' ); ?></strong>
			<span class="description"><?php esc_html_e( 'Kanzoo pages hold the shortcodes and WooCommerce is pointed at them. Your original pages are kept and can be restored.', 'kanzoo-commerce-pages' ); ?></span>
		</label>

		<label>
			<input type="radio" name="kcp_mode" value="content" <?php checked( 'content', $kcp_mode ); ?> />
			<strong><?php esc_html_e( 'Content replacement', 'kanzoo-commerce-pages' ); ?></strong>
			<span class="description"><?php esc_html_e( 'Keep your existing WooCommerce pages and swap only what they render. Applies to the assigned pages and nothing else.', 'kanzoo-commerce-pages' ); ?></span>
		</label>
	</fieldset>

	<h2><?php esc_html_e( 'Pages', 'kanzoo-commerce-pages' ); ?></h2>

	<table class="form-table kcp-form-table" role="presentation">
		<tbody>
			<?php foreach ( $kcp_contexts as $kcp_key => $kcp_config ) : ?>
				<?php
				$kcp_current = $kcp_pages[ $kcp_key ] ?? 0;
				$kcp_block   = $kcp_current ? Page_Manager::detect_block( $kcp_current ) : '';
				?>
				<tr>
					<th scope="row">
						<label for="kcp-page-<?php echo esc_attr( $kcp_key ); ?>"><?php echo esc_html( $kcp_config['label'] ); ?></label>
					</th>
					<td>
						<select id="kcp-page-<?php echo esc_attr( $kcp_key ); ?>" name="kcp_page_<?php echo esc_attr( $kcp_key ); ?>">
							<option value="0"><?php esc_html_e( '— Not set —', 'kanzoo-commerce-pages' ); ?></option>
							<option value="create"><?php esc_html_e( '➕ Create a new page', 'kanzoo-commerce-pages' ); ?></option>
							<?php foreach ( $kcp_candidates as $kcp_candidate ) : ?>
								<option value="<?php echo esc_attr( (string) $kcp_candidate->ID ); ?>" <?php selected( $kcp_current, $kcp_candidate->ID ); ?>>
									<?php echo esc_html( $kcp_candidate->post_title . ' (#' . $kcp_candidate->ID . ')' ); ?>
								</option>
							<?php endforeach; ?>
						</select>

						<p class="description">
							<?php
							printf(
								/* translators: %s: shortcode. */
								esc_html__( 'The %s shortcode is added to the selected page if it is missing.', 'kanzoo-commerce-pages' ),
								'<code>[' . esc_html( $kcp_config['shortcode'] ) . ']</code>'
							);
							?>
						</p>

						<?php if ( '' !== $kcp_block ) : ?>
							<p class="description kcp-warning">
								<?php
								printf(
									/* translators: %s: block name. */
									esc_html__( 'This page currently uses the %s block. Continuing replaces that block based experience on this page only — the page itself is never deleted.', 'kanzoo-commerce-pages' ),
									esc_html( $kcp_block )
								);
								?>
							</p>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>

			<tr>
				<th scope="row"><?php esc_html_e( 'Use as WooCommerce pages', 'kanzoo-commerce-pages' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="kcp_assign_now" value="1" <?php checked( Page_Manager::is_assigned() ); ?> />
						<?php esc_html_e( 'Point the WooCommerce cart, checkout and account page settings at the Kanzoo pages', 'kanzoo-commerce-pages' ); ?>
					</label>
				</td>
			</tr>
		</tbody>
	</table>

	<?php submit_button( __( 'Save page assignment', 'kanzoo-commerce-pages' ) ); ?>
</form>

<div class="kcp-panel">
	<h2><?php esc_html_e( 'Original WooCommerce pages', 'kanzoo-commerce-pages' ); ?></h2>

	<?php if ( $kcp_original ) : ?>
		<table class="widefat striped kcp-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Interface', 'kanzoo-commerce-pages' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Original page', 'kanzoo-commerce-pages' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $kcp_contexts as $kcp_key => $kcp_config ) : ?>
					<?php
					if ( '' === $kcp_config['wc_option'] || ! isset( $kcp_original[ $kcp_key ] ) ) {
						continue;
					}
					$kcp_original_id = absint( $kcp_original[ $kcp_key ] );
					?>
					<tr>
						<td><?php echo esc_html( $kcp_config['label'] ); ?></td>
						<td>
							<?php if ( $kcp_original_id > 0 ) : ?>
								<?php echo esc_html( get_the_title( $kcp_original_id ) . ' (#' . $kcp_original_id . ')' ); ?>
							<?php else : ?>
								<span class="kcp-muted"><?php esc_html_e( 'Was not set', 'kanzoo-commerce-pages' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p class="description">
			<?php
			printf(
				/* translators: %s: capture date. */
				esc_html__( 'Snapshot captured on %s. Restoring only changes the WooCommerce page settings; no page is ever deleted.', 'kanzoo-commerce-pages' ),
				esc_html( isset( $kcp_original['_captured'] ) ? (string) $kcp_original['_captured'] : '' )
			);
			?>
		</p>
	<?php else : ?>
		<p><?php esc_html_e( 'No snapshot has been captured yet. One is taken automatically before the Kanzoo pages are assigned.', 'kanzoo-commerce-pages' ); ?></p>
	<?php endif; ?>

	<div class="kcp-actions">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="kcp_assign_pages" />
			<?php wp_nonce_field( 'kcp_assign_pages' ); ?>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Use Kanzoo pages as WooCommerce defaults', 'kanzoo-commerce-pages' ); ?></button>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="kcp_restore_pages" />
			<?php wp_nonce_field( 'kcp_restore_pages' ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Restore original WooCommerce pages', 'kanzoo-commerce-pages' ); ?></button>
		</form>
	</div>
</div>
