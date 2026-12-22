<?php
/**
 * Settings schema and default values.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for every setting the plugin stores.
 *
 * The schema drives sanitising, import validation, the admin field renderer and the
 * CSS generator, so a field only ever needs to be declared once.
 */
final class Defaults {

	/**
	 * Cached schema.
	 *
	 * @var array<string,array<string,array<string,mixed>>>|null
	 */
	private static ?array $schema = null;

	/**
	 * Returns the full settings schema grouped by section.
	 *
	 * Each field is described by:
	 *  - type    : color|text|textarea|html|css|url|int|float|bool|select|attachment|labels
	 *  - default : default value
	 *  - label   : translated admin label
	 *  - help    : optional translated description
	 *  - choices : options for select fields
	 *  - min/max : bounds for numeric fields
	 *  - unit    : CSS unit appended when the value is emitted as a custom property
	 *  - css_var : custom property name generated from this field
	 *
	 * @return array<string,array<string,array<string,mixed>>>
	 */
	public static function schema(): array {
		if ( null !== self::$schema ) {
			return self::$schema;
		}

		self::$schema = array(
			'design'   => self::design_schema(),
			'checkout' => self::checkout_schema(),
			'cart'     => self::cart_schema(),
			'account'  => self::account_schema(),
			'tracking' => self::tracking_schema(),
			'legal'    => self::legal_schema(),
			'advanced' => self::advanced_schema(),
		);

		return self::$schema;
	}

	/**
	 * Returns the default value tree.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all(): array {
		$defaults = array();

		foreach ( self::schema() as $group => $fields ) {
			$defaults[ $group ] = array();
			foreach ( $fields as $key => $field ) {
				$defaults[ $group ][ $key ] = $field['default'];
			}
		}

		return $defaults;
	}

	/**
	 * Returns the defaults for a single group.
	 *
	 * @param string $group Group key.
	 * @return array<string,mixed>
	 */
	public static function group( string $group ): array {
		$all = self::all();

		return $all[ $group ] ?? array();
	}

	/**
	 * Translated versions of every user facing copy default.
	 *
	 * The schema stores the untranslated reference string so that comparisons stay stable
	 * across locales. This map provides the localised equivalent that is seeded on
	 * activation and used as a runtime fallback while the string is untouched.
	 *
	 * @return array<string,string>
	 */
	public static function text_defaults(): array {
		return array(
			'checkout.contact_title'          => __( 'Contact', 'kanzoo-commerce-pages' ),
			'checkout.signin_text'            => __( 'Log in', 'kanzoo-commerce-pages' ),
			'checkout.marketing_label'        => __( 'Email me with news and offers', 'kanzoo-commerce-pages' ),
			'checkout.delivery_title'         => __( 'Delivery', 'kanzoo-commerce-pages' ),
			'checkout.shipping_title'         => __( 'Shipping method', 'kanzoo-commerce-pages' ),
			'checkout.payment_title'          => __( 'Payment', 'kanzoo-commerce-pages' ),
			'checkout.payment_help'           => __( 'All transactions are secure and encrypted.', 'kanzoo-commerce-pages' ),
			'checkout.billing_title'          => __( 'Billing address', 'kanzoo-commerce-pages' ),
			'checkout.billing_same_label'     => __( 'Same as delivery address', 'kanzoo-commerce-pages' ),
			'checkout.ship_different_label'   => __( 'Ship to a different address?', 'kanzoo-commerce-pages' ),
			'checkout.billing_different_label' => __( 'Use a different billing address', 'kanzoo-commerce-pages' ),
			'checkout.summary_title'          => __( 'Order summary', 'kanzoo-commerce-pages' ),
			'checkout.notes_title'            => __( 'Order notes', 'kanzoo-commerce-pages' ),
			'checkout.button_text'            => __( 'Pay now', 'kanzoo-commerce-pages' ),
			'checkout.trust_text'             => __( 'Secure checkout — your information is encrypted in transit.', 'kanzoo-commerce-pages' ),
			'checkout.empty_cart_text'        => __( 'Your cart is empty, so there is nothing to check out yet.', 'kanzoo-commerce-pages' ),
			'checkout.empty_cart_button_text' => __( 'Continue shopping', 'kanzoo-commerce-pages' ),
			'cart.heading_text'               => __( 'Your cart', 'kanzoo-commerce-pages' ),
			'cart.continue_text'              => __( 'Continue shopping', 'kanzoo-commerce-pages' ),
			'cart.checkout_button_text'       => __( 'Proceed to checkout', 'kanzoo-commerce-pages' ),
			'cart.empty_text'                 => __( 'Your cart is empty', 'kanzoo-commerce-pages' ),
			'cart.empty_subtext'              => __( 'Browse the shop and add something you like.', 'kanzoo-commerce-pages' ),
			'cart.empty_button_text'          => __( 'Start shopping', 'kanzoo-commerce-pages' ),
			'account.greeting_text'           => __( 'Hello, %1$s', 'kanzoo-commerce-pages' ),
			'account.login_heading'           => __( 'Sign in', 'kanzoo-commerce-pages' ),
			'account.register_heading'        => __( 'Create an account', 'kanzoo-commerce-pages' ),
			'tracking.heading'                => __( 'Track your order', 'kanzoo-commerce-pages' ),
			'tracking.instructions'           => __( 'Enter your order number and the email address used at checkout to see the latest status.', 'kanzoo-commerce-pages' ),
			'tracking.button_text'            => __( 'Track order', 'kanzoo-commerce-pages' ),
			'checkout.edit_cart_text'         => __( 'Edit cart', 'kanzoo-commerce-pages' ),
			'legal.secure_heading'            => __( 'Guaranteed safe checkout', 'kanzoo-commerce-pages' ),
			'legal.secure_caption'            => __( 'Your payment is 100% secure', 'kanzoo-commerce-pages' ),
		);
	}

