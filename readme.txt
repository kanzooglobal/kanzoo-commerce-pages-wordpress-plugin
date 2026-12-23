=== Kanzoo Commerce Pages ===
Contributors: kanzooglobal
Tags: woocommerce, checkout, cart, my account, order tracking
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.1
WC requires at least: 8.0
WC tested up to: 11.4
Stable tag: 1.6.0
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

* Two checkout layouts. **Modern**: contact, delivery, shipping method, billing and payment on the left, a sticky order summary on the right. **Classic**: address details on the left, one panel on the right holding the order, payment and the place order button.
* A single **Full name** field as an alternative to first + last, with WooCommerce still receiving a normal name pair and the exact text the customer typed stored on the order.
* A **Legal & Policies** system: privacy from WordPress, terms from WooCommerce, an optional return policy, one server-validated consent checkbox, and no duplicate legal paragraphs.
* Optional secure checkout section with your own media-library image, and an optional order total inside the place order button.
* A cart with stepper quantity controls, optional AJAX updates, a sticky totals card and a designed empty state.
* A My Account area with sidebar or tab navigation, dashboard summary cards and responsive order cards.
* A secure order tracking page with a status timeline.
* A matching order received (thank you) page. Block themes show WooCommerce's own.
* A full design system in the admin: colours, typography, spacing, radii, shadows, layout widths and custom CSS.
* Six original presets: Modern Split, Minimal Checkout, Soft Commerce, Compact Checkout, Premium Editorial and Dark Summary.
* A live preview of your real page at desktop, tablet and phone widths.
* Settings in plain words, in sections, showing only what counts for your shop, with Undo for large changes.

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
4. Fine tune the design under Kanzoo Commerce → Design, and each page on its own screen.

Your original WooCommerce page settings are snapshotted before anything is replaced, and can
be restored with one click from Kanzoo Commerce → Pages. No page is ever deleted.

== Frequently Asked Questions ==

= I already use the plugin. Will updating change my checkout? =

No. Every setting added in 1.3.0 defaults to the previous behaviour: the layout stays Modern,
the name fields stay first + last, no consent is required, and the secure section and
total-in-button stay off. Upgrading only fills in the new settings with those defaults — it
never resets anything you configured.

= Does the Full name field break payment gateways? =

It should not. The single field is a presentation choice only. Before WooCommerce validates
anything, the standard `billing_first_name` and `billing_last_name` are filled in from it, so
gateways, emails, the admin order screen and the REST API all see a normal WooCommerce name.
A one-word name puts the whole word in the first name and leaves the last name empty; if a
particular gateway rejects that, the `kcp_full_name_parts` filter lets you supply a
placeholder for that gateway rather than showing every customer a duplicated name.

= Will I end up with two "I agree to the terms" checkboxes? =

No. If WooCommerce is configured to require terms acceptance, its own checkbox is
authoritative and Kanzoo adds none of its own. The Kanzoo consent checkbox only appears when
WooCommerce is not already asking.

= Can customers change quantities on the checkout page? =

No, by design. The order summary shows quantities but does not edit them; an *Edit cart* link
takes the customer back to the cart, where WooCommerce owns that flow.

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

The shop goes back to the WooCommerce pages it used before, automatically. Where the Kanzoo shortcode
took the place of WooCommerce's cart or checkout on a page, the old content of that page comes back.
Nothing is deleted.

= What happens when I delete the plugin? =

Nothing is removed unless you opted in under Kanzoo Commerce → Tools → Advanced. Pages, orders
and customer data are never deleted in any case.

== Screenshots ==

1. The split checkout with the sticky order summary.
2. The cart with stepper quantity controls and sticky totals.
3. The My Account dashboard with summary cards.
4. Order tracking with the status timeline.
5. The design screen with the live preview.

== Changelog ==

= 1.6.0 =
* New: a cleaner look for the cart, checkout, account, thank-you and tracking pages. Your settings stay as they are.
* New: the screens in WordPress are designed anew: a clear dashboard, tidy settings, presets with a small drawing.
* Improved: links, tabs and small buttons stay quiet in themes that give every button their color by force.
* Fixed: delivery and payment choices were in capitals in themes that write every label that way.
* Fixed: long names of payment methods broke in the middle of a word on phones.
* Fixed: the cart was a little wider than the screen on some phones.

= 1.5.2 =
* Fixed: the dashboard said that everything looks healthy when Kanzoo was on none of the shop's pages.
* Changed: the setup wizard says how to look at the pages first, without a change for your customers.

= 1.5.1 =
* Fixed: when one answer of the shop got lost on a bad connection, the checkout totals stayed grey and the
  order button did nothing.
* Fixed: themes that move the payment box had two order buttons, and themes or SEO plugins that read the page
  early left the checkout, cart or account page empty.
