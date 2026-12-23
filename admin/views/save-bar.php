<?php
/**
 * Bar with the save button that stays in view at the bottom of a settings form.
 *
 * @package Kanzoo\CommercePages
 *
 * @var string $group Settings screen.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="kcp-savebar" id="kcp-save">
	<?php submit_button( __( 'Save changes', 'kanzoo-commerce-pages' ), 'primary', 'submit', false ); ?>
	<span class="kcp-savebar__status" role="status" data-kcp-save-status></span>
	<button type="button" class="button-link" data-kcp-discard hidden><?php esc_html_e( 'Undo changes', 'kanzoo-commerce-pages' ); ?></button>
	<?php if ( 'advanced' !== $group ) : ?>
		<a class="kcp-savebar__preview" href="#kcp-preview"><?php esc_html_e( 'See the preview', 'kanzoo-commerce-pages' ); ?></a>
	<?php endif; ?>
</div>
