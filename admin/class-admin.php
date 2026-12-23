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
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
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
			'design'   => __( 'Design', 'kanzoo-commerce-pages' ),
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
			array( $this, 'render_screen' ), // The same as below: WordPress runs both, and two different ones print the screen twice.
			'dashicons-cart',
			56
		);

		$pages = array(
			self::MENU_SLUG               => __( 'Dashboard', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-pages'    => __( 'Pages', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-design'   => __( 'Design', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-checkout' => __( 'Checkout', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-cart'     => __( 'Cart', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-account'  => __( 'My Account', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-tracking' => __( 'Order Tracking', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-legal'    => __( 'Legal & Policies', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-presets'  => __( 'Presets', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-tools'    => __( 'Tools', 'kanzoo-commerce-pages' ),
			self::MENU_SLUG . '-status'   => __( 'System Status', 'kanzoo-commerce-pages' ),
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
		$input    = is_array( $input ) ? $input : array();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php has checked the nonce before it calls this.
		if ( isset( $_POST['option_page'] ) && str_starts_with( sanitize_key( wp_unslash( (string) $_POST['option_page'] ) ), 'kcp_group_' ) ) {
			$input = $this->correct_mistakes( $input, $existing );
		}

		return Sanitizer::tree( $input, $existing );
	}

	/**
	 * Keeps typing mistakes out of the shop, and tells the owner what was saved instead.
	 *
	 * The form lets everything through, because a field that is folded away could otherwise stop
	 * it without anybody seeing why.
	 *
	 * @param array<string,mixed> $input    Values as sent.
	 * @param array<string,mixed> $existing Stored settings.
	 * @return array<string,mixed> Values to save.
	 */
	private function correct_mistakes( array $input, array $existing ): array {
		$corrections = array();

		foreach ( Defaults::schema() as $group => $fields ) {
			foreach ( $fields as $key => $field ) {
				$sent   = $input[ $group ][ $key ] ?? null;
				$stored = $existing[ $group ][ $key ] ?? $field['default'];

				// What stood there already is not a mistake of today.
				if ( ! is_scalar( $sent ) || Settings_Layout::as_text( $stored ) === trim( (string) $sent ) ) {
					continue;
				}

				$sent = trim( (string) $sent );
				$text = '';

				switch ( $field['type'] ) {
					case 'int':
					case 'float':
						$saved = Sanitizer::field( $sent, $field );

						if ( ! is_numeric( $sent ) || abs( (float) $sent - (float) $saved ) >= 0.01 ) {
							/* translators: 1: name of the setting, 2: lowest value, 3: highest value, 4: saved value. */
							$text = sprintf( __( '“%1$s” must be a number from %2$s to %3$s. It was saved as %4$s.', 'kanzoo-commerce-pages' ), $field['label'], (string) $field['min'], (string) $field['max'], (string) $saved );
						}
						break;

					case 'color':
						if ( '' === $sent && str_ends_with( $key, '_bg' ) && 'color_button_bg' !== $key ) {
							// Without a color of its own, a background shows what the theme has there.
							break;
						}

						if ( '' === $sent ) {
							$input[ $group ][ $key ] = $field['default'];
							/* translators: 1: name of the setting, 2: standard color. */
							$text = sprintf( __( '“%1$s” was empty, so it has its standard color again: %2$s.', 'kanzoo-commerce-pages' ), $field['label'], (string) $field['default'] );
						} elseif ( ! sanitize_hex_color( maybe_hash_hex_color( $sent ) ) ) {
							$input[ $group ][ $key ] = $stored;
							/* translators: 1: name of the setting, 2: what the owner typed. */
							$text = sprintf( __( '“%1$s”: “%2$s” is not a color. A color looks like #1a56db. The color you had is still there.', 'kanzoo-commerce-pages' ), $field['label'], $sent );
						} else {
							$input[ $group ][ $key ] = maybe_hash_hex_color( $sent );
						}
						break;

					case 'url':
						if ( '' !== $sent && ! self::is_web_address( $sent ) ) {
							$input[ $group ][ $key ] = $stored;
							/* translators: 1: name of the setting, 2: what the owner typed. */
							$text = sprintf( __( '“%1$s”: “%2$s” is not a web address. Copy the address from the bar at the top of your browser. What you had is still there.', 'kanzoo-commerce-pages' ), $field['label'], $sent );
						}
						break;
				}

				if ( '' !== $text ) {
					$corrections[ $group . '.' . $key ] = $text;
				}
			}
		}

		foreach ( $corrections as $path => $text ) {
			// WordPress prints these as they are, and can call this twice for one save.
			if ( ! get_settings_errors( 'kcp-' . $path ) ) {
				$link = sprintf( ' <a href="#%1$s">%2$s</a>', esc_attr( Settings_Layout::row_id( $path ) ), esc_html__( 'Go to that setting', 'kanzoo-commerce-pages' ) );

				add_settings_error( 'kcp-' . $path, 'kcp-' . $path, esc_html( $text ) . $link, 'warning' );
			}
		}

		// With a message of its own, WordPress leaves this one out.
		if ( $corrections && ! get_settings_errors( 'kcp-saved' ) ) {
			add_settings_error( 'kcp-saved', 'settings_updated', esc_html__( 'All other settings were saved.', 'kanzoo-commerce-pages' ), 'success' );
		}

		return $input;
	}

	/**
	 * Whether a text can be the address of a page.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function is_web_address( string $text ): bool {
		$address = esc_url_raw( $text );

		if ( '' === $address || preg_match( '/\s/', $text ) ) {
			return false;
		}

		// A place on this site, or something like tel: and mailto:.
		if ( preg_match( '~^(?:[/?#]|(?!https?:)[a-z][a-z0-9+.-]*:)~i', $address ) ) {
			return true;
		}

		$host = (string) wp_parse_url( $address, PHP_URL_HOST );

		return 'localhost' === $host || (string) wp_parse_url( home_url(), PHP_URL_HOST ) === $host || 1 === preg_match( '/[^.]\.[^.]+$/', $host );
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
				'i18n' => array(
					'chooseImage'  => __( 'Choose an image', 'kanzoo-commerce-pages' ),
					'useImage'     => __( 'Use this image', 'kanzoo-commerce-pages' ),
					'copied'       => __( 'System report copied to the clipboard.', 'kanzoo-commerce-pages' ),
					'copyFailed'   => __( 'Copying failed. Select the text and copy it manually.', 'kanzoo-commerce-pages' ),
					'confirmReset' => __( 'Put these settings back to their standard values? You can undo it afterwards.', 'kanzoo-commerce-pages' ),
					'unsaved'      => __( 'Not saved yet', 'kanzoo-commerce-pages' ),
					'saved'        => __( 'Saved', 'kanzoo-commerce-pages' ),
					'corrected'    => __( 'Saved, but not everything as you typed it. See the message at the top.', 'kanzoo-commerce-pages' ),
					'discard'      => __( 'Undo all changes since the last save?', 'kanzoo-commerce-pages' ),
					/* translators: %s: name of the setting. */
					'chooseColor'  => __( '%s: choose a color', 'kanzoo-commerce-pages' ),
					/* translators: %d: number of settings. */
					'showOne'      => __( 'Show %d setting', 'kanzoo-commerce-pages' ),
					/* translators: %d: number of settings. */
					'showMany'     => __( 'Show %d settings', 'kanzoo-commerce-pages' ),
					'designOn'     => array(
						'modern'  => __( 'You now see the settings for Modern Checkout.', 'kanzoo-commerce-pages' ),
						'classic' => __( 'You now see the settings for Classic Checkout.', 'kanzoo-commerce-pages' ),
					),
					'folded'       => array(
						/* translators: %d: number of settings. */
						'modern'  => __( 'Hidden here because only Modern Checkout uses them: %d.', 'kanzoo-commerce-pages' ),
						/* translators: %d: number of settings. */
						'classic' => __( 'Hidden here because only Classic Checkout uses them: %d.', 'kanzoo-commerce-pages' ),
						/* translators: %d: number of settings. */
						'other'   => __( 'Hidden here because they are not used now: %d.', 'kanzoo-commerce-pages' ),
						'show'    => __( 'Show them', 'kanzoo-commerce-pages' ),
						'hide'    => __( 'Hide them again', 'kanzoo-commerce-pages' ),
					),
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
	 * Loads an admin view.
	 *
	 * @param string              $name View file name.
	 * @param array<string,mixed> $args Variables for the view.
	 * @return void
	 */
	private function view( string $name, array $args = array() ): void {
		// Not sanitize_file_name(): it takes "pages" for a file extension and makes it "unnamed-file.pages".
		$file = KCP_PLUGIN_DIR . 'admin/views/' . sanitize_key( $name ) . '.php';

		if ( ! is_readable( $file ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'This screen cannot be shown because one of its files is missing. Install the plugin again.', 'kanzoo-commerce-pages' ) . '</p></div>';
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
		echo '<div class="wrap kcp-admin"><div class="kcp-top">';
		self::render_brand( __( 'Kanzoo Commerce Pages', 'kanzoo-commerce-pages' ) );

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

		echo '<nav class="nav-tab-wrapper kcp-admin__tabs" aria-label="' . esc_attr__( 'Kanzoo Commerce screens', 'kanzoo-commerce-pages' ) . '">';
		foreach ( $tabs as $key => $label ) {
			$current = $slug === $key || ( '' === $key && self::MENU_SLUG === $slug );
			printf(
				'<a class="nav-tab%1$s" href="%2$s"%4$s>%3$s</a>',
				$current ? ' nav-tab-active' : '',
				esc_url( Settings_Layout::screen_url( $key ) ),
				esc_html( $label ),
				$current ? ' aria-current="page"' : ''
			);
		}
		echo '</nav></div>';

		// WordPress moves notices to this line. Without it they push the tabs down.
		echo '<hr class="wp-header-end">';

		// WordPress only prints "Settings saved." by itself on screens under Settings.
		settings_errors();
	}

	/**
	 * Prints the mark, the title and the version at the top of a screen.
	 *
	 * @since 1.6.0
	 *
	 * @param string $title Title of the screen.
	 * @return void
	 */
	public static function render_brand( string $title ): void {
		echo '<div class="kcp-top__bar"><span class="kcp-top__mark" aria-hidden="true">';
		echo kcp_icon( 'bag', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
		echo '</span><h1 class="kcp-admin__title">' . esc_html( $title ) . '</h1>';

		printf(
			'<span class="kcp-top__version"><span class="screen-reader-text">%1$s </span>%2$s</span></div>',
			esc_html__( 'Version', 'kanzoo-commerce-pages' ),
			esc_html( KCP_VERSION )
		);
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

		// The form of a screen remembers the address it was opened with. After saving it, WordPress
		// says so itself, and our message about something earlier would come back.
		if ( isset( $_GET['kcp_message'] ) && is_scalar( $_GET['kcp_message'] ) && ! isset( $_GET['settings-updated'] ) ) {
			$messages = $this->tools->messages();
			$key      = sanitize_key( wp_unslash( (string) $_GET['kcp_message'] ) );

			if ( isset( $messages[ $key ] ) ) {
				printf(
					'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p>',
					esc_attr( $messages[ $key ]['type'] ),
					esc_html( $messages[ $key ]['text'] )
				);

				$undoes = array(
					'settings_reset'              => 'reset',
					'preset_applied'              => 'preset',
					'settings_imported'           => 'import',
					'settings_imported_elsewhere' => 'import',
					'wizard_done'                 => 'wizard',
					'wizard_done_menu'            => 'wizard',
				);
				$copy   = Settings::backup();

				// Only when the copy is the one from before this change. A reset that had nothing to reset
				// leaves an older copy in place, and undoing that would take back much more.
				if ( null !== $copy && ( $undoes[ $key ] ?? '' ) === $copy['reason'] && time() - $copy['time'] < 2 * MINUTE_IN_SECONDS ) {
					$this->render_undo( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '' );
				}

				echo '</div>';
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
	 * Prints the button that takes back the change a notice is about.
	 *
	 * @param string $page Slug of the current screen.
	 * @return void
	 */
	private function render_undo( string $page ): void {
		$copy   = Settings::backup();
		$reason = $copy['reason'] ?? '';

		echo '<form method="post" class="kcp-undo" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="kcp_undo_settings" />';
		echo '<input type="hidden" name="kcp_copy" value="' . esc_attr( $copy['id'] ?? '' ) . '" />';
		echo '<input type="hidden" name="kcp_reason" value="' . esc_attr( $reason ) . '" />';
		echo '<input type="hidden" name="kcp_return" value="' . esc_attr( str_replace( array( self::MENU_SLUG . '-', self::MENU_SLUG ), '', $page ) ) . '" />';
		wp_nonce_field( 'kcp_undo_settings' );
		echo '<p><button type="submit" class="button">' . ( 'wizard' === $reason ? esc_html__( 'Undo the design', 'kanzoo-commerce-pages' ) : esc_html__( 'Undo', 'kanzoo-commerce-pages' ) ) . '</button></p></form>';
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
	 * Lets WordPress take our message out of the address once it has been shown.
	 *
	 * Otherwise reloading the screen, or saving it, shows an old message again.
	 *
	 * @param mixed $arguments Names of address arguments.
	 * @return array<int,string>
	 */
	public function removable_query_args( $arguments ): array {
		return array_merge( is_array( $arguments ) ? $arguments : array(), array( 'kcp_message' ) );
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
