<?php
/**
 * Admin tools and actions.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Admin;

use Kanzoo\CommercePages\Assets;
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
			'kcp_undo_settings'   => 'undo_settings',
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
			'pages_saved'                 => array(
				'type' => 'success',
				'text' => __( 'Your pages were saved.', 'kanzoo-commerce-pages' ),
			),
			'pages_refused'               => array(
				'type' => 'error',
				'text' => __( 'At least one page was not saved, because WordPress does not allow you to make or edit it. Ask an administrator of this site.', 'kanzoo-commerce-pages' ),
			),
			'pages_not_public'            => array(
				'type' => 'warning',
				'text' => __( 'At least one of these pages is not published, so customers cannot open it, and your shop does not start using it. Publish the page, and then save here again.', 'kanzoo-commerce-pages' ),
			),
			'pages_unfinished'            => array(
				'type' => 'warning',
				'text' => __( 'At least one of these pages was made with a page builder and does not have the Kanzoo shortcode yet, so customers do not get Kanzoo there. Put the shortcode in the page, and then save here again.', 'kanzoo-commerce-pages' ),
			),
			'pages_none'                  => array(
				'type' => 'warning',
				'text' => __( 'Your shop uses the same pages as before, because no page is chosen yet. Choose the pages in the list, tick the box below it and save.', 'kanzoo-commerce-pages' ),
			),
			'pages_assigned'              => array(
				'type' => 'success',
				'text' => __( 'Your shop now uses the Kanzoo pages. The earlier pages were kept, and you can go back at any time.', 'kanzoo-commerce-pages' ),
			),
			'pages_restored'              => array(
				'type' => 'success',
				'text' => __( 'Your shop uses the earlier pages again.', 'kanzoo-commerce-pages' ),
			),
			'pages_still_ours'            => array(
				'type' => 'warning',
				'text' => __( 'Your shop uses the earlier pages again, as far as it still has them. At least one page is still a Kanzoo page. Look under “Your earlier pages” for the reason.', 'kanzoo-commerce-pages' ),
			),
			'no_snapshot'                 => array(
				'type' => 'warning',
				'text' => __( 'Kanzoo has not noted which pages the shop used before, so nothing was changed.', 'kanzoo-commerce-pages' ),
			),
			'regenerated'                 => array(
				'type' => 'success',
				'text' => __( 'Missing pages and shortcodes have been regenerated.', 'kanzoo-commerce-pages' ),
			),
			'preset_applied'              => array(
				'type' => 'success',
				'text' => __( 'Design preset applied. Your pages and your own words were left as they are.', 'kanzoo-commerce-pages' ),
			),
			'settings_reset'              => array(
				'type' => 'success',
				'text' => __( 'The settings are back to their standard values.', 'kanzoo-commerce-pages' ),
			),
			'settings_undone'             => array(
				'type' => 'success',
				'text' => __( 'Done: your settings are as they were before.', 'kanzoo-commerce-pages' ),
			),
			'wizard_undone'               => array(
				'type' => 'success',
				'text' => __( 'Done: your design is as it was before. Undo does not change which pages your shop uses. To go back to the earlier pages, open the Pages screen.', 'kanzoo-commerce-pages' ),
			),
			'nothing_to_undo'             => array(
				'type' => 'warning',
				'text' => __( 'There is no copy of earlier settings, so nothing was changed.', 'kanzoo-commerce-pages' ),
			),
			'undo_outdated'               => array(
				'type' => 'warning',
				'text' => __( 'The settings were changed again in the meantime, so nothing was undone. On the Tools screen you see what can be undone now.', 'kanzoo-commerce-pages' ),
			),
			'wizard_done'                 => array(
				'type' => 'success',
				'text' => __( 'Setup finished: your pages were saved and the chosen design was applied.', 'kanzoo-commerce-pages' ),
			),
			'wizard_done_menu'            => array(
				'type' => 'warning',
				'text' => __( 'Setup finished: your pages were saved and the chosen design was applied. One thing is left: a menu of your shop still leads to the earlier pages. You find it below, under the warnings.', 'kanzoo-commerce-pages' ),
			),
			'css_cleared'                 => array(
				'type' => 'success',
				'text' => __( 'Generated CSS cache cleared.', 'kanzoo-commerce-pages' ),
			),
			'settings_imported'           => array(
				'type' => 'success',
				'text' => __( 'Settings imported.', 'kanzoo-commerce-pages' ),
			),
			'settings_imported_elsewhere' => array(
				'type' => 'success',
				'text' => __( 'Settings imported. The file comes from another shop or an earlier version, so its logo, pictures and policy pages may not be the ones of this shop. Where your shop had chosen its own, they were kept. Please look at them on the Checkout, Design and Policies screens.', 'kanzoo-commerce-pages' ),
			),
			'import_failed'               => array(
				'type' => 'error',
				'text' => __( 'The settings file could not be imported. Check that it is a Kanzoo export file.', 'kanzoo-commerce-pages' ),
			),
			'error'                       => array(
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

		Page_Manager::note_own_pages();

		$mode = isset( $_POST['kcp_mode'] ) ? sanitize_key( wp_unslash( (string) $_POST['kcp_mode'] ) ) : 'assign';
		Page_Manager::set_mode( $mode );

		$pages   = array();
		$before  = Page_Manager::pages();
		$message = 'pages_saved';

		foreach ( array_keys( Page_Manager::contexts() ) as $context ) {
			$field  = 'kcp_page_' . $context;
			$choice = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $field ] ) ) : '';
			$result = 0;

			if ( 'create' === $choice ) {
				$result = Page_Manager::create_page( $context );
			} elseif ( absint( $choice ) > 0 ) {
				$result = Page_Manager::adopt_page( $context, absint( $choice ), ! empty( $_POST['kcp_assign_now'] ) );
			}

			if ( is_wp_error( $result ) ) {
				$message = 'pages_refused';
				$result  = $before[ $context ];
			}

			$pages[ $context ] = $result;
		}

		Page_Manager::set_pages( $pages );

		if ( ! empty( $_POST['kcp_assign_now'] ) ) {
			Page_Manager::assign_to_woocommerce();

			$message = 'pages_saved' === $message ? self::after_assigning( $pages, $message ) : $message;

			if ( 'pages_saved' === $message && ! array_filter( array_diff_key( $pages, array( 'tracking' => 0 ) ) ) && ! Page_Manager::shop_shows_kanzoo() ) {
				$message = 'pages_none';
			}
		}

		Page_Manager::schedule_rewrite_flush();

		$this->redirect( 'pages', $message );
	}

	/**
	 * Returns what to say after the shop was switched to the Kanzoo pages.
	 *
	 * @param array<string,int> $pages   Context => page id.
	 * @param string            $message Key of the message when all went well.
	 * @return string
	 */
	public static function after_assigning( array $pages, string $message ): string {
		foreach ( Page_Manager::contexts() as $context => $config ) {
			$page_id = absint( $pages[ $context ] ?? 0 );

			if ( '' === $config['wc_option'] || $page_id < 1 ) {
				continue;
			}

			if ( 'publish' !== get_post_status( $page_id ) ) {
				return 'pages_not_public';
			}

			if ( Page_Manager::needs_shortcode( $page_id, $context ) ) {
				return 'pages_unfinished';
			}

			if ( absint( get_option( $config['wc_option'], 0 ) ) !== $page_id || ! Page_Manager::shows_kanzoo( $page_id, $context ) ) {
				return 'pages_refused';
			}
		}

		return $message;
	}

	/**
	 * Points WooCommerce at the Kanzoo pages.
	 *
	 * @return void
	 */
	public function assign_pages(): void {
		$this->guard( 'kcp_assign_pages' );

		// The pages that the list on the screen shows, also when nobody saved it yet.
		$pages = array();

		foreach ( array_keys( Page_Manager::contexts() ) as $context ) {
			$pages[ $context ] = Page_Manager::chosen_page( $context );
		}

		if ( ! array_filter( array_diff_key( $pages, array( 'tracking' => 0 ) ) ) ) {
			$this->redirect( 'pages', 'pages_none' );
		}

		Page_Manager::note_own_pages();
		Page_Manager::set_pages( $pages );
		Page_Manager::assign_to_woocommerce();

		$this->redirect( 'pages', self::after_assigning( Page_Manager::pages(), 'pages_assigned' ) );
	}

	/**
	 * Restores the original WooCommerce pages.
	 *
	 * @return void
	 */
	public function restore_pages(): void {
		$this->guard( 'kcp_restore_pages' );

		if ( ! Page_Manager::restore_original_pages() ) {
			$this->redirect( 'pages', 'no_snapshot' );
		}

		foreach ( Page_Manager::contexts() as $config ) {
			if ( '' !== $config['wc_option'] && Assets::has_kanzoo_shortcode( absint( get_option( $config['wc_option'], 0 ) ), $config['shortcode'] ) ) {
				$this->redirect( 'pages', 'pages_still_ours' );
			}
		}

		$this->redirect( 'pages', 'pages_restored' );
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

		$this->redirect( 'presets', Settings::undoable( 'preset', static fn(): bool => Presets::apply( $key ) ) ? 'preset_applied' : 'error' );
	}

	/**
	 * Resets the settings of one screen, or everything.
	 *
	 * A screen shows settings of more than one group, and not every setting of a group, so
	 * exactly those on the screen are reset.
	 *
	 * @return void
	 */
	public function reset_settings(): void {
		$this->guard( 'kcp_reset_settings' );

		$group  = isset( $_POST['kcp_group'] ) ? sanitize_key( wp_unslash( (string) $_POST['kcp_group'] ) ) : '';
		$screen = isset( $_POST['kcp_return'] ) ? sanitize_key( wp_unslash( (string) $_POST['kcp_return'] ) ) : 'tools';

		$paths = Settings_Layout::resettable( $group );

		if ( 'all' !== $group && ! $paths ) {
			$this->redirect( $screen, 'error' );
		}

		Settings::undoable(
			'reset',
			static function () use ( $group, $paths ): void {
				if ( 'all' === $group ) {
					Settings::reset();
				} else {
					Settings::reset_keys( $paths );
				}
			}
		);

		$this->redirect( $screen, 'settings_reset' );
	}

	/**
	 * Puts the settings from before the last large change back.
	 *
	 * @return void
	 */
	public function undo_settings(): void {
		$this->guard( 'kcp_undo_settings' );

		$screen = isset( $_POST['kcp_return'] ) ? sanitize_key( wp_unslash( (string) $_POST['kcp_return'] ) ) : 'tools';
		$asked  = isset( $_POST['kcp_copy'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['kcp_copy'] ) ) : '';
		$done   = 'wizard' === sanitize_key( wp_unslash( (string) ( $_POST['kcp_reason'] ?? '' ) ) ) ? 'wizard_undone' : 'settings_undone';
		$copy   = Settings::backup();

		// The button belongs to one copy. After a second click, or in an old tab, there is another one.
		if ( null !== $copy && $asked !== $copy['id'] ) {
			$this->redirect( $screen, 'undo' === $copy['reason'] && time() - $copy['time'] < MINUTE_IN_SECONDS ? $done : 'undo_outdated' );
		}

		$this->redirect( $screen, Settings::undo() ? $done : 'nothing_to_undo' );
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

		$path     = sanitize_text_field( (string) $_FILES['kcp_import_file']['tmp_name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated with is_uploaded_file above.
		$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the uploaded file itself. WP_Filesystem() asks for FTP details where the files of WordPress belong to another user.

		if ( ! is_string( $contents ) ) {
			$this->redirect( 'tools', 'import_failed' );
		}

		$check  = array();
		$result = Settings::undoable(
			'import',
			static function () use ( $contents, &$check ): bool|\WP_Error {
				return Settings::import( $contents, $check );
			}
		);

		if ( is_wp_error( $result ) ) {
			$this->redirect( 'tools', 'import_failed' );
		}

		$this->redirect( 'tools', $check ? 'settings_imported_elsewhere' : 'settings_imported' );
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
