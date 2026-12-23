<?php
/**
 * Arrangement of the settings screens.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Admin;

use Kanzoo\CommercePages\Assets;
use Kanzoo\CommercePages\Defaults;
use Kanzoo\CommercePages\Legal;
use Kanzoo\CommercePages\Page_Manager;
use Kanzoo\CommercePages\Plugin;
use Kanzoo\CommercePages\Preview;
use Kanzoo\CommercePages\Sanitizer;
use Kanzoo\CommercePages\Settings;
use Kanzoo\CommercePages\Template_Loader;

defined( 'ABSPATH' ) || exit;

/**
 * Says where each setting is shown, when it counts, and what the shop owner should know.
 *
 * Only the drawing is arranged here. A setting keeps the group it is stored in, whatever
 * screen shows it, so shortcodes, presets, exports and older versions still find it.
 */
final class Settings_Layout {

	/**
	 * Texts from before 1.3.0 that only shops that use them see.
	 */
	private const LEGACY = array( 'checkout.privacy_text', 'checkout.terms_text' );

	/**
	 * Settings that "Reset" leaves alone: they are written by hand and hard to get back.
	 */
	private const NEVER_RESET = array( 'design.custom_css', 'checkout.privacy_text', 'checkout.terms_text' );

	/**
	 * Returns the sections of every screen, in the order they are shown.
	 *
	 * Each section has:
	 *  - title  : heading
	 *  - intro  : one or two sentences under it, may hold links
	 *  - closed : true when the settings are folded away until the owner opens them
	 *  - keys   : settings as group.key, a setting that shows another one before it
	 *  - view   : page of the preview that shows this section, when there is a choice
	 *  - show   : selector of the part of that page the section is about
	 *  - box    : name of an information box to print below the settings
	 *
	 * @return array<string,array<string,array<string,mixed>>>
	 */
	public static function screens(): array {
		return array(
			'design'   => self::design_screen(),
			'checkout' => self::checkout_screen(),
			'cart'     => array(
				'look'  => array(
					'title' => __( 'How the cart looks', 'kanzoo-commerce-pages' ),
					'intro' => __( 'The products and the box with the total.', 'kanzoo-commerce-pages' ),
					'keys'  => array( 'cart.layout', 'cart.sticky_totals', 'cart.image_size', 'cart.qty_style' ),
					'view'  => 'cart',
				),
				'parts' => array(
					'title' => __( 'What customers can do in the cart', 'kanzoo-commerce-pages' ),
					'intro' => __( 'Switch parts on or off.', 'kanzoo-commerce-pages' ),
					'keys'  => array( 'cart.ajax_updates', 'cart.show_coupon', 'cart.show_shipping_calculator', 'cart.show_cross_sells' ),
					'view'  => 'cart',
				),
				'words' => array(
					'title' => __( 'Title, button and link', 'kanzoo-commerce-pages' ),
					'intro' => __( 'An empty field shows the standard text, in gray.', 'kanzoo-commerce-pages' ),
					'keys'  => array( 'cart.heading_text', 'cart.checkout_button_text', 'cart.continue_text', 'cart.continue_url' ),
					'view'  => 'cart',
				),
				'empty' => array(
					'title'  => __( 'When the cart is empty', 'kanzoo-commerce-pages' ),
					'intro'  => __( 'What customers see before they have added a product.', 'kanzoo-commerce-pages' ),
					'closed' => true,
					'keys'   => array( 'cart.empty_text', 'cart.empty_subtext', 'cart.empty_button_text', 'cart.empty_button_url' ),
					'view'   => 'cart-empty',
				),
			),
			'account'  => array(
				'menu'  => array(
					'title' => __( 'Account menu', 'kanzoo-commerce-pages' ),
					'intro' => __( 'The list with Orders, Addresses and so on.', 'kanzoo-commerce-pages' ),
					'keys'  => array( 'account.nav_style', 'account.sidebar_position', 'account.mobile_nav', 'account.nav_icons' ),
					'view'  => 'account',
				),
				'home'  => array(
					'title' => __( 'First page after logging in', 'kanzoo-commerce-pages' ),
					'intro' => __( 'The greeting stands on every account page, the rest on the first page only.', 'kanzoo-commerce-pages' ),
					'keys'  => array( 'account.greeting_text', 'account.show_dashboard_cards', 'account.recent_orders' ),
					'view'  => 'account',
				),
				'login' => array(
					'title' => __( 'Page to log in or register', 'kanzoo-commerce-pages' ),
					'intro' => __( 'What customers see before they are logged in.', 'kanzoo-commerce-pages' ),
					'keys'  => array( 'account.auth_layout', 'account.login_heading', 'account.register_heading' ),
					'view'  => 'account-login',
				),
				'names' => array(
					'title'  => __( 'Rename the menu items', 'kanzoo-commerce-pages' ),
					'intro'  => __( 'Give the items of the account menu your own names.', 'kanzoo-commerce-pages' ),
					'closed' => true,
					'keys'   => array( 'account.nav_labels' ),
					'view'   => 'account',
				),
			),
			'tracking' => array(
				'form'   => array(
					'title' => __( 'Form to look up an order', 'kanzoo-commerce-pages' ),
					'intro' => __( 'The page customers open to find their order. An empty field shows the standard text, in gray.', 'kanzoo-commerce-pages' ),
					'keys'  => array( 'tracking.heading', 'tracking.instructions', 'tracking.button_text' ),
					'view'  => 'tracking',
				),
				'result' => array(
					'title' => __( 'What customers see about their order', 'kanzoo-commerce-pages' ),
					'intro' => __( 'After they have found it.', 'kanzoo-commerce-pages' ),
					'keys'  => array( 'tracking.show_timeline', 'tracking.timeline_style', 'tracking.show_notes', 'tracking.show_images', 'tracking.show_customer_note', 'tracking.show_addresses' ),
					'view'  => 'tracking-result',
				),
			),
			'legal'    => array(
				'pages'    => array(
					'title' => __( 'Your policy pages', 'kanzoo-commerce-pages' ),
					'intro' => __( 'The pages the checkout links to. The box above shows what customers see now.', 'kanzoo-commerce-pages' ),
					'keys'  => array( 'legal.privacy_source', 'legal.privacy_page', 'legal.terms_source', 'legal.terms_page', 'legal.returns_page' ),
				),
				'sentence' => array(
					'title' => __( 'Sentence above the order button', 'kanzoo-commerce-pages' ),
					'intro' => __( 'One sentence with links to the policy pages.', 'kanzoo-commerce-pages' ),
					'keys'  => array( 'legal.show_message', 'legal.message', 'checkout.privacy_text', 'checkout.terms_text' ),
				),
				'tick'     => array(
					'title' => __( 'Box the customer must tick', 'kanzoo-commerce-pages' ),
					'intro' => __( 'When this is on, orders are refused until the box is ticked.', 'kanzoo-commerce-pages' ),
					'keys'  => array( 'legal.require_consent', 'legal.consent_label', 'legal.consent_error' ),
				),
			),
			'advanced' => array(
				'technical' => array(
					'title'  => __( 'Technical settings', 'kanzoo-commerce-pages' ),
					'intro'  => __( 'Leave these as they are unless support asks you to change one.', 'kanzoo-commerce-pages' ),
					'closed' => true,
					'keys'   => array( 'advanced.respect_theme_templates', 'advanced.load_assets_everywhere', 'advanced.css_mode', 'advanced.use_minified_assets' ),
				),
				'delete'    => array(
					'title' => __( 'If you delete this plugin', 'kanzoo-commerce-pages' ),
					'intro' => __( 'Decide what happens to your settings.', 'kanzoo-commerce-pages' ),
					'keys'  => array( 'advanced.remove_data_on_uninstall' ),
				),
			),
		);
	}

