<?php
/**
 * System status report.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the diagnostic report shown on the System Status screen.
 *
 * The report deliberately contains no API keys, secrets, customer data or order data.
 */
final class System_Status {

	/**
	 * Builds the full report.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function report(): array {
		return array(
			'environment' => self::environment(),
			'pages'       => self::pages(),
			'woocommerce' => self::woocommerce(),
			'checkout'    => self::checkout_setup(),
			'theme'       => self::theme(),
			'templates'   => self::templates(),
			'assets'      => self::assets(),
			'warnings'    => self::warnings(),
		);
	}

	/**
	 * Environment rows.
	 *
	 * @return array<string,mixed>
	 */
	private static function environment(): array {
		$theme = wp_get_theme();

		return array(
			'label' => __( 'Environment', 'kanzoo-commerce-pages' ),
			'rows'  => array(
				__( 'WordPress version', 'kanzoo-commerce-pages' )     => get_bloginfo( 'version' ),
				__( 'WooCommerce version', 'kanzoo-commerce-pages' )   => defined( 'WC_VERSION' ) ? WC_VERSION : __( 'Not active', 'kanzoo-commerce-pages' ),
				__( 'PHP version', 'kanzoo-commerce-pages' )           => PHP_VERSION,
				__( 'Active theme', 'kanzoo-commerce-pages' )          => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
				__( 'Child theme', 'kanzoo-commerce-pages' )           => is_child_theme() ? __( 'Yes', 'kanzoo-commerce-pages' ) : __( 'No', 'kanzoo-commerce-pages' ),
				__( 'Multisite', 'kanzoo-commerce-pages' )             => is_multisite() ? __( 'Yes', 'kanzoo-commerce-pages' ) : __( 'No', 'kanzoo-commerce-pages' ),
				__( 'Plugin version', 'kanzoo-commerce-pages' )        => KCP_VERSION,
				__( 'Asset build version', 'kanzoo-commerce-pages' )   => KCP_VERSION,
				__( 'Generated CSS version', 'kanzoo-commerce-pages' ) => Settings::css_version(),
				__( 'Language', 'kanzoo-commerce-pages' )              => get_locale(),
				__( 'RTL', 'kanzoo-commerce-pages' )                   => is_rtl() ? __( 'Yes', 'kanzoo-commerce-pages' ) : __( 'No', 'kanzoo-commerce-pages' ),
			),
		);
	}

	/**
	 * Page assignment rows.
	 *
	 * @return array<string,mixed>
	 */
	private static function pages(): array {
		$rows = array();

		foreach ( Page_Manager::contexts() as $context => $config ) {
			$page_id = Page_Manager::page_id( $context );
			$page_id = $page_id > 0 ? $page_id : Page_Manager::chosen_page( $context );
			$title   = $page_id > 0 ? get_the_title( $page_id ) : '';

			$value = $page_id > 0
				/* translators: 1: page title, 2: page id. */
				? sprintf( __( '%1$s (#%2$d)', 'kanzoo-commerce-pages' ), $title, $page_id )
				: __( 'Not set', 'kanzoo-commerce-pages' );

			if ( $page_id > 0 ) {
				if ( ! Page_Manager::page_exists( $page_id ) ) {
					$value .= ' — ' . __( 'deleted or in the trash', 'kanzoo-commerce-pages' );
				} elseif ( Assets::has_kanzoo_shortcode( $page_id, $config['shortcode'] ) ) {
					$value .= ' — ' . __( 'shortcode present', 'kanzoo-commerce-pages' );
				} elseif ( 'assign' === Page_Manager::mode() ) {
					$value .= ' — ' . __( 'shortcode MISSING', 'kanzoo-commerce-pages' );
				}
			}

			/* translators: %s: page label. */
			$rows[ sprintf( __( 'Kanzoo %s page', 'kanzoo-commerce-pages' ), $config['label'] ) ] = $value;

			if ( '' !== $config['wc_option'] ) {
				$assigned = absint( get_option( $config['wc_option'], 0 ) );
				/* translators: %s: page label. */
				$rows[ sprintf( __( 'WooCommerce %s page', 'kanzoo-commerce-pages' ), $config['label'] ) ] = $assigned > 0
					/* translators: 1: page title, 2: page id. */
					? sprintf( __( '%1$s (#%2$d)', 'kanzoo-commerce-pages' ), get_the_title( $assigned ), $assigned )
					: __( 'Not set', 'kanzoo-commerce-pages' );
			}
		}

		$rows[ __( 'How the shop gets the Kanzoo pages', 'kanzoo-commerce-pages' ) ] = 'assign' === Page_Manager::mode()
			? __( 'With a shortcode on the page', 'kanzoo-commerce-pages' )
			: __( 'Without a shortcode', 'kanzoo-commerce-pages' );

		$rows[ __( 'Kanzoo pages active', 'kanzoo-commerce-pages' ) ] = Page_Manager::shop_shows_kanzoo()
			? __( 'Yes', 'kanzoo-commerce-pages' )
			: __( 'No', 'kanzoo-commerce-pages' );

		$blocks = Page_Manager::block_pages();
		$rows[ __( 'Block based cart or checkout detected', 'kanzoo-commerce-pages' ) ] = $blocks
			? implode( ', ', array_map( static fn( array $item ): string => $item['label'] . ' (' . $item['block'] . ')', $blocks ) )
			: __( 'No', 'kanzoo-commerce-pages' );

		return array(
			'label' => __( 'Pages', 'kanzoo-commerce-pages' ),
			'rows'  => $rows,
		);
	}

