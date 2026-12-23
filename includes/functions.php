<?php
/**
 * Public helper functions.
 *
 * All helpers are prefixed with kcp_ and live in the global namespace so that themes and
 * other plugins can call them without importing the plugin namespace.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

use Kanzoo\CommercePages\Settings;
use Kanzoo\CommercePages\Template_Loader;

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'kcp_settings' ) ) {
	/**
	 * Returns the full settings tree.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	function kcp_settings(): array {
		return Settings::all();
	}
}

if ( ! function_exists( 'kcp_get_setting' ) ) {
	/**
	 * Returns a single setting value.
	 *
	 * @param string $group   Group key: design|checkout|cart|account|tracking|advanced.
	 * @param string $key     Field key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	function kcp_get_setting( string $group, string $key, mixed $default = null ): mixed {
		return Settings::get( $group, $key, $default );
	}
}

if ( ! function_exists( 'kcp_flag' ) ) {
	/**
	 * Returns a boolean setting.
	 *
	 * @param string $group Group key.
	 * @param string $key   Field key.
	 * @return bool
	 */
	function kcp_flag( string $group, string $key ): bool {
		return Settings::flag( $group, $key );
	}
}

if ( ! function_exists( 'kcp_text' ) ) {
	/**
	 * Returns a translatable user facing string setting.
	 *
	 * @param string $group Group key.
	 * @param string $key   Field key.
	 * @return string
	 */
	function kcp_text( string $group, string $key ): string {
		return Settings::text( $group, $key );
	}
}

if ( ! function_exists( 'kcp_controller' ) ) {
	/**
	 * Returns one of the plugin controllers.
	 *
	 * @param string $id checkout|cart|account|tracking|assets|compatibility|preview.
	 * @return object|null
	 */
	function kcp_controller( string $id ): ?object {
		return Kanzoo\CommercePages\Plugin::instance()->get( $id );
	}
}

if ( ! function_exists( 'kcp_get_template' ) ) {
	/**
	 * Loads a plugin template part.
	 *
	 * @param string              $name Template file relative to templates/, without extension.
	 * @param array<string,mixed> $args Variables extracted into the template scope.
	 * @return void
	 */
	function kcp_get_template( string $name, array $args = array() ): void {
		Template_Loader::render( $name, $args );
	}
}

if ( ! function_exists( 'kcp_get_template_html' ) ) {
	/**
	 * Returns a rendered plugin template part as a string.
	 *
	 * @param string              $name Template file relative to templates/, without extension.
	 * @param array<string,mixed> $args Variables extracted into the template scope.
	 * @return string
	 */
	function kcp_get_template_html( string $name, array $args = array() ): string {
		ob_start();
		Template_Loader::render( $name, $args );

		return (string) ob_get_clean();
	}
}

if ( ! function_exists( 'kcp_is_kanzoo_page' ) ) {
	/**
	 * Whether the current request renders one of the Kanzoo interfaces.
	 *
	 * @param string|null $context Optional context: checkout|cart|account|tracking.
	 * @return bool
	 */
	function kcp_is_kanzoo_page( ?string $context = null ): bool {
		return Kanzoo\CommercePages\Assets::is_kanzoo_request( $context );
	}
}

if ( ! function_exists( 'kcp_breakable' ) ) {
	/**
	 * Lets a browser start a new line after a slash and before a bracket.
	 *
	 * "Pay Online(Card/MobileBanking/NetBanking)" has one long word for a browser, which it
	 * breaks anywhere on a phone: "MobileBankin" and "g". Tags are left alone.
	 *
	 * @since 1.6.0
	 *
	 * @param string $html Escaped text or HTML.
	 * @return string
	 */
	function kcp_breakable( string $html ): string {
		$with = preg_replace(
			array( '#(?<=[\p{L}\p{M}\p{N})])/(?=[\p{L}\p{N}(])(?![^<]*>)#u', '#(?<=[\p{L}\p{M}\p{N}])\((?=[\p{L}\p{N}])(?![^<]*>)#u' ),
			array( '/<wbr>', '<wbr>(' ),
			$html
		);

		return is_string( $with ) ? $with : $html;
	}
}

