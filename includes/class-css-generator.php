<?php
/**
 * Generates the design stylesheet from the stored settings.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Turns design settings into CSS custom properties and caches the result.
 */
final class CSS_Generator {

	/**
	 * Directory name inside uploads.
	 */
	private const CACHE_DIR = 'kanzoo-commerce-pages';

	/**
	 * Selector the design tokens are declared on.
	 *
	 * Must match the selector the base stylesheet declares its fallbacks on.
	 */
	public const SCOPE = '.kcp-page';

	/**
	 * Font stacks keyed by the font_family setting.
	 *
	 * @return array<string,string>
	 */
	public static function font_stacks(): array {
		return array(
			'system'  => '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
			'inherit' => 'inherit',
			'sans'    => 'Helvetica, Arial, "Helvetica Neue", sans-serif',
			'serif'   => 'Georgia, "Times New Roman", Times, serif',
			'mono'    => 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
			'rounded' => '"Nunito Sans", "Segoe UI", ui-rounded, "Helvetica Neue", Arial, sans-serif',
		);
	}

	/**
	 * Box shadow values keyed by the shadow setting.
	 *
	 * @return array<string,string>
	 */
	private static function shadows(): array {
		return array(
			'none' => 'none',
			'sm'   => '0 1px 2px rgba(16, 24, 40, .06)',
			'md'   => '0 4px 14px rgba(16, 24, 40, .08)',
			'lg'   => '0 12px 32px rgba(16, 24, 40, .12)',
		);
	}

	/**
	 * Resolves the font stack for the current settings.
	 *
	 * @return string
	 */
	public static function font_stack(): string {
		$design = Settings::group( 'design' );
		$choice = (string) ( $design['font_family'] ?? 'system' );
		$stacks = self::font_stacks();

		if ( 'custom' === $choice ) {
			$custom = trim( (string) ( $design['font_family_custom'] ?? '' ) );
			return '' !== $custom ? self::clean_font_stack( $custom ) : $stacks['system'];
		}

		if ( 'webfont' === $choice ) {
			$family = trim( (string) ( $design['google_font_family'] ?? '' ) );
			if ( '' !== $family && ! empty( $design['google_font_enable'] ) ) {
				return '"' . self::clean_font_stack( $family ) . '", ' . $stacks['system'];
			}
			return $stacks['system'];
		}

		return $stacks[ $choice ] ?? $stacks['system'];
	}

	/**
	 * Strips characters that have no business inside a font stack.
	 *
	 * @param string $stack Raw stack.
	 * @return string
	 */
	private static function clean_font_stack( string $stack ): string {
		$stack = (string) preg_replace( '/[^a-zA-Z0-9 ,\'"\-_]/', '', $stack );

		return trim( $stack );
	}

	/**
	 * Builds the full stylesheet.
	 *
	 * @return string
	 */
	public static function build(): string {
		$settings = Settings::all();
		$design   = $settings['design'];
		$checkout = $settings['checkout'];
		$schema   = Defaults::schema();

		$vars = array();

		foreach ( array( 'design' => $design, 'checkout' => $checkout, 'cart' => $settings['cart'] ) as $group => $values ) {
			foreach ( $values as $key => $value ) {
				$field = $schema[ $group ][ $key ] ?? null;
				if ( ! $field || empty( $field['css_var'] ) ) {
					continue;
				}

				$unit = (string) ( $field['unit'] ?? '' );
				$vars[ $field['css_var'] ] = is_float( $value )
					? rtrim( rtrim( number_format( $value, 3, '.', '' ), '0' ), '.' ) . $unit
					: $value . $unit;
			}
		}

		$vars['--kcp-font']         = self::font_stack();
		$vars['--kcp-shadow']       = self::shadows()[ (string) ( $design['shadow'] ?? 'none' ) ] ?? 'none';
		$vars['--kcp-focus']        = (string) $design['color_accent'];
		$vars['--kcp-color-accent-soft'] = self::mix_with_white( (string) $design['color_accent'], 0.92 );
		$vars['--kcp-color-error-soft']  = self::mix_with_white( (string) $design['color_error'], 0.93 );
		$vars['--kcp-color-success-soft'] = self::mix_with_white( (string) $design['color_success'], 0.93 );
		$vars['--kcp-color-warning-soft'] = self::mix_with_white( (string) $design['color_warning'], 0.93 );
		$vars['--kcp-color-border-soft'] = self::mix_with_white( (string) $design['color_border'], 0.5 );

		/*
		 * The custom properties must be declared on the same selector the base stylesheet
		 * uses. `.kcp-page` is a closer ancestor than `:root` for everything inside the
		 * wrapper, so a `:root` block here would lose to the base stylesheet fallbacks and
		 * every design setting would silently do nothing. The generated sheet is enqueued
		 * after the base sheet, so equal specificity resolves in its favour.
		 */
		$css = self::SCOPE . "{\n";
		foreach ( $vars as $name => $value ) {
			$css .= "\t" . $name . ':' . $value . ";\n";
		}
		$css .= "}\n";

		$css .= self::layout_css( $settings );
		$css .= self::background_css( $checkout );
		$css .= self::responsive_css( (int) $design['mobile_breakpoint'] );

		$custom = trim( (string) ( $design['custom_css'] ?? '' ) );
		if ( '' !== $custom ) {
			$css .= "\n/* Custom CSS */\n" . $custom . "\n";
		}

		/**
		 * Filters the generated design stylesheet.
		 *
		 * @since 1.0.0
		 *
		 * @param string                            $css      Generated CSS.
		 * @param array<string,array<string,mixed>> $settings Settings tree.
		 */
		return (string) apply_filters( 'kcp_generated_css', $css, $settings );
	}

