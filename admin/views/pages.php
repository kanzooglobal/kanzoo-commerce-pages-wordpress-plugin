<?php
/**
 * Page assignment screen.
 *
 * @package Kanzoo\CommercePages
 */

use Kanzoo\CommercePages\Page_Manager;

defined( 'ABSPATH' ) || exit;

$kcp_contexts   = Page_Manager::contexts();
$kcp_mode       = Page_Manager::mode();
$kcp_candidates = get_pages(
	array(
		'post_status'  => array( 'publish', 'draft', 'private', 'pending', 'future' ),
		'hierarchical' => false, // Otherwise a page is missing when the page above it is in the trash.
	)
);
$kcp_original   = Page_Manager::original_pages();
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kcp-panel">
	<input type="hidden" name="action" value="kcp_save_pages" />
	<?php wp_nonce_field( 'kcp_save_pages' ); ?>

	<h2><?php esc_html_e( 'How your shop gets the Kanzoo pages', 'kanzoo-commerce-pages' ); ?></h2>

	<fieldset class="kcp-radio-list">
		<legend class="screen-reader-text"><?php esc_html_e( 'How your shop gets the Kanzoo pages', 'kanzoo-commerce-pages' ); ?></legend>

		<label>
			<input type="radio" name="kcp_mode" value="assign" <?php checked( 'assign', $kcp_mode ); ?> />
			<strong><?php esc_html_e( 'With a shortcode on the page (recommended)', 'kanzoo-commerce-pages' ); ?></strong>
			<span class="description"><?php esc_html_e( 'Each page below has a Kanzoo shortcode, and WooCommerce uses these pages. Your earlier pages are kept, so you can go back.', 'kanzoo-commerce-pages' ); ?></span>
		</label>

		<label>
			<input type="radio" name="kcp_mode" value="content" <?php checked( 'content', $kcp_mode ); ?> />
			<strong><?php esc_html_e( 'Without a shortcode', 'kanzoo-commerce-pages' ); ?></strong>
			<span class="description"><?php esc_html_e( 'Your WooCommerce pages stay as they are, and customers see the Kanzoo version in their place. Only on the cart, checkout, account and tracking page.', 'kanzoo-commerce-pages' ); ?></span>
		</label>
	</fieldset>

	<h2><?php esc_html_e( 'Which page is which', 'kanzoo-commerce-pages' ); ?></h2>

	<p class="kcp-section__intro"><?php esc_html_e( 'With the first way, a page you choose here gets its shortcode when you save. The shortcode takes the place of WooCommerce’s own version. Kanzoo keeps the old version, and puts it back when you go back to your earlier pages or switch the plugin off.', 'kanzoo-commerce-pages' ); ?></p>

	<table class="form-table kcp-form-table" role="presentation">
		<tbody>
			<?php foreach ( $kcp_contexts as $kcp_key => $kcp_config ) : ?>
				<?php
				$kcp_current = Page_Manager::chosen_page( $kcp_key );
				$kcp_both    = Page_Manager::shows_both( $kcp_current, $kcp_key );
				$kcp_block   = $kcp_current && 'assign' === $kcp_mode ? Page_Manager::detect_block( $kcp_current ) : '';
				?>
				<tr>
					<th scope="row">
						<label for="kcp-page-<?php echo esc_attr( $kcp_key ); ?>"><?php echo esc_html( $kcp_config['label'] ); ?></label>
					</th>
					<td>
						<select id="kcp-page-<?php echo esc_attr( $kcp_key ); ?>" name="kcp_page_<?php echo esc_attr( $kcp_key ); ?>">
							<option value="0"><?php esc_html_e( '— Not set —', 'kanzoo-commerce-pages' ); ?></option>
							<option value="create"><?php esc_html_e( 'Create a new page', 'kanzoo-commerce-pages' ); ?></option>
							<?php foreach ( $kcp_candidates as $kcp_candidate ) : ?>
								<option value="<?php echo esc_attr( (string) $kcp_candidate->ID ); ?>" <?php selected( $kcp_current, $kcp_candidate->ID ); ?>>
									<?php echo esc_html( Page_Manager::choice_label( $kcp_candidate ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>

						<p class="description kcp-page-line">
							<code>[<?php echo esc_html( $kcp_config['shortcode'] ); ?>]</code>
							<?php if ( Page_Manager::page_exists( $kcp_current ) ) : ?>
								<a href="<?php echo esc_url( (string) get_permalink( $kcp_current ) ); ?>"><?php esc_html_e( 'View', 'kanzoo-commerce-pages' ); ?><span class="screen-reader-text">: <?php echo esc_html( $kcp_config['label'] ); ?></span></a>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $kcp_current ) ); ?>"><?php esc_html_e( 'Edit', 'kanzoo-commerce-pages' ); ?><span class="screen-reader-text">: <?php echo esc_html( $kcp_config['label'] ); ?></span></a>
							<?php endif; ?>
						</p>

						<?php if ( Page_Manager::needs_shortcode( $kcp_current, $kcp_key ) ) : ?>
							<p class="description kcp-warning">
								<?php
								printf(
									/* translators: %s: shortcode. */
									esc_html__( 'This page was made with a page builder, so Kanzoo does not change it. Open it in the builder and put %s in a shortcode element, in place of what is there now.', 'kanzoo-commerce-pages' ),
									'<code>[' . esc_html( $kcp_config['shortcode'] ) . ']</code>'
								);
								?>
							</p>
						<?php endif; ?>

						<?php if ( $kcp_both ) : ?>
							<p class="description kcp-warning"><?php esc_html_e( 'This page shows two versions, one below the other: the one of WooCommerce and the one of Kanzoo. When you save with the box below ticked, only the one of Kanzoo stays.', 'kanzoo-commerce-pages' ); ?></p>
						<?php elseif ( '' !== $kcp_block ) : ?>
							<p class="description kcp-warning">
								<?php
								printf(
									/* translators: %s: block name. */
									esc_html__( 'This page has the %s block of WooCommerce. The Kanzoo shortcode takes its place when you save. If your shop uses this page now, that happens only with the box below ticked.', 'kanzoo-commerce-pages' ),
									esc_html( $kcp_block )
								);
								?>
							</p>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>

			<tr>
				<th scope="row"><?php esc_html_e( 'Use them in the shop', 'kanzoo-commerce-pages' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="kcp_assign_now" value="1" <?php checked( Page_Manager::uses_all_chosen() ); // Only when it is true for all of them: saving would switch the others. ?> />
						<?php esc_html_e( 'Send customers to these pages for the cart, the checkout and their account', 'kanzoo-commerce-pages' ); ?>
					</label>
				</td>
			</tr>
		</tbody>
	</table>

	<?php submit_button( __( 'Save pages', 'kanzoo-commerce-pages' ) ); ?>
</form>

<div class="kcp-panel">
	<h2><?php esc_html_e( 'Your earlier pages', 'kanzoo-commerce-pages' ); ?></h2>

	<?php if ( $kcp_original ) : ?>
		<table class="widefat striped kcp-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Page', 'kanzoo-commerce-pages' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Before Kanzoo', 'kanzoo-commerce-pages' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $kcp_contexts as $kcp_key => $kcp_config ) : ?>
					<?php
					if ( '' === $kcp_config['wc_option'] || ! isset( $kcp_original[ $kcp_key ] ) ) {
						continue;
					}
					// What the shop gets when the button below is pressed. When it stays on its Kanzoo page, the
					// noted one, with the reason.
					$kcp_original_id = Page_Manager::earlier_page( $kcp_key );
					if ( ! Page_Manager::page_exists( $kcp_original_id ) || ( absint( get_option( $kcp_config['wc_option'], 0 ) ) === $kcp_original_id && Page_Manager::is_shortcode_of_owner( $kcp_original_id, $kcp_key ) ) ) {
						$kcp_original_id = absint( $kcp_original[ $kcp_key ] );
					}
					?>
					<tr>
						<td><?php echo esc_html( $kcp_config['label'] ); ?></td>
						<td>
							<?php if ( $kcp_original_id > 0 ) : ?>
								<?php echo esc_html( trim( get_the_title( $kcp_original_id ) . ' (#' . $kcp_original_id . ')' ) ); ?>
								<?php if ( ! Page_Manager::page_exists( $kcp_original_id ) ) : ?>
									<span class="kcp-muted"><?php esc_html_e( 'Deleted or in the trash, so your shop cannot go back to it.', 'kanzoo-commerce-pages' ); ?></span>
								<?php elseif ( 'publish' !== get_post_status( $kcp_original_id ) ) : ?>
									<span class="kcp-muted"><?php esc_html_e( 'Not published: customers cannot open it, so your shop does not go back to it. Publish the page first.', 'kanzoo-commerce-pages' ); ?></span>
								<?php elseif ( Page_Manager::is_shortcode_of_owner( $kcp_original_id, $kcp_key ) ) : ?>
									<span class="kcp-muted">
										<?php
										/* translators: %s: shortcode, for example [woocommerce_checkout]. */
										printf( esc_html__( 'This page has the Kanzoo shortcode itself. To get the WooCommerce version, write %s in its place.', 'kanzoo-commerce-pages' ), '<code>[' . esc_html( Page_Manager::WOOCOMMERCE_SHORTCODES[ $kcp_key ] ) . ']</code>' );
										?>
									</span>
								<?php endif; ?>
							<?php else : ?>
								<span class="kcp-muted"><?php esc_html_e( 'Was not set, so there is no page to go back to.', 'kanzoo-commerce-pages' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p class="description">
			<?php
			printf(
				/* translators: %s: date. */
				esc_html__( 'Noted on %s. Going back makes WooCommerce use these pages again, with its own cart and checkout on them. No page is ever deleted.', 'kanzoo-commerce-pages' ),
				esc_html( (string) wp_date( get_option( 'date_format' ), (int) strtotime( (string) ( $kcp_original['_captured'] ?? 'now' ) ) ) )
			);
			?>
		</p>
	<?php else : ?>
		<p><?php esc_html_e( 'Nothing noted yet. Kanzoo writes down which pages WooCommerce uses before it changes them.', 'kanzoo-commerce-pages' ); ?></p>
	<?php endif; ?>

	<div class="kcp-actions">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="kcp_assign_pages" />
			<?php wp_nonce_field( 'kcp_assign_pages' ); ?>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Use the Kanzoo pages in the shop', 'kanzoo-commerce-pages' ); ?></button>
		</form>

		<?php if ( $kcp_original ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="kcp_restore_pages" />
				<?php wp_nonce_field( 'kcp_restore_pages' ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Go back to the earlier pages', 'kanzoo-commerce-pages' ); ?></button>
			</form>
		<?php endif; ?>
	</div>
</div>
