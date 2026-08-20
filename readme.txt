=== Kanzoo Commerce Pages ===
Contributors: kanzooglobal
Tags: woocommerce, checkout, cart, my account, order tracking
Requires at least: 6.3
Tested up to: 6.7
Requires PHP: 8.1
WC requires at least: 8.0
WC tested up to: 9.6
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Modern, premium Cart, Checkout, My Account and Order Tracking interfaces for WooCommerce — available as shortcodes, with optional page replacement.

== Description ==

Kanzoo Commerce Pages gives the four WooCommerce customer facing pages a modern split layout,
without changing WooCommerce, your theme or any other plugin.

The plugin never re-implements commerce logic. Each shortcode boots the matching WooCommerce
shortcode controller and swaps only the presentation templates while it renders, so order
creation, payment gateways, shipping packages, coupons, taxes, sessions, nonces and
High-Performance Order Storage all run through unmodified WooCommerce code.

**What you get**

* A two column checkout: contact, delivery, shipping method, billing and payment on the left, a sticky order summary on the right.
* A cart with stepper quantity controls, optional AJAX updates, a sticky totals card and a designed empty state.
* A My Account area with sidebar or tab navigation, dashboard summary cards and responsive order cards.
* A secure order tracking page with a status timeline.
* A matching order received (thank you) page.
* A full design system in the admin: colours, typography, spacing, radii, shadows, layout widths and custom CSS.
* Three original presets: Modern Split, Minimal Checkout and Soft Commerce.
* A live preview at desktop, tablet and mobile widths.

**Shortcodes**

* `[kanzoo_checkout]`
* `[kanzoo_cart]`
* `[kanzoo_my_account]`
* `[kanzoo_order_tracking]`
* `[kanzoo_mini_cart]`

== Installation ==

1. Upload the `kanzoo-commerce-pages` folder to `/wp-content/plugins/`, or install the ZIP from Plugins → Add New → Upload Plugin.
2. Activate the plugin.
3. The setup wizard opens automatically. Create or pick a page for each interface, choose a preset, and decide whether WooCommerce should use the Kanzoo pages.
4. Fine tune the design under Kanzoo Commerce → Global Design and the per interface screens.

Your original WooCommerce page settings are snapshotted before anything is replaced, and can
be restored with one click from Kanzoo Commerce → Pages. No page is ever deleted.

== Frequently Asked Questions ==

= Does this work with the WooCommerce Cart and Checkout blocks? =

No, and it does not pretend to. Kanzoo renders the classic shortcode based interfaces. The
plugin declares itself incompatible with `cart_checkout_blocks`, detects block based pages and
warns you before you replace one. The original page is kept so you can switch back.

= Will my payment gateway keep working? =

Yes. Gateways are rendered from the gateway objects themselves — no gateway id is ever
hardcoded — and the payment box keeps the WooCommerce markup, classes, nonce and place order
button that gateways and the WooCommerce checkout script depend on.

= Does it support High-Performance Order Storage? =

Yes. The plugin declares HPOS compatibility and only ever touches orders through WooCommerce
CRUD objects such as `wc_get_order()` and `wc_get_orders()`.

= What happens when I deactivate the plugin? =

The original WooCommerce page assignments are restored automatically. Nothing is deleted.

= What happens when I delete the plugin? =

Nothing is removed unless you opted in under Kanzoo Commerce → Tools → Advanced. Pages, orders
and customer data are never deleted in any case.

== Screenshots ==

1. The split checkout with the sticky order summary.
2. The cart with stepper quantity controls and sticky totals.
3. The My Account dashboard with summary cards.
4. Order tracking with the status timeline.
5. The admin design screen with the live preview.

== Changelog ==

= 1.2.0 =
* Fixed: every design setting was inert on the front end. The generated stylesheet declared its
  custom properties on :root while the base stylesheet declares them on .kcp-page, which is a
  closer ancestor, so the fallbacks always won and no colour, spacing or preset had any effect.
* Added: three more presets — Compact Checkout, Premium Editorial and Dark Summary — for six.
* Added: order summary text colour tokens, so a dark summary panel stays readable.
* Changed: visual system pass across headings, dividers, selected states, the order summary,
  tabular figures for prices, and a near-black call to action with much stronger contrast.

= 1.1.0 =
* Fixed: the "use a different billing address" option was missing at checkout whenever
  WooCommerce stopped collecting a delivery address (no reachable shipping method, shipping
  disabled, or "force shipping to the billing address").
* Fixed: the billing fieldset ignored the hidden attribute, so the toggle had no visible effect.
* Fixed: the order summary shipped collapsed on desktop with its reveal button hidden, making
  line items, the discount field and totals invisible.
* Added: Checkout > Billing address behaviour setting with five modes, plus configurable labels.
* Added: System Status now explains exactly why the billing selector is or is not showing.
* Added: a 56-check regression test that renders the real checkout chain.

= 1.0.1 =
* Fixed: fatal error on activation. The autoloader could not resolve class names containing
  an underscore or an acronym, so Page_Manager, Template_Loader, CSS_Generator, System_Status
  and Settings_Page were never loaded.
* Security: the restricted custom CSS filter now strips @import at-rules in full, and closing
  style tags are removed for every user.
* Fixed: the restricted custom CSS filter no longer strips the child combinator ">".
* Added: a dependency-free smoke test (php tests/smoke-test.php) covering activation,
  autoloading, sanitising, template resolution and every admin screen.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.2.0 =
Design settings and presets now actually apply — previously they were overridden by the base
stylesheet. Includes a full visual pass and three new presets.

= 1.1.0 =
Fixes the missing "different billing address" option and an order summary that was invisible on
desktop with default settings. Recommended for all users.

= 1.0.1 =
Fixes a fatal error that prevented the plugin from being activated. Update immediately.

= 1.0.0 =
Initial release.