	/**
	 * Layout rules that depend on settings rather than tokens.
	 *
	 * @param array<string,array<string,mixed>> $settings Settings tree.
	 * @return string
	 */
	private static function layout_css( array $settings ): string {
		$css = '';

		if ( ! empty( $settings['checkout']['reverse_columns'] ) ) {
			$css .= ".kcp-checkout__grid{direction:rtl}\n.kcp-checkout__grid>*{direction:ltr}\n";
		}

		$logo_width = absint( $settings['checkout']['logo_width'] ?? 0 );
		if ( $logo_width > 0 ) {
			$css .= '.kcp-checkout__logo img{max-width:' . $logo_width . "px}\n";
		}

		if ( ! empty( $settings['design']['style_isolation'] ) ) {
			$css .= ".kcp-isolated,.kcp-isolated *{box-sizing:border-box}\n";
			$css .= ".kcp-isolated p,.kcp-isolated ul,.kcp-isolated ol,.kcp-isolated li,.kcp-isolated h1,.kcp-isolated h2,.kcp-isolated h3,.kcp-isolated h4,.kcp-isolated table,.kcp-isolated th,.kcp-isolated td{margin:0;padding:0;border:0;background:none;font-family:inherit;letter-spacing:normal;text-transform:none}\n";
			$css .= ".kcp-isolated table{border-collapse:collapse;width:100%}\n";
		}

		return $css;
	}

	/**
	 * Checkout background image rules.
	 *
	 * @param array<string,mixed> $checkout Checkout settings.
	 * @return string
	 */
	private static function background_css( array $checkout ): string {
		$image_id = absint( $checkout['bg_image_id'] ?? 0 );

		if ( $image_id < 1 ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $image_id, 'full' );
		if ( ! $url ) {
			return '';
		}

		$opacity = max( 0.0, min( 1.0, (float) ( $checkout['bg_opacity'] ?? 1 ) ) );

		return sprintf(
			".kcp-checkout{position:relative}\n.kcp-checkout::before{content:\"\";position:absolute;inset:0;z-index:0;pointer-events:none;background-image:url(%s);background-position:%s;background-size:%s;background-repeat:%s;opacity:%s}\n.kcp-checkout>*{position:relative;z-index:1}\n",
			esc_url_raw( $url ),
			esc_attr( (string) ( $checkout['bg_position'] ?? 'center center' ) ),
			esc_attr( (string) ( $checkout['bg_size'] ?? 'cover' ) ),
			esc_attr( (string) ( $checkout['bg_repeat'] ?? 'no-repeat' ) ),
			rtrim( rtrim( number_format( $opacity, 2, '.', '' ), '0' ), '.' ) ?: '0'
		);
	}

