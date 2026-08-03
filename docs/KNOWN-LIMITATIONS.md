# Known limitations

Stated plainly, because a limitation you know about is cheaper than one you discover in
production.

## 1. No Cart/Checkout Block support

The plugin renders the classic shortcode based WooCommerce interfaces. It declares itself
incompatible with the `cart_checkout_blocks` feature, detects block based pages and warns
before replacing one. It does not ship block variants and does not claim to.

If your store depends on Checkout Block extensions (Store API based payment integrations,
block-only shipping extensions), this plugin is not the right fit.

## 2. Front-end flows have not been runtime tested

Development happened without a WordPress or WooCommerce install available. What *is* verified:
PHP and JavaScript syntax, the asset build, and a 90-check smoke test that boots the plugin
against stubs and renders every admin screen, every settings group, the wizard and all four
previews.

What is **not** verified: no customer-facing page has been rendered against a real
WooCommerce install, no order has been placed, and no gateway has been exercised. Work through
`docs/TESTING.md` on a staging site before going live. Treat this as ready-to-test, not
battle-tested.

## 3. No PHPUnit or end-to-end suite

`tests/smoke-test.php` covers wiring — autoloading, activation, sanitising, template
resolution, admin rendering — and runs anywhere PHP 8.1 does. It deliberately does not assert
WooCommerce behaviour, because that needs a real install. `docs/TESTING.md` lists the four
highest value suites to add next.

## 4. Five WooCommerce presentation callbacks are swapped

To achieve the split layout, the stock login form, coupon form, billing form, shipping form
and payment callbacks are detached while the Kanzoo checkout renders, and replaced with Kanzoo
equivalents. The *actions* still fire, so third-party callbacks run — but a plugin that
specifically expects `WC_Checkout::checkout_form_billing` to have produced its markup could be
surprised. `docs/COMPATIBILITY.md` documents each swap and why.

## 5. The billing address is mirrored, not re-modelled

When "Same as delivery address" is selected, billing fields are filled from the shipping
fields — client side by script, server side by a `woocommerce_checkout_posted_data` filter.
Custom **billing** fields added by other plugins that have no `shipping_` counterpart are not
mirrored; if such a field is required, it stays in the visible billing section, which is only
shown when the customer chooses a separate billing address. If you add required custom billing
fields, test this path, or hook `kcp_checkout_delivery_extra_fields` to move them into the
delivery section.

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

The checkout marketing checkbox (`kcp_marketing_optin`) is rendered and submitted, but the
plugin does not integrate with any mailing list provider. Read it in your own
`woocommerce_checkout_update_order_meta` callback and forward it wherever you need. This is
deliberate: silently shipping data to a third party would be worse than doing nothing.

## 10. Contrast is only guaranteed for the shipped presets

The three presets meet WCAG AA. The admin can configure any colour combination, including
failing ones. There is no contrast checker in the design screen yet.

## 11. Extensions not separately tested

WooCommerce Subscriptions, Bookings, Memberships, multicurrency and shipment tracking plugins
should work where they use standard hooks — and hooks are provided specifically for shipment
tracking — but none has been tested here. No compatibility is claimed for any of them.

## 12. Google Fonts is a single family

The web font option loads one family with a weight list. Multiple families, local hosting and
`font-display` control are not offered. Use a custom stack or a dedicated font plugin for
anything more involved.

## 13. Live preview is partial by design

Colours, spacing, typography and radii update live. Layout, copy and toggle changes need a save
or a refresh, because they change the rendered markup rather than a CSS variable. The Refresh
button is right there in the preview toolbar.
