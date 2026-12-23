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
	 *  - type    : color|text|textarea|html|css|url|int|float|bool|select|attachment|page|labels
	 *  - default : default value
	 *  - label   : translated admin label
	 *  - help    : optional translated description
	 *  - choices : options for select fields
	 *  - min/max : bounds for numeric fields
	 *  - unit    : CSS unit appended when the value is emitted as a custom property
	 *  - css_var : custom property name generated from this field
	 *  - retired : true for a setting that no longer does anything. It is not shown, but its
	 *              value is kept: presets, exports and older versions still know it
	 *  - placeholders : what the screen shows for a stored placeholder, as shown => stored
	 *
	 * Where a field is shown, and when, is decided by {@see Admin\Settings_Layout}. Moving a
	 * field to another group here would lose what shops have stored.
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
				'retired' => true,
				'css_var' => '--kcp-color-primary',
			),
			'color_secondary'    => array(
				'type'    => 'color',
				'default' => '#5b6470',
				'label'   => __( 'Quantity badge and small details', 'kanzoo-commerce-pages' ),
				'help'    => __( 'The small number on product pictures, and a few details such as the “Update cart” link.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-secondary',
			),
			'color_accent'       => array(
				'type'    => 'color',
				'default' => '#1a56db',
				'label'   => __( 'Link and highlight color', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Links, ticks, the chosen delivery and payment method, icons and the open menu item.', 'kanzoo-commerce-pages' ),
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
				'label'   => __( 'Small text color', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Dates, field names and explanations.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-muted',
			),
			'color_heading'      => array(
				'type'    => 'color',
				'default' => '#111418',
				'label'   => __( 'Title color', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-heading',
			),
			'color_page_bg'      => array(
				'type'    => 'color',
				'default' => '#ffffff',
				'label'   => __( 'Background behind the Kanzoo part of the page', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Only the part Kanzoo draws. The rest of the page belongs to your theme.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-page-bg',
			),
			'color_content_bg'   => array(
				'type'    => 'color',
				'default' => '#ffffff',
				'label'   => __( 'Background of boxes', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Address, delivery and payment boxes, and the boxes in My Account.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-content-bg',
			),
			'color_summary_bg'   => array(
				'type'    => 'color',
				'default' => '#fafafa',
				'label'   => __( 'Summary background', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Also used for the cart total, table headings and messages.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-summary-bg',
			),
			'color_summary_text' => array(
				'type'    => 'color',
				'default' => '#1f2328',
				'label'   => __( 'Summary text', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Choose a light color when the background is dark.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-summary-text',
			),
			'color_summary_muted' => array(
				'type'    => 'color',
				'default' => '#6b7280',
				'label'   => __( 'Summary small text', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Choose a light color when the background is dark.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-summary-muted',
			),
			'color_border'       => array(
				'type'    => 'color',
				'default' => '#e1e3e5',
				'label'   => __( 'Lines and frames', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-border',
			),
			'color_error'        => array(
				'type'    => 'color',
				'default' => '#c1272d',
				'label'   => __( 'Error', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Missing or wrong information, failed orders.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-error',
			),
			'color_success'      => array(
				'type'    => 'color',
				'default' => '#1a7f4b',
				'label'   => __( 'Success', 'kanzoo-commerce-pages' ),
				'help'    => __( 'For example “Coupon applied” and completed orders.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-success',
			),
			'color_warning'      => array(
				'type'    => 'color',
				'default' => '#8a6116',
				'label'   => __( 'Warning', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Orders waiting for payment, products on backorder.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-warning',
			),
			'color_input_bg'     => array(
				'type'    => 'color',
				'default' => '#ffffff',
				'label'   => __( 'Background of fields', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-input-bg',
			),
			'color_button_bg'    => array(
				'type'    => 'color',
				'default' => '#111827',
				'label'   => __( 'Button color', 'kanzoo-commerce-pages' ),
				'help'    => __( 'The big buttons: place the order, go to checkout, log in.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-button-bg',
			),
			'color_button_text'  => array(
				'type'    => 'color',
				'default' => '#ffffff',
				'label'   => __( 'Color of the words on buttons', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Choose a color that is easy to read on the button.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-button-text',
			),
			'color_button_hover' => array(
				'type'    => 'color',
				'default' => '#1f2937',
				'label'   => __( 'Button color under the mouse', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Change it together with the button color. A slightly darker shade works well.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-color-button-hover',
			),
			'font_family'        => array(
				'type'    => 'select',
				'default' => 'system',
				'label'   => __( 'Font', 'kanzoo-commerce-pages' ),
				'choices' => array(
					'system'  => __( 'The standard font of the customer’s device (fastest)', 'kanzoo-commerce-pages' ),
					'inherit' => __( 'The same font as my theme', 'kanzoo-commerce-pages' ),
					'sans'    => __( 'Helvetica / Arial', 'kanzoo-commerce-pages' ),
					'serif'   => __( 'Georgia (classic, with serifs)', 'kanzoo-commerce-pages' ),
					'mono'    => __( 'Typewriter style', 'kanzoo-commerce-pages' ),
					'rounded' => __( 'Rounded', 'kanzoo-commerce-pages' ),
					'custom'  => __( 'A font I name myself', 'kanzoo-commerce-pages' ),
					'webfont' => __( 'A Google font', 'kanzoo-commerce-pages' ),
				),
			),
			'font_family_custom' => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Font name', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Your theme must already load this font, or it must be on the customer’s device. Example: "Inter", Helvetica, sans-serif', 'kanzoo-commerce-pages' ),
			),
			'google_font_enable' => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Load the font from Google for my customers', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Until you tick this, no request is made to Google and customers see the standard font. Some countries require you to mention Google Fonts in your privacy policy.', 'kanzoo-commerce-pages' ),
			),
			'google_font_family' => array(
				'type'    => 'text',
				'default' => 'Inter',
				'label'   => __( 'Name of the Google font', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Exactly as on fonts.google.com, for example Inter or Open Sans. Check that the font has the letters of your language.', 'kanzoo-commerce-pages' ),
			),
			'google_font_weights' => array(
				'type'    => 'text',
				'default' => '400;500;600;700',
				'label'   => __( 'Font thicknesses to load', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave as it is if you are not sure. 400 is normal, 700 is bold.', 'kanzoo-commerce-pages' ),
			),
			'font_size_base'     => array(
				'type'    => 'float',
				'default' => 15.0,
				'min'     => 11.0,
				'max'     => 22.0,
				'unit'    => 'px',
				'label'   => __( 'Text size', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-font-size',
			),
			'font_size_heading'  => array(
				'type'    => 'float',
				'default' => 17.0,
				'min'     => 13.0,
				'max'     => 44.0,
				'unit'    => 'px',
				'label'   => __( 'Size of section titles', 'kanzoo-commerce-pages' ),
				'help'    => __( 'For example “Delivery” and “Payment”. The large page titles have their own size.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-font-size-heading',
			),
			'font_weight_base'   => array(
				'type'    => 'select',
				'default' => '400',
				'choices' => array(
					'300' => __( 'Light (300)', 'kanzoo-commerce-pages' ),
					'400' => __( 'Normal (400)', 'kanzoo-commerce-pages' ),
					'500' => __( 'Slightly bold (500)', 'kanzoo-commerce-pages' ),
					'600' => __( 'Half bold (600)', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Thickness of the text', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-font-weight',
			),
			'font_weight_heading' => array(
				'type'    => 'select',
				'default' => '600',
				'choices' => array(
					'500' => __( 'Slightly bold (500)', 'kanzoo-commerce-pages' ),
					'600' => __( 'Half bold (600)', 'kanzoo-commerce-pages' ),
					'700' => __( 'Bold (700)', 'kanzoo-commerce-pages' ),
					'800' => __( 'Extra bold (800)', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Thickness of titles', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-font-weight-heading',
			),
			'line_height'        => array(
				'type'    => 'float',
				'default' => 1.5,
				'min'     => 1.0,
				'max'     => 2.4,
				'label'   => __( 'Space between lines of text', 'kanzoo-commerce-pages' ),
				'help'    => __( '1.5 is normal.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-line-height',
			),
			'radius'             => array(
				'type'    => 'float',
				'default' => 10.0,
				'min'     => 0.0,
				'max'     => 40.0,
				'unit'    => 'px',
				'label'   => __( 'Rounded corners of boxes', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Address, payment and summary boxes, messages and tables.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-radius',
			),
			'radius_input'       => array(
				'type'    => 'float',
				'default' => 8.0,
				'min'     => 0.0,
				'max'     => 40.0,
				'unit'    => 'px',
				'label'   => __( 'Rounded corners of fields', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Also the items of the account menu.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-radius-input',
			),
			'radius_button'      => array(
				'type'    => 'float',
				'default' => 8.0,
				'min'     => 0.0,
				'max'     => 60.0,
				'unit'    => 'px',
				'label'   => __( 'Rounded corners of buttons', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-radius-button',
			),
			'shadow'             => array(
				'type'    => 'select',
				'default' => 'none',
				'choices' => array(
					'none' => __( 'None', 'kanzoo-commerce-pages' ),
					'sm'   => __( 'Light', 'kanzoo-commerce-pages' ),
					'md'   => __( 'Medium', 'kanzoo-commerce-pages' ),
					'lg'   => __( 'Strong', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Shadow under boxes and buttons', 'kanzoo-commerce-pages' ),
			),
			'container_width'    => array(
				'type'    => 'int',
				'default' => 1160,
				'min'     => 720,
				'max'     => 1800,
				'unit'    => 'px',
				'label'   => __( 'Greatest page width', 'kanzoo-commerce-pages' ),
				'help'    => __( 'A theme with a narrower page wins over this number. A few themes, such as Twenty Twenty-One, set the width of every page themselves; then this changes nothing.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-container',
			),
			'column_gap'         => array(
				'type'    => 'int',
				'default' => 64,
				'min'     => 0,
				'max'     => 160,
				'unit'    => 'px',
				'label'   => __( 'Space between the two columns', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Modern Checkout and cart only. On most pages it stops growing at about 70.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-column-gap',
			),
			'header_height'                 => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 300,
				'unit'    => 'px',
				'label'   => __( 'Height of a header that stays in view', 'kanzoo-commerce-pages' ),
				'help'    => __( 'For themes whose header stays at the top while scrolling. The order summary and the cart totals then stop below it. Leave it at 0 when nothing is covered.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-header-height',
			),
			'section_spacing'    => array(
				'type'    => 'int',
				'default' => 32,
				'min'     => 8,
				'max'     => 96,
				'unit'    => 'px',
				'label'   => __( 'Space between the parts of the checkout', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Checkout only.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-section-gap',
			),
			'field_spacing'      => array(
				'type'    => 'int',
				'default' => 12,
				'min'     => 4,
				'max'     => 40,
				'unit'    => 'px',
				'label'   => __( 'Space between fields', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-field-gap',
			),
			'input_height'       => array(
				'type'    => 'int',
				'default' => 48,
				'min'     => 34,
				'max'     => 72,
				'unit'    => 'px',
				'label'   => __( 'Height of fields', 'kanzoo-commerce-pages' ),
				'help'    => __( 'At the checkout a field is never lower than about 48, because its name stands inside it.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-input-height',
			),
			'button_height'      => array(
				'type'    => 'int',
				'default' => 52,
				'min'     => 36,
				'max'     => 80,
				'unit'    => 'px',
				'label'   => __( 'Height of buttons', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-button-height',
			),
			'mobile_breakpoint'  => array(
				'type'    => 'int',
				'default' => 900,
				'min'     => 480,
				'max'     => CSS_Generator::MAX_BREAKPOINT,
				'unit'    => 'px',
				'label'   => __( 'Change to one column below this width', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Counts the room your theme gives the page, not the size of the screen. A sidebar makes that room smaller.', 'kanzoo-commerce-pages' ),
			),
			'style_isolation'    => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Extra protection against theme styles', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Try this when titles, spacing or tables look wrong on Kanzoo pages. Often it changes nothing.', 'kanzoo-commerce-pages' ),
			),
			'page_width_mode'    => array(
				'type'    => 'select',
				'default' => 'contained',
				'choices' => array(
					'contained' => __( 'Up to the width I choose', 'kanzoo-commerce-pages' ),
					'full'      => __( 'As wide as my theme allows', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Page width', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Your theme can still make the page narrower.', 'kanzoo-commerce-pages' ),
			),
			'dequeue_theme_checkout_styles' => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Switch off the theme’s own checkout styles', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leaves out theme style files with “checkout” in their name, on Kanzoo pages only. Most themes have none, and then this changes nothing.', 'kanzoo-commerce-pages' ),
			),
			'custom_css'         => array(
				'type'    => 'css',
				'default' => '',
				'label'   => __( 'Your own CSS', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Used on every page with a Kanzoo part, after all other Kanzoo styles.', 'kanzoo-commerce-pages' ),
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
					'split'  => __( 'Two: form and order summary side by side', 'kanzoo-commerce-pages' ),
					'single' => __( 'One: everything below each other', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Number of columns', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Phones always get one column.', 'kanzoo-commerce-pages' ),
			),
			'col_left_width'         => array(
				'type'    => 'int',
				'default' => 55,
				'min'     => 30,
				'max'     => 75,
				'unit'    => '%',
				'label'   => __( 'Width of the form', 'kanzoo-commerce-pages' ),
				'help'    => __( 'The order summary gets the rest, but never less than 360 pixels.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-col-left',
			),
			'col_right_width'        => array(
				'type'    => 'int',
				'default' => 45,
				'min'     => 25,
				'max'     => 70,
				'unit'    => '%',
				'label'   => __( 'Right column width', 'kanzoo-commerce-pages' ),
				'retired' => true,
				'css_var' => '--kcp-col-right',
			),
			'reverse_columns'        => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Show the order summary on the left', 'kanzoo-commerce-pages' ),
			),
			'sticky_summary'         => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Keep the order summary in view while scrolling', 'kanzoo-commerce-pages' ),
			),
			'show_logo'              => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Show a logo', 'kanzoo-commerce-pages' ),
			),
			'logo_id'                => array(
				'type'    => 'attachment',
				'default' => 0,
				'label'   => __( 'Logo', 'kanzoo-commerce-pages' ),
			),
			'logo_width'             => array(
				'type'    => 'int',
				'default' => 150,
				'min'     => 40,
				'max'     => 480,
				'unit'    => 'px',
				'label'   => __( 'Logo width at most', 'kanzoo-commerce-pages' ),
				'help'    => __( 'A smaller picture is not enlarged.', 'kanzoo-commerce-pages' ),
			),
			'show_breadcrumb'        => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show the steps: Cart, Details, Payment', 'kanzoo-commerce-pages' ),
			),
			'show_coupon'            => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show the coupon box', 'kanzoo-commerce-pages' ),
			),
			'show_company'           => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Ask for a company name', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Off removes the field, even when WooCommerce makes it required.', 'kanzoo-commerce-pages' ),
			),
			'show_order_notes'       => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Ask for order notes', 'kanzoo-commerce-pages' ),
				'help'    => __( 'A free text field, for example for delivery instructions.', 'kanzoo-commerce-pages' ),
			),
			'show_marketing'         => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Ask if you may send news by email', 'kanzoo-commerce-pages' ),
				'help'    => __( 'The answer is saved on the order. Kanzoo sends no emails and adds nobody to a mailing list.', 'kanzoo-commerce-pages' ),
			),
			'show_signin'            => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show a log in link', 'kanzoo-commerce-pages' ),
				'help'    => __( 'For customers who are not logged in. On this page it replaces the WooCommerce setting for a log in link.', 'kanzoo-commerce-pages' ),
			),
			'show_thumbnails'        => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show product pictures', 'kanzoo-commerce-pages' ),
			),
			'show_qty_badge'         => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show the quantity on the picture', 'kanzoo-commerce-pages' ),
			),
			'show_trust'             => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show a one-line security message', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Below the total in the order summary.', 'kanzoo-commerce-pages' ),
			),
			'show_payment_icons'     => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show the logos that payment methods bring along', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Cash on delivery and bank transfer have no logo of their own.', 'kanzoo-commerce-pages' ),
			),
			'heading_text'           => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Page title', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave empty for no title, for example when your theme already shows one.', 'kanzoo-commerce-pages' ),
			),
			'contact_title'          => array(
				'type'    => 'text',
				'default' => 'Contact',
				'label'   => __( 'Title: contact', 'kanzoo-commerce-pages' ),
			),
			'contact_help'           => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Sentence below “Contact”', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave empty for no sentence.', 'kanzoo-commerce-pages' ),
			),
			'signin_text'            => array(
				'type'    => 'text',
				'default' => 'Log in',
				'label'   => __( 'Words of the log in link', 'kanzoo-commerce-pages' ),
			),
			'marketing_label'        => array(
				'type'    => 'text',
				'default' => 'Email me with news and offers',
				'label'   => __( 'Words beside the news box', 'kanzoo-commerce-pages' ),
			),
			'delivery_title'         => array(
				'type'    => 'text',
				'default' => 'Delivery',
				'label'   => __( 'Title: delivery address', 'kanzoo-commerce-pages' ),
			),
			'shipping_title'         => array(
				'type'    => 'text',
				'default' => 'Shipping method',
				'label'   => __( 'Title: delivery methods', 'kanzoo-commerce-pages' ),
			),
			'payment_title'          => array(
				'type'    => 'text',
				'default' => 'Payment',
				'label'   => __( 'Title: payment', 'kanzoo-commerce-pages' ),
			),
			'show_payment_help'      => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show a sentence beside “Payment”', 'kanzoo-commerce-pages' ),
			),
			'payment_help'           => array(
				'type'    => 'text',
				'default' => 'All transactions are secure and encrypted.',
				'label'   => __( 'Sentence beside “Payment”', 'kanzoo-commerce-pages' ),
			),
			'billing_title'          => array(
				'type'    => 'text',
				'default' => 'Billing address',
				'label'   => __( 'Title: billing address', 'kanzoo-commerce-pages' ),
			),
			'billing_mode'           => array(
				'type'    => 'select',
				'default' => 'same_default',
				'choices' => array(
					'same_default'      => __( 'Ask, with “same as delivery address” chosen', 'kanzoo-commerce-pages' ),
					'different_default' => __( 'Ask, with “different billing address” chosen', 'kanzoo-commerce-pages' ),
					'always_full'       => __( 'Always show both addresses', 'kanzoo-commerce-pages' ),
					'hidden_same'       => __( 'Do not ask: use the delivery address', 'kanzoo-commerce-pages' ),
					'wc_default'        => __( 'Use the address forms of WooCommerce', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Billing address', 'kanzoo-commerce-pages' ),
				'help'    => __( 'When nothing is delivered, customers fill in one address only. A customer whose account has another billing address starts with that address.', 'kanzoo-commerce-pages' ),
			),
			'ship_different_label'   => array(
				'type'    => 'text',
				'default' => 'Ship to a different address?',
				'label'   => __( 'Box: deliver to another address', 'kanzoo-commerce-pages' ),
			),
			'billing_same_label'     => array(
				'type'    => 'text',
				'default' => 'Same as delivery address',
				'label'   => __( 'Choice: same address', 'kanzoo-commerce-pages' ),
			),
			'billing_different_label' => array(
				'type'    => 'text',
				'default' => 'Use a different billing address',
				'label'   => __( 'Choice: different address', 'kanzoo-commerce-pages' ),
			),
			'billing_help'           => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Sentence below “Billing address”', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave empty for no sentence.', 'kanzoo-commerce-pages' ),
			),
			'summary_title'          => array(
				'type'    => 'text',
				'default' => 'Order summary',
				'label'   => __( 'Title: order summary', 'kanzoo-commerce-pages' ),
				'help'    => __( 'On phones Modern Checkout shows a button, “Show order summary”, instead, unless the summary is always open below the form.', 'kanzoo-commerce-pages' ),
			),
			'notes_title'            => array(
				'type'    => 'text',
				'default' => 'Order notes',
				'label'   => __( 'Title: order notes', 'kanzoo-commerce-pages' ),
			),
			'button_text'            => array(
				'type'    => 'text',
				'default' => 'Pay now',
				'label'   => __( 'Words on the order button', 'kanzoo-commerce-pages' ),
				'help'    => __( 'For cash on delivery, “Place order” fits better than “Pay now”. Some payment methods show their own words.', 'kanzoo-commerce-pages' ),
			),
			'trust_text'             => array(
				'type'    => 'text',
				'default' => 'Secure checkout — your information is encrypted in transit.',
				'label'   => __( 'Words of the security message', 'kanzoo-commerce-pages' ),
			),
			'privacy_text'           => array(
				'type'    => 'html',
				'default' => '',
				'label'   => __( 'Older text for this sentence', 'kanzoo-commerce-pages' ),
				'help'    => __( 'From before version 1.3. Customers see it while “Your own sentence” is empty. To use one place only, copy the words there, with {privacy} and {terms} where the links go, and empty this field.', 'kanzoo-commerce-pages' ),
			),
			'terms_text'             => array(
				'type'    => 'html',
				'default' => '',
				'label'   => __( 'Second older text for this sentence', 'kanzoo-commerce-pages' ),
				'help'    => __( 'From before version 1.3. Customers see it only while “Your own sentence” and the older text above are empty.', 'kanzoo-commerce-pages' ),
			),
			'empty_cart_text'        => array(
				'type'    => 'text',
				'default' => 'Your cart is empty, so there is nothing to check out yet.',
				'label'   => __( 'Message', 'kanzoo-commerce-pages' ),
			),
			'empty_cart_button_text' => array(
				'type'    => 'text',
				'default' => 'Continue shopping',
				'label'   => __( 'Words on the button', 'kanzoo-commerce-pages' ),
			),
			'empty_cart_button_url'  => array(
				'type'    => 'url',
				'default' => '',
				'label'   => __( 'Where the button goes', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave empty for the shop page.', 'kanzoo-commerce-pages' ),
			),
			'mobile_summary'         => array(
				'type'    => 'select',
				'default' => 'collapsed',
				'choices' => array(
					'collapsed' => __( 'Above the form, closed: customers tap to open it', 'kanzoo-commerce-pages' ),
					'expanded'  => __( 'Above the form, open', 'kanzoo-commerce-pages' ),
					'static'    => __( 'Below the form, always open', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Order summary on phones', 'kanzoo-commerce-pages' ),
			),
			'layout_mode'            => array(
				'type'    => 'select',
				'default' => 'modern',
				'choices' => array(
					'modern'  => __( 'Modern Checkout', 'kanzoo-commerce-pages' ),
					'classic' => __( 'Classic Checkout', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Checkout design', 'kanzoo-commerce-pages' ),
			),
			'name_mode'              => array(
				'type'    => 'select',
				'default' => 'first_last',
				'choices' => array(
					'first_last' => __( 'Two fields: first name and last name', 'kanzoo-commerce-pages' ),
					'full'       => __( 'One field: full name', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Name', 'kanzoo-commerce-pages' ),
				'help'    => __( 'With one field, the last word becomes the last name on the order, and the exact text is kept too. Customers who type one word have no last name on the order.', 'kanzoo-commerce-pages' ),
			),
			'show_edit_cart'         => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show a link back to the cart', 'kanzoo-commerce-pages' ),
			),
			'edit_cart_text'         => array(
				'type'    => 'text',
				'default' => 'Edit cart',
				'label'   => __( 'Words of the link back to the cart', 'kanzoo-commerce-pages' ),
			),
			'button_show_total'      => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Show the total on the button', 'kanzoo-commerce-pages' ),
				'help'    => __( 'The total follows delivery, coupons, taxes and currency.', 'kanzoo-commerce-pages' ),
			),
			'marketing_save_user'    => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Also save the answer in the customer’s account', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Only useful with a newsletter plugin or a developer who reads it.', 'kanzoo-commerce-pages' ),
			),
			'bg_image_id'            => array(
				'type'    => 'attachment',
				'default' => 0,
				'label'   => __( 'Picture', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Shown behind the checkout, the order payment page and the thank-you page.', 'kanzoo-commerce-pages' ),
			),
			'bg_position'            => array(
				'type'    => 'select',
				'default' => 'center center',
				'choices' => array(
					'center center' => __( 'Middle', 'kanzoo-commerce-pages' ),
					'top center'    => __( 'Top', 'kanzoo-commerce-pages' ),
					'bottom center' => __( 'Bottom', 'kanzoo-commerce-pages' ),
					'left center'   => __( 'Left', 'kanzoo-commerce-pages' ),
					'right center'  => __( 'Right', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Part that stays visible', 'kanzoo-commerce-pages' ),
			),
			'bg_size'                => array(
				'type'    => 'select',
				'default' => 'cover',
				'choices' => array(
					'cover'   => __( 'Fill the whole checkout', 'kanzoo-commerce-pages' ),
					'contain' => __( 'Show the whole picture', 'kanzoo-commerce-pages' ),
					'auto'    => __( 'Original size', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Size of the picture', 'kanzoo-commerce-pages' ),
			),
			'bg_repeat'              => array(
				'type'    => 'select',
				'default' => 'no-repeat',
				'choices' => array(
					'no-repeat' => __( 'No', 'kanzoo-commerce-pages' ),
					'repeat'    => __( 'In all directions', 'kanzoo-commerce-pages' ),
					'repeat-x'  => __( 'Side by side', 'kanzoo-commerce-pages' ),
					'repeat-y'  => __( 'Below each other', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Repeat the picture', 'kanzoo-commerce-pages' ),
			),
			'bg_opacity'             => array(
				'type'    => 'float',
				'default' => 1.0,
				'min'     => 0.0,
				'max'     => 1.0,
				'label'   => __( 'Strength of the picture', 'kanzoo-commerce-pages' ),
				'help'    => __( '0 is invisible, 1 is full strength. About 0.15 keeps the text easy to read.', 'kanzoo-commerce-pages' ),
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
					'split'   => __( 'Beside the products', 'kanzoo-commerce-pages' ),
					'stacked' => __( 'Below the products', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Place of the total', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Phones always show it below.', 'kanzoo-commerce-pages' ),
			),
			'sticky_totals'           => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Keep the total in view while scrolling', 'kanzoo-commerce-pages' ),
			),
			'heading_text'            => array(
				'type'    => 'text',
				'default' => 'Your cart',
				'label'   => __( 'Page title', 'kanzoo-commerce-pages' ),
			),
			'image_size'              => array(
				'type'    => 'int',
				'default' => 88,
				'min'     => 48,
				'max'     => 200,
				'unit'    => 'px',
				'label'   => __( 'Size of the product pictures', 'kanzoo-commerce-pages' ),
				'help'    => __( 'On computers and tablets. Phones have a fixed size.', 'kanzoo-commerce-pages' ),
				'css_var' => '--kcp-cart-thumb',
			),
			'qty_style'               => array(
				'type'    => 'select',
				'default' => 'stepper',
				'choices' => array(
					'stepper' => __( 'With + and − buttons', 'kanzoo-commerce-pages' ),
					'plain'   => __( 'Type a number', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Changing the quantity', 'kanzoo-commerce-pages' ),
			),
			'ajax_updates'            => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Save a new quantity at once', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Off: customers have to press “Update cart”.', 'kanzoo-commerce-pages' ),
			),
			'show_coupon'             => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show the coupon box', 'kanzoo-commerce-pages' ),
			),
			'show_shipping_calculator' => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Let customers estimate the delivery cost', 'kanzoo-commerce-pages' ),
			),
			'show_cross_sells'        => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Suggest other products', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Shows the “cross-sells” you set on a product, under Linked Products. Without them nothing shows.', 'kanzoo-commerce-pages' ),
			),
			'continue_url'            => array(
				'type'    => 'url',
				'default' => '',
				'label'   => __( 'Where the link back to the shop goes', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave empty for the shop page. The button of the empty cart goes there too, unless you set another page for it.', 'kanzoo-commerce-pages' ),
			),
			'continue_text'           => array(
				'type'    => 'text',
				'default' => 'Continue shopping',
				'label'   => __( 'Words of the link back to the shop', 'kanzoo-commerce-pages' ),
			),
			'checkout_button_text'    => array(
				'type'    => 'text',
				'default' => 'Proceed to checkout',
				'label'   => __( 'Words on the button to the checkout', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Also used in the small cart.', 'kanzoo-commerce-pages' ),
			),
			'empty_text'              => array(
				'type'    => 'text',
				'default' => 'Your cart is empty',
				'label'   => __( 'Title', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Also used in the small cart.', 'kanzoo-commerce-pages' ),
			),
			'empty_subtext'           => array(
				'type'    => 'text',
				'default' => 'Browse the shop and add something you like.',
				'label'   => __( 'Sentence below the title', 'kanzoo-commerce-pages' ),
			),
			'empty_button_text'       => array(
				'type'    => 'text',
				'default' => 'Start shopping',
				'label'   => __( 'Words on the button', 'kanzoo-commerce-pages' ),
			),
			'empty_button_url'        => array(
				'type'    => 'url',
				'default' => '',
				'label'   => __( 'Where the button goes', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave empty for the same page as the link back to the shop.', 'kanzoo-commerce-pages' ),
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
					'sidebar' => __( 'Beside the page', 'kanzoo-commerce-pages' ),
					'tabs'    => __( 'Above the page', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Place of the menu on computers', 'kanzoo-commerce-pages' ),
			),
			'sidebar_position'     => array(
				'type'    => 'select',
				'default' => 'left',
				'choices' => array(
					'left'  => __( 'Left', 'kanzoo-commerce-pages' ),
					'right' => __( 'Right', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Side of the menu', 'kanzoo-commerce-pages' ),
			),
			'mobile_nav'           => array(
				'type'    => 'select',
				'default' => 'dropdown',
				'choices' => array(
					'dropdown' => __( 'A button that opens the list', 'kanzoo-commerce-pages' ),
					'scroll'   => __( 'A row to swipe', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Menu on phones', 'kanzoo-commerce-pages' ),
			),
			'nav_icons'            => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show icons in the menu', 'kanzoo-commerce-pages' ),
			),
			'show_dashboard_cards' => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show the boxes: orders, downloads, addresses, account', 'kanzoo-commerce-pages' ),
			),
			'greeting_text'        => array(
				'type'    => 'text',
				'default' => 'Hello, %1$s',
				'placeholders' => array( '{name}' => '%1$s' ),
				'label'   => __( 'Greeting', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Write {name} where the name of the customer should appear.', 'kanzoo-commerce-pages' ),
			),
			'recent_orders'        => array(
				'type'    => 'int',
				'default' => 3,
				'min'     => 0,
				'max'     => 20,
				'label'   => __( 'Number of latest orders', 'kanzoo-commerce-pages' ),
				'help'    => __( '0 hides the list.', 'kanzoo-commerce-pages' ),
			),
			'auth_layout'          => array(
				'type'    => 'select',
				'default' => 'split',
				'choices' => array(
					'split' => __( 'Side by side', 'kanzoo-commerce-pages' ),
					'tabs'  => __( 'One at a time, with two tabs', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Log in and register forms', 'kanzoo-commerce-pages' ),
			),
			'login_heading'        => array(
				'type'    => 'text',
				'default' => 'Sign in',
				'label'   => __( 'Title of the log in form', 'kanzoo-commerce-pages' ),
			),
			'register_heading'     => array(
				'type'    => 'text',
				'default' => 'Create an account',
				'label'   => __( 'Title of the register form', 'kanzoo-commerce-pages' ),
			),
			'nav_labels'           => array(
				'type'    => 'labels',
				'default' => array(),
				'label'   => __( 'Your own names', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave a field empty to keep the name shown in gray. The titles of the pages do not change.', 'kanzoo-commerce-pages' ),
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
				'label'   => __( 'Title', 'kanzoo-commerce-pages' ),
			),
			'instructions'    => array(
				'type'    => 'textarea',
				'default' => 'Enter your order number and the email address used at checkout to see the latest status.',
				'label'   => __( 'Explanation', 'kanzoo-commerce-pages' ),
			),
			'button_text'     => array(
				'type'    => 'text',
				'default' => 'Track order',
				'label'   => __( 'Words on the button', 'kanzoo-commerce-pages' ),
			),
			'show_timeline'   => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show the steps of the order', 'kanzoo-commerce-pages' ),
				'help'    => __( 'From “Order placed” to “Completed”.', 'kanzoo-commerce-pages' ),
			),
			'timeline_style'  => array(
				'type'    => 'select',
				'default' => 'icons',
				'choices' => array(
					'icons'   => __( 'Icons', 'kanzoo-commerce-pages' ),
					'dots'    => __( 'Dots', 'kanzoo-commerce-pages' ),
					'numbers' => __( 'Numbers', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'How the steps are marked', 'kanzoo-commerce-pages' ),
			),
			'show_images'     => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show product pictures', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Also changes the thank-you page and the orders in My Account.', 'kanzoo-commerce-pages' ),
			),
			'show_addresses'  => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show the addresses', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Only customers who are logged in and look at their own order see them. Someone who types an order number and email never does.', 'kanzoo-commerce-pages' ),
			),
			'show_notes'      => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show the messages you sent about the order', 'kanzoo-commerce-pages' ),
				'help'    => __( 'The notes to the customer that you write on the order.', 'kanzoo-commerce-pages' ),
			),
			'show_customer_note' => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show the note the customer wrote with the order', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Only customers who are logged in and look at their own order see it.', 'kanzoo-commerce-pages' ),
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
					'wordpress' => __( 'The privacy page set in WordPress', 'kanzoo-commerce-pages' ),
					'custom'    => __( 'Another page', 'kanzoo-commerce-pages' ),
					'none'      => __( 'No link', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Privacy policy', 'kanzoo-commerce-pages' ),
			),
			'privacy_page'        => array(
				'type'    => 'page',
				'default' => 0,
				'label'   => __( 'Privacy policy page', 'kanzoo-commerce-pages' ),
			),
			'terms_source'        => array(
				'type'    => 'select',
				'default' => 'woocommerce',
				'choices' => array(
					'woocommerce' => __( 'The terms page set in WooCommerce', 'kanzoo-commerce-pages' ),
					'custom'      => __( 'Another page', 'kanzoo-commerce-pages' ),
					'none'        => __( 'No link', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'Terms and conditions', 'kanzoo-commerce-pages' ),
			),
			'terms_page'          => array(
				'type'    => 'page',
				'default' => 0,
				'label'   => __( 'Terms and conditions page', 'kanzoo-commerce-pages' ),
			),
			'returns_page'        => array(
				'type'    => 'page',
				'default' => 0,
				'label'   => __( 'Return and refund policy page', 'kanzoo-commerce-pages' ),
				'help'    => __( 'WooCommerce creates this page as a draft: publish it first. “Not set” means no link.', 'kanzoo-commerce-pages' ),
			),
			'show_message'        => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show a sentence with links to your policies', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Shows when at least one policy page is published. It replaces the privacy text of WooCommerce.', 'kanzoo-commerce-pages' ),
			),
			'message'             => array(
				'type'    => 'textarea',
				'default' => '',
				'label'   => __( 'Your own sentence', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave empty for the standard sentence. Write {terms}, {privacy} and {returns} where the links should appear.', 'kanzoo-commerce-pages' ),
			),
			'require_consent'     => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Customers must tick a box to accept your policies', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Off is normal. On: nobody can order without ticking it.', 'kanzoo-commerce-pages' ),
			),
			'consent_label'       => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Words beside the box', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave empty for the standard text. {terms}, {privacy} and {returns} work here too.', 'kanzoo-commerce-pages' ),
			),
			'consent_error'       => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Message when the box is not ticked', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave empty for the standard text.', 'kanzoo-commerce-pages' ),
			),
			'secure_enable'       => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Show a panel with your payment logos', 'kanzoo-commerce-pages' ),
				'help'    => __( 'A title, a picture and one sentence. Modern Checkout shows it in the order summary, and on phones under the order button. Classic Checkout shows it under the payment methods.', 'kanzoo-commerce-pages' ),
			),
			'secure_heading'      => array(
				'type'    => 'text',
				'default' => 'Guaranteed safe checkout',
				'label'   => __( 'Title of the panel', 'kanzoo-commerce-pages' ),
			),
			'secure_image_id'     => array(
				'type'    => 'attachment',
				'default' => 0,
				'label'   => __( 'Picture with payment logos', 'kanzoo-commerce-pages' ),
				'help'    => __( 'One picture from your media library with the logos of the payment methods your shop really accepts.', 'kanzoo-commerce-pages' ),
			),
			'secure_image_width'  => array(
				'type'    => 'int',
				'default' => 320,
				'min'     => 80,
				'max'     => 900,
				'unit'    => 'px',
				'label'   => __( 'Width of the picture', 'kanzoo-commerce-pages' ),
				'help'    => __( 'A smaller picture is enlarged to this width and can look blurred.', 'kanzoo-commerce-pages' ),
			),
			'secure_caption'      => array(
				'type'    => 'text',
				'default' => 'Your payment is 100% secure',
				'label'   => __( 'Sentence in the panel', 'kanzoo-commerce-pages' ),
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
					'file'   => __( 'As a file (recommended)', 'kanzoo-commerce-pages' ),
					'inline' => __( 'Inside every page', 'kanzoo-commerce-pages' ),
				),
				'label'   => __( 'How the design reaches the browser', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Customers see no difference. Change it only when support asks.', 'kanzoo-commerce-pages' ),
			),
			'respect_theme_templates' => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Use the shop pages of my theme when it has its own', 'kanzoo-commerce-pages' ),
				'help'    => __( 'If your theme has its own checkout form, it replaces the whole Kanzoo checkout, and most settings on the Checkout screen stop working.', 'kanzoo-commerce-pages' ),
			),
			'load_assets_everywhere'  => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Load the Kanzoo styles on every page of the site', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Makes other pages slower. Only for a Kanzoo page that appears without its design.', 'kanzoo-commerce-pages' ),
			),
			'use_minified_assets'     => array(
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Use the small, fast versions of the Kanzoo files', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Leave this on. Off is only useful for a developer who looks for a fault.', 'kanzoo-commerce-pages' ),
			),
			'remove_data_on_uninstall' => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => __( 'Delete all Kanzoo settings together with the plugin', 'kanzoo-commerce-pages' ),
				'help'    => __( 'Also forgets which pages Kanzoo uses. The pages themselves, orders and customers always stay.', 'kanzoo-commerce-pages' ),
			),
		);
	}
}
