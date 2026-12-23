<?php
/**
 * "What the checkout shows right now" panel for the Legal & Policies screen.
 *
 * The legal area has several honest reasons to render nothing. Without this the shop owner
 * sees an empty checkout and no way to tell which reason applies.
 *
 * @package Kanzoo\CommercePages
 */

use Kanzoo\CommercePages\Legal;
use Kanzoo\CommercePages\Plugin;

defined( 'ABSPATH' ) || exit;

$kcp_legal = Plugin::instance()->get( 'legal' );

if ( ! $kcp_legal instanceof Legal ) {
	return;
}

$kcp_status = $kcp_legal->status();
?>
<div class="kcp-legal-status notice <?php echo $kcp_status['shows'] ? 'notice-success' : 'notice-warning'; ?> inline">
	<h3 class="kcp-legal-status__title">
		<?php
		echo $kcp_status['shows']
			? esc_html__( 'Your checkout shows links to your policies', 'kanzoo-commerce-pages' )
			: esc_html__( 'Kanzoo adds no links to your policies to the checkout', 'kanzoo-commerce-pages' );
		?>
	</h3>

	<?php if ( '' !== $kcp_status['reason'] ) : ?>
		<p><?php echo esc_html( $kcp_status['reason'] ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== $kcp_status['instead'] ) : ?>
		<p><?php echo esc_html( $kcp_status['instead'] ); ?></p>
	<?php endif; ?>

	<?php if ( $kcp_status['policies'] ) : ?>
		<p><strong><?php $kcp_status['shows'] ? esc_html_e( 'Linked:', 'kanzoo-commerce-pages' ) : esc_html_e( 'Published, so the sentence can link to them:', 'kanzoo-commerce-pages' ); ?></strong></p>
		<ul class="kcp-legal-status__list">
			<?php foreach ( $kcp_status['policies'] as $kcp_policy ) : ?>
				<li>
					<?php echo esc_html( $kcp_policy['label'] ); ?> —
					<a href="<?php echo esc_url( $kcp_policy['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $kcp_policy['url'] ); ?></a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( $kcp_status['unresolved'] ) : ?>
		<p><strong><?php $kcp_status['shows'] ? esc_html_e( 'Not linked, and why:', 'kanzoo-commerce-pages' ) : esc_html_e( 'The sentence cannot link to these, and why:', 'kanzoo-commerce-pages' ); ?></strong></p>
		<ul class="kcp-legal-status__list">
			<?php foreach ( $kcp_status['unresolved'] as $kcp_reason ) : ?>
				<li><?php echo esc_html( $kcp_reason ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<p><strong><?php esc_html_e( 'Box to tick:', 'kanzoo-commerce-pages' ); ?></strong> <?php echo esc_html( $kcp_status['consent'] ); ?></p>

	<p class="kcp-legal-status__links">
		<a href="<?php echo esc_url( admin_url( 'options-privacy.php' ) ); ?>"><?php esc_html_e( 'WordPress privacy page setting', 'kanzoo-commerce-pages' ); ?></a>
		&nbsp;·&nbsp;
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=advanced' ) ); ?>"><?php esc_html_e( 'WooCommerce terms page setting', 'kanzoo-commerce-pages' ); ?></a>
		&nbsp;·&nbsp;
		<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>"><?php esc_html_e( 'Create a policy page', 'kanzoo-commerce-pages' ); ?></a>
	</p>
</div>