	/**
	 * WooCommerce configuration rows.
	 *
	 * @return array<string,mixed>
	 */
	private static function woocommerce(): array {
		$gateways = Compatibility::active_gateways();
		$shipping = Compatibility::active_shipping_methods();

		return array(
			'label' => __( 'WooCommerce', 'kanzoo-commerce-pages' ),
			'rows'  => array(
				__( 'High-Performance Order Storage', 'kanzoo-commerce-pages' ) => Compatibility::hpos_enabled()
					? __( 'Enabled', 'kanzoo-commerce-pages' )
					: __( 'Disabled', 'kanzoo-commerce-pages' ),
				__( 'Currency', 'kanzoo-commerce-pages' )         => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
				__( 'Store country', 'kanzoo-commerce-pages' )    => function_exists( 'WC' ) && \WC()->countries ? \WC()->countries->get_base_country() : '',
				__( 'Available gateways', 'kanzoo-commerce-pages' ) => $gateways
					? implode( ', ', array_map( static fn( $id, $title ): string => $title . ' (' . $id . ')', array_keys( $gateways ), $gateways ) )
					: __( 'None available', 'kanzoo-commerce-pages' ),
				__( 'Shipping methods', 'kanzoo-commerce-pages' ) => $shipping
					? implode( ', ', $shipping )
					: __( 'None configured', 'kanzoo-commerce-pages' ),
				__( 'Guest checkout', 'kanzoo-commerce-pages' )   => 'yes' === get_option( 'woocommerce_enable_guest_checkout' )
					? __( 'Enabled', 'kanzoo-commerce-pages' )
					: __( 'Disabled', 'kanzoo-commerce-pages' ),
				__( 'Registration on checkout', 'kanzoo-commerce-pages' ) => 'yes' === get_option( 'woocommerce_enable_signup_and_login_from_checkout' )
					? __( 'Enabled', 'kanzoo-commerce-pages' )
					: __( 'Disabled', 'kanzoo-commerce-pages' ),
				__( 'Shipping destination', 'kanzoo-commerce-pages' ) => (string) get_option( 'woocommerce_ship_to_destination', 'billing' ),
				__( 'Enabled shipping methods', 'kanzoo-commerce-pages' ) => function_exists( 'wc_get_shipping_method_count' )
					? (string) wc_get_shipping_method_count( true )
					: '',
				__( 'Billing address selector', 'kanzoo-commerce-pages' ) => self::billing_selector_status(),
			),
		);
	}

