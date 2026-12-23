<?php
/**
 * My Account preview with sample data.
 *
 * @package Kanzoo\CommercePages
 * @version 1.0.0
 */

use Kanzoo\CommercePages\Account\Account;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

$kcp_nav_style = (string) Settings::get( 'account', 'nav_style', 'sidebar' );
$kcp_position  = (string) Settings::get( 'account', 'sidebar_position', 'left' );
$kcp_icons     = Settings::flag( 'account', 'nav_icons' );

$kcp_items = array(
	'dashboard'       => array( __( 'Dashboard', 'kanzoo-commerce-pages' ), 'sparkle' ),
	'orders'          => array( __( 'Orders', 'kanzoo-commerce-pages' ), 'bag' ),
	'downloads'       => array( __( 'Downloads', 'kanzoo-commerce-pages' ), 'download' ),
	'edit-address'    => array( __( 'Addresses', 'kanzoo-commerce-pages' ), 'pin' ),
	'payment-methods' => array( __( 'Payment methods', 'kanzoo-commerce-pages' ), 'card' ),
	'edit-account'    => array( __( 'Account details', 'kanzoo-commerce-pages' ), 'user' ),
	'customer-logout' => array( __( 'Log out', 'kanzoo-commerce-pages' ), 'logout' ),
);
?>
<?php kcp_open_wrapper( 'account' ); ?>
	<div class="kcp-checkout__inner">
		<div class="kcp-account__grid kcp-account__grid--<?php echo esc_attr( $kcp_nav_style ); ?> kcp-account__grid--<?php echo esc_attr( $kcp_position ); ?>">

			<div class="kcp-account__nav">
				<div class="kcp-account__identity">
					<span class="kcp-account__greeting"><?php echo esc_html( Account::fill_greeting( Settings::text( 'account', 'greeting_text' ), 'Alex' ) ); ?></span>
				</div>

				<nav class="kcp-account-nav kcp-account-nav--dropdown">
					<ul class="kcp-account-nav__list">
						<?php foreach ( $kcp_items as $kcp_key => $kcp_item ) : ?>
							<li class="kcp-account-nav__item<?php echo 'dashboard' === $kcp_key ? ' is-active' : ''; ?>">
								<span class="kcp-account-nav__link">
									<?php if ( $kcp_icons ) : ?>
										<span class="kcp-account-nav__icon"><?php echo kcp_icon( $kcp_item[1], 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
									<?php endif; ?>
									<span class="kcp-account-nav__label"><?php echo esc_html( (string) $kcp_item[0] ); ?></span>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
				</nav>
			</div>

			<div class="kcp-account__content">
				<div class="kcp-dashboard">
					<p class="kcp-dashboard__intro"><?php esc_html_e( 'This is a preview of the account dashboard using sample data.', 'kanzoo-commerce-pages' ); ?></p>

					<?php if ( Settings::flag( 'account', 'show_dashboard_cards' ) ) : ?>
						<div class="kcp-dashboard__cards">
							<div class="kcp-card kcp-card--stat">
								<span class="kcp-card__icon"><?php echo kcp_icon( 'bag', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
								<span class="kcp-card__value">12</span>
								<span class="kcp-card__label"><?php esc_html_e( 'Orders placed', 'kanzoo-commerce-pages' ); ?></span>
							</div>
							<div class="kcp-card kcp-card--stat">
								<span class="kcp-card__icon"><?php echo kcp_icon( 'download', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
								<span class="kcp-card__value">3</span>
								<span class="kcp-card__label"><?php esc_html_e( 'Downloads available', 'kanzoo-commerce-pages' ); ?></span>
							</div>
							<div class="kcp-card kcp-card--address">
								<span class="kcp-card__icon"><?php echo kcp_icon( 'pin', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
								<span class="kcp-card__label"><?php esc_html_e( 'Shipping address', 'kanzoo-commerce-pages' ); ?></span>
								<address class="kcp-card__address">12 Sample Street<br />Springfield, 12345</address>
							</div>
						</div>
					<?php endif; ?>

					<section class="kcp-dashboard__recent">
						<h2 class="kcp-dashboard__subtitle"><?php esc_html_e( 'Recent orders', 'kanzoo-commerce-pages' ); ?></h2>
						<ul class="kcp-order-list">
							<li class="kcp-order-list__item">
								<span class="kcp-order-list__number">#1042</span>
								<span class="kcp-order-list__date"><?php echo esc_html( date_i18n( get_option( 'date_format' ) ) ); ?></span>
								<span class="kcp-badge kcp-badge--success"><?php esc_html_e( 'Completed', 'kanzoo-commerce-pages' ); ?></span>
								<span class="kcp-order-list__total">96.60</span>
							</li>
							<li class="kcp-order-list__item">
								<span class="kcp-order-list__number">#1039</span>
								<span class="kcp-order-list__date"><?php echo esc_html( date_i18n( get_option( 'date_format' ) ) ); ?></span>
								<span class="kcp-badge kcp-badge--info"><?php esc_html_e( 'Processing', 'kanzoo-commerce-pages' ); ?></span>
								<span class="kcp-order-list__total">42.00</span>
							</li>
						</ul>
					</section>
				</div>
			</div>

		</div>
	</div>
<?php kcp_close_wrapper(); ?>
