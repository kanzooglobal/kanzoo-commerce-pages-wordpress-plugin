<?php
/**
 * Admin tools and actions.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Admin;

use Kanzoo\CommercePages\CSS_Generator;
use Kanzoo\CommercePages\Page_Manager;
use Kanzoo\CommercePages\Settings;
use Kanzoo\CommercePages\System_Status;

defined( 'ABSPATH' ) || exit;

/**
 * Handles every administrative action.
 *
 * Each action verifies the Kanzoo capability and its own nonce before doing anything.
 */
final class Tools {

	/**
	 * Registers the admin-post handlers.
	 *
	 * @return void
	 */
	public function register(): void {
		$actions = array(
			'kcp_save_pages'      => 'save_pages',
			'kcp_assign_pages'    => 'assign_pages',
			'kcp_restore_pages'   => 'restore_pages',
			'kcp_regenerate'      => 'regenerate',
			'kcp_apply_preset'    => 'apply_preset',
			'kcp_reset_settings'  => 'reset_settings',
			'kcp_clear_css'       => 'clear_css',
			'kcp_export_settings' => 'export_settings',
			'kcp_import_settings' => 'import_settings',
			'kcp_download_report' => 'download_report',
		);

		foreach ( $actions as $action => $method ) {
			add_action( 'admin_post_' . $action, array( $this, $method ) );
		}
	}

	/**
	 * Feedback messages keyed by their query flag.
	 *
	 * @return array<string,array<string,string>>
	 */
	public function messages(): array {
		return array(
			'pages_saved'      => array(
				'type' => 'success',
				'text' => __( 'Page assignment saved.', 'kanzoo-commerce-pages' ),
			),
			'pages_assigned'   => array(
				'type' => 'success',
				'text' => __( 'WooCommerce now uses the Kanzoo pages. Your original pages were kept and can be restored at any time.', 'kanzoo-commerce-pages' ),
			),
			'pages_restored'   => array(
				'type' => 'success',
				'text' => __( 'The original WooCommerce pages have been restored.', 'kanzoo-commerce-pages' ),
			),
			'no_snapshot'      => array(
				'type' => 'warning',
				'text' => __( 'There is no saved snapshot of the original WooCommerce pages, so nothing was changed.', 'kanzoo-commerce-pages' ),
			),
			'regenerated'      => array(
				'type' => 'success',
				'text' => __( 'Missing pages and shortcodes have been regenerated.', 'kanzoo-commerce-pages' ),
			),
			'preset_applied'   => array(
				'type' => 'success',
				'text' => __( 'Design preset applied. Page assignments and functional settings were left untouched.', 'kanzoo-commerce-pages' ),
			),
			'settings_reset'   => array(
				'type' => 'success',
				'text' => __( 'Settings reset to their defaults.', 'kanzoo-commerce-pages' ),
			),
			'css_cleared'      => array(
				'type' => 'success',
				'text' => __( 'Generated CSS cache cleared.', 'kanzoo-commerce-pages' ),
			),
			'settings_imported' => array(
				'type' => 'success',
				'text' => __( 'Settings imported.', 'kanzoo-commerce-pages' ),
			),
			'import_failed'    => array(
				'type' => 'error',
				'text' => __( 'The settings file could not be imported. Check that it is a Kanzoo export file.', 'kanzoo-commerce-pages' ),
			),
			'error'            => array(
				'type' => 'error',
				'text' => __( 'That action could not be completed.', 'kanzoo-commerce-pages' ),
			),
		);
	}

	/**
	 * Verifies capability and nonce.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private function guard( string $action ): void {
		if ( ! current_user_can( Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'kanzoo-commerce-pages' ), 403 );
		}

		check_admin_referer( $action );
	}

	/**
	 * Redirects back to a Kanzoo screen with a feedback flag.
	 *
	 * @param string $screen  Screen suffix.
	 * @param string $message Message key.
	 * @return void
	 */
	private function redirect( string $screen, string $message ): void {
		$page = '' === $screen ? Admin::MENU_SLUG : Admin::MENU_SLUG . '-' . $screen;

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => $page,
					'kcp_message' => $message,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Saves the page assignment form.
	 *
	 * @return void
	 */
	public function save_pages(): void {
		$this->guard( 'kcp_save_pages' );

		$mode = isset( $_POST['kcp_mode'] ) ? sanitize_key( wp_unslash( (string) $_POST['kcp_mode'] ) ) : 'assign';
		Page_Manager::set_mode( $mode );

		$pages = array();

		foreach ( array_keys( Page_Manager::contexts() ) as $context ) {
			$field  = 'kcp_page_' . $context;
			$choice = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $field ] ) ) : '';

			if ( 'create' === $choice ) {
				$created = Page_Manager::create_page( $context );
				$pages[ $context ] = is_wp_error( $created ) ? 0 : $created;
				continue;
			}

			$page_id = absint( $choice );