if ( ! function_exists( 'kcp_icon' ) ) {
	/**
	 * Returns an inline SVG icon.
	 *
	 * Icons are original single colour glyphs drawn for this plugin. They inherit the
	 * current text colour and are hidden from assistive technology by default.
	 *
	 * @param string $name  Icon name.
	 * @param int    $size  Pixel size.
	 * @param string $class Extra CSS classes.
	 * @return string Escaped SVG markup.
	 */
	function kcp_icon( string $name, int $size = 20, string $class = '' ): string {
		$paths = array(
			'user'      => '<path d="M12 12a4.5 4.5 0 1 0 0-9 4.5 4.5 0 0 0 0 9Z"/><path d="M4 20.5a8 8 0 0 1 16 0"/>',
			'bag'       => '<path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
			'box'       => '<path d="M3.5 7.5 12 3l8.5 4.5v9L12 21l-8.5-4.5v-9Z"/><path d="m3.5 7.5 8.5 4.5 8.5-4.5M12 12v9"/>',
			'truck'     => '<path d="M2.5 7.5h11v9h-11z"/><path d="M13.5 10.5h4l3 3v3h-7z"/><circle cx="7" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/>',
			'card'      => '<rect x="2.5" y="5.5" width="19" height="13" rx="2.5"/><path d="M2.5 10h19"/>',
			'download'  => '<path d="M12 3.5v11"/><path d="m7.5 10.5 4.5 4.5 4.5-4.5"/><path d="M4.5 19.5h15"/>',
			'pin'       => '<path d="M12 21s7-5.5 7-11a7 7 0 1 0-14 0c0 5.5 7 11 7 11Z"/><circle cx="12" cy="10" r="2.6"/>',
			'gear'      => '<circle cx="12" cy="12" r="3"/><path d="M12 2.5v2.2M12 19.3v2.2M4.2 4.2l1.6 1.6M18.2 18.2l1.6 1.6M2.5 12h2.2M19.3 12h2.2M4.2 19.8l1.6-1.6M18.2 5.8l1.6-1.6"/>',
			'logout'    => '<path d="M10 4.5H5.5v15H10"/><path d="M15 8.5 18.5 12 15 15.5"/><path d="M18.5 12H9"/>',
			'check'     => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
			'clock'     => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
			'x'         => '<path d="m6 6 12 12M18 6 6 18"/>',
			'chevron'   => '<path d="m8 10 4 4 4-4"/>',
			'lock'      => '<rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8.5 10V7.5a3.5 3.5 0 0 1 7 0V10"/>',
			'tag'       => '<path d="M11 3.5H20.5V13L11.5 22 2.5 13l8.5-9.5Z"/><circle cx="16" cy="8" r="1.4"/>',
			'plus'      => '<path d="M12 6v12M6 12h12"/>',
			'minus'     => '<path d="M6 12h12"/>',
			'trash'     => '<path d="M4.5 7h15"/><path d="M9.5 7V5.5h5V7"/><path d="M6.5 7 7.5 20h9L17.5 7"/>',
			'info'      => '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5.5M12 8h.01"/>',
			'alert'     => '<path d="M12 4 2.8 20h18.4L12 4Z"/><path d="M12 10v4.5M12 17.5h.01"/>',
			'arrow'     => '<path d="M4.5 12h15"/><path d="m14 6.5 5.5 5.5-5.5 5.5"/>',
			'arrowback' => '<path d="M19.5 12h-15"/><path d="M10 17.5 4.5 12 10 6.5"/>',
			'refund'    => '<path d="M4 12a8 8 0 1 1 2.5 5.8"/><path d="M4 18v-5h5"/>',
			'layout'    => '<rect x="3" y="4.5" width="18" height="15" rx="2"/><path d="M14 4.5v15M6.5 9H11M6.5 12.5H11"/>',
			'drop'      => '<path d="M12 3.5s6 6.2 6 10.5a6 6 0 0 1-12 0c0-4.3 6-10.5 6-10.5Z"/>',
			'button'    => '<rect x="3" y="7" width="18" height="10" rx="3"/><path d="M8 12h8"/>',
			'picture'   => '<rect x="3" y="4.5" width="18" height="15" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="m4 17 5-4.5 3.5 3 3-2.5 4.5 4"/>',
			'form'      => '<rect x="4" y="3.5" width="16" height="6" rx="1.5"/><rect x="4" y="13" width="16" height="6" rx="1.5"/>',
			'letters'   => '<path d="M4.5 6.5V5h15v1.5M12 5v14M9.5 19h5"/>',
			'link'      => '<path d="M13.5 4.5h6v6M19.5 4.5 11 13M17 13.5v5a1 1 0 0 1-1 1H5.5a1 1 0 0 1-1-1V8a1 1 0 0 1 1-1h5"/>',
			'pencil'    => '<path d="m5 19 .8-3.8L16 5l3 3L8.8 18.200 5 19Z"/>',
			'sparkle'   => '<path d="M12 3.5 13.8 9l5.7 1.8-5.7 1.8L12 18.2 10.2 12.6 4.5 10.8 10.2 9 12 3.5Z"/>',
		);

		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		$classes = trim( 'kcp-icon kcp-icon--' . sanitize_html_class( $name ) . ' ' . $class );

		return sprintf(
			'<svg class="%1$s" style="--kcp-icon-size:%2$dpx" width="%2$d" height="%2$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%3$s</svg>',
			esc_attr( $classes ),
			$size,
			$paths[ $name ]
		);
	}
}