* Fixed: tick boxes, such as the one for the terms, could not be seen in some themes.
* Fixed: quick changes of a quantity, or going to the checkout right after one, could order the old quantity.
* Fixed: removing a product was sent twice, and "Undo?" was often missing.
* Fixed: amounts were cut off on phones when a payment method has a long name, such as SSLCommerz's.
* Fixed: tracking said "Payment confirmed" for orders that are paid on delivery.
* Fixed: on some servers every Kanzoo page was a "critical error".
* Fixed: pages from a page cache lost their colours after a setting was saved.
* Fixed: a settings file from another shop put the wrong logo and policy pages in place.
* Added: a button to show the password, the accepted policies on the order screen, and a setting for headers
  that stay in view.
* The full list is in CHANGELOG.md.

= 1.5.0 =
* Changed: the settings are in sections, in plain words, the most used ones first. Settings that have no
  effect in your shop are hidden, with the reason.
* Added: Undo for a reset, a preset, an import and the setup wizard.
* Added: remarks where WooCommerce or the shortcode on your page decides instead of the setting.
* Added: "Not saved yet" with Undo changes, and a warning before you leave with unsaved changes.
* Fixed: the Pages screen was empty since 1.0.0.
* Fixed: choosing an existing page could show two checkouts, one below the other. "Go back to the earlier
  pages" and switching the plugin off bring the old content of the page back.
* Fixed: switching the plugin off left shops with the shortcodes in Elementor pages without a checkout. The
  earlier WooCommerce pages are used for that time, and the Kanzoo pages again afterwards.
* Fixed: running the setup wizard again replaced your design without asking.
* Fixed: a greeting with a percent sign could stop every My Account page.
* Fixed: the shipping calculator disappeared from the cart after a quantity was changed.
* Fixed: Google fonts with a space in the name were never loaded.
* Fixed: texts could not be read on a dark summary color, and white text stayed after Dark Summary.
* Fixed: the checkout logo ignored its width in some themes, and SVG logos were not visible.
* Fixed: a customer's order note on the tracking page is shown only to that customer, logged in.
* The full list is in CHANGELOG.md.

= 1.4.0 =
* Fixed: WooCommerce's "I have read and agree to the terms" box could not be ticked. Shops with a
  Terms page set in WooCommerce could not take orders.
* Fixed: required billing fields such as a tax number were hidden, and the order was then refused.
* Fixed: shops where customers must have an account showed no way to log in at checkout.
* Fixed: on a page that is not selected as WooCommerce's checkout page, the delivery price did not
  follow the address and payment providers did not load their fields.
* Fixed: signed in customers lost the billing address and phone number saved in their account, and a new
  delivery address was replaced by the old one after a look at the cart.
* Fixed: with a discount code for free delivery, delivery was still charged.
* Fixed: orders that were not paid were called "confirmed" on the order received page.
* Fixed: "Please log in" in the message about an email address that is already registered did nothing.
* Fixed: a discount code being typed, and the tick for your policies, were lost when totals refreshed.
* Fixed: prices that include VAT ran out of the order summary.
* Fixed: payment providers' own fields, logos and "Save this card" boxes were covered or broken.
* Fixed: "Show the order total in the place order button" did nothing.
* Fixed: My Account stopped with a fatal error on WooCommerce 8.0 to 9.2.
* Fixed: error messages could not be read on a dark design.
* Changed: pages follow the room the theme gives them, not the width of the screen.
* Changed: on phones the order summary is above the form. "Always visible at the bottom" puts it back.
* Changed: themes can no longer replace the colours, fields and buttons chosen under Design. Custom CSS
  under Design keeps working.
* Changed: the settings preview shows your shop's real page, on desktop, tablet and phone, while you
  type. Nothing in it can place an order or change a cart.
* The full list is in CHANGELOG.md.

= 1.3.5 =
* Fixed: in the Modern layout the delivery price was one step behind the chosen district, so the
  total shown could differ from the total charged.
* Fixed: with a different billing address, delivery was priced for the billing address.
* Fixed: the Login button on the checkout page placed the order.
* Fixed: customers had no way to create an account at checkout when accounts are optional.
* Fixed: email and order notes appeared twice when WooCommerce's own address forms were used.
* Fixed: "Let theme template overrides win" could remove the payment methods and the order button.
* Fixed: the theme's own mini cart was replaced on every page after a cart change.
* Fixed: saving settings now confirms with a message.
* Fixed: System Status now really checks for newer WooCommerce templates.
* Updated every template for WooCommerce 11.4.

= 1.3.4 =
* Fixed: the checkout legal message (Privacy Policy, Terms, Return & Refund links) did not
  appear on stores updated from an earlier version, because the update deliberately leaves it
  switched off so it never adds wording to a live checkout on its own — but nothing told you
  that. Kanzoo Commerce > Legal & Policies now opens with a panel saying exactly what your
  checkout shows and, if nothing, why.
* Fixed: the Secure Checkout caption and the older trust message stacked when both were on.

