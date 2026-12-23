<?php
/**
 * Conditional asset loading.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and conditionally enqueues the frontend assets.
 *
 * Nothing is enqueued unless the current request actually renders one of the Kanzoo
 * interfaces.
 */
final class Assets {

	/**
	 * Contexts detected for the current request.
	 *
	 * @var array<int,string>|null
	 */
	private static ?array $detected = null;

	/**
	 * Contexts explicitly requested by a shortcode during rendering.
	 *
	 * @var array<int,string>
	 */
	private static array $forced = array();

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_dequeue_theme_styles' ), 99 );
		add_filter( 'body_class', array( $this, 'body_classes' ) );
	}

	/**
	 * Marks a context as required, used when a shortcode renders late.
	 *
	 * @param string $context Context key.
	 * @return void
	 */
	public static function force( string $context ): void {
		if ( ! in_array( $context, self::$forced, true ) ) {
			self::$forced[] = $context;
		}

		if ( did_action( 'wp_enqueue_scripts' ) && ! wp_style_is( 'kcp-frontend', 'enqueued' ) ) {
			( new self() )->enqueue_core();
			( new self() )->enqueue_context( $context );
		} elseif ( did_action( 'wp_enqueue_scripts' ) ) {
			( new self() )->enqueue_context( $context );
		}
	}

	/**
	 * Returns the contexts the current request needs.
	 *
	 * @return array<int,string>
	 */
	public static function contexts(): array {
		if ( null !== self::$detected ) {
			return array_values( array_unique( array_merge( self::$detected, self::$forced ) ) );
		}

		$contexts = array();

		if ( Settings::flag( 'advanced', 'load_assets_everywhere' ) ) {
			$contexts = array( 'checkout', 'cart', 'account', 'tracking', 'minicart' );
		} else {
			$post = get_post();

			if ( $post instanceof \WP_Post ) {
				$content = (string) $post->post_content;
				$builder = self::builder_content( $post );
				$map     = array(
					'kanzoo_checkout'       => 'checkout',
					'kanzoo_cart'           => 'cart',
					'kanzoo_my_account'     => 'account',
					'kanzoo_order_tracking' => 'tracking',
					'kanzoo_mini_cart'      => 'minicart',
				);

				foreach ( $map as $shortcode => $context ) {
					if ( has_shortcode( $content, $shortcode ) ) {
						$contexts[] = $context;
						continue;
					}

					/*
					 * Page builders keep their layout in post meta, not post_content, so
					 * has_shortcode() above never sees it. Without this a page built in
					 * Elementor renders the interface with no stylesheet at all.
					 */
					if ( '' !== $builder && str_contains( $builder, '[' . $shortcode ) ) {
						$contexts[] = $context;
					}
				}

				$pages = Page_Manager::pages();
				foreach ( $pages as $context => $page_id ) {
					if ( $page_id > 0 && $post->ID === $page_id ) {
						$contexts[] = 'myaccount' === $context ? 'account' : $context;
					}
				}
			}
		}

		/**
		 * Filters the contexts detected for the current request.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int,string> $contexts Detected contexts.
		 */
		self::$detected = array_values( array_unique( (array) apply_filters( 'kcp_request_contexts', $contexts ) ) );

		return array_values( array_unique( array_merge( self::$detected, self::$forced ) ) );
	}

	/**
	 * Returns the raw page builder layout stored for a post, if any.
	 *
	 * Elementor, Beaver Builder, Oxygen, Bricks and SiteOrigin all keep the page layout in
	 * post meta and leave `post_content` empty or stale, so a shortcode placed in one of
	 * their widgets is invisible to `has_shortcode()`. The meta is returned raw and searched
	 * as text: Elementor stores JSON, and a shortcode inside it still appears verbatim.
	 *
	 * @param \WP_Post $post Post to inspect.
	 * @return string Concatenated builder content, or an empty string.
	 */
	private static function builder_content( \WP_Post $post ): string {
		$found = '';

		foreach ( self::builder_meta_keys( $post ) as $key ) {
			$value = get_post_meta( $post->ID, $key, true );

			if ( is_array( $value ) ) {
				$value = wp_json_encode( $value );
			}

			if ( is_string( $value ) && '' !== $value ) {
				$found .= ' ' . $value;
			}
		}

		return $found;
	}

	/**
	 * Returns the post meta keys that page builders keep their layout in.
	 *
	 * @param \WP_Post $post Post being inspected.
	 * @return array<int,string>
	 */
	private static function builder_meta_keys( \WP_Post $post ): array {
		/**
		 * Filters the post meta keys searched for Kanzoo shortcodes.
		 *
		 * Add your builder's meta key here if its layout is not stored in `post_content`.
		 *
		 * @since 1.3.3
		 *
		 * @param array<int,string> $keys Meta keys.
		 * @param \WP_Post          $post Post being inspected.
		 */
		$keys = (array) apply_filters(
			'kcp_builder_meta_keys',
			array(
				'_elementor_data',        // Elementor.
				'_fl_builder_data',       // Beaver Builder.
				'ct_builder_shortcodes',  // Oxygen.
				'_bricks_page_content_2', // Bricks.
				'panels_data',            // SiteOrigin Page Builder.
				'_themify_builder_settings_json', // Themify.
			),
			$post
		);

		return array_values( array_map( 'strval', $keys ) );
	}

	/**
	 * Whether a page holds a Kanzoo shortcode, in its content or in a page builder layout.
	 *
	 * @param int    $page_id   Page id.
	 * @param string $shortcode Shortcode name.
	 * @return bool
	 */
	public static function has_kanzoo_shortcode( int $page_id, string $shortcode ): bool {
		$post = get_post( $page_id );

		return $post instanceof \WP_Post
			&& ( self::holds_shortcode( (string) $post->post_content, $shortcode ) || str_contains( self::builder_content( $post ), '[' . $shortcode ) );
	}

	/**
	 * Whether a text holds a shortcode, whatever plugin it belongs to.
	 *
	 * The function of WordPress, has_shortcode(), knows only shortcodes that are registered. Ours
	 * are not while the plugin is being switched on.
	 *
	 * @since 1.5.0
	 *
	 * @param string $content   Text.
	 * @param string $shortcode Shortcode name.
	 * @return bool
	 */
	public static function holds_shortcode( string $content, string $shortcode ): bool {
		if ( '' === $shortcode || ! str_contains( $content, '[' . $shortcode ) ) {
			return false;
		}

		preg_match_all( '/' . get_shortcode_regex( array( $shortcode ) ) . '/', $content, $found, PREG_SET_ORDER );

		foreach ( (array) $found as $match ) {
			// [[name]] is a shortcode that is shown as text.
			if ( ! ( '[' === $match[1] && ']' === ( $match[6] ?? '' ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a page builder keeps the layout of a page outside the page content.
	 *
	 * @param int $page_id Page id.
	 * @return bool
	 */
	public static function uses_builder( int $page_id ): bool {
		$post = get_post( $page_id );

		if ( ! $post instanceof \WP_Post || in_array( trim( self::builder_content( $post ) ), array( '', '[]' ), true ) ) {
			return false;
		}

		// These two leave the layout behind when the owner goes back to the WordPress editor.
		$switches = array(
			'_elementor_data'  => '_elementor_edit_mode',
			'_fl_builder_data' => '_fl_builder_enabled',
		);

		foreach ( self::builder_meta_keys( $post ) as $key ) {
			$switch = $switches[ $key ] ?? '';

			if ( get_post_meta( $post->ID, $key, true ) && ( '' === $switch || get_post_meta( $post->ID, $switch, true ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the attributes written in a shortcode on a page.
	 *
	 * @param int    $page_id   Page id, or 0.
	 * @param string $shortcode Shortcode name.
	 * @return string For example layout="single", or an empty string.
	 */
	public static function shortcode_attributes( int $page_id, string $shortcode ): string {
		$post = $page_id > 0 ? get_post( $page_id ) : null;

		if ( ! $post instanceof \WP_Post ) {
			return '';
		}

		// Page builders keep their layout as JSON, with a backslash before every quote.
		$content = $post->post_content . ' ' . wp_unslash( self::builder_content( $post ) );

		return preg_match( '/\[' . preg_quote( $shortcode, '/' ) . '\s+([^\]]*=[^\]]*)\]/', $content, $found ) ? trim( $found[1] ) : '';
	}

	/**
	 * Finds the oldest page that holds a Kanzoo shortcode. Published pages come first.
	 *
	 * @param string $shortcode Shortcode name.
	 * @return int Page id, or 0.
	 */
	public static function find_page_with_shortcode( string $shortcode ): int {
		$layouts = array( 'relation' => 'OR' );

		foreach ( self::builder_meta_keys( new \WP_Post( (object) array() ) ) as $key ) {
			$layouts[] = array(
				'key'     => $key,
				'value'   => '[' . $shortcode,
				'compare' => 'LIKE',
			);
		}

		foreach ( array( array( 'publish' ), array( 'private', 'draft', 'pending' ) ) as $status ) {
			$shared = array(
				'post_type'     => 'page',
				'post_status'   => $status,
				'numberposts'   => 10,
				'orderby'       => 'ID',
				'order'         => 'ASC',
				'no_found_rows' => true,
			);

			$found = array_merge(
				get_posts(
					$shared + array(
						's'        => '[' . $shortcode,
						'sentence' => true,
					)
				),
				get_posts( $shared + array( 'meta_query' => $layouts ) ) // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- pages only, on a settings screen, when no page is assigned.
			);

			foreach ( $found as $post ) {
				if ( self::has_kanzoo_shortcode( $post->ID, $shortcode ) ) {
					return $post->ID;
				}
			}
		}

		return 0;
	}

	/**
	 * Whether the current request renders a Kanzoo interface.
	 *
	 * @param string|null $context Optional context filter.
	 * @return bool
	 */
	public static function is_kanzoo_request( ?string $context = null ): bool {
		$contexts = self::contexts();

		return null === $context ? (bool) $contexts : in_array( $context, $contexts, true );
	}

	/**
	 * Enqueues everything the current request needs.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		$contexts = self::contexts();

		if ( ! $contexts ) {
			return;
		}

		$this->enqueue_core();

		foreach ( $contexts as $context ) {
			$this->enqueue_context( $context );
		}
	}

	/**
	 * Enqueues the shared stylesheet, generated design CSS and web font.
	 *
	 * @return void
	 */
	public function enqueue_core(): void {
		if ( wp_style_is( 'kcp-frontend', 'enqueued' ) ) {
			return;
		}

		wp_enqueue_style( 'kcp-frontend', $this->asset_url( 'public/css/kcp-frontend', 'css' ), array(), KCP_VERSION );

		if ( is_rtl() ) {
			wp_enqueue_style( 'kcp-frontend-rtl', $this->asset_url( 'public/css/kcp-frontend-rtl', 'css' ), array( 'kcp-frontend' ), KCP_VERSION );
		}

		$this->enqueue_google_font();
		$this->enqueue_design_css();
	}

	/**
	 * Enqueues the per context script.
	 *
	 * @param string $context Context key.
	 * @return void
	 */
	public function enqueue_context( string $context ): void {
		$scripts = array(
			'checkout' => 'kcp-checkout',
			'cart'     => 'kcp-cart',
			'account'  => 'kcp-account',
			'tracking' => 'kcp-tracking',
			'minicart' => 'kcp-cart',
		);

		if ( ! isset( $scripts[ $context ] ) ) {
			return;
		}

		$handle = $scripts[ $context ];

		if ( wp_script_is( $handle, 'enqueued' ) ) {
			return;
		}

		$deps = 'kcp-checkout' === $handle ? array( 'jquery' ) : array();

		wp_enqueue_script(
			$handle,
			$this->asset_url( 'public/js/' . $handle, 'js' ),
			$deps,
			KCP_VERSION,
			true
		);

		wp_localize_script( $handle, 'KanzooCommercePages', $this->script_data() );

		// Fields for a password: to log in, to register, and to change it in the account.
		if ( 'account' === $context || ( 'checkout' === $context && ! is_user_logged_in() ) ) {
			wp_enqueue_script( 'kcp-password', $this->asset_url( 'public/js/kcp-password', 'js' ), array( $handle ), KCP_VERSION, true );
		}
	}

	/**
	 * Enqueues the script for a page that has the same shortcode in two places.
	 *
	 * @since 1.5.1
	 *
	 * @return void
	 */
	public static function enqueue_place_script(): void {
		wp_enqueue_script( 'kcp-place', ( new self() )->asset_url( 'public/js/kcp-place', 'js' ), array(), KCP_VERSION, true );
	}

	/**
	 * Data shared with every frontend script.
	 *
	 * @return array<string,mixed>
	 */
	private function script_data(): array {
		$checkout = Settings::group( 'checkout' );

		$data = array(
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'cartUrl'    => class_exists( '\\WC_AJAX' ) ? \WC_AJAX::get_endpoint( '%%endpoint%%' ) : '',
			'nonce'      => wp_create_nonce( 'kcp_frontend' ),
			'accountUrl' => esc_url_raw( (string) wc_get_page_permalink( 'myaccount' ) ),
			'breakpoint' => absint( Settings::get( 'design', 'mobile_breakpoint', 900 ) ),
			'checkout'   => array(
				'mobileSummary' => (string) ( $checkout['mobile_summary'] ?? 'collapsed' ),
				'buttonText'    => Settings::text( 'checkout', 'button_text' ),
			),
			'cart'       => array(
				'ajaxUpdates' => Settings::flag( 'cart', 'ajax_updates' ),
				'qtyStyle'    => (string) Settings::get( 'cart', 'qty_style', 'stepper' ),
			),
			'i18n'       => array(
				'processing'    => __( 'Processing…', 'kanzoo-commerce-pages' ),
				'updating'      => __( 'Updating…', 'kanzoo-commerce-pages' ),
				'summaryShow'   => __( 'Show order summary', 'kanzoo-commerce-pages' ),
				'summaryHide'   => __( 'Hide order summary', 'kanzoo-commerce-pages' ),
				'errorGeneric'  => __( 'Something went wrong. Please try again.', 'kanzoo-commerce-pages' ),
				'totalsUpdated' => __( 'Order totals updated.', 'kanzoo-commerce-pages' ),
				'itemRemoved'   => __( 'Item removed from your cart.', 'kanzoo-commerce-pages' ),
				'reviewErrors'  => __( 'Please review the highlighted fields.', 'kanzoo-commerce-pages' ),
				'enterCoupon'   => __( 'Please enter a coupon code.', 'kanzoo-commerce-pages' ),
				'totalsLost'    => __( 'The total could not be updated. Please check your internet connection. This page keeps trying.', 'kanzoo-commerce-pages' ),
				'showPassword'  => __( 'Show password', 'kanzoo-commerce-pages' ),
				'hidePassword'  => __( 'Hide password', 'kanzoo-commerce-pages' ),
				'confirmRemove' => __( 'Remove this item from your cart?', 'kanzoo-commerce-pages' ),
			),
		);

		/**
		 * Filters the data exposed to the Kanzoo frontend scripts.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string,mixed> $data Script data.
		 */
		return (array) apply_filters( 'kcp_script_data', $data );
	}

	/**
	 * Enqueues the generated design stylesheet.
	 *
	 * @return void
	 */
	private function enqueue_design_css(): void {
		$mode = (string) Settings::get( 'advanced', 'css_mode', 'file' );

		if ( 'file' === $mode ) {
			$url = CSS_Generator::cached_url();
			if ( '' !== $url ) {
				wp_enqueue_style( 'kcp-design', $url, array( 'kcp-frontend' ), Settings::css_version() );
				return;
			}
		}

		wp_add_inline_style( 'kcp-frontend', CSS_Generator::build() );
	}

	/**
	 * Enqueues the configured Google Font, but only with explicit consent.
	 *
	 * @return void
	 */
	private function enqueue_google_font(): void {
		$url = self::google_font_url();

		if ( '' !== $url ) {
			wp_enqueue_style( 'kcp-webfont', $url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts versions the URL itself.
		}
	}

	/**
	 * Returns the address of the chosen Google Font.
	 *
	 * @since 1.5.1
	 *
	 * @return string Empty when no Google Font is chosen or the shop owner did not agree to it.
	 */
	public static function google_font_url(): string {
		$design = Settings::group( 'design' );

		if ( empty( $design['google_font_enable'] ) || 'webfont' !== ( $design['font_family'] ?? '' ) ) {
			return '';
		}

		$family = trim( (string) ( $design['google_font_family'] ?? '' ) );
		if ( '' === $family ) {
			return '';
		}

		$weights = self::font_weights( (string) ( $design['google_font_weights'] ?? '' ) );

		return add_query_arg(
			array(
				'family'  => rawurlencode( $family ) . ':wght@' . implode( ';', $weights ),
				'display' => 'swap',
			),
			'https://fonts.googleapis.com/css2'
		);
	}

	/**
	 * Reads the font weights the shop owner typed.
	 *
	 * Google refuses the whole address when a weight is empty, repeated, out of range or not in
	 * ascending order, and then no weight loads at all.
	 *
	 * @param string $stored Weights as they are stored, such as "400;700".
	 * @return array<int,int> At least one weight.
	 */
	private static function font_weights( string $stored ): array {
		$weights = array_map( 'intval', (array) preg_split( '/[^0-9]+/', $stored, -1, PREG_SPLIT_NO_EMPTY ) );
		$weights = array_filter( $weights, static fn( int $weight ): bool => $weight >= 100 && $weight <= 900 );
		$weights = array_values( array_unique( $weights ) );

		sort( $weights );

		return $weights ? $weights : array( 400 );
	}

	/**
	 * Optionally removes theme checkout styles on Kanzoo pages.
	 *
	 * @return void
	 */
	public function maybe_dequeue_theme_styles(): void {
		if ( ! Settings::flag( 'design', 'dequeue_theme_checkout_styles' ) || ! self::is_kanzoo_request() ) {
			return;
		}

		$theme_dirs = array(
			wp_normalize_path( get_stylesheet_directory_uri() ),
			wp_normalize_path( get_template_directory_uri() ),
		);

		$styles = wp_styles();
		foreach ( $styles->queue as $handle ) {
			if ( str_starts_with( (string) $handle, 'kcp-' ) ) {
				continue;
			}

			$src = isset( $styles->registered[ $handle ] ) ? (string) $styles->registered[ $handle ]->src : '';
			if ( '' === $src ) {
				continue;
			}

			$is_theme_asset = false;
			foreach ( $theme_dirs as $dir ) {
				if ( '' !== $dir && str_contains( wp_normalize_path( $src ), $dir ) ) {
					$is_theme_asset = true;
					break;
				}
			}

			if ( $is_theme_asset && ( str_contains( (string) $handle, 'checkout' ) || str_contains( wp_normalize_path( $src ), 'checkout' ) ) ) {
				wp_dequeue_style( $handle );
			}
		}
	}

	/**
	 * Adds body classes for Kanzoo pages.
	 *
	 * @param array<int,string> $classes Body classes.
	 * @return array<int,string>
	 */
	public function body_classes( $classes ): array {
		// Untyped: other plugins fire body_class with whatever they have.
		$classes = is_array( $classes ) ? $classes : array();

		foreach ( self::contexts() as $context ) {
			$classes[] = 'kcp-has-' . sanitize_html_class( $context );
		}

		if ( self::contexts() ) {
			$classes[] = 'kcp-active';
			$classes[] = 'kcp-width-' . sanitize_html_class( (string) Settings::get( 'design', 'page_width_mode', 'contained' ) );
		}

		return $classes;
	}

	/**
	 * Resolves an asset URL, preferring the minified build when available.
	 *
	 * @param string $relative Path relative to the plugin root, without extension.
	 * @param string $extension File extension.
	 * @return string
	 */
	private function asset_url( string $relative, string $extension ): string {
		$use_min = Settings::flag( 'advanced', 'use_minified_assets' ) && ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG );

		if ( $use_min && is_readable( KCP_PLUGIN_DIR . $relative . '.min.' . $extension ) ) {
			return KCP_PLUGIN_URL . $relative . '.min.' . $extension;
		}

		return KCP_PLUGIN_URL . $relative . '.' . $extension;
	}
}