if ( ! function_exists( 'kcp_wrapper_classes' ) ) {
	/**
	 * Builds the wrapper class list for a Kanzoo interface.
	 *
	 * @param string        $context Context key: checkout|cart|account|tracking|mini-cart.
	 * @param array<string> $extra   Additional classes.
	 * @return string
	 */
	function kcp_wrapper_classes( string $context, array $extra = array() ): string {
		$design  = Settings::group( 'design' );
		$classes = array_merge(
			array(
				'kcp-page',
				'kcp-' . sanitize_html_class( $context ),
				'kcp-theme-' . sanitize_html_class( get_template() ),
				'kcp-width-' . sanitize_html_class( (string) ( $design['page_width_mode'] ?? 'contained' ) ),
				'kcp-shadow-' . sanitize_html_class( (string) ( $design['shadow'] ?? 'none' ) ),
			),
			$extra
		);

		if ( \Kanzoo\CommercePages\Sanitizer::bool( $design['style_isolation'] ?? false ) ) {
			$classes[] = 'kcp-isolated';
		}

		if ( is_rtl() ) {
			$classes[] = 'kcp-rtl';
		}

		/**
		 * Filters the wrapper classes for a Kanzoo page.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string> $classes Class names.
		 * @param string        $context Context key.
		 */
		$classes = (array) apply_filters( 'kcp_page_wrapper_classes', $classes, $context );
		$classes = array_filter( array_map( 'sanitize_html_class', array_unique( $classes ) ) );

		return implode( ' ', $classes );
	}
}

if ( ! function_exists( 'kcp_open_wrapper' ) ) {
	/**
	 * Prints the opening tags of a Kanzoo interface.
	 *
	 * The inner element is the CSS container every layout rule measures, so the interface
	 * follows the space the theme gives it and not the width of the browser. It has to be a
	 * second element: a container cannot size itself from its content, and the outer element
	 * holds the width open where the theme or page builder shrinks a box to fit.
	 *
	 * @since 1.4.0
	 *
	 * @param string        $context Context key: checkout|cart|account|tracking.
	 * @param array<string> $extra   Additional classes.
	 * @return void
	 */
	function kcp_open_wrapper( string $context, array $extra = array() ): void {
		printf( '<div class="%s"><div class="kcp-fit">', esc_attr( kcp_wrapper_classes( $context, $extra ) ) );
	}
}

if ( ! function_exists( 'kcp_close_wrapper' ) ) {
	/**
	 * Prints the closing tags of a Kanzoo interface.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	function kcp_close_wrapper(): void {
		echo '</div></div>';
	}
}

if ( ! function_exists( 'kcp_notice' ) ) {
	/**
	 * Renders a namespaced inline notice.
	 *
	 * @param string $message Already translated message. HTML allowed via wp_kses_post.
	 * @param string $type    info|success|warning|error.
	 * @return string
	 */
	function kcp_notice( string $message, string $type = 'info' ): string {
		$type  = in_array( $type, array( 'info', 'success', 'warning', 'error' ), true ) ? $type : 'info';
		$icons = array(
			'info'    => 'info',
			'success' => 'check',
			'warning' => 'alert',
			'error'   => 'alert',
		);

		return sprintf(
			'<div class="kcp-notice kcp-notice--%1$s" role="%2$s">%3$s<div class="kcp-notice__text">%4$s</div></div>',
			esc_attr( $type ),
			'error' === $type ? 'alert' : 'status',
			kcp_icon( $icons[ $type ], 18 ),
			wp_kses_post( $message )
		);
	}
}

if ( ! function_exists( 'kcp_shipping_method_note' ) ) {
	/**
	 * Returns what other plugins add to the name of a delivery method, such as "arrives in 2 days".
	 *
	 * They add it to one text that holds the name and the price. The Kanzoo pages show those two
	 * apart, so only the addition is of interest.
	 *
	 * @since 1.4.0
	 *
	 * @param WC_Shipping_Rate $method Delivery method.
	 * @return string HTML that still has to be escaped, empty when nothing was added.
	 */
	function kcp_shipping_method_note( $method ): string {
		$before = '';
		$catch  = static function ( $label ) use ( &$before ) {
			$before = (string) $label;

			return $label;
		};

		add_filter( 'woocommerce_cart_shipping_method_full_label', $catch, PHP_INT_MIN );
		$after = (string) wc_cart_totals_shipping_method_label( $method );
		remove_filter( 'woocommerce_cart_shipping_method_full_label', $catch, PHP_INT_MIN );

		if ( '' === $before || $after === $before || ! str_contains( $after, $before ) ) {
			return '';
		}

		return trim( str_replace( $before, ' ', $after ) );
	}
}