	/**
	 * Sections of the Design screen.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function design_screen(): array {
		return array(
			'main-colors'    => array(
				'title' => __( 'Main colors', 'kanzoo-commerce-pages' ),
				/* translators: %s: link to the Presets screen. */
				'intro' => sprintf( __( 'The colors customers notice first. For a complete ready-made look, use %s.', 'kanzoo-commerce-pages' ), self::link( self::screen_url( 'presets' ), __( 'Presets', 'kanzoo-commerce-pages' ) ) ),
				'keys'  => array( 'design.color_button_bg', 'design.color_button_text', 'design.color_button_hover', 'design.color_accent' ),
			),
			'font'           => array(
				'title' => __( 'Font and text size', 'kanzoo-commerce-pages' ),
				'intro' => __( 'How the letters look on every Kanzoo page.', 'kanzoo-commerce-pages' ),
				'keys'  => array( 'design.font_family', 'design.font_family_custom', 'design.google_font_family', 'design.google_font_enable', 'design.google_font_weights', 'design.font_size_base', 'design.font_size_heading' ),
			),
			'corners'        => array(
				'title' => __( 'Corners and shadow', 'kanzoo-commerce-pages' ),
				'intro' => __( '0 gives square corners, a higher number gives rounder ones.', 'kanzoo-commerce-pages' ),
				'keys'  => array( 'design.radius_button', 'design.radius_input', 'design.radius', 'design.shadow' ),
			),
			'text-colors'    => array(
				'title'  => __( 'Text, background and line colors', 'kanzoo-commerce-pages' ),
				'intro'  => __( 'Normal text, titles, boxes, fields and the thin lines around them.', 'kanzoo-commerce-pages' ),
				'closed' => true,
				'keys'   => array( 'design.color_text', 'design.color_heading', 'design.color_text_muted', 'design.color_page_bg', 'design.color_content_bg', 'design.color_input_bg', 'design.color_border' ),
			),
			'summary-colors' => array(
				'title'  => __( 'Order summary colors', 'kanzoo-commerce-pages' ),
				'intro'  => __( 'For a summary that stands out from the page. Change the three together, so the text stays readable.', 'kanzoo-commerce-pages' ),
				'closed' => true,
				'keys'   => array( 'design.color_summary_bg', 'design.color_summary_text', 'design.color_summary_muted' ),
			),
			'message-colors' => array(
				'title'  => __( 'Message and small detail colors', 'kanzoo-commerce-pages' ),
				'intro'  => __( 'Success, warning and error messages, and the small number on product pictures.', 'kanzoo-commerce-pages' ),
				'closed' => true,
				'keys'   => array( 'design.color_success', 'design.color_warning', 'design.color_error', 'design.color_secondary' ),
			),
			'space'          => array(
				'title'  => __( 'Page width and spacing', 'kanzoo-commerce-pages' ),
				'intro'  => __( 'How wide the pages are, how much room there is between things, and when a page changes to one column.', 'kanzoo-commerce-pages' ),
				'closed' => true,
				'keys'   => array( 'design.page_width_mode', 'design.container_width', 'design.mobile_breakpoint', 'design.column_gap', 'design.header_height', 'design.section_spacing', 'design.field_spacing', 'design.input_height', 'design.button_height' ),
			),
			'text-fine'      => array(
				'title'  => __( 'Text thickness and line spacing', 'kanzoo-commerce-pages' ),
				'intro'  => __( 'Fine-tuning. The standard values suit most shops.', 'kanzoo-commerce-pages' ),
				'closed' => true,
				'keys'   => array( 'design.font_weight_base', 'design.font_weight_heading', 'design.line_height' ),
			),
			'theme'          => array(
				'title'  => __( 'Theme problems and your own CSS', 'kanzoo-commerce-pages' ),
				'intro'  => __( 'Only when your theme disturbs the Kanzoo pages, or when a developer gives you CSS code to paste.', 'kanzoo-commerce-pages' ),
				'closed' => true,
				'keys'   => array( 'design.style_isolation', 'design.dequeue_theme_checkout_styles', 'design.custom_css' ),
			),
		);
	}

	/**
	 * Sections of the Checkout screen.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function checkout_screen(): array {
		return array(
			'design'     => array(
				'title' => __( 'Checkout design', 'kanzoo-commerce-pages' ),
				'intro' => __( 'Start here: this choice decides which of the other settings are used. The settings of the other design are kept.', 'kanzoo-commerce-pages' ),
				'keys'  => array( 'checkout.layout_mode' ),
			),
			'button'     => array(
				'title' => __( 'Order button', 'kanzoo-commerce-pages' ),
				/* translators: %s: link to the colors on the Design screen. */
				'intro' => sprintf( __( 'The button that places the order. Its color is under %s.', 'kanzoo-commerce-pages' ), self::link( self::field_url( 'design', 'design.color_button_bg' ), __( 'Design → Main colors', 'kanzoo-commerce-pages' ) ) ),
				'keys'  => array( 'checkout.button_text', 'checkout.button_show_total' ),
				'show'  => '#place_order',
			),
			'questions'  => array(
				'title' => __( 'What you ask the customer', 'kanzoo-commerce-pages' ),
				'intro' => __( 'Name, company, notes and the billing address. Some other fields are set in WooCommerce: see the box below.', 'kanzoo-commerce-pages' ),
				'keys'  => array( 'checkout.name_mode', 'checkout.show_order_notes', 'checkout.show_company', 'checkout.billing_mode' ),
				'box'   => 'woocommerce',
				'show'  => '.kcp-section--delivery, .kcp-section--billing',
			),
			'summary'    => array(
				'title' => __( 'Order summary', 'kanzoo-commerce-pages' ),
				'intro' => __( 'The list of products with the total.', 'kanzoo-commerce-pages' ),
				'keys'  => array( 'checkout.show_thumbnails', 'checkout.show_qty_badge', 'checkout.show_coupon', 'checkout.show_edit_cart', 'checkout.edit_cart_text' ),
				'show'  => '.kcp-checkout__summary, .kcp-classic__panel',
			),
			'columns'    => array(
				'title'  => __( 'Columns and place of the order summary', 'kanzoo-commerce-pages' ),
				'intro'  => __( 'One or two columns, which side the summary is on, and what phones show.', 'kanzoo-commerce-pages' ),
				'closed' => true,
				'keys'   => array( 'checkout.layout', 'checkout.col_left_width', 'checkout.reverse_columns', 'checkout.sticky_summary', 'checkout.mobile_summary' ),
			),
			'trust'      => array(
				'title'  => __( 'Payment logos and security message', 'kanzoo-commerce-pages' ),
				'intro'  => __( 'What tells customers that paying in your shop is safe.', 'kanzoo-commerce-pages' ),
				'closed' => true,
				'keys'   => array( 'legal.secure_enable', 'legal.secure_heading', 'legal.secure_image_id', 'legal.secure_image_width', 'legal.secure_caption', 'checkout.show_trust', 'checkout.trust_text', 'checkout.show_payment_icons' ),
				'show'   => '.kcp-secure, .kcp-summary__trust',
			),
			'top'        => array(
				'title'  => __( 'Logo and page title', 'kanzoo-commerce-pages' ),
				'intro'  => __( 'What stands at the top of the checkout.', 'kanzoo-commerce-pages' ),
				'closed' => true,
				'keys'   => array( 'checkout.show_logo', 'checkout.logo_id', 'checkout.logo_width', 'checkout.heading_text', 'checkout.show_breadcrumb' ),
				'show'   => '.kcp-page',
			),
			'login'      => array(
				'title'  => __( 'Log in link and newsletter', 'kanzoo-commerce-pages' ),
				'intro'  => __( 'The link for customers with an account, and the box to receive news by email.', 'kanzoo-commerce-pages' ),
				'closed' => true,
				'keys'   => array( 'checkout.show_signin', 'checkout.signin_text', 'checkout.show_marketing', 'checkout.marketing_label', 'checkout.marketing_save_user' ),
				'show'   => '.kcp-section--contact, .kcp-classic__login, .kcp-section--billing',
			),
			'words'      => array(
				'title'  => __( 'Titles and other words', 'kanzoo-commerce-pages' ),
				'intro'  => __( 'In the order the customer reads them. Use this to write your checkout in your own language. An empty field shows the standard text, in gray.', 'kanzoo-commerce-pages' ),
				'closed' => true,
				'keys'   => array( 'checkout.contact_title', 'checkout.contact_help', 'checkout.delivery_title', 'checkout.billing_title', 'checkout.billing_help', 'checkout.billing_same_label', 'checkout.billing_different_label', 'checkout.ship_different_label', 'checkout.shipping_title', 'checkout.notes_title', 'checkout.payment_title', 'checkout.show_payment_help', 'checkout.payment_help', 'checkout.summary_title' ),
			),
			'background' => array(
				'title'  => __( 'Background picture', 'kanzoo-commerce-pages' ),
				'intro'  => __( 'A picture behind the whole checkout. It can make the text harder to read.', 'kanzoo-commerce-pages' ),
				'closed' => true,
				'keys'   => array( 'checkout.bg_image_id', 'checkout.bg_size', 'checkout.bg_position', 'checkout.bg_repeat', 'checkout.bg_opacity' ),
			),
			'empty'      => array(
				'title'  => __( 'Checkout opened with an empty cart', 'kanzoo-commerce-pages' ),
				/* translators: %s: link to the empty cart texts on the Cart screen. */
				'intro'  => sprintf( __( 'Rarely seen: WooCommerce normally sends these customers to the cart page. The text they usually see is under %s.', 'kanzoo-commerce-pages' ), self::link( self::field_url( 'cart', 'cart.empty_text' ), __( 'Cart → When the cart is empty', 'kanzoo-commerce-pages' ) ) ),
				'closed' => true,
				'keys'   => array( 'checkout.empty_cart_text', 'checkout.empty_cart_button_text', 'checkout.empty_cart_button_url' ),
			),
		);
	}

	/**
	 * Returns when a setting counts, for those that depend on another one.
	 *
	 * - when : alternatives; in each, every named setting must have one of the values. A value
	 *          with ! in front means "anything but".
	 * - why  : what the shop owner reads when the setting does not count
	 * - only : modern|classic, when it belongs to one of the two checkout designs
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function conditions(): array {
		$modern  = __( 'Used by Modern Checkout only.', 'kanzoo-commerce-pages' );
		$classic = __( 'Used by Classic Checkout only.', 'kanzoo-commerce-pages' );
		$columns = __( 'Used by Modern Checkout with two columns.', 'kanzoo-commerce-pages' );
		$forms   = __( 'Used by Modern Checkout with the Kanzoo address forms.', 'kanzoo-commerce-pages' );
		$ask     = __( 'Used by Modern Checkout when customers are asked which billing address to use.', 'kanzoo-commerce-pages' );
		$google  = __( 'Used when the font is “A Google font”.', 'kanzoo-commerce-pages' );
		$picture = __( 'Used once a picture is chosen.', 'kanzoo-commerce-pages' );
		$page    = __( 'Used when you choose “Another page” above.', 'kanzoo-commerce-pages' );

		$panel = static fn( array $more = array() ): array => array(
			'when' => array( array( 'legal.secure_enable' => '1' ) + $more ),
			'why'  => $more ? __( 'Used when the panel with payment logos is on and has a picture.', 'kanzoo-commerce-pages' ) : self::needs( 'legal.secure_enable' ),
		);

		$child = static fn( string $parent ): array => array(
			'when' => array( array( $parent => '1' ) ),
			'why'  => self::needs( $parent ),
		);

		$layout = static fn( string $mode, string $why, array $more = array() ): array => array(
			'when' => array( array( 'checkout.layout_mode' => $mode ) + $more ),
			'why'  => $why,
			'only' => $mode,
		);

		$own_forms = array(
			'when' => array( array( 'checkout.layout_mode' => 'classic' ), array( 'checkout.billing_mode' => '!wc_default' ) ),
			'why'  => __( 'Not used while “Billing address” is set to the address forms of WooCommerce.', 'kanzoo-commerce-pages' ),
		);

		return array(
			'design.font_family_custom'        => array(
				'when' => array( array( 'design.font_family' => 'custom' ) ),
				'why'  => __( 'Used when the font is “A font I name myself”.', 'kanzoo-commerce-pages' ),
			),
			'design.google_font_family'        => array(
				'when' => array( array( 'design.font_family' => 'webfont' ) ),
				'why'  => $google,
			),
			'design.google_font_enable'        => array(
				'when' => array( array( 'design.font_family' => 'webfont' ) ),
				'why'  => $google,
			),
			'design.google_font_weights'       => array(
				'when' => array( array( 'design.font_family' => 'webfont' ) ),
				'why'  => $google,
			),
			'design.container_width'           => array(
				'when' => array( array( 'design.page_width_mode' => 'contained' ) ),
				'why'  => __( 'Not used while the page is as wide as the theme allows.', 'kanzoo-commerce-pages' ),
			),

			'checkout.layout'                  => $layout( 'modern', $modern ),
			'checkout.col_left_width'          => $layout( 'modern', $columns, array( 'checkout.layout' => 'split' ) ),
			'checkout.sticky_summary'          => $layout( 'modern', $columns, array( 'checkout.layout' => 'split' ) ),
			'checkout.reverse_columns'         => array(
				'when' => array( array( 'checkout.layout_mode' => 'classic' ), array( 'checkout.layout' => 'split' ) ),
				'why'  => __( 'Used only with two columns.', 'kanzoo-commerce-pages' ),
			),
			'checkout.mobile_summary'          => $layout( 'modern', $modern ),
			'checkout.billing_mode'            => $layout( 'modern', __( 'Used by Modern Checkout only. Classic Checkout always asks for the billing address and offers a box for another delivery address.', 'kanzoo-commerce-pages' ) ),
			'checkout.show_qty_badge'          => $child( 'checkout.show_thumbnails' ),
			'checkout.show_edit_cart'          => $layout( 'classic', $classic ),
			/* translators: %s: label of a checkbox on the same screen. */
			'checkout.edit_cart_text'          => $layout( 'classic', sprintf( __( 'Used by Classic Checkout when “%s” is on.', 'kanzoo-commerce-pages' ), self::label( 'checkout.show_edit_cart' ) ), array( 'checkout.show_edit_cart' => '1' ) ),
			'checkout.logo_id'                 => $child( 'checkout.show_logo' ),
			'checkout.logo_width'              => $child( 'checkout.show_logo' ),
			'legal.secure_heading'             => $panel(),
			'legal.secure_image_id'            => $panel(),
			'legal.secure_image_width'         => $panel( array( 'legal.secure_image_id' => '!0' ) ),
			'legal.secure_caption'             => $panel(),
			'checkout.show_trust'              => $layout( 'modern', __( 'Used by Modern Checkout, and only while the panel with payment logos is off: the panel takes its place.', 'kanzoo-commerce-pages' ), array( 'legal.secure_enable' => '0' ) ),
			'checkout.trust_text'              => $layout(
				'modern',
				/* translators: %s: label of a checkbox on the same screen. */
				sprintf( __( 'Used by Modern Checkout when “%s” is on and the panel with payment logos is off.', 'kanzoo-commerce-pages' ), self::label( 'checkout.show_trust' ) ),
				array(
					'legal.secure_enable' => '0',
					'checkout.show_trust' => '1',
				)
			),
			'checkout.signin_text'             => $child( 'checkout.show_signin' ),
			'checkout.marketing_label'         => $child( 'checkout.show_marketing' ),
			'checkout.marketing_save_user'     => $child( 'checkout.show_marketing' ),
			'checkout.contact_title'           => $layout( 'modern', $forms, array( 'checkout.billing_mode' => '!wc_default' ) ),
			'checkout.contact_help'            => $layout( 'modern', $forms, array( 'checkout.billing_mode' => '!wc_default' ) ),
			'checkout.delivery_title'          => $layout( 'modern', $forms, array( 'checkout.billing_mode' => '!wc_default' ) ),
			'checkout.billing_title'           => $own_forms,
			'checkout.billing_help'            => $own_forms,
			'checkout.billing_same_label'      => $layout( 'modern', $ask, array( 'checkout.billing_mode' => array( 'same_default', 'different_default' ) ) ),
			'checkout.billing_different_label' => $layout( 'modern', $ask, array( 'checkout.billing_mode' => array( 'same_default', 'different_default' ) ) ),
			'checkout.ship_different_label'    => $layout( 'classic', $classic ),
			'checkout.notes_title'             => array(
				'when' => array(
					array(
						'checkout.show_order_notes' => '1',
						'checkout.layout_mode'      => 'classic',
					),
					array(
						'checkout.show_order_notes' => '1',
						'checkout.billing_mode'     => '!wc_default',
					),
				),
				'why'  => __( 'Used when you ask for order notes, or when another plugin adds a field in the same place. The address forms of WooCommerce have a title of their own.', 'kanzoo-commerce-pages' ),
			),
			'checkout.payment_help'            => $child( 'checkout.show_payment_help' ),
			'checkout.bg_size'                 => array(
				'when' => array( array( 'checkout.bg_image_id' => '!0' ) ),
				'why'  => $picture,
			),
			'checkout.bg_position'             => array(
				'when' => array( array( 'checkout.bg_image_id' => '!0' ) ),
				'why'  => $picture,
			),
			'checkout.bg_repeat'               => array(
				'when' => array(
					array(
						'checkout.bg_image_id' => '!0',
						'checkout.bg_size'     => '!cover',
					),
				),
				'why'  => __( 'Used when the picture does not fill the whole checkout.', 'kanzoo-commerce-pages' ),
			),
			'checkout.bg_opacity'              => array(
				'when' => array( array( 'checkout.bg_image_id' => '!0' ) ),
				'why'  => $picture,
			),

			'cart.sticky_totals'               => array(
				'when' => array( array( 'cart.layout' => 'split' ) ),
				'why'  => __( 'Used when the total stands beside the products.', 'kanzoo-commerce-pages' ),
			),
			'account.sidebar_position'         => array(
				'when' => array( array( 'account.nav_style' => 'sidebar' ) ),
				'why'  => __( 'Used when the menu stands beside the page.', 'kanzoo-commerce-pages' ),
			),
			'tracking.timeline_style'          => $child( 'tracking.show_timeline' ),

			'legal.privacy_page'               => array(
				'when' => array( array( 'legal.privacy_source' => 'custom' ) ),
				'why'  => $page,
			),
			'legal.terms_page'                 => array(
				'when' => array( array( 'legal.terms_source' => 'custom' ) ),
				'why'  => $page,
			),
			'legal.message'                    => $child( 'legal.show_message' ),
			'checkout.privacy_text'            => $child( 'legal.show_message' ),
			'checkout.terms_text'              => $child( 'legal.show_message' ),
			'legal.consent_label'              => $child( 'legal.require_consent' ),
			'legal.consent_error'              => $child( 'legal.require_consent' ),
		);
	}

	/**
	 * Returns the sentence for a setting that is part of a switch.
	 *
	 * @param string $path Switch as group.key.
	 * @return string
	 */
	private static function needs( string $path ): string {
		/* translators: %s: label of a checkbox on the same screen. */
		return sprintf( __( 'Used when “%s” is on.', 'kanzoo-commerce-pages' ), self::label( $path ) );
	}

	/**
	 * Returns the label of a setting.
	 *
	 * @param string $path Setting as group.key.
	 * @return string
	 */
	public static function label( string $path ): string {
		return (string) ( self::field( $path )['label'] ?? $path );
	}

	/**
	 * Returns the definition of a setting.
	 *
	 * @param string $path Setting as group.key.
	 * @return array<string,mixed>|null
	 */
	public static function field( string $path ): ?array {
		[ $group, $key ] = array_pad( explode( '.', $path, 2 ), 2, '' );

		return Defaults::schema()[ $group ][ $key ] ?? null;
	}

	/**
	 * Returns the settings that a screen shows on this site.
	 *
	 * @param string $screen Screen key.
	 * @return array<int,string> Settings as group.key.
	 */
	public static function paths( string $screen ): array {
		$sections = self::screens()[ $screen ] ?? array();

		return array_values( array_filter( array_merge( array(), ...array_values( array_column( $sections, 'keys' ) ) ), array( self::class, 'is_shown' ) ) );
	}

	/**
	 * Whether this site gets to see a setting.
	 *
	 * @param string $path Setting as group.key.
	 * @return bool
	 */
	public static function is_shown( string $path ): bool {
		$field = self::field( $path );

		if ( null === $field || ! empty( $field['retired'] ) ) {
			return false;
		}

		return ! in_array( $path, self::LEGACY, true ) || '' !== trim( self::as_text( self::value( $path ) ) );
	}

	/**
	 * Returns the settings that "Reset" on a screen puts back.
	 *
	 * @param string $screen Screen key.
	 * @return array<int,string> Settings as group.key.
	 */
	public static function resettable( string $screen ): array {
		return array_values( array_diff( self::paths( $screen ), self::NEVER_RESET ) );
	}

	/**
	 * Returns a stored value.
	 *
	 * @param string $path Setting as group.key.
	 * @return mixed
	 */
	public static function value( string $path ): mixed {
		[ $group, $key ] = array_pad( explode( '.', $path, 2 ), 2, '' );

		$value = Settings::stored()[ $group ][ $key ] ?? null;

		// Written by a script it can be the word "no", which PHP takes for a yes.
		return 'bool' === ( self::field( $path )['type'] ?? '' ) ? Sanitizer::bool( $value ) : $value;
	}

	/**
	 * Returns a value the way a form sends it.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function as_text( mixed $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Whether a setting counts with what is stored now, and with what the shortcode says.
	 *
	 * @param string $path Setting as group.key.
	 * @return bool
	 */
	public static function is_used( string $path ): bool {
		$alternatives = self::conditions()[ $path ]['when'] ?? array();

		foreach ( $alternatives as $rules ) {
			$fits = true;

			foreach ( $rules as $other => $wanted ) {
				$fits = $fits && self::fits( self::in_shortcode()[ $other ] ?? self::as_text( self::value( $other ) ), (array) $wanted );
			}

			if ( $fits ) {
				return true;
			}
		}

		return ! $alternatives;
	}

	/**
	 * Whether a value is one of those wanted. The admin script has the same rule.
	 *
	 * @param string            $value  Value.
	 * @param array<int,string> $wanted Wanted values; one with ! in front means "anything but".
	 * @return bool
	 */
	private static function fits( string $value, array $wanted ): bool {
		foreach ( $wanted as $one ) {
			if ( str_starts_with( $one, '!' ) ? $value !== substr( $one, 1 ) : $value === $one ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns a remark that depends on the state of the shop, with links, or an empty string.
	 *
	 * @param string $path Setting as group.key.
	 * @return string HTML.
	 */
	public static function note( string $path ): string {
		$general  = admin_url( 'admin.php?page=wc-settings&tab=general' );
		$accounts = admin_url( 'admin.php?page=wc-settings&tab=account' );
		$change   = __( 'Change this in WooCommerce', 'kanzoo-commerce-pages' );
		$coupons  = 'yes' === get_option( 'woocommerce_enable_coupons', 'yes' );
		$register = 'yes' === get_option( 'woocommerce_enable_myaccount_registration', 'no' );

		switch ( $path ) {
			case 'checkout.show_company':
				return 'hidden' === get_option( 'woocommerce_checkout_company_field', 'optional' )
					? self::sentence( __( 'WooCommerce hides the company field, so ticking this changes nothing. Switch the field on in WooCommerce first.', 'kanzoo-commerce-pages' ), self::fields_url(), $change )
					: '';

			case 'checkout.show_order_notes':
				return apply_filters( 'woocommerce_enable_order_notes_field', 'yes' === get_option( 'woocommerce_enable_order_comments', 'yes' ) ) // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
					? ''
					: esc_html__( 'Order notes are switched off for the whole shop by another plugin or by code, so ticking this changes nothing.', 'kanzoo-commerce-pages' );

			case 'checkout.show_coupon':
			case 'cart.show_coupon':
				if ( ! $coupons ) {
					return self::sentence( __( 'Coupons are switched off in WooCommerce, so customers do not see the box.', 'kanzoo-commerce-pages' ), $general, $change );
				}

				$other = 'cart.show_coupon' === $path ? 'checkout.show_coupon' : 'cart.show_coupon';
				$on    = Sanitizer::bool( self::value( $other ) );

				if ( 'cart.show_coupon' === $path ) {
					$text = $on ? __( 'The checkout has its own box, which is on.', 'kanzoo-commerce-pages' ) : __( 'The checkout has its own box, which is off.', 'kanzoo-commerce-pages' );

					return self::sentence( $text, self::field_url( 'checkout', $other ), __( 'Go to that setting', 'kanzoo-commerce-pages' ) );
				}

				$text = $on ? __( 'The cart has its own box, which is on.', 'kanzoo-commerce-pages' ) : __( 'The cart has its own box, which is off.', 'kanzoo-commerce-pages' );

				return self::sentence( $text, self::field_url( 'cart', $other ), __( 'Go to that setting', 'kanzoo-commerce-pages' ) );

			case 'checkout.billing_mode':
				if ( ! wc_shipping_enabled() ) {
					return self::sentence( __( 'WooCommerce delivers nothing in this shop, so customers fill in one address. Only the last of these choices, the address forms of WooCommerce, still changes the page.', 'kanzoo-commerce-pages' ), $general, $change );
				}

				if ( wc_ship_to_billing_address_only() ) {
					return self::sentence( __( 'WooCommerce delivers to the billing address only, so customers fill in one address. Only the last of these choices, the address forms of WooCommerce, still changes the page.', 'kanzoo-commerce-pages' ), admin_url( 'admin.php?page=wc-settings&tab=shipping&section=options' ), $change );
				}

				return 0 === wc_get_shipping_method_count( true )
					? self::sentence( __( 'WooCommerce has no delivery method, so customers fill in one address. Only the last of these choices, the address forms of WooCommerce, still changes the page.', 'kanzoo-commerce-pages' ), admin_url( 'admin.php?page=wc-settings&tab=shipping' ), $change )
					: '';

			case 'cart.show_shipping_calculator':
				if ( ! wc_shipping_enabled() ) {
					return self::sentence( __( 'WooCommerce delivers nothing in this shop, so customers do not see the delivery cost calculator.', 'kanzoo-commerce-pages' ), $general, $change );
				}

				if ( 'yes' !== get_option( 'woocommerce_enable_shipping_calc', 'yes' ) ) {
					return self::sentence( __( 'The delivery cost calculator is switched off in WooCommerce, so customers do not see it.', 'kanzoo-commerce-pages' ), admin_url( 'admin.php?page=wc-settings&tab=shipping&section=options' ), $change );
				}

				return 0 === wc_get_shipping_method_count( true )
					? self::sentence( __( 'WooCommerce has no delivery method, so customers do not see the delivery cost calculator.', 'kanzoo-commerce-pages' ), admin_url( 'admin.php?page=wc-settings&tab=shipping' ), $change )
					: '';

			case 'account.auth_layout':
				return $register ? '' : self::sentence( __( 'Customers cannot register on this page, because that is switched off in WooCommerce. Only the log in form shows, so this changes nothing.', 'kanzoo-commerce-pages' ), $accounts, $change );

			case 'account.register_heading':
				return $register ? '' : self::sentence( __( 'Customers cannot register on this page, because that is switched off in WooCommerce.', 'kanzoo-commerce-pages' ), $accounts, $change );

			case 'legal.require_consent':
				$legal = Plugin::instance()->get( 'legal' );

				return $legal instanceof Legal && $legal->woocommerce_terms_active()
					? self::sentence( __( 'WooCommerce already asks customers to accept your terms, because a terms page is set there. That box is used, and this one is not added.', 'kanzoo-commerce-pages' ), admin_url( 'admin.php?page=wc-settings&tab=advanced' ), $change )
					: '';

			case 'legal.privacy_source':
				return self::page_note( absint( get_option( 'wp_page_for_privacy_policy', 0 ) ), __( 'The privacy page set in WordPress:', 'kanzoo-commerce-pages' ), admin_url( 'options-privacy.php' ) );

			case 'legal.terms_source':
				return self::page_note( absint( get_option( 'woocommerce_terms_page_id', 0 ) ), __( 'The terms page set in WooCommerce:', 'kanzoo-commerce-pages' ), admin_url( 'admin.php?page=wc-settings&tab=advanced' ) );
		}

		return '';
	}

	/**
	 * Returns a remark about a page that is chosen somewhere else.
	 *
	 * @param int    $page_id Page id, or 0.
	 * @param string $intro   What the page is.
	 * @param string $url     Where it is chosen.
	 * @return string HTML.
	 */
	private static function page_note( int $page_id, string $intro, string $url ): string {
		$page = $page_id > 0 ? get_post( $page_id ) : null;

		if ( ! $page instanceof \WP_Post || 'trash' === $page->post_status ) {
			$name = __( 'none', 'kanzoo-commerce-pages' );
		} elseif ( 'publish' === $page->post_status ) {
			$name = get_the_title( $page );
		} else {
			/* translators: %s: page title. */
			$name = sprintf( __( '%s (not published: customers cannot open it)', 'kanzoo-commerce-pages' ), get_the_title( $page ) );
		}

		return self::sentence( $intro . ' ' . wp_strip_all_tags( $name ) . '.', $url, __( 'Change', 'kanzoo-commerce-pages' ) );
	}

	/**
	 * Returns what WooCommerce decides about the checkout form, with a link to each setting.
	 *
	 * @return array<int,array{label:string,value:string,url:string}>
	 */
	public static function woocommerce_facts(): array {
		$states = array(
			'required' => __( 'required', 'kanzoo-commerce-pages' ),
			'optional' => __( 'optional', 'kanzoo-commerce-pages' ),
			'hidden'   => __( 'hidden', 'kanzoo-commerce-pages' ),
		);

		$phone = (string) get_option( 'woocommerce_checkout_phone_field', 'required' );
		$line  = (string) get_option( 'woocommerce_checkout_address_2_field', 'optional' );

		return array(
			array(
				'label' => __( 'Phone number', 'kanzoo-commerce-pages' ),
				'value' => $states[ $phone ] ?? $phone,
				'url'   => self::fields_url(),
			),
			array(
				'label' => __( 'Second address line', 'kanzoo-commerce-pages' ),
				'value' => $states[ $line ] ?? $line,
				'url'   => self::fields_url(),
			),
			array(
				'label' => __( 'Ordering without an account', 'kanzoo-commerce-pages' ),
				'value' => 'yes' === get_option( 'woocommerce_enable_guest_checkout', 'yes' ) ? __( 'allowed', 'kanzoo-commerce-pages' ) : __( 'not allowed', 'kanzoo-commerce-pages' ),
				'url'   => admin_url( 'admin.php?page=wc-settings&tab=account' ),
			),
		);
	}

	/**
	 * Returns what the owner should know before using a screen.
	 *
	 * @param string $screen Screen key.
	 * @return array<int,array{type:string,html:string}>
	 */
	public static function screen_notices( string $screen ): array {
		$notices = array();

		if ( 'checkout' === $screen && Template_Loader::instance()->theme_owns_checkout() ) {
			$notices[] = array(
				'type' => 'warning',
				'html' => self::sentence(
					__( 'Your theme has its own checkout form, and it is used now. Only these settings still work: name, company, order notes, the words on the order button, the background picture, and everything under Legal.', 'kanzoo-commerce-pages' ),
					self::field_url( 'tools', 'advanced.respect_theme_templates' ),
					__( 'Use the Kanzoo checkout instead', 'kanzoo-commerce-pages' )
				),
			);
		}

		$attributes = self::shortcode_attributes( $screen );

		if ( $attributes ) {
			$notices[] = array(
				'type' => 'info',
				'html' => sprintf(
					/* translators: %s: shortcode attributes, for example layout="single". */
					esc_html__( 'The shortcode on your page has its own values: %s. They win over the settings on this screen. Remove them from the shortcode to use the settings here.', 'kanzoo-commerce-pages' ),
					'<code>' . esc_html( $attributes ) . '</code>'
				),
			);
		}

		if ( 'legal' === $screen ) {
			$notices[] = array(
				'type' => 'info',
				'html' => self::sentence( __( 'The panel with your payment logos has moved to the Checkout screen.', 'kanzoo-commerce-pages' ), self::field_url( 'checkout', 'legal.secure_enable' ), __( 'Go there', 'kanzoo-commerce-pages' ) ),
			);
		}

		return $notices;
	}

	/**
	 * Returns the attributes of the shortcode on the page that a screen is about.
	 *
	 * @param string $screen Screen key.
	 * @return string
	 */
	private static function shortcode_attributes( string $screen ): string {
		$context = 'account' === $screen ? 'myaccount' : $screen;
		$config  = Page_Manager::contexts()[ $context ] ?? null;

		return null === $config ? '' : Assets::shortcode_attributes( Preview::page_id( $context ), $config['shortcode'] );
	}

	/**
	 * Returns the values that the shortcodes on the pages set themselves, as far as other settings
	 * depend on them.
	 *
	 * @return array<string,string> Setting as group.key => value as a form sends it.
	 */
	public static function in_shortcode(): array {
		static $found = null;

		if ( null !== $found ) {
			return $found;
		}

		$found   = array();
		$parents = array(
			'checkout' => array( 'layout' => 'checkout.layout' ),
			'cart'     => array( 'layout' => 'cart.layout' ),
			'account'  => array( 'navigation' => 'account.nav_style' ),
			'tracking' => array( 'show_timeline' => 'tracking.show_timeline' ),
		);

		foreach ( $parents as $screen => $names ) {
			$text   = self::shortcode_attributes( $screen );
			$values = '' !== $text ? (array) shortcode_parse_atts( $text ) : array();

			foreach ( $names as $name => $path ) {
				$value = strtolower( trim( (string) ( $values[ $name ] ?? '' ) ) );
				$field = (array) self::field( $path );

				if ( 'bool' === $field['type'] ) {
					// Anything else is ignored by the shortcode too.
					$value = in_array( $value, array( 'yes', 'true', '1', 'on', 'no', 'false', '0', 'off' ), true ) ? self::as_text( Sanitizer::bool( $value ) ) : '';
				} elseif ( ! isset( $field['choices'][ $value ] ) ) {
					$value = '';
				}

				if ( '' !== $value ) {
					$found[ $path ] = $value;
				}
			}
		}

		return $found;
	}

	/**
	 * Whether the form can tell which settings count.
	 *
	 * Code on the site can choose the checkout design or the billing address itself. The form
	 * then shows every setting, and only says when each one counts.
	 *
	 * @return bool
	 */
	public static function can_fold(): bool {
		foreach ( array( 'kcp_design_settings', 'kcp_checkout_layout_mode', 'kcp_checkout_billing_mode', 'kcp_checkout_show_billing_selector', 'kcp_legal_consent_required' ) as $filter ) {
			if ( has_filter( $filter ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Returns the address of a Kanzoo screen.
	 *
	 * @param string $screen Screen key.
	 * @return string
	 */
	public static function screen_url( string $screen ): string {
		return admin_url( 'admin.php?page=' . Admin::MENU_SLUG . ( '' === $screen ? '' : '-' . $screen ) );
	}

	/**
	 * Returns the address of one setting.
	 *
	 * @param string $screen Screen that shows it.
	 * @param string $path   Setting as group.key.
	 * @return string
	 */
	public static function field_url( string $screen, string $path ): string {
		return self::screen_url( $screen ) . '#' . self::row_id( $path );
	}

	/**
	 * Returns the id of the row of a setting.
	 *
	 * @param string $path Setting as group.key.
	 * @return string
	 */
	public static function row_id( string $path ): string {
		return 'kcp-row-' . str_replace( '.', '-', $path );
	}

	/**
	 * Returns the address of the checkout fields in the Customizer.
	 *
	 * @return string
	 */
	private static function fields_url(): string {
		return admin_url( 'customize.php?autofocus[section]=woocommerce_checkout' );
	}

	/**
	 * Returns a sentence that ends with a link.
	 *
	 * @param string $text Sentence.
	 * @param string $url  Address.
	 * @param string $link Text of the link.
	 * @return string HTML.
	 */
	private static function sentence( string $text, string $url, string $link ): string {
		return esc_html( $text ) . ' ' . self::link( $url, $link );
	}

	/**
	 * Returns a link.
	 *
	 * @param string $url  Address.
	 * @param string $text Text.
	 * @return string HTML.
	 */
	private static function link( string $url, string $text ): string {
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
	}
}
