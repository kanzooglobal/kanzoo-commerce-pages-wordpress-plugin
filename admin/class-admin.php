<?php
/**
 * Admin bootstrap.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Admin;

use Kanzoo\CommercePages\CSS_Generator;
use Kanzoo\CommercePages\Defaults;
use Kanzoo\CommercePages\Page_Manager;
use Kanzoo\CommercePages\Preview;
use Kanzoo\CommercePages\Sanitizer;
use Kanzoo\CommercePages\Settings;
use Kanzoo\CommercePages\System_Status;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the admin menu, settings, screens and tools.
 */
final class Admin {

	/**
	 * Capability required for every Kanzoo admin screen and action.
	 */
	public const CAPABILITY = 'manage_woocommerce';

	/**
	 * Menu slug of the top level page.
	 */
	public const MENU_SLUG = 'kanzoo-commerce';

	/**
	 * Settings groups exposed as their own screen.
	 *
	 * @var array<string,string>
	 */
	private array $screens = array();

	/**
	 * Field renderer.
	 */
	private Settings_Page $renderer;

	/**
	 * Tools handler.
	 */
	private Tools $tools;

	/**
	 * Setup wizard.
	 */
	private Wizard $wizard;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->renderer = new Settings_Page();
		$this->tools    = new Tools();
		$this->wizard   = new Wizard();
	}

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect_to_wizard' ) );
		add_action( 'update_option_' . Settings::OPTION, array( Settings::class, 'flush' ) );
		add_filter( 'plugin_action_links_' . KCP_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );

		$this->tools->register();
		$this->wizard->register();
	}

	/**
	 * Registers the admin menu.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		// Built here, not in register(): WordPress cannot translate anything before `init`.
		$this->screens = array(
			'design'   => __( 'Global Design', 'kanzoo-commerce-pages' ),
			'checkout' => __( 'Checkout', 'kanzoo-commerce-pages' ),
			'cart'     => __( 'Cart', 'kanzoo-commerce-pages' ),
			'account'  => __( 'My Account', 'kanzoo-commerce-pages' ),
			'tracking' => __( 'Order Tracking', 'kanzoo-commerce-pages' ),
			'legal'    => __( 'Legal & Policies', 'kanzoo-commerce-pages' ),
		);

		add_menu_page(
			__( 'Kanzoo Commerce', 'kanzoo-commerce-pages' ),
			__( 'Kanzoo Commerce', 'kanzoo-commerce-pages' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_dashboard' ),
			'dashicons-cart',
			56
		);

		$pages = array(
			self::MENU_SLUG              => __( 'Dashboard', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-pages'   => __( 'Page Assignment', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-design'  => __( 'Global Design', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-checkout' => __( 'Checkout', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-cart'    => __( 'Cart', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-account' => __( 'My Account', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-tracking' => __( 'Order Tracking', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-legal'   => __( 'Legal & Policies', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-presets' => __( 'Presets', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-tools'   => __( 'Tools', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-status'  => __( 'System Status', 'kanzoo-commerce-pages' ),
		);

		foreach ( $pages as $slug => $title ) {
			add_submenu_page(
				self::MENU_SLUG,
				$title,
				$title,
				self::CAPABILITY,
				$slug,
				array( $this, 'render_screen' )
			);
		}

		add_submenu_page(
			'options.php',
			__( 'Kanzoo setup', 'kanzoo-commerce-pages' ),
			__( 'Kanzoo setup', 'kanzoo-commerce-pages' ),
			self::CAPABILITY,
			self::MENU_SLUG . '-wizard',
			array( $this->wizard, 'render' )
		);
	}

	/**
	 * Registers the settings groups with the Settings API.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		foreach ( array_keys( Defaults::schema() ) as $group ) {
			register_setting(
				'kcp_group_' . $group,
				Settings::OPTION,
				array(
					'type'              => 'array',
					'sanitize_callback' => array( $this, 'sanitize_settings' ),
					'default'           => Defaults::localized_all(),
				)
			);

			add_filter( 'option_page_capability_kcp_group_' . $group, static fn(): string => self::CAPABILITY );
		}
	}

	/**
	 * Sanitises a submitted settings group.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string,array<string,mixed>>
	 */
	public function sanitize_settings( $input ): array {
		$existing = get_option( Settings::OPTION, array() );
		$existing = is_array( $existing ) ? $existing : array();

		if ( ! is_array( $input ) ) {
			return Sanitizer::tree( array(), $existing );
		}

		return Sanitizer::tree( $input, $existing );
	}

	/**
	 * Enqueues the admin assets on Kanzoo screens only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue( $hook = '' ): void {
		// Untyped: wp_enqueue_scripts fires with no argument at all on the front end.
		$hook = is_scalar( $hook ) ? (string) $hook : '';

		if ( ! str_contains( $hook, self::MENU_SLUG ) ) {
			return;
		}

		wp_enqueue_style( 'kcp-admin', $this->asset_url( 'admin/css/kcp-admin', 'css' ), array( 'wp-color-picker' ), KCP_VERSION );
		wp_enqueue_script( 'kcp-admin', $this->asset_url( 'admin/js/kcp-admin', 'js' ), array( 'wp-color-picker', 'jquery' ), KCP_VERSION, true );

		wp_enqueue_media();

		wp_localize_script(
			'kcp-admin',
			'KanzooCommercePagesAdmin',
			array(
				'previewUrls' => array(
					'checkout' => Preview::url( 'checkout' ),
					'cart'     => Preview::url( 'cart' ),
					'account'  => Preview::url( 'account' ),
					'tracking' => Preview::url( 'tracking' ),
				),
				'i18n'        => array(
					'chooseImage' => __( 'Choose an image', 'kanzoo-commerce-pages' ),
					'useImage'    => __( 'Use this image', 'kanzoo-commerce-pages' ),
					'copied'      => __( 'System report copied to the clipboard.', 'kanzoo-commerce-pages' ),
					'copyFailed'  => __( 'Copying failed. Select the text and copy it manually.', 'kanzoo-commerce-pages' ),
					'confirmReset' => __( 'Reset these settings to their defaults? This cannot be undone.', 'kanzoo-commerce-pages' ),
				),
			)
		);
	}

	/**
	 * Resolves an admin asset URL, preferring the minified build when present.
	 *
	 * @param string $relative  Path relative to the plugin root, without extension.
	 * @param string $extension File extension.
	 * @return string
	 */
	private function asset_url( string $relative, string $extension ): string {
		if ( ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) && is_readable( KCP_PLUGIN_DIR . $relative . '.min.' . $extension ) ) {
			return KCP_PLUGIN_URL . $relative . '.min.' . $extension;
		}

		return KCP_PLUGIN_URL . $relative . '.' . $extension;
	}

	/**
	 * Renders the current screen.
	 *
	 * @return void
	 */
	public function render_screen(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Kanzoo Commerce Pages.', 'kanzoo-commerce-pages' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the current screen slug only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : self::MENU_SLUG;
		$slug = str_replace( self::MENU_SLUG . '-', '', $page );

		$this->render_header( $slug );

		switch ( $slug ) {
			case 'pages':
				$this->view( 'pages' );
				break;

			case 'presets':
				$this->view( 'presets' );
				break;

			case 'tools':
				$this->view( 'tools' );
				break;

			case 'status':
				$this->view( 'status', array( 'report' => System_Status::report() ) );
				break;

			default:
				if ( isset( $this->screens[ $slug ] ) ) {
					$this->view(
						'settings',
						array(
							'group'    => $slug,
							'title'    => $this->screens[ $slug ],
							'renderer' => $this->renderer,
						)
					);
				} else {
					$this->view( 'dashboard' );
				}
				break;
		}

		$this->render_footer();
	}

	/**
	 * Renders the dashboard screen.
	 *
	 * @return void
	 */
	public function render_dashboard(): void {
		$this->render_screen();
	}

	/**
	 * Loads an admin view.
	 *
	 * @param string              $name View file name.
	 * @param array<string,mixed> $args Variables for the view.
	 * @return void
	 */
	private function view( string $name, array $args = array() ): void {
		$file = KCP_PLUGIN_DIR . 'admin/views/' . sanitize_file_name( $name ) . '.php';

		if ( ! is_readable( $file ) ) {
			return;
		}

		if ( $args ) {
			// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- controlled plugin supplied keys.
			extract( $args, EXTR_SKIP );
		}

		include $file;
	}

	/**
	 * Renders the shared screen header.
	 *
	 * @param string $slug Current slug.
	 * @return void
	 */
	private function render_header( string $slug ): void {
		echo '<div class="wrap kcp-admin">';
		echo '<h1 class="kcp-admin__title">' . esc_html__( 'Kanzoo Commerce Pages', 'kanzoo-commerce-pages' ) . '</h1>';

		$tabs = array(
			''         => __( 'Dashboard', 'kanzoo-commerce-pages' ),
			'pages'    => __( 'Pages', 'kanzoo-commerce-pages' ),
			'design'   => __( 'Design', 'kanzoo-commerce-pages' ),
			'checkout' => __( 'Checkout', 'kanzoo-commerce-pages' ),
			'cart'     => __( 'Cart', 'kanzoo-commerce-pages' ),
			'account'  => __( 'My Account', 'kanzoo-commerce-pages' ),
			'tracking' => __( 'Tracking', 'kanzoo-commerce-pages' ),
			'legal'    => __( 'Legal', 'kanzoo-commerce-pages' ),
			'presets'  => __( 'Presets', 'kanzoo-commerce-pages' ),
			'tools'    => __( 'Tools', 'kanzoo-commerce-pages' ),
			'status'   => __( 'System Status', 'kanzoo-commerce-pages' ),
		);

		echo '<nav class="nav-tab-wrapper kcp-admin__tabs">';
		foreach ( $tabs as $key => $label ) {
			$page = '' === $key ? self::MENU_SLUG : self::MENU_SLUG . '-' . $key;
			printf(
				'<a class="nav-tab%1$s" href="%2$s">%3$s</a>',
				( $slug === $key || ( '' === $key && self::MENU_SLUG === $slug ) ) ? ' nav-tab-active' : '',
				esc_url( admin_url( 'admin.php?page=' . $page ) ),
				esc_html( $label )
			);
		}
		echo '</nav>';

		// WordPress only prints "Settings saved." by itself on screens under Settings.
		settings_errors();
	}

	/**
	 * Closes the screen wrapper.
	 *
	 * @return void
	 */
	private function render_footer(): void {
		echo '</div>';
	}

	/**
	 * Prints admin notices.
	 *
	 * @return void
	 */
	public function notices(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only feedback flags produced by our own redirects.
		$screen = get_current_screen();
		$is_kcp = $screen && str_contains( (string) $screen->id, self::MENU_SLUG );

		if ( isset( $_GET['kcp_message'] ) ) {
			$messages = $this->tools->messages();
			$key      = sanitize_key( wp_unslash( (string) $_GET['kcp_message'] ) );

			if ( isset( $messages[ $key ] ) ) {
				printf(
					'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
					esc_attr( $messages[ $key ]['type'] ),
					esc_html( $messages[ $key ]['text'] )
				);
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $is_kcp ) {
			return;
		}

		foreach ( Page_Manager::block_pages() as $page ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: page label, 2: block name. */
						__( 'Heads up: your %1$s page uses the %2$s block. Assigning a Kanzoo page replaces that block based experience. Keep the original page — it is never deleted — so you can switch back at any time.', 'kanzoo-commerce-pages' ),
						$page['label'],
						$page['block']
					)
				)
			);
		}

		if ( ! CSS_Generator::cache_writable() ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html__( 'Kanzoo Commerce Pages cannot write to the uploads directory, so the generated stylesheet is printed inline. Fix the directory permissions for slightly better performance.', 'kanzoo-commerce-pages' )
			);
		}
	}

	/**
	 * Sends the administrator to the setup wizard once, right after activation.
	 *
	 * @return void
	 */
	public function maybe_redirect_to_wizard(): void {
		if ( 'yes' !== get_option( 'kcp_activation_redirect', 'no' ) ) {
			return;
		}

		delete_option( 'kcp_activation_redirect' );

		if ( wp_doing_ajax() || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- detecting a bulk plugin activation only.
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '-wizard' ) );
		exit;
	}

	/**
	 * Adds quick links on the plugins screen.
	 *
	 * @param array<int,string> $links Action links.
	 * @return array<int,string>
	 */
	public function plugin_action_links( $links ): array {
		$links = is_array( $links ) ? $links : array();

		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ), esc_html__( 'Settings', 'kanzoo-commerce-pages' ) ),
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '-wizard' ) ), esc_html__( 'Setup wizard', 'kanzoo-commerce-pages' ) )
		);

		return $links;
	}
}
