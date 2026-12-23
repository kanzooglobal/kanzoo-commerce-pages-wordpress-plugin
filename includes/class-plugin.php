<?php
/**
 * Plugin container and bootstrap.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

use Kanzoo\CommercePages\Account\Account;
use Kanzoo\CommercePages\Admin\Admin;
use Kanzoo\CommercePages\Cart\Cart;
use Kanzoo\CommercePages\Checkout\Checkout;
use Kanzoo\CommercePages\Checkout\Marketing;
use Kanzoo\CommercePages\Checkout\Name_Mode;
use Kanzoo\CommercePages\Frontend\Frontend;
use Kanzoo\CommercePages\Tracking\Tracking;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every service together.
 *
 * Services are constructed once and handed to their collaborators explicitly, which keeps
 * the object graph testable and avoids hidden global state.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 */
	private static ?self $instance = null;

	/**
	 * Constructed services keyed by identifier.
	 *
	 * @var array<string,object>
	 */
	private array $services = array();

	/**
	 * Whether boot() has already run.
	 */
	private bool $booted = false;

	/**
	 * Private constructor.
	 */
	private function __construct() {}

	/**
	 * Returns the shared instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Returns a constructed service.
	 *
	 * @param string $id Service id.
	 * @return object|null
	 */
	public function get( string $id ): ?object {
		return $this->services[ $id ] ?? null;
	}

	/**
	 * Boots the plugin.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		if ( function_exists( 'wp_prime_option_caches' ) ) {
			// Every page asks for these, and most of them are not loaded by WordPress itself.
			wp_prime_option_caches( array( 'kcp_version', 'kcp_flush_rewrite_rules', Settings::OPTION, Settings::OPTION_MODE, Settings::OPTION_PAGES ) );
		}

		load_plugin_textdomain( 'kanzoo-commerce-pages', false, dirname( KCP_PLUGIN_BASENAME ) . '/languages' );

		$requirements = new Requirements();

		if ( ! $requirements->met() ) {
			add_action( 'admin_notices', array( $requirements, 'render_notice' ) );

			// The admin screens still load so the shop owner can read the System Status.
			if ( is_admin() && Requirements::woocommerce_active() ) {
				$this->boot_admin();
			}

			return;
		}

		$this->build_services();
		$this->register_services();

		// It fills in new settings with texts in the shop's language, which WordPress can only
		// translate from `init` on.
		if ( did_action( 'init' ) ) {
			$this->maybe_upgrade();
		} else {
			add_action( 'init', array( $this, 'maybe_upgrade' ), 1 );
		}

		add_action( 'init', array( Page_Manager::class, 'maybe_flush_rewrite_rules' ), 999 );

		// However the settings are changed (this screen, WP-CLI, a migration), the design follows.
		add_action( 'add_option_' . Settings::OPTION, array( Settings::class, 'flush' ) );
		add_action( 'update_option_' . Settings::OPTION, array( Settings::class, 'flush' ) );

		/**
		 * Fires once every Kanzoo service is registered.
		 *
		 * @since 1.0.0
		 *
		 * @param Plugin $plugin Plugin container.
		 */
		do_action( 'kcp_loaded', $this );
	}

	/**
	 * Constructs the services.
	 *
	 * @return void
	 */
	private function build_services(): void {
		$this->services['template_loader'] = new Template_Loader();
		$this->services['checkout']        = new Checkout();
		$this->services['name_mode']       = new Name_Mode();
		$this->services['marketing']       = new Marketing();
		$this->services['legal']           = new Legal();
		$this->services['cart']            = new Cart();
		$this->services['account']         = new Account();
		$this->services['tracking']        = new Tracking();
		$this->services['assets']          = new Assets();
		$this->services['compatibility']   = new Compatibility();
		$this->services['privacy']         = new Privacy();
		$this->services['preview']         = new Preview();
		$this->services['ajax']            = new Ajax();
		$this->services['frontend']        = new Frontend();
		$this->services['shortcodes']      = new Shortcodes(
			$this->services['checkout'],
			$this->services['cart'],
			$this->services['account'],
			$this->services['tracking']
		);
	}

	/**
	 * Registers the hooks of every service.
	 *
	 * @return void
	 */
	private function register_services(): void {
		$this->services['template_loader']->register();
		$this->services['shortcodes']->register();
		$this->services['checkout']->register();
		$this->services['name_mode']->register();
		$this->services['marketing']->register();
		$this->services['legal']->register();
		$this->services['cart']->register();
		$this->services['account']->register();
		$this->services['compatibility']->register();
		$this->services['privacy']->register();
		$this->services['ajax']->register();
		$this->services['preview']->register();

		if ( is_admin() ) {
			$this->boot_admin();
		}

		if ( ! is_admin() || wp_doing_ajax() ) {
			$this->services['assets']->register();
			$this->services['frontend']->register();
		}
	}

	/**
	 * Boots the admin layer.
	 *
	 * @return void
	 */
	private function boot_admin(): void {
		if ( isset( $this->services['admin'] ) ) {
			return;
		}

		$this->services['admin'] = new Admin();
		$this->services['admin']->register();
	}

	/**
	 * Runs upgrade routines when the stored version is behind.
	 *
	 * @return void
	 */
	public function maybe_upgrade(): void {
		$stored = (string) get_option( 'kcp_version', '' );

		// A preview reads unsaved settings. The next ordinary request does the upgrade.
		if ( $stored === KCP_VERSION || Preview::is_preview() ) {
			return;
		}

		if ( '' !== $stored ) {
			// Top up any settings added since the stored version and refresh the CSS cache.
			$existing = get_option( Settings::OPTION, array() );
			$existing = is_array( $existing ) ? $existing : array();

			foreach ( Defaults::localized_all() as $group => $fields ) {
				foreach ( $fields as $key => $value ) {
					if ( ! isset( $existing[ $group ] ) || ! array_key_exists( $key, (array) $existing[ $group ] ) ) {
						$existing[ $group ][ $key ] = $value;
					}
				}
			}

			$existing = self::migrate_settings( $existing, $stored );

			update_option( Settings::OPTION, $existing, false );
			Settings::flush();
		}

		update_option( 'kcp_version', KCP_VERSION, false );
		update_option( 'kcp_db_version', DB_VERSION, false );

		/**
		 * Fires after the plugin upgrade routine has run.
		 *
		 * @since 1.0.0
		 *
		 * @param string $from Previous version.
		 * @param string $to   New version.
		 */
		do_action( 'kcp_upgraded', $stored, KCP_VERSION );
	}

	/**
	 * Version specific settings migrations.
	 *
	 * Only ever adjusts settings that would otherwise change how a running store looks or
	 * behaves. What the shop owner configured keeps its meaning.
	 *
	 * @param array<string,array<string,mixed>> $settings Settings after the defaults top-up.
	 * @param string                            $from     Previously stored version.
	 * @return array<string,array<string,mixed>>
	 */
	public static function migrate_settings( array $settings, string $from ): array {
		if ( version_compare( $from, '1.3.0', '<' ) ) {
			/*
			 * 1.3.0 introduced the legal message, on by default, which reads the store's
			 * WordPress privacy page and WooCommerce terms page. Most stores have those set,
			 * so a straight default would put a new sentence on a checkout that never had
			 * one. An upgrading store therefore keeps what it had: the message is on only if
			 * it was already showing the legacy privacy text.
			 */
			$legacy = trim( (string) ( $settings['checkout']['privacy_text'] ?? '' ) );

			$settings['legal']['show_message'] = '' !== $legacy;
		}

		if ( version_compare( $from, '1.4.0', '<' ) && isset( $settings['design']['mobile_breakpoint'] ) ) {
			/*
			 * 1.4.0 compares the breakpoint with the space the page is given instead of the
			 * width of the window. Themes give a page about 1140 pixels on a computer, so a
			 * value such as 1200, chosen to put tablets in one column, would put computers in
			 * one column too. The new maximum keeps tablets in one column and computers in two.
			 */
			$settings['design']['mobile_breakpoint'] = min( CSS_Generator::MAX_BREAKPOINT, (int) $settings['design']['mobile_breakpoint'] );
		}

		/**
		 * Filters the settings produced by the upgrade migrations.
		 *
		 * @since 1.3.0
		 *
		 * @param array<string,array<string,mixed>> $settings Migrated settings.
		 * @param string                            $from     Previously stored version.
		 */
		return (array) apply_filters( 'kcp_migrate_settings', $settings, $from );
	}
}