	/**
	 * Checkout presentation and policy rows.
	 *
	 * @return array<string,mixed>
	 */
	private static function checkout_setup(): array {
		$checkout = kcp_controller( 'checkout' );
		$legal    = Plugin::instance()->get( 'legal' );
		$unset    = __( 'Not set', 'kanzoo-commerce-pages' );

		$policies = $legal instanceof Legal ? $legal->policies() : array();
		$linked   = $policies
			? implode( ', ', array_map( static fn( array $policy ): string => $policy['label'], $policies ) )
			: __( 'None — no policy page resolves, so no legal message is shown', 'kanzoo-commerce-pages' );

		if ( ! $legal instanceof Legal ) {
			$consent = $unset;
		} elseif ( $legal->woocommerce_terms_active() ) {
			$consent = __( 'WooCommerce — its own terms checkbox is authoritative, Kanzoo adds none', 'kanzoo-commerce-pages' );
		} elseif ( $legal->consent_required() ) {
			$consent = __( 'Kanzoo — one required consent checkbox, validated server-side', 'kanzoo-commerce-pages' );
		} else {
			$consent = __( 'None required', 'kanzoo-commerce-pages' );
		}

		return array(
			'label' => __( 'Checkout setup', 'kanzoo-commerce-pages' ),
			'rows'  => array(
				__( 'Checkout design', 'kanzoo-commerce-pages' ) => $checkout instanceof \Kanzoo\CommercePages\Checkout\Checkout
					? ( $checkout->is_classic_layout()
						? __( 'Classic', 'kanzoo-commerce-pages' )
						: __( 'Modern', 'kanzoo-commerce-pages' ) )
					: $unset,
				__( 'Name', 'kanzoo-commerce-pages' ) => 'full' === Settings::get( 'checkout', 'name_mode', 'first_last' )
					? __( 'One field: full name', 'kanzoo-commerce-pages' )
					: __( 'Two fields: first name and last name', 'kanzoo-commerce-pages' ),
				__( 'Policies linked at checkout', 'kanzoo-commerce-pages' ) => $linked,
				__( 'Consent mechanism', 'kanzoo-commerce-pages' ) => $consent,
				__( 'Total shown in place order button', 'kanzoo-commerce-pages' ) => Settings::flag( 'checkout', 'button_show_total' )
					? __( 'Yes', 'kanzoo-commerce-pages' )
					: __( 'No', 'kanzoo-commerce-pages' ),
				__( 'Secure checkout section', 'kanzoo-commerce-pages' ) => Settings::flag( 'legal', 'secure_enable' )
					? __( 'Shown', 'kanzoo-commerce-pages' )
					: __( 'Hidden', 'kanzoo-commerce-pages' ),
				__( 'Marketing consent capture', 'kanzoo-commerce-pages' ) => Settings::flag( 'checkout', 'show_marketing' )
					? __( 'Shown and recorded on the order', 'kanzoo-commerce-pages' )
					: __( 'Not shown', 'kanzoo-commerce-pages' ),
			),
		);
	}

	/**
	 * Explains the current state of the checkout billing address selector.
	 *
	 * This is the single most common support question, so the answer is surfaced directly
	 * rather than leaving the shop owner to infer it from the shipping settings.
	 *
	 * @return string
	 */
	private static function billing_selector_status(): string {
		$checkout = kcp_controller( 'checkout' );

		if ( ! $checkout instanceof \Kanzoo\CommercePages\Checkout\Checkout ) {
			return __( 'Unavailable', 'kanzoo-commerce-pages' );
		}

		$mode = $checkout->billing_mode();

		if ( ! function_exists( 'WC' ) || ! \WC()->cart ) {
			return sprintf(
				/* translators: %s: billing mode key. */
				__( 'Mode: %s. Cart unavailable in this context, so the live state cannot be shown.', 'kanzoo-commerce-pages' ),
				$mode
			);
		}

		if ( $checkout->billing_selector_visible() ) {
			return sprintf(
				/* translators: %s: billing mode key. */
				__( 'Shown (mode: %s)', 'kanzoo-commerce-pages' ),
				$mode
			);
		}

		return sprintf(
			/* translators: 1: billing mode key, 2: reason the selector is hidden. */
			__( 'Not shown (mode: %1$s) — %2$s', 'kanzoo-commerce-pages' ),
			$mode,
			$checkout->billing_selector_reason()
		);
	}