	/**
	 * Returns the default tree with user facing copy localised.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function localized_all(): array {
		$defaults = self::all();

		foreach ( self::text_defaults() as $path => $text ) {
			[ $group, $key ] = explode( '.', $path, 2 );
			if ( isset( $defaults[ $group ][ $key ] ) ) {
				$defaults[ $group ][ $key ] = $text;
			}
		}

		return $defaults;
	}

	/**
	 * Design tokens shared by every interface.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function design_schema(): array {
		return array(
			'color_primary'      => array(
				'type'    => 'color',
				'default' => '#1a1a1a',
				'label'   => __( 'Primary color', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-primary',
			),
			'color_secondary'    => array(
				'type'    => 'color',
				'default' => '#5b6470',
				'label'   => __( 'Secondary color', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-secondary',
			),
			'color_accent'       => array(
				'type'    => 'color',
				'default' => '#1a56db',
				'label'   => __( 'Accent color', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Used for links, selected states and focus rings.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-accent',
			),
			'color_text'         => array(
				'type'    => 'color',
				'default' => '#1f2328',
				'label'   => __( 'Text color', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-text',
			),
			'color_text_muted'   => array(
				'type'    => 'color',
				'default' => '#6b7280',
				'label'   => __( 'Muted text color', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-muted',
			),
			'color_heading'      => array(
				'type'    => 'color',
				'default' => '#111418',
				'label'   => __( 'Heading color', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-heading',
			),
			'color_page_bg'      => array(
				'type'    => 'color',
				'default' => '#ffffff',
				'label'   => __( 'Page background', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-page-bg',
			),
			'color_content_bg'   => array(
				'type'    => 'color',
				'default' => '#ffffff',
				'label'   => __( 'Content background', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-content-bg',
			),
			'color_summary_bg'   => array(
				'type'    => 'color',
				'default' => '#fafafa',
				'label'   => __( 'Order summary background', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-summary-bg',
			),
			'color_summary_text' => array(
				'type'    => 'color',
				'default' => '#1f2328',
				'label'   => __( 'Order summary text', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Set this to a light colour when the summary background is dark.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-summary-text',
			),
			'color_summary_muted' => array(
				'type'    => 'color',
				'default' => '#6b7280',
				'label'   => __( 'Order summary muted text', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-summary-muted',
			),
			'color_border'       => array(
				'type'    => 'color',
				'default' => '#e1e3e5',
				'label'   => __( 'Border color', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-border',
			),
			'color_error'        => array(
				'type'    => 'color',
				'default' => '#c1272d',
				'label'   => __( 'Error color', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-error',
			),
			'color_success'      => array(
				'type'    => 'color',
				'default' => '#1a7f4b',
				'label'   => __( 'Success color', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-success',
			),
			'color_warning'      => array(
				'type'    => 'color',
				'default' => '#8a6116',
				'label'   => __( 'Warning color', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-warning',
			),
			'color_input_bg'     => array(
				'type'    => 'color',
				'default' => '#ffffff',
				'label'   => __( 'Input background', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-input-bg',
			),
			'color_button_bg'    => array(
				'type'    => 'color',
				'default' => '#111827',
				'label'   => __( 'Button background', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-button-bg',
			),
			'color_button_text'  => array(
				'type'    => 'color',
				'default' => '#ffffff',
				'label'   => __( 'Button text color', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-button-text',
			),
			'color_button_hover' => array(
				'type'    => 'color',
				'default' => '#1f2937',
				'label'   => __( 'Button hover color', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-button-hover',
			),
			'font_family'        => array(
				'type'    => 'select',
				'default' => 'system',
				'label'   => __( 'Font family', 'kanzoo-commerce-pages' ),
				'choices' => array(
					'system'    => __( 'System UI stack (recommended)', 'kanzoo-commerce-pages' ),
					'inherit'   => __( 'Inherit from theme', 'kanzoo-commerce-pages' ),
					'sans'      => __( 'Helvetica / Arial', 'kanzoo-commerce-pages' ),
					'serif'     => __( 'Georgia / serif', 'kanzoo-commerce-pages' ),
					'mono'      => __( 'Monospace', 'kanzoo-commerce-pages' ),
					'rounded'   => __( 'Rounded sans', 'kanzoo-commerce-pages' ),
					'custom'    => __( 'Custom stack', 'kanzoo-commerce-pages' ),
					'webfont'   => __( 'Google Font (requires consent below)', 'kanzoo-commerce-pages' ),
				),
			),
			'font_family_custom' => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Custom font stack', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Used when the font family is set to “Custom stack”. Example: "Inter", Helvetica, sans-serif', 'kanzoo-commerce-pages' ),
			),
			'google_font_enable' => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Allow loading a Google Font', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Off by default. When off, no request is ever made to fonts.googleapis.com.', 'kanzoo-commerce-pages' ),
			),
			'google_font_family' => array(
				'type'    => 'text',
				'default' => 'Inter',
				'label'   => __( 'Google Font family', 'kanzoo-commerce-pages' ),
			),
			'google_font_weights' => array(
				'type'    => 'text',
				'default' => '400;500;600;700',
				'label'   => __( 'Google Font weights', 'kanzoo-commerce-pages' ),
			),
			'font_size_base'     => array(
				'type'    => 'float',
				'default' => 15.0,
				'min'     => 11.0,
				'max'     => 22.0,
				'unit'    => 'px',
				'label'   => __( 'Base font size', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-font-size',
			),
			'font_size_heading'  => array(
				'type'    => 'float',
				'default' => 17.0,
				'min'     => 13.0,
				'max'     => 44.0,
				'unit'    => 'px',
				'label'   => __( 'Heading font size', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-font-size-heading',
			),
			'font_weight_base'   => array(
				'type'    => 'select',
				'default' => '400',
				'choices' => array(
					'300' => '300',
					'400' => '400',
					'500' => '500',
					'600' => '600',
				),
				'label'   => __( 'Base font weight', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-font-weight',
			),
			'font_weight_heading' => array(
				'type'    => 'select',
				'default' => '600',
				'choices' => array(
					'500' => '500',
					'600' => '600',
					'700' => '700',
					'800' => '800',
				),
				'label'   => __( 'Heading font weight', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-font-weight-heading',
			),
			'line_height'        => array(
				'type'    => 'float',
				'default' => 1.5,
				'min'     => 1.0,
				'max'     => 2.4,
				'label'   => __( 'Line height', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-line-height',
			),
			'radius'             => array(
				'type'    => 'float',
				'default' => 10.0,
				'min'     => 0.0,
				'max'     => 40.0,
				'unit'    => 'px',
				'label'   => __( 'Border radius', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-radius',
			),
			'radius_input'       => array(
				'type'    => 'float',
				'default' => 8.0,
				'min'     => 0.0,
				'max'     => 40.0,
				'unit'    => 'px',
				'label'   => __( 'Input border radius', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-radius-input',
			),
			'radius_button'      => array(
				'type'    => 'float',
				'default' => 8.0,
				'min'     => 0.0,
				'max'     => 60.0,
				'unit'    => 'px',
				'label'   => __( 'Button border radius', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-radius-button',
			),
			'shadow'             => array(
				'type'    => 'select',
				'default' => 'none',
				'choices' => array(
					'none' => __( 'None', 'kanzoo-commerce-pages' ),
					'sm'   => __( 'Subtle', 'kanzoo-commerce-pages' ),
					'md'   => __( 'Medium', 'kanzoo-commerce-pages' ),
					'lg'   => __( 'Large', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Box shadow', 'kanzoo-commerce-pages' ),
			),
			'container_width'    => array(
				'type'    => 'int',
				'default' => 1160,
				'min'     => 720,
				'max'     => 1800,
				'unit'    => 'px',
				'label'   => __( 'Container width', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-container',
			),
			'column_gap'         => array(
				'type'    => 'int',
				'default' => 64,
				'min'     => 0,
				'max'     => 160,
				'unit'    => 'px',
				'label'   => __( 'Column gap', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-column-gap',
			),
			'section_spacing'    => array(
				'type'    => 'int',
				'default' => 32,
				'min'     => 8,
				'max'     => 96,
				'unit'    => 'px',
				'label'   => __( 'Section spacing', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-section-gap',
			),
			'field_spacing'      => array(
				'type'    => 'int',
				'default' => 12,
				'min'     => 4,
				'max'     => 40,
				'unit'    => 'px',
				'label'   => __( 'Field spacing', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-field-gap',
			),
			'input_height'       => array(
				'type'    => 'int',
				'default' => 48,
				'min'     => 34,
				'max'     => 72,
				'unit'    => 'px',
				'label'   => __( 'Input height', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-input-height',
			),
			'button_height'      => array(
				'type'    => 'int',
				'default' => 52,
				'min'     => 36,
				'max'     => 80,
				'unit'    => 'px',
				'label'   => __( 'Button height', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-button-height',
			),
			'mobile_breakpoint'  => array(
				'type'    => 'int',
				'default' => 900,
				'min'     => 480,
				'max'     => CSS_Generator::MAX_BREAKPOINT,
				'unit'    => 'px',
				'label'   => __( 'Mobile breakpoint', 'kanzoo-commerce-pages' ),
				'help'    => __( 'When your theme gives the page less room than this, it switches to a single column. A sidebar counts: what matters is the space the page gets, not the size of the screen.', 'kanzoo-commerce-pages' ),
			),
			'style_isolation'    => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Maximum style isolation', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Neutralises inherited theme styling inside Kanzoo wrappers only. Enable if your theme fights the design.', 'kanzoo-commerce-pages' ),
			),
			'page_width_mode'    => array(
				'type'    => 'select',
				'default' => 'contained',
				'choices' => array(
					'contained' => __( 'Contained by the theme', 'kanzoo-commerce-pages' ),
					'full'      => __( 'Full width', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Page width mode', 'kanzoo-commerce-pages' ),
			),
			'dequeue_theme_checkout_styles' => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Disable theme checkout styles', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Dequeues stylesheets whose handle contains “checkout” on Kanzoo pages. Only affects Kanzoo pages.', 'kanzoo-commerce-pages' ),
			),
			'custom_css'         => array(
				'type'    => 'css',
				'default' => '',
				'label'   => __( 'Custom CSS', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Loaded after the generated stylesheet on Kanzoo pages only.', 'kanzoo-commerce-pages' ),
			),
		);
	}

	/**
	 * Checkout specific settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function checkout_schema(): array {
		return array(
			'layout'                 => array(
				'type'    => 'select',
				'default' => 'split',
				'choices' => array(
					'split'  => __( 'Two columns (split)', 'kanzoo-commerce-pages' ),
					'single' => __( 'Single column', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Desktop layout', 'kanzoo-commerce-pages' ),
			),
			'col_left_width'         => array(
				'type'    => 'int',
				'default' => 55,
				'min'     => 30,
				'max'     => 75,
				'unit'    => '%',
				'label'   => __( 'Left column width', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-col-left',
			),
			'col_right_width'        => array(
				'type'    => 'int',
				'default' => 45,
				'min'     => 25,
				'max'     => 70,
				'unit'    => '%',
				'label'   => __( 'Right column width', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-col-right',
			),
			'reverse_columns'        => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Reverse columns', 'kanzoo-commerce-pages' ),
			),
			'sticky_summary'         => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Sticky order summary', 'kanzoo-commerce-pages' ),
			),
			'show_logo'              => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Show logo', 'kanzoo-commerce-pages' ),
			),
			'logo_id'                => array(
				'type'    => 'attachment',
				'default' => 0,
				'label'   => __( 'Logo image', 'kanzoo-commerce-pages' ),
			),
			'logo_width'             => array(
				'type'    => 'int',
				'default' => 150,
				'min'     => 40,
				'max'     => 480,
				'unit'    => 'px',
				'label'   => __( 'Logo width', 'kanzoo-commerce-pages' ),
			),
			'show_breadcrumb'        => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show breadcrumb', 'kanzoo-commerce-pages' ),
			),
			'show_coupon'            => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show discount code field', 'kanzoo-commerce-pages' ),
			),
			'show_company'           => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Show company field', 'kanzoo-commerce-pages' ),
			),
			'show_order_notes'       => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show order notes', 'kanzoo-commerce-pages' ),
			),
			'show_marketing'         => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show email marketing consent checkbox', 'kanzoo-commerce-pages' ),
			),
			'show_signin'            => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show sign-in link for logged out customers', 'kanzoo-commerce-pages' ),
			),
			'show_thumbnails'        => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show product thumbnails', 'kanzoo-commerce-pages' ),
			),
			'show_qty_badge'         => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show quantity badge on thumbnails', 'kanzoo-commerce-pages' ),
			),
			'show_trust'             => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show trust message', 'kanzoo-commerce-pages' ),
			),
			'show_payment_icons'     => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show payment gateway icons', 'kanzoo-commerce-pages' ),
			),
			'heading_text'           => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Checkout heading', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave empty to hide the heading.', 'kanzoo-commerce-pages' ),
			),
			'contact_title'          => array(
				'type'    => 'text',
				'default' => 'Contact',
				'label'   => __( 'Contact section title', 'kanzoo-commerce-pages' ),
			),
			'contact_help'           => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Contact helper text', 'kanzoo-commerce-pages' ),
			),
			'signin_text'            => array(
				'type'    => 'text',
				'default' => 'Log in',
				'label'   => __( 'Sign-in link text', 'kanzoo-commerce-pages' ),
			),
			'marketing_label'        => array(
				'type'    => 'text',
				'default' => 'Email me with news and offers',
				'label'   => __( 'Marketing checkbox label', 'kanzoo-commerce-pages' ),
			),
			'delivery_title'         => array(
				'type'    => 'text',
				'default' => 'Delivery',
				'label'   => __( 'Delivery section title', 'kanzoo-commerce-pages' ),
			),
			'shipping_title'         => array(
				'type'    => 'text',
				'default' => 'Shipping method',
				'label'   => __( 'Shipping methods section title', 'kanzoo-commerce-pages' ),
			),
			'payment_title'          => array(
				'type'    => 'text',
				'default' => 'Payment',
				'label'   => __( 'Payment section title', 'kanzoo-commerce-pages' ),
			),
			'payment_help'           => array(
				'type'    => 'text',
				'default' => 'All transactions are secure and encrypted.',
				'label'   => __( 'Payment helper text', 'kanzoo-commerce-pages' ),
			),
			'billing_title'          => array(
				'type'    => 'text',
				'default' => 'Billing address',
				'label'   => __( 'Billing section title', 'kanzoo-commerce-pages' ),
			),
			'billing_mode'           => array(
				'type'    => 'select',
				'default' => 'same_default',
				'choices' => array(
					'same_default'      => __( 'Show the selector, “same as delivery” preselected', 'kanzoo-commerce-pages' ),
					'different_default' => __( 'Show the selector, “different billing address” preselected', 'kanzoo-commerce-pages' ),
					'always_full'       => __( 'No selector — always show the full billing form', 'kanzoo-commerce-pages' ),
					'hidden_same'       => __( 'No selector — always use the delivery address', 'kanzoo-commerce-pages' ),
					'wc_default'        => __( 'Hand the address forms back to WooCommerce (billing form plus its own “Ship to a different address?” checkbox)', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Billing address behaviour', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Controls how the billing address is collected when the cart also collects a delivery address. When WooCommerce does not collect a separate delivery address (virtual carts, shipping disabled, or “force shipping to billing address”) a single billing section is shown instead and this setting does not apply. A signed-in customer whose account has another billing address starts with that address, also with the first option. The last option is a genuine hand-back: WooCommerce renders both address forms itself, styled to match, and the Kanzoo address sections are not used.', 'kanzoo-commerce-pages' ),
			),
			'ship_different_label'   => array(
				'type'    => 'text',
				'default' => 'Ship to a different address?',
				'label'   => __( '“Ship to a different address” label', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Classic Checkout only. This is the checkbox that reveals the delivery address fields.', 'kanzoo-commerce-pages' ),
			),
			'billing_same_label'     => array(
				'type'    => 'text',
				'default' => 'Same as delivery address',
				'label'   => __( '“Same as delivery” option label', 'kanzoo-commerce-pages' ),
			),
			'billing_different_label' => array(
				'type'    => 'text',
				'default' => 'Use a different billing address',
				'label'   => __( '“Different billing address” option label', 'kanzoo-commerce-pages' ),
			),
			'billing_help'           => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Billing section helper text', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Optional sentence shown under the billing section title.', 'kanzoo-commerce-pages' ),
			),
			'summary_title'          => array(
				'type'    => 'text',
				'default' => 'Order summary',
				'label'   => __( 'Order summary title', 'kanzoo-commerce-pages' ),
			),
			'notes_title'            => array(
				'type'    => 'text',
				'default' => 'Order notes',
				'label'   => __( 'Order notes section title', 'kanzoo-commerce-pages' ),
			),
			'button_text'            => array(
				'type'    => 'text',
				'default' => 'Pay now',
				'label'   => __( 'Place order button text', 'kanzoo-commerce-pages' ),
			),
			'trust_text'             => array(
				'type'    => 'text',
				'default' => 'Secure checkout — your information is encrypted in transit.',
				'label'   => __( 'Trust message', 'kanzoo-commerce-pages' ),
			),
			'privacy_text'           => array(
				'type'    => 'html',
				'default' => '',
				'label'   => __( 'Privacy text (legacy)', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Deprecated in 1.3.0. If set, it is used as the legal message under Legal & Policies so existing sites keep their wording. Prefer the Legal & Policies screen.', 'kanzoo-commerce-pages' ),
			),
			'terms_text'             => array(
				'type'    => 'html',
				'default' => '',
				'label'   => __( 'Terms text (legacy)', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Deprecated in 1.3.0. This setting was never rendered by earlier versions; it is now used as a fallback legal message when no other wording is set.', 'kanzoo-commerce-pages' ),
			),
			'empty_cart_text'        => array(
				'type'    => 'text',
				'default' => 'Your cart is empty, so there is nothing to check out yet.',
				'label'   => __( 'Empty cart message', 'kanzoo-commerce-pages' ),
			),
			'empty_cart_button_text' => array(
				'type'    => 'text',
				'default' => 'Continue shopping',
				'label'   => __( 'Empty cart button text', 'kanzoo-commerce-pages' ),
			),
			'empty_cart_button_url'  => array(
				'type'    => 'url',
				'default' => '',
				'label'   => __( 'Empty cart button URL', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Defaults to the shop page.', 'kanzoo-commerce-pages' ),
			),
			'mobile_summary'         => array(
				'type'    => 'select',
				'default' => 'collapsed',
				'choices' => array(
					'collapsed' => __( 'Collapsible, collapsed by default', 'kanzoo-commerce-pages' ),
					'expanded'  => __( 'Collapsible, expanded by default', 'kanzoo-commerce-pages' ),
					'static'    => __( 'Always visible at the bottom', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Mobile order summary behaviour', 'kanzoo-commerce-pages' ),
			),
			'layout_mode'            => array(
				'type'    => 'select',
				'default' => 'modern',
				'choices' => array(
					'modern'  => __( 'Modern Checkout — split layout with a sticky order summary', 'kanzoo-commerce-pages' ),
					'classic' => __( 'Classic Checkout — familiar billing left, order and payment right', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Checkout layout', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Existing sites stay on Modern Checkout. Classic Checkout is a refined take on the familiar WooCommerce arrangement.', 'kanzoo-commerce-pages' ),
			),
			'name_mode'              => array(
				'type'    => 'select',
				'default' => 'first_last',
				'choices' => array(
					'first_last' => __( 'First name + Last name (WooCommerce standard)', 'kanzoo-commerce-pages' ),
					'full'       => __( 'Single Full name field', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Name field mode', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Full name shows one field to the customer. WooCommerce still receives a first and last name, and the exact text the customer typed is stored on the order.', 'kanzoo-commerce-pages' ),
			),
			'show_edit_cart'         => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show an “Edit cart” link in the order summary', 'kanzoo-commerce-pages' ),
			),
			'edit_cart_text'         => array(
				'type'    => 'text',
				'default' => 'Edit cart',
				'label'   => __( '“Edit cart” link text', 'kanzoo-commerce-pages' ),
			),
			'button_show_total'      => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Show the order total in the place order button', 'kanzoo-commerce-pages' ),
				'help'    => __( 'The total comes from WooCommerce and stays correct when shipping, coupons, taxes, fees or currency change.', 'kanzoo-commerce-pages' ),
			),
			'marketing_save_user'    => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Also store marketing consent on the customer account', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Only applies to logged in customers. The consent is always stored on the order itself.', 'kanzoo-commerce-pages' ),
			),
			'bg_image_id'            => array(
				'type'    => 'attachment',
				'default' => 0,
				'label'   => __( 'Background image', 'kanzoo-commerce-pages' ),
			),
			'bg_position'            => array(
				'type'    => 'select',
				'default' => 'center center',
				'choices' => array(
					'center center' => __( 'Center', 'kanzoo-commerce-pages' ),
					'top center'    => __( 'Top', 'kanzoo-commerce-pages' ),
					'bottom center' => __( 'Bottom', 'kanzoo-commerce-pages' ),
					'left center'   => __( 'Left', 'kanzoo-commerce-pages' ),
					'right center'  => __( 'Right', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Background position', 'kanzoo-commerce-pages' ),
			),
			'bg_size'                => array(
				'type'    => 'select',
				'default' => 'cover',
				'choices' => array(
					'cover'   => __( 'Cover', 'kanzoo-commerce-pages' ),
					'contain' => __( 'Contain', 'kanzoo-commerce-pages' ),
					'auto'    => __( 'Original size', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Background size', 'kanzoo-commerce-pages' ),
			),
			'bg_repeat'              => array(
				'type'    => 'select',
				'default' => 'no-repeat',
				'choices' => array(
					'no-repeat' => __( 'No repeat', 'kanzoo-commerce-pages' ),
					'repeat'    => __( 'Repeat', 'kanzoo-commerce-pages' ),
					'repeat-x'  => __( 'Repeat horizontally', 'kanzoo-commerce-pages' ),
					'repeat-y'  => __( 'Repeat vertically', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Background repeat', 'kanzoo-commerce-pages' ),
			),
			'bg_opacity'             => array(
				'type'    => 'float',
				'default' => 1.0,
				'min'     => 0.0,
				'max'     => 1.0,
				'label'   => __( 'Background opacity', 'kanzoo-commerce-pages' ),
			),
		);
	}

	/**
	 * Cart specific settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function cart_schema(): array {
		return array(
			'layout'                  => array(
				'type'    => 'select',
				'default' => 'split',
				'choices' => array(
					'split'   => __( 'Items left, totals right', 'kanzoo-commerce-pages' ),
					'stacked' => __( 'Stacked single column', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Cart layout', 'kanzoo-commerce-pages' ),
			),
			'sticky_totals'           => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Sticky totals', 'kanzoo-commerce-pages' ),
			),
			'heading_text'            => array(
				'type'    => 'text',
				'default' => 'Your cart',
				'label'   => __( 'Cart heading', 'kanzoo-commerce-pages' ),
			),
			'image_size'              => array(
				'type'    => 'int',
				'default' => 88,
				'min'     => 48,
				'max'     => 200,
				'unit'    => 'px',
				'label'   => __( 'Product image size', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-cart-thumb',
			),
			'qty_style'               => array(
				'type'    => 'select',
				'default' => 'stepper',
				'choices' => array(
					'stepper' => __( 'Stepper with + / − buttons', 'kanzoo-commerce-pages' ),
					'plain'   => __( 'Plain number input', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Quantity control style', 'kanzoo-commerce-pages' ),
			),
			'ajax_updates'            => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Update quantities and removals without reloading', 'kanzoo-commerce-pages' ),
			),
			'show_coupon'             => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show coupon field', 'kanzoo-commerce-pages' ),
			),
			'show_shipping_calculator' => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show shipping calculator', 'kanzoo-commerce-pages' ),
			),
			'show_cross_sells'        => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Show cross-sells', 'kanzoo-commerce-pages' ),
			),
			'continue_url'            => array(
				'type'    => 'url',
				'default' => '',
				'label'   => __( 'Continue shopping URL', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Defaults to the shop page.', 'kanzoo-commerce-pages' ),
			),
			'continue_text'           => array(
				'type'    => 'text',
				'default' => 'Continue shopping',
				'label'   => __( 'Continue shopping text', 'kanzoo-commerce-pages' ),
			),
			'checkout_button_text'    => array(
				'type'    => 'text',
				'default' => 'Proceed to checkout',
				'label'   => __( 'Checkout button text', 'kanzoo-commerce-pages' ),
			),
			'empty_text'              => array(
				'type'    => 'text',
				'default' => 'Your cart is empty',
				'label'   => __( 'Empty cart text', 'kanzoo-commerce-pages' ),
			),
			'empty_subtext'           => array(
				'type'    => 'text',
				'default' => 'Browse the shop and add something you like.',
				'label'   => __( 'Empty cart secondary text', 'kanzoo-commerce-pages' ),
			),
			'empty_button_text'       => array(
				'type'    => 'text',
				'default' => 'Start shopping',
				'label'   => __( 'Empty cart button text', 'kanzoo-commerce-pages' ),
			),
			'empty_button_url'        => array(
				'type'    => 'url',
				'default' => '',
				'label'   => __( 'Empty cart button URL', 'kanzoo-commerce-pages' ),
			),
		);
	}

	/**
	 * My Account settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function account_schema(): array {
		return array(
			'nav_style'            => array(
				'type'    => 'select',
				'default' => 'sidebar',
				'choices' => array(
					'sidebar' => __( 'Sidebar', 'kanzoo-commerce-pages' ),
					'tabs'    => __( 'Horizontal tabs', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Navigation style', 'kanzoo-commerce-pages' ),
			),
			'sidebar_position'     => array(
				'type'    => 'select',
				'default' => 'left',
				'choices' => array(
					'left'  => __( 'Left', 'kanzoo-commerce-pages' ),
					'right' => __( 'Right', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Sidebar position', 'kanzoo-commerce-pages' ),
			),
			'mobile_nav'           => array(
				'type'    => 'select',
				'default' => 'dropdown',
				'choices' => array(
					'dropdown' => __( 'Dropdown', 'kanzoo-commerce-pages' ),
					'scroll'   => __( 'Horizontal scroller', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Mobile navigation', 'kanzoo-commerce-pages' ),
			),
			'nav_icons'            => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show navigation icons', 'kanzoo-commerce-pages' ),
			),
			'show_dashboard_cards' => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show dashboard summary cards', 'kanzoo-commerce-pages' ),
			),
			'greeting_text'        => array(
				'type'    => 'text',
				'default' => 'Hello, %1$s',
				'label'   => __( 'Greeting text', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Use %1$s for the customer display name.', 'kanzoo-commerce-pages' ),
			),
			'recent_orders'        => array(
				'type'    => 'int',
				'default' => 3,
				'min'     => 0,
				'max'     => 20,
				'label'   => __( 'Recent orders on the dashboard', 'kanzoo-commerce-pages' ),
			),
			'auth_layout'          => array(
				'type'    => 'select',
				'default' => 'split',
				'choices' => array(
					'split' => __( 'Login and register side by side', 'kanzoo-commerce-pages' ),
					'tabs'  => __( 'Tabbed', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Logged out layout', 'kanzoo-commerce-pages' ),
			),
			'login_heading'        => array(
				'type'    => 'text',
				'default' => 'Sign in',
				'label'   => __( 'Login heading', 'kanzoo-commerce-pages' ),
			),
			'register_heading'     => array(
				'type'    => 'text',
				'default' => 'Create an account',
				'label'   => __( 'Register heading', 'kanzoo-commerce-pages' ),
			),
			'nav_labels'           => array(
				'type'    => 'labels',
				'default' => array(),
				'label'   => __( 'Navigation labels', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Override the label of any account endpoint. Leave blank to keep the WooCommerce label.', 'kanzoo-commerce-pages' ),
			),
		);
	}

	/**
	 * Order tracking settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function tracking_schema(): array {
		return array(
			'heading'         => array(
				'type'    => 'text',
				'default' => 'Track your order',
				'label'   => __( 'Form heading', 'kanzoo-commerce-pages' ),
			),
			'instructions'    => array(
				'type'    => 'textarea',
				'default' => 'Enter your order number and the email address used at checkout to see the latest status.',
				'label'   => __( 'Form instructions', 'kanzoo-commerce-pages' ),
			),
			'button_text'     => array(
				'type'    => 'text',
				'default' => 'Track order',
				'label'   => __( 'Button text', 'kanzoo-commerce-pages' ),
			),
			'show_timeline'   => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show status timeline', 'kanzoo-commerce-pages' ),
			),
			'timeline_style'  => array(
				'type'    => 'select',
				'default' => 'icons',
				'choices' => array(
					'icons'   => __( 'Icons', 'kanzoo-commerce-pages' ),
					'dots'    => __( 'Dots', 'kanzoo-commerce-pages' ),
					'numbers' => __( 'Numbers', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Timeline marker style', 'kanzoo-commerce-pages' ),
			),
			'show_images'     => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show product images', 'kanzoo-commerce-pages' ),
			),
			'show_addresses'  => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show billing and shipping addresses', 'kanzoo-commerce-pages' ),
			),
			'show_notes'      => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show customer facing order notes', 'kanzoo-commerce-pages' ),
			),
			'show_customer_note' => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show the note the customer left', 'kanzoo-commerce-pages' ),
			),
		);
	}

	/**
	 * Legal and policy settings.
	 *
	 * Privacy and terms pages are inherited from WordPress and WooCommerce respectively so
	 * a store configures them in one place. Both can be overridden here when a shop needs a
	 * different page at checkout specifically.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function legal_schema(): array {
		return array(
			'privacy_source'      => array(
				'type'    => 'select',
				'default' => 'wordpress',
				'choices' => array(
					'wordpress' => __( 'Use the WordPress privacy policy page', 'kanzoo-commerce-pages' ),
					'custom'    => __( 'Choose a different page', 'kanzoo-commerce-pages' ),
					'none'      => __( 'Do not link a privacy policy', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Privacy policy source', 'kanzoo-commerce-pages' ),
			),
			'privacy_page'        => array(
				'type'    => 'page',
				'default' => 0,
				'label'   => __( 'Privacy policy page', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Only used when the source above is set to “Choose a different page”.', 'kanzoo-commerce-pages' ),
			),
			'terms_source'        => array(
				'type'    => 'select',
				'default' => 'woocommerce',
				'choices' => array(
					'woocommerce' => __( 'Use the WooCommerce terms and conditions page', 'kanzoo-commerce-pages' ),
					'custom'      => __( 'Choose a different page', 'kanzoo-commerce-pages' ),
					'none'        => __( 'Do not link terms and conditions', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Terms and conditions source', 'kanzoo-commerce-pages' ),
			),
			'terms_page'          => array(
				'type'    => 'page',
				'default' => 0,
				'label'   => __( 'Terms and conditions page', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Only used when the source above is set to “Choose a different page”.', 'kanzoo-commerce-pages' ),
			),
			'returns_page'        => array(
				'type'    => 'page',
				'default' => 0,
				'label'   => __( 'Return and refund policy page', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave unset to omit the return policy from the checkout legal message.', 'kanzoo-commerce-pages' ),
			),
			'show_message'        => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show the legal message above the place order button', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Nothing is rendered when none of the policy pages above resolve to a real page.', 'kanzoo-commerce-pages' ),
			),
			'message'             => array(
				'type'    => 'textarea',
				'default' => '',
				'label'   => __( 'Legal message', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave empty for the default wording. Use {terms}, {privacy} and {returns} where the policy links should appear.', 'kanzoo-commerce-pages' ),
			),
			'require_consent'     => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Require an explicit consent checkbox', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Off by default so updating the plugin never starts blocking orders on an existing store. When WooCommerce already requires terms acceptance, Kanzoo uses that checkbox instead of adding a second one.', 'kanzoo-commerce-pages' ),
			),
			'consent_label'       => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Consent checkbox label', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave empty for the default wording. Supports the same {terms}, {privacy} and {returns} placeholders.', 'kanzoo-commerce-pages' ),
			),
			'consent_error'       => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Consent error message', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Shown by WooCommerce when the customer submits without accepting.', 'kanzoo-commerce-pages' ),
			),
			'secure_enable'       => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Show the secure checkout section', 'kanzoo-commerce-pages' ),
			),
			'secure_heading'      => array(
				'type'    => 'text',
				'default' => 'Guaranteed safe checkout',
				'label'   => __( 'Secure checkout heading', 'kanzoo-commerce-pages' ),
			),
			'secure_image_id'     => array(
				'type'    => 'attachment',
				'default' => 0,
				'label'   => __( 'Secure checkout image', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Choose an image from the media library showing the payment or trust marks your store genuinely accepts.', 'kanzoo-commerce-pages' ),
			),
			'secure_image_width'  => array(
				'type'    => 'int',
				'default' => 320,
				'min'     => 80,
				'max'     => 900,
				'unit'    => 'px',
				'label'   => __( 'Secure checkout image maximum width', 'kanzoo-commerce-pages' ),
			),
			'secure_caption'      => array(
				'type'    => 'text',
				'default' => 'Your payment is 100% secure',
				'label'   => __( 'Secure checkout caption', 'kanzoo-commerce-pages' ),
			),
		);
	}

	/**
	 * Advanced / technical settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function advanced_schema(): array {
		return array(
			'css_mode'                => array(
				'type'    => 'select',
				'default' => 'file',
				'choices' => array(
					'file'   => __( 'Cached file in uploads (recommended)', 'kanzoo-commerce-pages' ),
					'inline' => __( 'Inline in the page head', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Generated CSS delivery', 'kanzoo-commerce-pages' ),
			),
			'respect_theme_templates' => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Let theme template overrides win', 'kanzoo-commerce-pages' ),
				'help'    => __( 'When enabled, a matching template inside your theme is used instead of the Kanzoo design. The checkout form is all or nothing: if your theme has its own, it replaces the whole Kanzoo checkout design.', 'kanzoo-commerce-pages' ),
			),
			'load_assets_everywhere'  => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Load frontend assets on every page', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Only enable if a page builder renders the shortcodes in a way the detector cannot see.', 'kanzoo-commerce-pages' ),
			),
			'use_minified_assets'     => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Use minified assets', 'kanzoo-commerce-pages' ),
			),
			'remove_data_on_uninstall' => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Delete plugin settings when the plugin is deleted', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Pages, orders and customer data are never deleted.', 'kanzoo-commerce-pages' ),
			),
		);
	}
}
