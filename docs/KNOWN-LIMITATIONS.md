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
PHP and JavaScript syntax, the asset build, and three dependency-free suites — a 97-check smoke
test that boots the plugin against stubs and renders every admin screen, settings group, wizard
step and preview; a 56-check billing suite; a 42-check layout suite; and a 59-check upgrade suite. The last two run the
real render chain (`Checkout::render()` → `WC_Shortcode_Checkout::output()` → `wc_get_template()`
→ the Kanzoo overrides) against stubs that reproduce WooCommerce's own logic, and assert on the
rendered HTML.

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

## 13. Live preview is partial by design

Colours, spacing, typography and radii update live. Layout, copy and toggle changes need a save
or a refresh, because they change the rendered markup rather than a CSS variable. The Refresh
button is right there in the preview toolbar.

## 14. A full name cannot always be split correctly

Full name mode takes the last whitespace-separated token as the last name and everything before
it as the first name. That is right for most Western names and wrong for some others — a
two-word family name, a patronymic, a name written family-name-first. The plugin therefore
stores the exact text the customer typed alongside the split, so the truth is never lost, and
exposes `kcp_full_name_parts` for locales that need different rules. A single word name leaves
the last name empty; a gateway that rejects an empty surname needs that filter.

## 15. Classic layout does not use the Kanzoo billing selector

Classic collects the billing address directly and offers WooCommerce's own "Ship to a different
address?" checkbox, which is the model WooCommerce itself uses. The **Billing address behaviour**
setting therefore has no effect in Classic; System Status says so on the Checkout setup row.

## 16. Consent is recorded, not versioned

The consent snapshot stores when the customer accepted and which policy URLs were linked at the
time. It does not store the *content* of those pages, so if a policy is later edited there is no
record of what the customer actually read. Stores with a regulatory need for that should keep
dated revisions of the policy pages themselves.
