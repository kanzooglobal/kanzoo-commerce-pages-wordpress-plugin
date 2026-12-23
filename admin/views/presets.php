<?php
/**
 * Presets screen.
 *
 * @package Kanzoo\CommercePages
 */

use Kanzoo\CommercePages\Admin\Presets;

defined( 'ABSPATH' ) || exit;

$kcp_presets = Presets::all();
$kcp_active  = Presets::active();
?>
<div class="kcp-panel">
	<h2 class="kcp-panel__title"><?php esc_html_e( 'Design presets', 'kanzoo-commerce-pages' ); ?></h2>
	<p class="description"><?php esc_html_e( 'A preset changes colors, fonts, sizes, spacing and the layout. Your own words, your pages and everything else stay as they are, and you can undo it afterwards.', 'kanzoo-commerce-pages' ); ?></p>

	<div class="kcp-presets">
		<?php foreach ( $kcp_presets as $kcp_key => $kcp_preset ) : ?>
			<div class="kcp-preset<?php echo $kcp_key === $kcp_active ? ' is-active' : ''; ?>">
				<?php echo Presets::drawing( $kcp_preset ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is made. ?>

				<h3 class="kcp-preset__title">
					<?php echo esc_html( (string) $kcp_preset['label'] ); ?>
					<?php if ( $kcp_key === $kcp_active ) : ?>
						<span class="kcp-tag"><?php esc_html_e( 'In use', 'kanzoo-commerce-pages' ); ?></span>
					<?php endif; ?>
				</h3>
				<p class="kcp-preset__description"><?php echo esc_html( (string) $kcp_preset['description'] ); ?></p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="kcp_apply_preset" />
					<input type="hidden" name="kcp_preset" value="<?php echo esc_attr( (string) $kcp_key ); ?>" />
					<?php wp_nonce_field( 'kcp_apply_preset' ); ?>

					<button type="submit" class="button">
						<?php
						echo $kcp_key === $kcp_active
							? esc_html__( 'Re-apply preset', 'kanzoo-commerce-pages' )
							: esc_html__( 'Apply preset', 'kanzoo-commerce-pages' );
						?>
					</button>
				</form>
			</div>
		<?php endforeach; ?>
	</div>

	<p class="description"><?php esc_html_e( 'All presets are original Kanzoo designs. They contain no third-party trademarks or brand assets.', 'kanzoo-commerce-pages' ); ?></p>
</div>