= 1.3.3 =
* Fixed: the interface rendered with no styling when placed with a page builder. Elementor and
  others keep the layout in post meta, so the shortcode was invisible to asset detection and
  the stylesheet was never loaded — which also made every design setting look like it did
  nothing. Elementor, Beaver Builder, Oxygen, Bricks, SiteOrigin and Themify are now detected.
* Fixed: the privacy, terms and return policy page settings showed no dropdown at all on a site
  with no published pages, so they could not be set.
* Added: System Status now reports the active theme, any page builders, and which contexts were
  detected — the questions behind "it looks wrong on my theme".
* Added: documentation of exactly which hooks and class names the payment template preserves,
  and why that means Stripe, PayPal and every other normal WooCommerce gateway needs no
  Kanzoo-specific support.

= 1.3.2 =
* Fixed: "There has been a critical error on this website" on the shop page, and on any page
  that renders a WooCommerce template. Kanzoo's template filters declared strict parameter
  types, so a theme passing a null through wc_get_template() or wc_get_template_part() —
  which is entirely normal — became an uncaught TypeError. Kanzoo swaps no templates on those
  pages, so it was crashing pages it does not touch.
* Added: a front-end safety test proving Kanzoo is inert on the shop, product, category,
  front and blog pages, and that no hook callback can be crashed by an unexpected argument
  type.

= 1.3.1 =
* Fixed: fatal error on activation when two copies of the plugin were installed at once,
  which is what uploading an update before deleting the old folder leaves behind. The main
  plugin file no longer declares anything that can collide, and a second copy now stops
  itself with an explanatory notice instead of crashing the site.
* Added: an activation safety test covering double loading, declaration collisions, PHP
  version guarding and version consistency.

= 1.3.0 =
* Added: Classic Checkout layout — billing left, order and payment right — selectable under
  Checkout > Checkout layout. Modern stays the default, so nothing changes when you update.
* Added: Name field mode. One "Full name" field instead of first + last, with WooCommerce still
  receiving a normal name pair and the exact text the customer typed stored on the order.
* Added: Legal & Policies screen. Privacy from WordPress, terms from WooCommerce, an optional
  return policy page, one required consent checkbox validated server-side, and consent recorded
  on the order. Kanzoo adds no checkbox when WooCommerce already requires terms acceptance.
* Added: optional Secure checkout section with your own media-library image, and an optional
  order total inside the place order button.
* Added: marketing consent is now actually stored — on the order, optionally on the customer
  account, and visible on the admin order screen. Never pre-checked, never required.
* Added: an "Edit cart" link in the checkout order summary. Quantities are shown, not edited.
* Fixed: the "Use WooCommerce default behaviour" billing mode now genuinely hands the address
  forms back to WooCommerce instead of showing a Kanzoo billing section with no selector.
* Fixed: duplicated privacy paragraphs at checkout. There is now one legal area.
* Fixed: checkout filters were inert for customers with JavaScript disabled.
* Fixed: the Legal settings had no admin screen, and the live preview ignored the layout setting.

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

= 1.6.0 =
The shop pages and the screens in WordPress look new. No setting changes by updating. Look at your checkout
afterwards if you use Custom CSS, and clear your page cache.

= 1.5.2 =
The dashboard says when customers do not see Kanzoo yet. No setting changes by updating. If you come from a version
before 1.5.1, clear your page cache afterwards, and export your settings again if you keep a copy of them.

= 1.5.1 =
Repairs for the checkout on bad connections, for themes that move the payment box or hide tick boxes, for quick
changes in the cart and for page caches. No setting changes by updating. Clear your page cache afterwards, and
export your settings again if you keep a copy of them.

= 1.5.0 =
The settings are arranged anew in plain words; no setting changes by updating. The Pages screen, which was
always empty, works, and choosing an existing page no longer shows two checkouts.

= 1.4.0 =
Shops with a Terms page set in WooCommerce could not take orders: update soon. If you styled Kanzoo
pages with CSS outside the plugin, check them afterwards and move that CSS to Design > Custom CSS.

= 1.3.5 =
Important checkout fixes: delivery price, separate billing address and the Login button. Update
before using the Modern layout.

= 1.3.4 =
Adds a panel to Legal & Policies explaining exactly what your checkout shows and why. If your
policy links were not appearing, this tells you which switch to flip.

= 1.3.3 =
Fixes the interface rendering unstyled when placed with Elementor or another page builder,
which also made the design settings appear to do nothing. Recommended for all users.

= 1.3.2 =
Fixes a critical error on the shop page caused by strict parameter types on Kanzoo's
WooCommerce template filters. Update immediately if any page shows "There has been a critical
error on this website".

= 1.3.1 =
Fixes a fatal error on activation when two copies of the plugin are installed. Recommended
for anyone who saw "the plugin could not be activated because it triggered a fatal error".

= 1.3.0 =
Adds a Classic Checkout layout, a single Full name field option, and a coherent Legal & Policies
system with one server-validated consent. Every new setting defaults to the previous behaviour,
so updating changes nothing until you choose to.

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
