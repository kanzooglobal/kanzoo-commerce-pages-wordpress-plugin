# Known limitations

Stated plainly, because a limitation you know about is cheaper than one you discover in
production.

## 1. No Cart/Checkout Block support

The plugin renders the classic shortcode based WooCommerce interfaces. It declares itself
incompatible with the `cart_checkout_blocks` feature, detects block based pages and warns
before replacing one. It does not ship block variants and does not claim to.

If your store depends on Checkout Block extensions (Store API based payment integrations,
block-only shipping extensions), this plugin is not the right fit.

## 2. What has and has not been tested on a real store

Since 1.3.5 `tests/e2e/` runs the checkout, cart, account and tracking pages in a real browser on
WordPress 7.2 and WooCommerce 11.4.1, and places orders with Cash on Delivery. Since 1.4.0 the layout
is also measured on Storefront, Hello Elementor with Elementor pages, and the WordPress default
themes. See `docs/TESTING.md`.

For 1.5.1 the plugins of SSLCommerz (6.3.1), Stripe (11.3.0) and PayPal (4.2.3) were installed and tried as
well, with made-up credentials and with stand-ins for the providers' servers and scripts. That shows whether
their choices, fields, buttons, redirects and returns work on these pages. **No real payment was made**, and none
of the providers was contacted.

**Not** tested: real payments, page builders other than Elementor, commercial themes (including XStore; a test
theme with the habits of such themes was used), and the currency switchers that are sold (small stand-ins that
work the same way were used). Place a test order on a staging site with your own combination before going live.

## 3. No PHPUnit suite

The PHP suites in `tests/` are plain scripts that run against stand-ins for WordPress and
WooCommerce. They are quick and need nothing installed, but they cannot catch a fault in how the
page behaves in a browser. Only `tests/e2e/` can.

## 4. Five WooCommerce presentation callbacks are swapped

To achieve the split layout, the stock login form, coupon form, billing form, shipping form
and payment callbacks are detached while the Kanzoo checkout renders, and replaced with Kanzoo
equivalents. The *actions* still fire, so third-party callbacks run — but a plugin that
specifically expects `WC_Checkout::checkout_form_billing` to have produced its markup could be
surprised. `docs/COMPATIBILITY.md` documents each swap and why.

## 5. The billing address is mirrored, not re-modelled

When "Same as delivery address" is selected, billing fields are filled from the shipping
fields — client side by script, server side by a `woocommerce_checkout_posted_data` filter.
Custom **billing** fields added by other plugins that have no `shipping_` counterpart cannot be
filled that way. They are shown below the choice of billing address, whichever is chosen. Hook
`kcp_checkout_delivery_extra_fields` to show them in the delivery section instead.

## 6. Shipping methods live in a table

WooCommerce renders shipping packages as `<tr>` rows via `cart/cart-shipping.php`. To keep
that contract (and shipping extensions working), the left column shipping section wraps the
rows in a presentational table. It is styled as cards and marked `role="presentation"`, but it
is a table in the DOM.

## 7. Order summary shipping is a display row

Because the selectable rates are in the left column, the summary shows the resulting cost
rather than the selector. `woocommerce_review_order_before_shipping` and `..._after_shipping`
still fire around that row, but a plugin that renders a control into that position will appear
next to a static cost, not next to a chooser.

## 8. Discount widget is not a WooCommerce form

Nested `<form>` elements are invalid HTML, so the summary discount widget is a `div` that
posts to WooCommerce's `apply_coupon` / `remove_coupon` AJAX endpoints. It therefore needs
JavaScript. Without it, customers can apply coupons on the cart page instead — the standard
WooCommerce coupon form there is untouched. The stock `checkout/form-coupon.php` override
remains available for extensions that call `woocommerce_checkout_coupon_form()` directly.

## 9. Marketing consent is captured, not delivered

The checkout marketing checkbox is now stored — on the order as `_kcp_marketing_optin`,
optionally on the customer account, and shown on the admin order screen. The plugin still
integrates with no mailing list provider. Hook `kcp_marketing_optin_recorded` and forward it
wherever you need. This is deliberate: silently shipping customer data to a third party would be
worse than doing nothing.

## 10. Contrast is only guaranteed for the shipped presets

The six presets meet WCAG AA. The admin can configure any colour combination, including
failing ones. There is no contrast checker in the design screen yet.

## 11. Extensions not separately tested

WooCommerce Subscriptions, Bookings, Memberships, multicurrency and shipment tracking plugins
should work where they use standard hooks — and hooks are provided specifically for shipment
tracking — but none has been tested here. No compatibility is claimed for any of them.

