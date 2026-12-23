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
	 * The column of the order summary in the Modern layout.
	 */
	private const SPLIT_ASIDE = '.kcp-checkout__grid--split:not(#kcp):not(#k)>.kcp-checkout__aside';

	/**
	 * Boxes painted with the summary background. A text in them has to be readable on it.
	 *
	 * The box for an empty list of orders or downloads is an info too, with the background of the page.
	 */
	private const SUMMARY_BOXES = array( '.kcp-summary', '.kcp-cart__totals-card', '.kcp-classic__panel', '.kcp-classic__login', '.kcp-login-panel', '.kcp-tracking__summary', '.kcp-order-overview', '.kcp-notice--info', '.woocommerce-info:not(.woocommerce-message):not(.kcp-empty)' );

	/**
	 * Other parts with that background: table heads, and what gets it under the mouse or the Tab key.
	 */
	private const SUMMARY_SPOTS = array( '.kcp-orders thead th', '.kcp-order-details__table thead th', '.kcp-checkout__inner>#order_review>.shop_table thead th', '.kcp-button--secondary:hover', '.kcp-button--secondary:focus', '.kcp-qty__button:hover', '.kcp-qty__button:focus', '.kcp-account-nav__item:not(.is-active) .kcp-account-nav__link:hover', '.kcp-account-nav__item:not(.is-active) .kcp-account-nav__link:focus' );

	/**
	 * Parts inside those boxes with a background of their own, which keep the normal colours.
	 */
	private const SUMMARY_INSETS = array( '.kcp-radio-group', '.kcp-payment__methods', '.payment_box', '.kcp-line__media', '.kcp-coupon__item', '.kcp-badge', '.kcp-notice--error', '.kcp-notice--success', '.kcp-notice--warning', '.woocommerce-error', '.woocommerce-message' );

	/**
	 * The fields in them, and the small labels that lie on a field.
	 */
	private const SUMMARY_FIELDS = array( 'input:not([type="checkbox"]):not([type="radio"])', 'select', 'textarea', '.select2-container', '.form-row label:not(.kcp-checkbox):not(.checkbox):not(.radio):not(.woocommerce-form__label-for-checkbox)' );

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
			if ( '' !== $family && Sanitizer::bool( $design['google_font_enable'] ?? false ) ) {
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

		$css .= self::summary_css( $vars, (string) ( $design['custom_css'] ?? '' ) );
		$css .= self::page_css( (string) $design['color_page_bg'] );
		$css .= self::layout_css( $settings );
		$css .= self::background_css( $checkout );
		$css .= self::responsive_css( (int) $design['mobile_breakpoint'], Sanitizer::bool( $checkout['reverse_columns'] ?? false ) );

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
		$boxes  = 0; // How deep the rule for tick boxes that is being read is, or 0.

		foreach ( $parts as $part ) {
			if ( '{' === $part ) {
				$prelude = (string) preg_replace( '#' . self::CSS_COMMENT . '#s', '', $buffer );
				$at_rule = str_starts_with( trim( $prelude ), '@' );
				$frames  = $stack && false !== stripos( (string) end( $stack ), 'keyframes' );
				$as_is   = $at_rule || $frames || in_array( 'rule', $stack, true );

				$out    .= ( $as_is ? $buffer : self::raise_selectors( $prelude ) ) . '{';
				$stack[] = $at_rule ? trim( $prelude ) : 'rule';
				$buffer  = '';

				if ( ! $as_is && self::is_for_boxes( $prelude ) ) {
					$boxes = count( $stack );
				}
			} elseif ( '}' === $part ) {
				$out   .= ( $boxes ? self::raise_look( $buffer ) : $buffer ) . '}';
				$buffer = '';
				$boxes  = count( $stack ) === $boxes ? 0 : $boxes;
				array_pop( $stack );
			} elseif ( ';' === $part ) {
				$out   .= ( $boxes ? self::raise_look( $buffer ) : $buffer ) . ';';
				$buffer = '';
			} else {
				$buffer .= $part;
			}
		}

		return $out . $buffer;
	}

	/**
	 * Whether a rule is about the tick boxes and round buttons of the Kanzoo pages.
	 *
	 * @param string $list Selector list.
	 * @return bool
	 */
	private static function is_for_boxes( string $list ): bool {
		return 1 === preg_match( '#checkbox|radio#i', $list ) && 1 !== preg_match( '#(?:^|,)(?![^,]*\.kcp-)#', $list );
	}

	/**
	 * Lets the shop's own look of a tick box win.
	 *
	 * The plugin shows the real boxes with `!important`, because many themes hide them that way.
	 *
	 * @param string $declaration One declaration.
	 * @return string
	 */
	private static function raise_look( string $declaration ): string {
		$text = trim( (string) preg_replace( '#' . self::CSS_COMMENT . '#s', '', $declaration ) );

		if ( 1 !== preg_match( '#^(?:-webkit-appearance|appearance|opacity|visibility)\s*:#i', $text ) || 1 === preg_match( '#!\s*important$#i', $text ) ) {
			return $declaration;
		}

		return rtrim( $declaration ) . ' !important';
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

			// The line and the space beside it stay between the columns when these change places.
			$css .= self::SPLIT_ASIDE . "{padding-inline:0 var(--kcp-aside-gap)}\n" . self::SPLIT_ASIDE . "::after{inset-inline:auto 0}\n";
		}

		$logo_width = absint( $settings['checkout']['logo_width'] ?? 0 );
		if ( $logo_width > 0 ) {
			$css .= '.kcp-checkout__logo img{max-width:min(100%,' . $logo_width . "px)}\n";
		}

		if ( ! empty( $settings['design']['style_isolation'] ) ) {
			$css .= ".kcp-isolated,.kcp-isolated *{box-sizing:border-box}\n";
			$css .= ".kcp-isolated p,.kcp-isolated ul,.kcp-isolated ol,.kcp-isolated li,.kcp-isolated h1,.kcp-isolated h2,.kcp-isolated h3,.kcp-isolated h4,.kcp-isolated table,.kcp-isolated th,.kcp-isolated td{margin:0;padding:0;border:0;background:none;font-family:inherit;letter-spacing:normal;text-transform:none}\n";
			$css .= ".kcp-isolated table{border-collapse:collapse;width:100%}\n";
		}

		return $css . self::quiet_css( (string) ( $settings['design']['custom_css'] ?? '' ) );
	}

	/**
	 * Keeps text links and small buttons from looking like the theme's big ones.
	 *
	 * Some themes give every button their colour with `!important`, which nothing else can take
	 * away again. "Log in" is then a coloured block, and so are the plus and minus of a quantity.
	 * The buttons that are meant to stand out keep the colour of the theme.
	 *
	 * @since 1.6.0
	 *
	 * @param string $custom The shop's Custom CSS. What it styles itself is left to it.
	 * @return string
	 */
	private static function quiet_css( string $custom ): string {
		$bare  = 'background:none;border:0;box-shadow:none;padding:0;color:var(--kcp-color-';
		$parts = array(
			'.kcp-link'                => $bare . 'accent)',
			'.kcp-auth__tab'           => 'background:none;color:var(--kcp-tab-color,var(--kcp-color-muted))',
			'.kcp-summary__toggle'     => $bare . 'accent)',
			'.kcp-qty__button'         => $bare . 'text)',
			'.kcp-password__toggle'    => $bare . 'muted)',
			'.kcp-button--ghost'       => 'background:none;border-color:transparent;box-shadow:none;color:var(--kcp-color-secondary)',
			'.kcp-account-nav__toggle' => 'background:var(--kcp-color-content-bg);border:1px solid var(--kcp-color-border);box-shadow:none;color:var(--kcp-color-text)',
			'.kcp-qty input.qty'       => 'width:56px;border:0;background:none;color:var(--kcp-color-text)',
		);
		$css   = '';

		// The links WooCommerce prints as buttons in its messages, such as "View cart".
		foreach ( array( 'message', 'info', 'error' ) as $kind ) {
			$parts[ '.woocommerce-' . $kind . ' .button:not(.kcp-button)' ] = 'background:none;border:0;box-shadow:none;padding:0;color:inherit';
		}

		foreach ( $parts as $selector => $look ) {
			if ( 1 !== preg_match( '/' . preg_quote( explode( ' ', $selector )[0], '/' ) . '(?![\w-])/', $custom ) ) {
				$css .= '.kcp-page:not(#kcp):not(#k) ' . $selector . '{' . str_replace( ';', '!important;', $look ) . "!important}\n";
			}
		}

		return $css;
	}

	/**
	 * Makes text readable where it stands on the summary background.
	 *
	 * That background is not only behind the order summary, which has text colours of its own, but
	 * also behind the parts listed at the top, which use the normal ones. On a dark summary those
	 * are dark on dark. Shops where they can be read get nothing from here.
	 *
	 * @since 1.5.0
	 *
	 * @param array<string,string> $vars   Custom properties of the page.
	 * @param string               $custom The shop's Custom CSS.
	 * @return string
	 */
	private static function summary_css( array $vars, string $custom ): string {
		// A shop that sets these itself shows other colours than its settings say.
		if ( 1 === preg_match( '/--kcp-color-[\w-]+\s*:/', $custom ) ) {
			return '';
		}

		$colour = static fn( string $name ): string => (string) ( $vars[ '--kcp-color-' . $name ] ?? '' );
		$behind = $colour( 'summary-bg' );
		$lost   = false;

		foreach ( array( 'text' => 3, 'heading' => 3, 'muted' => 2 ) as $name => $least ) {
			// A colour that is just as pale on the page was meant to be pale.
			$on_page = max( self::contrast( $colour( $name ), $colour( 'page-bg' ) ), self::contrast( $colour( $name ), $colour( 'content-bg' ) ) );
			$lost    = $lost || ( $on_page >= 3 && self::contrast( $colour( $name ), $behind ) < $least );
		}

		if ( ! $lost ) {
			return '';
		}

		$first = static function ( array $names, string $otherwise ) use ( $colour, $behind ): string {
			foreach ( $names as $name ) {
				if ( self::contrast( $colour( $name ), $behind ) >= 3 ) {
					return $colour( $name );
				}
			}

			return $otherwise;
		};

		$text  = $first( array( 'summary-text', 'text' ), self::contrast( '#ffffff', $behind ) > self::contrast( '#000000', $behind ) ? '#ffffff' : '#000000' );
		$muted = self::lift( $first( array( 'summary-muted', 'muted' ), self::mix( $text, $behind, 0.3 ) ), $text, $behind );
		$spots = array(
			'--kcp-color-text'  => $text,
			'--kcp-color-muted' => $muted,
		);
		$boxes = array(
			'--kcp-color-heading'   => $first( array( 'heading' ), $text ),
			'--kcp-color-secondary' => $muted,
		);

		foreach ( array( 'accent', 'error', 'success', 'warning' ) as $name ) {
			$boxes[ '--kcp-color-' . $name ] = self::lift( $colour( $name ), $text, $behind );
		}

		// Lines that are quiet on the page can be gone, or glaring, on this background.
		$line = self::contrast( $colour( 'border' ), $behind );

		if ( $line < 1.2 || ( $line > 4 && self::contrast( $colour( 'border' ), $colour( 'page-bg' ) ) < 2 ) ) {
			$boxes['--kcp-color-border']      = self::mix( $text, $behind, 0.8 );
			$boxes['--kcp-color-border-soft'] = self::mix( $text, $behind, 0.9 );
		}

		$normal = array_intersect_key( $vars, $spots + $boxes );

		$boxes['--kcp-color-summary-text']  = $text;
		$boxes['--kcp-color-summary-muted'] = $muted;
		$boxes['color']                     = 'var(--kcp-color-text)';

		// A shop that gave a box another background itself has chosen its text colour for that one.
		$list = implode(
			',',
			array_filter(
				self::SUMMARY_BOXES,
				static fn( string $box ): bool => 1 !== preg_match( '/' . preg_quote( explode( ':', $box )[0], '/' ) . '(?![\w-])[^\s,{}>+~]*\s*(?:,[^{}]*)?\{[^{}]*\bbackground/i', $custom )
			)
		);
		$rule = static function ( string $selector, array $values ): string {
			$css = '';
			foreach ( $values as $name => $value ) {
				$css .= $name . ':' . $value . ';';
			}

			return ':where(' . self::SCOPE . ' ' . $selector . ')' . self::WEIGHT . '{' . rtrim( $css, ';' ) . "}\n";
		};
		$inset = implode( ',', self::SUMMARY_INSETS );

		$css  = $rule( ':where(' . $list . ',' . implode( ',', self::SUMMARY_SPOTS ) . ')', $spots );
		$css .= $rule( ':where(' . $list . ')', $boxes );
		$css .= $rule( ':where(' . $list . ') :where(' . $inset . ',' . implode( ',', self::SUMMARY_FIELDS ) . ')', $normal );
		$css .= $rule( ':where(' . $list . ') :where(' . $inset . ')', array( 'color' => 'var(--kcp-color-text)' ) );

		if ( self::contrast( $colour( 'button-bg' ), $behind ) < 1.5 ) {
			// A button in the colour of the box shows no shape without an edge.
			$css .= str_replace( self::WEIGHT, self::WEIGHT . ':not(.k)', $rule( ':where(' . $list . ') :where(.button,.kcp-button):not(.kcp-button--secondary):not(.kcp-button--ghost)', array( 'border-color' => 'var(--kcp-color-button-text)' ) ) );
		}

		// WooCommerce's styles for Twenty Twenty-One use !important on these two.
		$theme = '.kcp-theme-twentytwentyone .kcp-account-nav__item:not(.is-active) .kcp-account-nav__link';
		$css  .= $rule( ':where(.kcp-theme-twentytwentyone .kcp-shipping-calc__actions .kcp-button,' . $theme . ':hover,' . $theme . ':focus)', array( 'color' => 'var(--kcp-color-text)!important' ) );

		// Browsers leave backgrounds out on paper, so there the summary is part of the page.
		$paper = '--kcp-color-summary-bg:' . $colour( 'content-bg' ) . ';--kcp-color-summary-text:' . $colour( 'text' ) . ';--kcp-color-summary-muted:' . $colour( 'muted' );

		return '@media screen{' . $css . "}\n@media print{" . self::SCOPE . '{' . $paper . "}}\n";
	}

	/**
	 * Room around a page with a background of its own.
	 *
	 * Without it, boxes and words touch the edge of the colour in a theme that is not painted alike.
	 *
	 * @since 1.6.0
	 *
	 * @param string $colour Background of the page; empty when the theme shows through.
	 * @return string
	 */
	private static function page_css( string $colour ): string {
		if ( in_array( strtolower( $colour ), array( '', '#fff', '#ffffff' ), true ) ) {
			return '';
		}

		$page = self::SCOPE . ':not(.kcp-mini-cart)';

		return $page . '{border-radius:var(--kcp-radius)}' . $page . ">.kcp-fit{padding:clamp(16px,4%,32px)}\n";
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
	 * @param int  $breakpoint Breakpoint in pixels.
	 * @param bool $reversed   Whether the summary comes first in the Modern layout.
	 * @return string
	 */
	private static function responsive_css( int $breakpoint, bool $reversed = false ): string {
		$breakpoint = max( 480, min( self::MAX_BREAKPOINT, $breakpoint ) );
		$rules      = self::responsive_rules();

		if ( '' === $rules ) {
			return '';
		}

		if ( $reversed ) {
			$rules .= "\n@container (max-width:" . self::SOURCE_BREAKPOINT . 'px){' . self::SPLIT_ASIDE . '{padding-inline-end:0}}';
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
	 * Moves a colour towards another one until it can be read.
	 *
	 * @param string $hex        Hex colour.
	 * @param string $towards    Hex colour of a text that can be read.
	 * @param string $background Hex colour behind both.
	 * @return string
	 */
	private static function lift( string $hex, string $towards, string $background ): string {
		for ( $step = 0; $step < 10; ++$step ) {
			$colour = self::mix( $hex, $towards, $step / 10 );

			if ( self::contrast( $colour, $background ) >= 4.5 ) {
				return $colour;
			}
		}

		return $towards;
	}

	/**
	 * Contrast between two colours as the accessibility guidelines (WCAG) count it.
	 *
	 * @param string $one   Hex colour.
	 * @param string $other Hex colour.
	 * @return float From 1, the same, to 21, black on white. 21 as well when one is not a hex colour.
	 */
	private static function contrast( string $one, string $other ): float {
		$light = array();

		foreach ( array( self::channels( $one ), self::channels( $other ) ) as $channels ) {
			if ( null === $channels ) {
				return 21.0;
			}

			$parts = array_map(
				static fn( int $channel ): float => $channel <= 10 ? $channel / 255 / 12.92 : ( ( $channel / 255 + 0.055 ) / 1.055 ) ** 2.4,
				$channels
			);

			$light[] = 0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2] + 0.05;
		}

		return max( $light ) / min( $light );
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

		$url = trailingslashit( $uploads['baseurl'] ) . self::CACHE_DIR;

		return array(
			'path' => trailingslashit( $uploads['basedir'] ) . self::CACHE_DIR,
			// The address comes from the settings of the site. Behind a proxy that adds https it can
			// still say http, and a browser refuses such a file on an https page.
			'url'  => is_ssl() ? set_url_scheme( $url, 'https' ) : $url,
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

		if ( ! self::write( $path, self::build() ) ) {
			return '';
		}

		return trailingslashit( $dir['url'] ) . $file;
	}

	/**
	 * Writes a file in the cache directory.
	 *
	 * Directly, as WordPress stores uploads. WP_Filesystem() is made for plugin files: where those
	 * belong to another user than the uploads it asks for FTP details, and nobody is there to
	 * answer while a page is being shown.
	 *
	 * @param string $path     File path.
	 * @param string $contents File contents.
	 * @return bool
	 */
	private static function write( string $path, string $contents ): bool {
		// Under another name first: a visitor must never be given half a stylesheet.
		$draft = $path . '.' . wp_generate_password( 8, false ) . '.tmp';

		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- see above. A full or read-only disk is no reason for a warning in the page: the design is then printed in it.
		if ( strlen( $contents ) !== @file_put_contents( $draft, $contents ) ) {
			@unlink( $draft );
			return false;
		}

		$folder = @stat( dirname( $path ) );

		if ( $folder ) {
			@chmod( $draft, $folder['mode'] & 0000666 );
		}

		if ( ! @rename( $draft, $path ) ) {
			@unlink( $draft );
			return false;
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged

		return true;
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
			self::write( $index, '' );
		}
	}

	/**
	 * Keeps the stylesheet in use for another 30 days, and removes those whose time is over.
	 *
	 * @since 1.5.1
	 *
	 * @return void
	 */
	public static function retire(): void {
		$dir = self::cache_dir();

		if ( null === $dir ) {
			return;
		}

		$path = trailingslashit( $dir['path'] ) . 'kcp-design-' . sanitize_file_name( Settings::css_version() ) . '.css';

		if ( file_exists( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- see write().
			@touch( $path );
		}

		self::clear_cache( 30 );
	}

	/**
	 * Removes generated stylesheets.
	 *
	 * @param int $keep_days Keep those that are younger than this, for pages in a page cache that
	 *                       still ask for them. 0 removes all.
	 * @return int Number of files removed.
	 */
	public static function clear_cache( int $keep_days = 0 ): int {
		$dir = self::cache_dir();

		if ( null === $dir || ! is_dir( $dir['path'] ) ) {
			return 0;
		}

		$files = glob( trailingslashit( $dir['path'] ) . 'kcp-design-*' );

		if ( ! is_array( $files ) ) {
			return 0;
		}

		$removed = 0;

		foreach ( $files as $file ) {
			if ( $keep_days > 0 && (int) filemtime( $file ) > time() - $keep_days * DAY_IN_SECONDS ) {
				continue;
			}

			wp_delete_file( $file );
			$removed += file_exists( $file ) ? 0 : 1;
		}

		return $removed;
	}
}