	/**
	 * Active theme and page builder rows.
	 *
	 * Kanzoo styles WooCommerce's own markup, so the two things that most often explain
	 * "it looks wrong on my theme" are a theme that overrides the same WooCommerce
	 * templates, and a page builder that hides the shortcode from asset detection.
	 *
	 * @return array<string,mixed>
	 */
	private static function theme(): array {
		$theme  = wp_get_theme();
		$parent = $theme->parent();

		$builders = array();

		foreach ( array(
			'Elementor'      => 'ELEMENTOR_VERSION',
			'Beaver Builder' => 'FL_BUILDER_VERSION',
			'Bricks'         => 'BRICKS_VERSION',
			'Divi Builder'   => 'ET_BUILDER_VERSION',
			'WPBakery'       => 'WPB_VC_VERSION',
			'Oxygen'         => 'CT_VERSION',
		) as $label => $constant ) {
			if ( defined( $constant ) ) {
				$builders[] = $label . ' ' . (string) constant( $constant );
			}
		}

		$detected = Assets::contexts();

		return array(
			'label' => __( 'Theme and page builders', 'kanzoo-commerce-pages' ),
			'rows'  => array(
				__( 'Active theme', 'kanzoo-commerce-pages' ) => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
				__( 'Parent theme', 'kanzoo-commerce-pages' ) => $parent ? $parent->get( 'Name' ) . ' ' . $parent->get( 'Version' ) : __( 'None (not a child theme)', 'kanzoo-commerce-pages' ),
				__( 'Page builders active', 'kanzoo-commerce-pages' ) => $builders
					? implode( ', ', $builders )
					: __( 'None detected', 'kanzoo-commerce-pages' ),
				__( 'Contexts detected for this request', 'kanzoo-commerce-pages' ) => $detected
					? implode( ', ', $detected )
					: __( 'None — Kanzoo loads no assets on this screen, which is expected in the admin', 'kanzoo-commerce-pages' ),
				__( 'Theme wins template overrides', 'kanzoo-commerce-pages' ) => Settings::flag( 'advanced', 'respect_theme_templates' )
					? __( 'Yes — the theme\'s WooCommerce templates take priority over Kanzoo\'s', 'kanzoo-commerce-pages' )
					: __( 'No — Kanzoo\'s templates take priority inside its own pages', 'kanzoo-commerce-pages' ),
				__( 'Theme checkout styles removed', 'kanzoo-commerce-pages' ) => Settings::flag( 'design', 'dequeue_theme_checkout_styles' )
					? __( 'Yes', 'kanzoo-commerce-pages' )
					: __( 'No', 'kanzoo-commerce-pages' ),
			),
		);
	}

	/**
	 * Template override rows.
	 *
	 * @return array<string,mixed>
	 */
	private static function templates(): array {
		$theme_overrides = Compatibility::theme_template_overrides();
		$outdated        = Compatibility::outdated_templates();

		return array(
			'label' => __( 'Templates', 'kanzoo-commerce-pages' ),
			'rows'  => array(
				__( 'Kanzoo template overrides', 'kanzoo-commerce-pages' ) => (string) count( Template_Loader::template_versions() ),
				__( 'Theme template overrides', 'kanzoo-commerce-pages' )  => $theme_overrides
					? implode( ', ', $theme_overrides )
					: __( 'None', 'kanzoo-commerce-pages' ),
				__( 'Theme overrides take priority', 'kanzoo-commerce-pages' ) => Settings::flag( 'advanced', 'respect_theme_templates' )
					? __( 'Yes', 'kanzoo-commerce-pages' )
					: __( 'No', 'kanzoo-commerce-pages' ),
				__( 'Outdated against WooCommerce', 'kanzoo-commerce-pages' ) => $outdated
					? implode(
						', ',
						array_map(
							static fn( array $row ): string => $row['template'] . ' (' . $row['ours'] . ' → ' . $row['theirs'] . ')',
							$outdated
						)
					)
					: __( 'None', 'kanzoo-commerce-pages' ),
			),
		);
	}

