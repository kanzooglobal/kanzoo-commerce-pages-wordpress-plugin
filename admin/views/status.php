<?php
/**
 * System status screen.
 *
 * @package Kanzoo\CommercePages
 *
 * @var array<string,array<string,mixed>> $report System report.
 */

use Kanzoo\CommercePages\System_Status;

defined( 'ABSPATH' ) || exit;
?>
<div class="kcp-panel">
	<div class="kcp-status__actions">
		<h2><?php esc_html_e( 'System status', 'kanzoo-commerce-pages' ); ?></h2>

		<div>
			<button type="button" class="button button-primary" data-kcp-copy-report><?php esc_html_e( 'Copy system report', 'kanzoo-commerce-pages' ); ?></button>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
				<input type="hidden" name="action" value="kcp_download_report" />
				<?php wp_nonce_field( 'kcp_download_report' ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Download report', 'kanzoo-commerce-pages' ); ?></button>
			</form>
		</div>
	</div>

	<p class="description"><?php esc_html_e( 'This report never contains API keys, secrets, passwords or customer data. It is safe to share with support.', 'kanzoo-commerce-pages' ); ?></p>

	<?php foreach ( $report as $kcp_section ) : ?>
		<h3><?php echo esc_html( (string) $kcp_section['label'] ); ?></h3>

		<?php if ( empty( $kcp_section['rows'] ) ) : ?>
			<p><?php esc_html_e( 'Nothing to report.', 'kanzoo-commerce-pages' ); ?></p>
		<?php else : ?>
			<table class="widefat striped kcp-table">
				<tbody>
					<?php foreach ( (array) $kcp_section['rows'] as $kcp_key => $kcp_value ) : ?>
						<tr>
							<?php if ( is_int( $kcp_key ) ) : ?>
								<td colspan="2" class="kcp-warning"><?php echo esc_html( (string) $kcp_value ); ?></td>
							<?php else : ?>
								<th scope="row" style="width:34%"><?php echo esc_html( (string) $kcp_key ); ?></th>
								<td><?php echo esc_html( is_scalar( $kcp_value ) ? (string) $kcp_value : wp_json_encode( $kcp_value ) ); ?></td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	<?php endforeach; ?>

	<textarea id="kcp-report-text" class="screen-reader-text" readonly aria-hidden="true"><?php echo esc_textarea( System_Status::as_text() ); ?></textarea>
</div>
