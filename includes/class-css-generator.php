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
	 * Selector suffix that gives a rule the weight of two ids. It matches every element.
	 */
	private const WEIGHT = ':not(#kcp):not(#k)';

	/**
	 * Pattern for a CSS comment. This and the next one never step back, so long input is no problem.
	 */
	private const CSS_COMMENT = '/\*[^*]*+(?:\*(?!/)[^*]*+)*+\*/';

	/**
	 * Pattern for a CSS string. It ends at the line, unless the line break is escaped.
	 */
	private const CSS_STRING = '"(?:[^"\\\\\n]++|\\\\.)*+"|\'(?:[^\'\\\\\n]++|\\\\.)*+\'';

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

		// Pale versions for boxes and rings. On a dark design they have to be dark.
		$background = (string) $design['color_content_bg'];

		$vars['--kcp-color-accent-soft'] = self::mix( (string) $design['color_accent'], $background, 0.92 );
		$vars['--kcp-color-error-soft']  = self::mix( (string) $design['color_error'], $background, 0.93 );
		$vars['--kcp-color-success-soft'] = self::mix( (string) $design['color_success'], $background, 0.93 );
		$vars['--kcp-color-warning-soft'] = self::mix( (string) $design['color_warning'], $background, 0.93 );
		$vars['--kcp-color-border-soft'] = self::mix( (string) $design['color_border'], $background, 0.5 );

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
			$css .= "\n/* Custom CSS */\n" . self::raise_custom_css( $custom ) . "\n";
		}

		/**
		 * Filters the generated design stylesheet.
		 *
		 * @since 1.0.0
		 *
		 * @param string                            $css      Generated CSS.
		 * @param array<string,array<string,mixed>> $settings Settings tree.
		 */
		$css = (string) apply_filters( 'kcp_generated_css', $css, $settings );

		// Older WordPress versions print inline CSS as it is. `<\/` means the same to a browser's CSS
		// reader, and can not close the style element.
		return str_ireplace( '</style', '<\/style', $css );
	}

	/**
	 * Gives the shop's own CSS the same weight as the plugin's rules.
	 *
	 * The plugin's selectors carry `:not(#kcp):not(#k)`. It always matches, and it outranks
	 * the theme rules written for WooCommerce, which often use `#order_review` or `#payment`.
	 * Adding the same to every Custom CSS selector keeps the balance the shop wrote it for:
	 * what used to win still wins, in the same order. The rest of the shop, such as a search
	 * form in the header, gets the rule exactly as it was written.
	 *
	 * @since 1.4.0
	 *
	 * @param string $css Custom CSS.
	 * @return string
	 */
	public static function raise_custom_css( string $css ): string {
		// Comments, strings and addresses are matched first so a brace or comma inside them means nothing.
		$parts = preg_split( '#(' . self::CSS_COMMENT . '|' . self::CSS_STRING . '|\burl\(\s*+(?!["\'])[^)]*+\)|[{};])#si', $css, -1, PREG_SPLIT_DELIM_CAPTURE );

		if ( ! is_array( $parts ) ) {
			return $css;
		}

		$out    = '';
		$buffer = '';
		$stack  = array();

		foreach ( $parts as $part ) {
			if ( '{' === $part ) {
				$prelude = (string) preg_replace( '#' . self::CSS_COMMENT . '#s', '', $buffer );
				$at_rule = str_starts_with( trim( $prelude ), '@' );
				$frames  = $stack && false !== stripos( (string) end( $stack ), 'keyframes' );
				$as_is   = $at_rule || $frames || in_array( 'rule', $stack, true );

				$out    .= ( $as_is ? $buffer : self::raise_selectors( $prelude ) ) . '{';
				$stack[] = $at_rule ? trim( $prelude ) : 'rule';
				$buffer  = '';
			} elseif ( '}' === $part ) {
				$out   .= $buffer . '}';
				$buffer = '';
				array_pop( $stack );
			} elseif ( ';' === $part ) {
				$out   .= $buffer . ';';
				$buffer = '';
			} else {
				$buffer .= $part;
			}
		}

		return $out . $buffer;
	}

	/**
	 * Adds the weight to each selector of a list.
	 *
	 * @param string $list Selector list, exactly as written.
	 * @return string
	 */
	private static function raise_selectors( string $list ): string {
		$parts  = preg_split( '#(' . self::CSS_STRING . '|\\\\.|[(),\[\]])#s', $list, -1, PREG_SPLIT_DELIM_CAPTURE );
		$depth  = 0;
		$out    = '';
		$buffer = '';

		foreach ( is_array( $parts ) ? $parts : array( $list ) as $part ) {
			if ( '(' === $part || '[' === $part ) {
				++$depth;
			} elseif ( ')' === $part || ']' === $part ) {
				--$depth;
			}

			if ( ',' === $part && 0 === $depth ) {
				$out   .= self::raise_selector( $buffer ) . ',';
				$buffer = '';
				continue;
			}

			$buffer .= $part;
		}

		return $out . self::raise_selector( $buffer );
	}

	/**
	 * Adds the weight to one selector, in front of a pseudo-element if it ends in one.
	 *
	 * @param string $selector Selector.
	 * @return string
	 */
	private static function raise_selector( string $selector ): string {
		$text = trim( $selector );

		if ( '' === $text ) {
			return $selector;
		}

		$before = substr( $selector, 0, strlen( $selector ) - strlen( ltrim( $selector ) ) );
		$after  = substr( $selector, strlen( rtrim( $selector ) ) );
		$pseudo = '';

		if ( 1 === preg_match( '#(?:::[\w-]++(?:\([^)]*+\))?(?::[\w-]++(?:\([^)]*+\))?)*+|:(?:before|after|first-line|first-letter))$#i', $text, $match ) ) {
			$pseudo = $match[0];
		}

		$written = substr( $text, 0, strlen( $text ) - strlen( $pseudo ) );
		$subject = '' === $written ? '*' : $written;

		if ( preg_match( '/\.kcp-page(?![\w-])/', $subject ) ) {
			return $before . $subject . self::WEIGHT . $pseudo . $after;
		}

		// Any other rule keeps its old weight outside the page: `input` is also the search form in the
		// header, and `.kcp-active a` is the menu.
		return $before . $text . ',' . $subject . ':where(.kcp-page,.kcp-page *)' . self::WEIGHT . $pseudo . $after;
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
			$css .= ".kcp-rtl .kcp-checkout__grid{direction:ltr}\n.kcp-rtl .kcp-checkout__grid>*{direction:rtl}\n";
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
			".kcp-checkout{position:relative}\n.kcp-checkout::before{content:\"\";position:absolute;inset:0;z-index:0;pointer-events:none;background-image:url(%s);background-position:%s;background-size:%s;background-repeat:%s;opacity:%s}\n.kcp-checkout>*{position:relative}\n",
			esc_url_raw( $url ),
			esc_attr( (string) ( $checkout['bg_position'] ?? 'center center' ) ),
			esc_attr( (string) ( $checkout['bg_size'] ?? 'cover' ) ),
			esc_attr( (string) ( $checkout['bg_repeat'] ?? 'no-repeat' ) ),
			rtrim( rtrim( number_format( $opacity, 2, '.', '' ), '0' ), '.' ) ?: '0'
		);
	}

	/**
	 * The breakpoint `public/css/kcp-responsive.css` is written for.
	 */
	private const SOURCE_BREAKPOINT = 900;

	/**
	 * The widest a page can be and still be shown in one column.
	 *
	 * Less than what themes give a page on a computer, so that a computer always gets two.
	 */
	public const MAX_BREAKPOINT = 1000;

	/**
	 * Rules for narrow spaces, measured on the space the page is given.
	 *
	 * They live in `public/css/kcp-responsive.css` and are part of the generated stylesheet
	 * because a container query cannot read a custom property, so the breakpoint setting has
	 * to be written into the rules themselves. Browsers without container queries get the same
	 * rules measured on the screen.
	 *
	 * @param int $breakpoint Breakpoint in pixels.
	 * @return string
	 */
	private static function responsive_css( int $breakpoint ): string {
		$breakpoint = max( 480, min( self::MAX_BREAKPOINT, $breakpoint ) );
		$rules      = self::responsive_rules();

		if ( '' === $rules ) {
			return '';
		}

		$rules = (string) preg_replace( '/\(max-width:\s*' . self::SOURCE_BREAKPOINT . 'px\)/', '(max-width:' . $breakpoint . 'px)', $rules );

		// The same test as in kcp-frontend.css, turned around: exactly the browsers it leaves out.
		return $rules . "\n@supports not ((container-type:inline-size) and (writing-mode:sideways-lr)){\n" . str_replace( '@container', '@media', $rules ) . "\n}\n";
	}

	/**
	 * Reads the narrow layout rules that ship with the plugin.
	 *
	 * @return string
	 */
	private static function responsive_rules(): string {
		$base = KCP_PLUGIN_DIR . 'public/css/kcp-responsive';

		foreach ( array( '.min.css', '.css' ) as $suffix ) {
			if ( is_readable( $base . $suffix ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of this plugin, not a remote one.
				$rules = trim( (string) file_get_contents( $base . $suffix ) );

				return '.css' === $suffix ? trim( (string) preg_replace( '#/\*.*?\*/#s', '', $rules ) ) : $rules;
			}
		}

		return '';
	}

	/**
	 * Mixes a colour with the background it is used on.
	 *
	 * @param string $hex        Hex colour.
	 * @param string $background Hex colour behind it.
	 * @param float  $amount     0 = the colour itself, 1 = the background.
	 * @return string
	 */
	private static function mix( string $hex, string $background, float $amount ): string {
		$colour = self::channels( $hex );
		$behind = self::channels( $background ) ?? array( 255, 255, 255 );

		if ( null === $colour ) {
			$colour = $behind;
		}

		$parts = array();

		foreach ( $colour as $index => $channel ) {
			$parts[] = str_pad( dechex( (int) round( $channel + ( $behind[ $index ] - $channel ) * $amount ) ), 2, '0', STR_PAD_LEFT );
		}

		return '#' . implode( '', $parts );
	}

	/**
	 * Splits a hex colour into red, green and blue.
	 *
	 * @param string $hex Hex colour.
	 * @return array<int,int>|null Null when it is not one.
	 */
	private static function channels( string $hex ): ?array {
		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return null;
		}

		return array_map( 'hexdec', str_split( $hex, 2 ) );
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