	/**
	 * Asset and cache rows.
	 *
	 * @return array<string,mixed>
	 */
	private static function assets(): array {
		$dir = CSS_Generator::cache_dir();

		return array(
			'label' => __( 'Assets', 'kanzoo-commerce-pages' ),
			'rows'  => array(
				__( 'Generated CSS mode', 'kanzoo-commerce-pages' )   => (string) Settings::get( 'advanced', 'css_mode', 'file' ),
				__( 'Cache directory', 'kanzoo-commerce-pages' )      => null !== $dir ? $dir['path'] : __( 'Uploads directory unavailable', 'kanzoo-commerce-pages' ),
				__( 'Cache writable', 'kanzoo-commerce-pages' )       => CSS_Generator::cache_writable()
					? __( 'Yes', 'kanzoo-commerce-pages' )
					: __( 'No — CSS falls back to inline output', 'kanzoo-commerce-pages' ),
				__( 'Minified assets', 'kanzoo-commerce-pages' )      => Settings::flag( 'advanced', 'use_minified_assets' )
					? __( 'Enabled', 'kanzoo-commerce-pages' )
					: __( 'Disabled', 'kanzoo-commerce-pages' ),
				__( 'Minified build present', 'kanzoo-commerce-pages' ) => is_readable( KCP_PLUGIN_DIR . 'public/css/kcp-frontend.min.css' )
					? __( 'Yes', 'kanzoo-commerce-pages' )
					: __( 'No', 'kanzoo-commerce-pages' ),
				__( 'Web font consent', 'kanzoo-commerce-pages' )     => Settings::flag( 'design', 'google_font_enable' )
					? __( 'Granted', 'kanzoo-commerce-pages' )
					: __( 'Not granted (no external font requests)', 'kanzoo-commerce-pages' ),
			),
		);
	}

