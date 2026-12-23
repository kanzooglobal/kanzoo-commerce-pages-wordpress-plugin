<?php
/**
 * Dashboard screen.
 *
 * @package Kanzoo\CommercePages
 */

use Kanzoo\CommercePages\Admin\Presets;
use Kanzoo\CommercePages\Admin\Settings_Layout;
use Kanzoo\CommercePages\Compatibility;
use Kanzoo\CommercePages\Page_Manager;
use Kanzoo\CommercePages\System_Status;

defined( 'ABSPATH' ) || exit;

$kcp_contexts = Page_Manager::contexts();
$kcp_warnings = (array) ( System_Status::warnings()['rows'] ?? array() );
$kcp_live     = Page_Manager::shop_shows_kanzoo();
$kcp_screens  = array(
	'checkout' => __( 'Checkout', 'kanzoo-commerce-pages' ),
	'design'   => __( 'Design', 'kanzoo-commerce-pages' ),
	'legal'    => __( 'Legal', 'kanzoo-commerce-pages' ),
);

// What shop owners most often come for, with the setting that does it.
$kcp_tasks = array(
	array( 'layout', __( 'Choose between the two checkout designs', 'kanzoo-commerce-pages' ), 'checkout', 'checkout.layout_mode' ),
	array( 'drop', __( 'Change the color of the buttons', 'kanzoo-commerce-pages' ), 'design', 'design.color_button_bg' ),
	array( 'button', __( 'Change the words on the order button', 'kanzoo-commerce-pages' ), 'checkout', 'checkout.button_text' ),
	array( 'card', __( 'Show your payment logos', 'kanzoo-commerce-pages' ), 'checkout', 'legal.secure_enable' ),
	array( 'picture', __( 'Add your logo to the checkout', 'kanzoo-commerce-pages' ), 'checkout', 'checkout.show_logo' ),
	array( 'form', __( 'Decide what customers must fill in', 'kanzoo-commerce-pages' ), 'checkout', 'checkout.name_mode' ),
	array( 'lock', __( 'Set your privacy, terms and return pages', 'kanzoo-commerce-pages' ), 'legal', 'legal.privacy_source' ),
	array( 'letters', __( 'Write the texts in your own language', 'kanzoo-commerce-pages' ), 'checkout', 'checkout.contact_title' ),
);
?>
<section class="kcp-panel kcp-hero<?php echo $kcp_live ? ' is-live' : ''; ?>">
	<span class="kcp-hero__sign" aria-hidden="true"><?php echo kcp_icon( $kcp_live ? 'check' : 'info', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>

	<div class="kcp-hero__text">
		<h2><?php echo $kcp_live ? esc_html__( 'Your customers see the Kanzoo pages', 'kanzoo-commerce-pages' ) : esc_html__( 'Your customers do not see the Kanzoo pages yet', 'kanzoo-commerce-pages' ); ?></h2>
		<p>
			<?php
			echo $kcp_live
				? esc_html__( 'Change colors, words and fields whenever you like. There is a preview beside the settings, and customers only see what you have saved.', 'kanzoo-commerce-pages' )
				: esc_html__( 'The setup wizard chooses your pages and a design in one step. Your present pages are kept, so you can go back.', 'kanzoo-commerce-pages' );
			?>
		</p>
	</div>

	<div class="kcp-hero__actions">
		<a class="button<?php echo $kcp_live ? ' button-primary' : ''; ?>" href="<?php echo esc_url( Settings_Layout::screen_url( 'design' ) ); ?>"><?php esc_html_e( 'Change the design', 'kanzoo-commerce-pages' ); ?></a>
		<a class="button<?php echo $kcp_live ? '' : ' button-primary'; ?>" href="<?php echo esc_url( Settings_Layout::screen_url( 'wizard' ) ); ?>"><?php esc_html_e( 'Run the setup wizard', 'kanzoo-commerce-pages' ); ?></a>
	</div>
</section>

<?php if ( $kcp_warnings ) : ?>
	<section class="kcp-panel kcp-check">
		<h2>
			<?php echo kcp_icon( 'alert', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
			<?php esc_html_e( 'Things to check', 'kanzoo-commerce-pages' ); ?>
		</h2>
		<ul class="kcp-warning-list">
			<?php foreach ( $kcp_warnings as $kcp_warning ) : ?>
				<li><?php echo esc_html( (string) $kcp_warning ); ?></li>
			<?php endforeach; ?>
		</ul>
	</section>
<?php endif; ?>

<div class="kcp-dash">

	<section class="kcp-panel kcp-dash__main">
		<h2><?php esc_html_e( 'Common tasks', 'kanzoo-commerce-pages' ); ?></h2>
		<ul class="kcp-tasks">
			<?php foreach ( $kcp_tasks as $kcp_task ) : ?>
				<li>
					<a class="kcp-task" href="<?php echo esc_url( Settings_Layout::field_url( $kcp_task[2], $kcp_task[3] ) ); ?>">
						<span class="kcp-task__icon" aria-hidden="true"><?php echo kcp_icon( $kcp_task[0], 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
						<span class="kcp-task__text"><?php echo esc_html( $kcp_task[1] ); ?> <span class="kcp-task__place"><?php echo esc_html( $kcp_screens[ $kcp_task[2] ] ); ?></span></span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>

	<div class="kcp-dash__side">
		<section class="kcp-panel">
			<h2><?php esc_html_e( 'Your pages', 'kanzoo-commerce-pages' ); ?></h2>
			<ul class="kcp-pages">
				<?php foreach ( $kcp_contexts as $kcp_key => $kcp_config ) : ?>
					<?php $kcp_id = Page_Manager::chosen_page( $kcp_key ); ?>
					<li>
						<span class="kcp-pages__name">
							<strong><?php echo esc_html( $kcp_config['label'] ); ?></strong>
							<?php if ( Page_Manager::page_exists( $kcp_id ) ) : ?>
								<span class="kcp-muted"><?php echo esc_html( get_the_title( $kcp_id ) ); ?></span>
							<?php else : ?>
								<span class="kcp-muted"><?php esc_html_e( 'Not set', 'kanzoo-commerce-pages' ); ?></span>
							<?php endif; ?>
						</span>

						<?php if ( Page_Manager::page_exists( $kcp_id ) ) : ?>
							<span class="kcp-pages__links">
								<a href="<?php echo esc_url( (string) get_permalink( $kcp_id ) ); ?>"><?php esc_html_e( 'View', 'kanzoo-commerce-pages' ); ?><span class="screen-reader-text">: <?php echo esc_html( $kcp_config['label'] ); ?></span></a>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $kcp_id ) ); ?>"><?php esc_html_e( 'Edit', 'kanzoo-commerce-pages' ); ?><span class="screen-reader-text">: <?php echo esc_html( $kcp_config['label'] ); ?></span></a>
							</span>
						<?php else : ?>
							<a href="<?php echo esc_url( Settings_Layout::screen_url( 'pages' ) ); ?>"><?php esc_html_e( 'Choose a page', 'kanzoo-commerce-pages' ); ?><span class="screen-reader-text">: <?php echo esc_html( $kcp_config['label'] ); ?></span></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>

		<section class="kcp-panel">
			<h2><?php esc_html_e( 'Status', 'kanzoo-commerce-pages' ); ?></h2>
			<ul class="kcp-status-list">
				<li>
					<span class="kcp-status-list__label"><?php esc_html_e( 'Kanzoo pages active', 'kanzoo-commerce-pages' ); ?></span>
					<span class="kcp-status-list__value"><?php echo esc_html( $kcp_live ? __( 'Yes', 'kanzoo-commerce-pages' ) : __( 'No', 'kanzoo-commerce-pages' ) ); ?></span>
				</li>
				<li>
					<span class="kcp-status-list__label"><?php esc_html_e( 'Active preset', 'kanzoo-commerce-pages' ); ?></span>
					<span class="kcp-status-list__value"><?php echo esc_html( (string) ( Presets::all()[ Presets::active() ]['label'] ?? '' ) ); ?></span>
				</li>
				<li>
					<span class="kcp-status-list__label"><?php esc_html_e( 'WooCommerce', 'kanzoo-commerce-pages' ); ?></span>
					<span class="kcp-status-list__value"><?php echo esc_html( defined( 'WC_VERSION' ) ? WC_VERSION : __( 'Not active', 'kanzoo-commerce-pages' ) ); ?></span>
				</li>
				<li>
					<span class="kcp-status-list__label"><?php esc_html_e( 'High-Performance Order Storage', 'kanzoo-commerce-pages' ); ?></span>
					<span class="kcp-status-list__value"><?php echo esc_html( Compatibility::hpos_enabled() ? __( 'Enabled', 'kanzoo-commerce-pages' ) : __( 'Disabled', 'kanzoo-commerce-pages' ) ); ?></span>
				</li>
			</ul>

			<?php if ( ! $kcp_warnings ) : ?>
				<p class="kcp-healthy">
					<?php echo kcp_icon( 'check', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
					<?php esc_html_e( 'Everything looks healthy. No warnings to report.', 'kanzoo-commerce-pages' ); ?>
				</p>
			<?php endif; ?>
		</section>
	</div>

</div>
