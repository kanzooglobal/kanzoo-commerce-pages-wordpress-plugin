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
	<h2><?php esc_html_e( 'Design presets', 'kanzoo-commerce-pages' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Presets change colours, typography, spacing and layout defaults only. Page assignments, replacement mode, copy and every other functional setting are left exactly as they are.', 'kanzoo-commerce-pages' ); ?></p>

	<div class="kcp-presets">
		<?php foreach ( $kcp_presets as $kcp_key => $kcp_preset ) : ?>
			<?php
			$kcp_colors = array(
				(string) ( $kcp_preset['values']['design']['color_page_bg'] ?? '#ffffff' ),
				(string) ( $kcp_preset['values']['design']['color_summary_bg'] ?? '#fafafa' ),
				(string) ( $kcp_preset['values']['design']['color_button_bg'] ?? '#1773b0' ),
				(string) ( $kcp_preset['values']['design']['color_heading'] ?? '#111111' ),
			);
			?>
			<div class="kcp-preset<?php echo $kcp_key === $kcp_active ? ' is-active' : ''; ?>">
				<div class="kcp-preset__swatches" aria-hidden="true">
					<?php foreach ( $kcp_colors as $kcp_color ) : ?>
						<span class="kcp-preset__swatch" style="background:<?php echo esc_attr( $kcp_color ); ?>"></span>
					<?php endforeach; ?>
				</div>

				<h3 class="kcp-preset__title"><?php echo esc_html( (string) $kcp_preset['label'] ); ?></h3>
				<p class="kcp-preset__description"><?php echo esc_html( (string) $kcp_preset['description'] ); ?></p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="kcp_apply_preset" />
					<input type="hidden" name="kcp_preset" value="<?php echo esc_attr( (string) $kcp_key ); ?>" />
					<?php wp_nonce_field( 'kcp_apply_preset' ); ?>

					<button type="submit" class="button<?php echo $kcp_key === $kcp_active ? '' : ' button-primary'; ?>">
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