	/**
	 * Known warnings.
	 *
	 * @return array<string,mixed>
	 */
	public static function warnings(): array {
		$warnings = array();

		if ( ! Requirements::woocommerce_active() ) {
			$warnings[] = __( 'WooCommerce is not active. The Kanzoo interfaces cannot render.', 'kanzoo-commerce-pages' );
		}

		foreach ( Page_Manager::contexts() as $context => $config ) {
			if ( '' !== $config['wc_option'] && Page_Manager::shows_both( absint( get_option( $config['wc_option'], 0 ) ), $context ) ) {
				$warnings[] = sprintf(
					/* translators: %s: page label. */
					__( 'The %s page shows two versions, one below the other: the one of WooCommerce and the one of Kanzoo. Open the Pages screen, choose the page, tick the box below the list and save. Then only the one of Kanzoo stays.', 'kanzoo-commerce-pages' ),
					$config['label']
				);
			}
		}

		foreach ( Page_Manager::block_pages() as $page ) {
			if ( Page_Manager::shows_both( (int) $page['page_id'], (string) $page['context'] ) ) {
				continue;
			}

			$warnings[] = sprintf(
				/* translators: 1: page label, 2: block name. */
				__( 'The %1$s page uses the %2$s block. Replacing it with a Kanzoo page will disable the block based experience on that page.', 'kanzoo-commerce-pages' ),
				$page['label'],
				$page['block']
			);
		}

		$pages = Page_Manager::pages();
		foreach ( Page_Manager::contexts() as $context => $config ) {
			$page_id = $pages[ $context ] ?? 0;

			if ( $page_id < 1 ) {
				continue;
			}

			if ( Page_Manager::keeps_woocommerce( $context ) ) {
				if ( Page_Manager::shop_shows_kanzoo() ) {
					$warnings[] = sprintf(
						/* translators: %s: page label. */
						__( 'The %s page shows WooCommerce’s own version at the moment. To change that, open the Pages screen and choose “Use the Kanzoo pages in the shop”.', 'kanzoo-commerce-pages' ),
						$config['label']
					);
				}

				continue;
			}

			if ( ! Page_Manager::page_exists( $page_id ) ) {
				$warnings[] = sprintf(
					/* translators: %s: page label. */
					__( 'The Kanzoo page for “%s” is deleted or in the trash. Tools → Regenerate missing pages makes a new one.', 'kanzoo-commerce-pages' ),
					$config['label']
				);
			} elseif ( Page_Manager::needs_shortcode( $page_id, $context ) || ( 'assign' === Page_Manager::mode() && ! Assets::has_kanzoo_shortcode( $page_id, $config['shortcode'] ) ) ) {
				$warnings[] = sprintf(
					Page_Manager::needs_shortcode( $page_id, $context )
						/* translators: 1: page label, 2: shortcode. */
						? __( 'The %1$s page does not contain the %2$s shortcode. Open the page in your page builder and put it in a shortcode element.', 'kanzoo-commerce-pages' )
						/* translators: 1: page label, 2: shortcode. */
						: __( 'The %1$s page no longer contains the %2$s shortcode. Use Tools → Regenerate missing pages to restore it.', 'kanzoo-commerce-pages' ),
					$config['label'],
					'[' . $config['shortcode'] . ']'
				);
			}
		}

		$chosen = array_filter( array( Page_Manager::chosen_page( 'cart' ), Page_Manager::chosen_page( 'checkout' ), Page_Manager::chosen_page( 'myaccount' ) ) );

		$unseen = Requirements::woocommerce_active() && ! Page_Manager::shop_shows_kanzoo();

		if ( $unseen && ( $chosen || array_filter( array_diff_key( $pages, array( 'tracking' => 0 ) ) ) ) ) {
			$warnings[] = __( 'Your shop does not use the Kanzoo pages at the moment, so customers see other cart and checkout pages. To change that, open the Pages screen and choose “Use the Kanzoo pages in the shop”.', 'kanzoo-commerce-pages' );
		} elseif ( $unseen && 0 === Page_Manager::chosen_page( 'tracking' ) ) {
			// A shop with nothing but our tracking page has chosen that.
			$warnings[] = __( 'Customers do not see Kanzoo yet: the cart, checkout and account pages of your shop do not have it. Run the setup wizard to make or choose the pages. To look at them first, without a change for your customers, untick the box in step 3 of the wizard.', 'kanzoo-commerce-pages' );
		}

		foreach ( Requirements::woocommerce_active() ? Page_Manager::menus_to_earlier_pages() : array() as $label => $menus ) {
			$warnings[] = sprintf(
				/* translators: 1: page label, 2: names of menus. */
				__( 'A menu of your shop still leads to the earlier %1$s page: %2$s. Customers who come that way see WooCommerce’s version. Open Appearance → Menus (with a block theme: Appearance → Editor → Navigation) and choose the Kanzoo page instead.', 'kanzoo-commerce-pages' ),
				$label,
				implode( ', ', $menus )
			);
		}

		if ( ! CSS_Generator::cache_writable() ) {
			$warnings[] = __( 'The uploads directory is not writable, so the generated stylesheet is printed inline instead of being cached.', 'kanzoo-commerce-pages' );
		}

		$outdated = Compatibility::outdated_templates();

		if ( $outdated ) {
			$warnings[] = sprintf(
				/* translators: 1: number of templates, 2: WooCommerce version. */
				_n(
					'WooCommerce %2$s has a newer version of %1$d template that Kanzoo restyles. The page keeps working, but a recent WooCommerce addition may be missing from it. The Templates section above lists it. Look out for a Kanzoo update.',
					'WooCommerce %2$s has newer versions of %1$d templates that Kanzoo restyles. The pages keep working, but recent WooCommerce additions may be missing from them. The Templates section above lists them. Look out for a Kanzoo update.',
					count( $outdated ),
					'kanzoo-commerce-pages'
				),
				count( $outdated ),
				defined( 'WC_VERSION' ) ? WC_VERSION : ''
			);
		}

		if ( Requirements::woocommerce_active() && ! Compatibility::active_gateways() ) {
			$warnings[] = __( 'No payment gateway is currently available. Customers will not be able to complete checkout.', 'kanzoo-commerce-pages' );
		}

		return array(
			'label' => __( 'Warnings', 'kanzoo-commerce-pages' ),
			'rows'  => $warnings,
		);
	}

	/**
	 * Renders the report as plain text for the copy button.
	 *
	 * @return string
	 */
	public static function as_text(): string {
		$report = self::report();
		$lines  = array( '### Kanzoo Commerce Pages system report ###', '' );

		foreach ( $report as $section ) {
			$lines[] = '## ' . (string) $section['label'] . ' ##';

			foreach ( (array) $section['rows'] as $key => $value ) {
				$lines[] = is_int( $key )
					? '- ' . (string) $value
					: $key . ': ' . ( is_scalar( $value ) ? (string) $value : wp_json_encode( $value ) );
			}

			$lines[] = '';
		}

		return implode( "\n", $lines );
	}
}