## 12. Google Fonts is a single family

The web font option loads one family with a weight list. Multiple families, local hosting and
`font-display` control are not offered. Use a custom stack or a dedicated font plugin for
anything more involved.

## 13. What the preview cannot show

The preview is the shop's real page with sample products, but nothing in it can reach the outside.
A payment method that loads its card fields from its own servers may therefore show an empty box.
The preview also leaves out what depends on a real visitor, such as saved cards.

Opening a preview changes nothing in the shop, with two exceptions that come from other plugins:

* A tracking pixel, which is a picture on another site, is still loaded. Server-side reports and
  scripts that send data are stopped, but a browser cannot tell a pixel from a product photo.
* A plugin that saves an option of its own while a page is shown can still do so. Page builders keep
  generated styles in options, and refusing that would show the page unstyled.

## 14. A full name cannot always be split correctly

Full name mode takes the last whitespace-separated token as the last name and everything before
it as the first name. That is right for most Western names and wrong for some others — a
two-word family name, a patronymic, a name written family-name-first. The plugin therefore
stores the exact text the customer typed alongside the split, so the truth is never lost, and
exposes `kcp_full_name_parts` for locales that need different rules. A single word name leaves
the last name empty; a gateway that rejects an empty surname needs that filter.

## 15. Classic layout does not use the Kanzoo billing selector

Classic collects the billing address directly and offers WooCommerce's own "Ship to a different
address?" checkbox, which is the model WooCommerce itself uses. The **Billing address**
setting therefore has no effect in Classic; System Status says so on the Checkout setup row.

## 16. Consent is recorded, not versioned

The consent snapshot stores when the customer accepted and which policy URLs were linked at the
time. It does not store the *content* of those pages, so if a policy is later edited there is no
record of what the customer actually read. Stores with a regulatory need for that should keep
dated revisions of the policy pages themselves.

## 17. Block themes keep WooCommerce's order received page

On a block theme (Twenty Twenty-Two and later, and any theme with a Site Editor) WooCommerce shows its
own "Order confirmation" template after an order, whatever the checkout page contains. The Kanzoo
thank you page appears on classic themes only.

WooCommerce 8.0 does the same with the cart and the checkout: on a block theme it shows its own blocks
instead of what is on the page. From 8.1 on the Kanzoo cart and checkout are shown.

## 18. Browsers from before 2025 measure the screen

Chrome before 132 and Safari before 18.4 do not have what the layout needs to follow the page. They
follow the width of the screen, which is what every version before 1.4.0 did. Nothing is missing, but
a page beside a theme sidebar can be tight.

## 19. On phones the Tab key reaches the order summary last in some browsers

On phones the order summary is shown above the form, but in the page it comes after it. Chrome and
Edge from version 137 on follow what is shown. In Safari and Firefox a customer with a keyboard or a screen
reader still meets the summary after the order button. Nothing is out of reach.

## 20. Switched off, a page builder page can show the shortcode as text

The plugin does not write into the layout of a page builder. While it is switched off, a shop whose
checkout is such a page uses the WooCommerce checkout it had before, or else any other published page with
WooCommerce's checkout on it. When there is none, the page shows `[kanzoo_checkout]` as text and nobody can order, so choose another checkout page in
WooCommerce first.

## 21. Themes that build columns around WooCommerce's checkout

A theme can open a box at one of WooCommerce's places in the checkout form and close it at another, to make
columns of its own. Where the two places are in different columns of the Kanzoo page, the browser closes the box
early, and the columns get out of place. Take these two actions off in the child theme, or choose one column under
Checkout.

## 22. A cart page in two browser tabs

The cart follows the last change. When a product is taken out in one tab, the other tab still shows it until
something is changed there; the page then loads again with a message.

## 23. A section for phones and one for computers

With the same shortcode in both, the form moves when the window is made wider or narrower across the point where the
sections change. Card fields that a payment provider shows in a frame are then loaded again and are empty.
On a phone or a computer whose window keeps its size nothing moves. One shortcode in one section is the better
choice: the pages fit every screen by themselves. While the plugin is switched off, only the first of the two
sections shows WooCommerce's checkout.

## 24. A builder template laid over the cart or checkout

Some builders do not change the page itself but lay a template over every cart and checkout page. Customers then
see the template, also where the page has the Kanzoo shortcode. Kanzoo reads what is on the page, so the dashboard
says *Kanzoo pages active: Yes* in that case. After switching over, look at the cart and the checkout in a private
window. Switch the template off in the builder, or put the shortcode into it.
