<?php
/**
 * Setup wizard.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Admin;

use Kanzoo\CommercePages\Defaults;
use Kanzoo\CommercePages\Page_Manager;
use Kanzoo\CommercePages\Requirements;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Guides the shop owner through page creation and the first design choice.
 *
 * The wizard is entirely optional: everything it does can also be done from the
 * Pages and Presets screens.
 */
final class Wizard {

	/**
	 * Registers the wizard handlers.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_kcp_wizard', array( $this, 'handle' ) );
		add_action( 'admin_post_kcp_wizard_skip', array( $this, 'skip' ) );
	}

	/**
	 * Renders the wizard screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to run the Kanzoo setup wizard.', 'kanzoo-commerce-pages' ), 403 );
		}

		$contexts   = Page_Manager::contexts();
		$candidates = get_pages(
			array(
				'post_status'  => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'hierarchical' => false, // Otherwise a page is missing when the page above it is in the trash.
			)
		);
		$presets    = Presets::all();
		$blocks     = Page_Manager::block_pages();
		$ready      = Requirements::woocommerce_active();

		// Whoever runs the wizard again, or has a design already, must not lose it by pressing the button.
		$again = 'yes' === get_option( 'kcp_wizard_complete', 'no' ) || Settings::stored() != Defaults::localized_all(); // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- the order of the keys does not matter.

		include KCP_PLUGIN_DIR . 'admin/views/wizard.php';
	}

	/**
	 * Processes the wizard submission.
	 *
	 * @return void
	 */
	public function handle(): void {
		if ( ! current_user_can( Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'kanzoo-commerce-pages' ), 403 );
		}

		check_admin_referer( 'kcp_wizard' );

		Page_Manager::note_own_pages();

		$pages   = Page_Manager::pages();
		$message = 'pages_saved';

		foreach ( array_keys( Page_Manager::contexts() ) as $context ) {
			$field  = 'kcp_page_' . $context;
			$choice = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $field ] ) ) : 'skip';

			if ( 'create' === $choice ) {
				$created = Page_Manager::create_page( $context );
				if ( is_wp_error( $created ) ) {
					$message = 'pages_refused';
				} else {
					$pages[ $context ] = $created;
				}
				continue;
			}

			$page_id = absint( $choice );

			if ( $page_id > 0 ) {
				$adopted = Page_Manager::adopt_page( $context, $page_id, ! empty( $_POST['kcp_assign'] ) );
				if ( is_wp_error( $adopted ) ) {
					$message = 'pages_refused';
				} else {
					$pages[ $context ] = $adopted;
				}
			}
		}

		Page_Manager::set_pages( $pages );

		$preset = isset( $_POST['kcp_preset'] ) ? sanitize_key( wp_unslash( (string) $_POST['kcp_preset'] ) ) : '';

		if ( isset( Presets::all()[ $preset ] ) ) {
			Settings::undoable( 'wizard', static fn(): bool => Presets::apply( $preset ) );

			$message = 'pages_saved' === $message ? 'wizard_done' : $message;
		}

		if ( ! empty( $_POST['kcp_assign'] ) ) {
			Page_Manager::assign_to_woocommerce();

			$message = 'pages_refused' !== $message ? Tools::after_assigning( $pages, $message ) : $message;
			$message = 'wizard_done' === $message && Page_Manager::menus_to_earlier_pages() ? 'wizard_done_menu' : $message;
		}

		update_option( 'kcp_wizard_complete', 'yes', false );
		Page_Manager::schedule_rewrite_flush();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => Admin::MENU_SLUG,
					'kcp_message' => $message,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Marks the wizard as skipped.
	 *
	 * @return void
	 */
	public function skip(): void {
		if ( ! current_user_can( Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'kanzoo-commerce-pages' ), 403 );
		}

		check_admin_referer( 'kcp_wizard_skip' );

		update_option( 'kcp_wizard_complete', 'yes', false );

		wp_safe_redirect( admin_url( 'admin.php?page=' . Admin::MENU_SLUG ) );
		exit;
	}
}
