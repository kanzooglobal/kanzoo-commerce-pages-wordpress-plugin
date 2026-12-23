<?php
/**
 * Activation routine.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Runs once when the plugin is activated.
 *
 * Activation is deliberately conservative: it seeds defaults, snapshots the existing
 * WooCommerce page assignments and schedules the setup wizard. It never creates pages,
 * replaces assignments or deletes anything on its own. It only takes back what deactivation
 * put on the pages of the plugin, see {@see Page_Manager::lend_contents()}.
 */
final class Activator {

	/**
	 * Activation entry point.
	 *
	 * @param mixed $network_wide Whether the whole network gets it.
	 * @return void
	 */
	public static function activate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			self::on_other_sites( array( self::class, 'return_to_site' ) );
		}

		self::seed_settings();

		Page_Manager::snapshot_original_pages();
		Page_Manager::return_to_shop();
		Privacy::go_on_cleaning();

		if ( ! get_option( 'kcp_installed_at' ) ) {
			update_option( 'kcp_installed_at', gmdate( 'c' ), false );
		}

		if ( '' === (string) get_option( 'kcp_version', '' ) ) {
			// With an older version in here, Plugin::maybe_upgrade() still has to bring the settings
			// up to date. It writes the version when that is done.
			update_option( 'kcp_version', KCP_VERSION, false );
			update_option( 'kcp_db_version', DB_VERSION, false );
		}

		if ( ! get_option( 'kcp_wizard_complete' ) ) {
			update_option( 'kcp_activation_redirect', 'yes', false );
		}

		Page_Manager::schedule_rewrite_flush();
		CSS_Generator::clear_cache();
	}

	/**
	 * Lets a shop of the network use the Kanzoo pages again that it used before.
	 *
	 * The rest of what an activation does happens there when somebody opens a page.
	 *
	 * @since 1.5.1
	 *
	 * @return void
	 */
	public static function return_to_site(): void {
		Page_Manager::return_to_shop();
		Privacy::go_on_cleaning();
		Page_Manager::schedule_rewrite_flush();
	}

	/**
	 * Does something for every other site of a network.
	 *
	 * @since 1.5.1
	 *
	 * @param callable $change Receives nothing. The site is the current one while it runs.
	 * @return void
	 */
	public static function on_other_sites( callable $change ): void {
		$sites = get_sites(
			array(
				'fields'       => 'ids',
				'number'       => 0,
				'site__not_in' => array( get_current_blog_id() ),
			)
		);

		foreach ( $sites as $site_id ) {
			switch_to_blog( (int) $site_id );
			Settings::forget();

			$change();

			restore_current_blog();
		}

		Settings::forget();
	}

	/**
	 * Writes the default settings the first time the plugin is activated.
	 *
	 * Existing settings are preserved on re-activation and merely topped up with any
	 * new defaults introduced by a plugin update.
	 *
	 * @return void
	 */
	private static function seed_settings(): void {
		$stored = get_option( Settings::OPTION, null );

		if ( ! is_array( $stored ) ) {
			update_option( Settings::OPTION, Defaults::localized_all(), false );
			update_option( Settings::OPTION_CSS_VER, (string) time(), false );
			return;
		}

		$defaults = Defaults::localized_all();
		$changed  = false;

		foreach ( $defaults as $group => $fields ) {
			if ( ! isset( $stored[ $group ] ) || ! is_array( $stored[ $group ] ) ) {
				$stored[ $group ] = $fields;
				$changed          = true;
				continue;
			}

			foreach ( $fields as $key => $value ) {
				if ( ! array_key_exists( $key, $stored[ $group ] ) ) {
					$stored[ $group ][ $key ] = $value;
					$changed                  = true;
				}
			}
		}

		if ( $changed ) {
			update_option( Settings::OPTION, $stored, false );
			update_option( Settings::OPTION_CSS_VER, (string) time(), false );
		}
	}
}