	/**
	 * Media query that switches the interfaces to a single column.
	 *
	 * @param int $breakpoint Breakpoint in pixels.
	 * @return string
	 */
	private static function responsive_css( int $breakpoint ): string {
		$breakpoint = max( 480, min( 1400, $breakpoint ) );

		return sprintf(
			"@media (max-width:%1\$dpx){.kcp-page .kcp-checkout__grid,.kcp-page .kcp-cart__grid,.kcp-page .kcp-account__grid{display:block}.kcp-page .kcp-summary--sticky,.kcp-page .kcp-cart__totals--sticky{position:static}.kcp-page .kcp-mobile-summary{display:block}.kcp-page .kcp-desktop-summary{display:none}}\n@media (min-width:%2\$dpx){.kcp-page .kcp-mobile-summary{display:none}}\n",
			$breakpoint,
			$breakpoint + 1
		);
	}

	/**
	 * Lightens a hex colour towards white.
	 *
	 * @param string $hex    Hex colour.
	 * @param float  $amount 0 = unchanged, 1 = white.
	 * @return string
	 */
	private static function mix_with_white( string $hex, float $amount ): string {
		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return '#ffffff';
		}

		$amount = max( 0.0, min( 1.0, $amount ) );
		$parts  = array();

		foreach ( array( 0, 2, 4 ) as $offset ) {
			$channel = (int) hexdec( substr( $hex, $offset, 2 ) );
			$parts[] = str_pad( dechex( (int) round( $channel + ( 255 - $channel ) * $amount ) ), 2, '0', STR_PAD_LEFT );
		}

		return '#' . implode( '', $parts );
	}

	/**
	 * Returns the cache directory path and URL.
	 *
	 * @return array{path:string,url:string}|null
	 */
	public static function cache_dir(): ?array {
		$uploads = wp_get_upload_dir();

		if ( ! empty( $uploads['error'] ) ) {
			return null;
		}

		return array(
			'path' => trailingslashit( $uploads['basedir'] ) . self::CACHE_DIR,
			'url'  => trailingslashit( $uploads['baseurl'] ) . self::CACHE_DIR,
		);
	}

	/**
	 * Whether the cache directory can be written to.
	 *
	 * @return bool
	 */
	public static function cache_writable(): bool {
		$dir = self::cache_dir();

		if ( null === $dir ) {
			return false;
		}

		if ( ! is_dir( $dir['path'] ) ) {
			return wp_is_writable( dirname( $dir['path'] ) );
		}

		return wp_is_writable( $dir['path'] );
	}

	/**
	 * Returns the URL of the cached stylesheet, generating it when necessary.
	 *
	 * @return string Empty string when the file could not be written.
	 */
	public static function cached_url(): string {
		$dir = self::cache_dir();

		if ( null === $dir ) {
			return '';
		}

		$file = 'kcp-design-' . sanitize_file_name( Settings::css_version() ) . '.css';
		$path = trailingslashit( $dir['path'] ) . $file;

		if ( file_exists( $path ) ) {
			return trailingslashit( $dir['url'] ) . $file;
		}

		if ( ! wp_mkdir_p( $dir['path'] ) ) {
			return '';
		}

		self::protect_directory( $dir['path'] );

		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		if ( ! $wp_filesystem || ! $wp_filesystem->put_contents( $path, self::build(), FS_CHMOD_FILE ) ) {
			return '';
		}

		return trailingslashit( $dir['url'] ) . $file;
	}

	/**
	 * Drops an index file into the cache directory.
	 *
	 * @param string $path Directory path.
	 * @return void
	 */
	private static function protect_directory( string $path ): void {
		$index = trailingslashit( $path ) . 'index.html';

		if ( ! file_exists( $index ) ) {
			global $wp_filesystem;
			if ( $wp_filesystem ) {
				$wp_filesystem->put_contents( $index, '', FS_CHMOD_FILE );
			}
		}
	}

	/**
	 * Removes every generated stylesheet.
	 *
	 * @return int Number of files removed.
	 */
	public static function clear_cache(): int {
		$dir = self::cache_dir();

		if ( null === $dir || ! is_dir( $dir['path'] ) ) {
			return 0;
		}

		$files = glob( trailingslashit( $dir['path'] ) . 'kcp-design-*.css' );

		if ( ! is_array( $files ) ) {
			return 0;
		}

		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$removed = 0;
		foreach ( $files as $file ) {
			if ( $wp_filesystem && $wp_filesystem->delete( $file ) ) {
				++$removed;
			}
		}

		return $removed;
	}
}