			if ( $page_id > 0 ) {
				$adopted = Page_Manager::adopt_page( $context, $page_id );
				$pages[ $context ] = is_wp_error( $adopted ) ? 0 : $adopted;
			} else {
				$pages[ $context ] = 0;
			}
		}

		Page_Manager::set_pages( $pages );

		if ( ! empty( $_POST['kcp_assign_now'] ) ) {
			Page_Manager::assign_to_woocommerce();
		}

		Page_Manager::schedule_rewrite_flush();

		$this->redirect( 'pages', 'pages_saved' );
	}

	/**
	 * Points WooCommerce at the Kanzoo pages.
	 *
	 * @return void
	 */
	public function assign_pages(): void {
		$this->guard( 'kcp_assign_pages' );

		Page_Manager::assign_to_woocommerce();

		$this->redirect( 'pages', 'pages_assigned' );
	}

	/**
	 * Restores the original WooCommerce pages.
	 *
	 * @return void
	 */
	public function restore_pages(): void {
		$this->guard( 'kcp_restore_pages' );

		$restored = Page_Manager::restore_original_pages();

		$this->redirect( 'pages', $restored ? 'pages_restored' : 'no_snapshot' );
	}

	/**
	 * Recreates missing pages and shortcodes.
	 *
	 * @return void
	 */
	public function regenerate(): void {
		$this->guard( 'kcp_regenerate' );

		Page_Manager::regenerate_missing();

		$this->redirect( 'tools', 'regenerated' );
	}

	/**
	 * Applies a design preset.
	 *
	 * @return void
	 */
	public function apply_preset(): void {
		$this->guard( 'kcp_apply_preset' );

		$key = isset( $_POST['kcp_preset'] ) ? sanitize_key( wp_unslash( (string) $_POST['kcp_preset'] ) ) : '';

		$this->redirect( 'presets', Presets::apply( $key ) ? 'preset_applied' : 'error' );
	}

	/**
	 * Resets one settings group, or everything.
	 *
	 * @return void
	 */
	public function reset_settings(): void {
		$this->guard( 'kcp_reset_settings' );

		$group  = isset( $_POST['kcp_group'] ) ? sanitize_key( wp_unslash( (string) $_POST['kcp_group'] ) ) : '';
		$screen = isset( $_POST['kcp_return'] ) ? sanitize_key( wp_unslash( (string) $_POST['kcp_return'] ) ) : 'tools';

		Settings::reset( '' !== $group && 'all' !== $group ? $group : null );

		$this->redirect( $screen, 'settings_reset' );
	}

	/**
	 * Clears the generated CSS cache.
	 *
	 * @return void
	 */
	public function clear_css(): void {
		$this->guard( 'kcp_clear_css' );

		CSS_Generator::clear_cache();
		update_option( Settings::OPTION_CSS_VER, (string) time(), false );

		$this->redirect( 'tools', 'css_cleared' );
	}

	/**
	 * Streams the settings export file.
	 *
	 * @return void
	 */
	public function export_settings(): void {
		$this->guard( 'kcp_export_settings' );

		$payload  = wp_json_encode( Settings::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		$filename = 'kanzoo-commerce-pages-settings-' . gmdate( 'Y-m-d' ) . '.json';

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );

		echo $payload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download, not HTML.
		exit;
	}

	/**
	 * Imports a settings file.
	 *
	 * @return void
	 */
	public function import_settings(): void {
		$this->guard( 'kcp_import_settings' );

		if ( empty( $_FILES['kcp_import_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['kcp_import_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked with is_uploaded_file.
			$this->redirect( 'tools', 'import_failed' );
		}

		$size = isset( $_FILES['kcp_import_file']['size'] ) ? absint( $_FILES['kcp_import_file']['size'] ) : 0;

		// A settings export is a small JSON document; anything larger is rejected outright.
		if ( $size < 1 || $size > 512000 ) {
			$this->redirect( 'tools', 'import_failed' );
		}

		$type = wp_check_filetype( sanitize_file_name( (string) ( $_FILES['kcp_import_file']['name'] ?? '' ) ), array( 'json' => 'application/json' ) );

		if ( 'json' !== ( $type['ext'] ?? '' ) ) {
			$this->redirect( 'tools', 'import_failed' );
		}

		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$path     = sanitize_text_field( (string) $_FILES['kcp_import_file']['tmp_name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated with is_uploaded_file above.
		$contents = $wp_filesystem ? $wp_filesystem->get_contents( $path ) : false;

		if ( ! is_string( $contents ) ) {
			$this->redirect( 'tools', 'import_failed' );
		}

		$result = Settings::import( $contents );

		$this->redirect( 'tools', is_wp_error( $result ) ? 'import_failed' : 'settings_imported' );
	}

	/**
	 * Streams the system report as a text file.
	 *
	 * @return void
	 */
	public function download_report(): void {
		$this->guard( 'kcp_download_report' );

		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=kanzoo-system-report-' . gmdate( 'Y-m-d' ) . '.txt' );

		echo esc_html( System_Status::as_text() );
		exit;
	}
}
