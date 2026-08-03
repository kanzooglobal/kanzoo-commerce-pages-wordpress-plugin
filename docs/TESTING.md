# Testing plan and status

## What has actually been verified

This plugin was developed in an environment with **no WordPress or WooCommerce installation**,
so nothing below marked "manual" has been executed. Being explicit about that matters more
than a green tick.

| Check | Status |
| --- | --- |
| PHP syntax (`php -l`) on all PHP files, PHP 8.4 | Passed |
| JavaScript syntax (`node --check`) on all 6 source scripts | Passed |
| Production asset build (esbuild) for 9 CSS/JS files | Passed |
| **Smoke test — 90 checks (`php tests/smoke-test.php`)** | **Passed** |
| WordPress Coding Standards (`composer lint`) | Not run — requires `composer install` |
| PHPStan level 5 (`composer analyse`) | Not run — requires `composer install` and WooCommerce stubs |
| ESLint / Stylelint | Not run — requires `npm install` |
| Everything below | **Not run — manual testing required before production use** |

Run these before going live:

```bash
php tests/smoke-test.php               # no dependencies needed
composer install && composer check     # smoke test + phpcs + phpstan
npm install && npm run lint && npm run build
```

## The smoke test

`tests/smoke-test.php` loads the plugin against minimal WordPress and WooCommerce stubs in
`tests/bootstrap/` and exercises everything that runs before a human can see a page. It needs
no database, no WordPress and no Composer — just PHP 8.1+.

It covers:

1. Plugin bootstrap loads
2. **Every declared class resolves through the autoloader** — this is the check that catches
   the class of fault that made 1.0.0 impossible to activate
3. `Activator::activate()` and `Deactivator::deactivate()` run without fatals, and seed the
   expected options
4. The settings schema is well formed: every field declares a type, default and label, and
   every `select` default exists in its own choices
5. Sanitising: invalid colours fall back, numbers clamp to their range, invalid selects fall
   back, undeclared keys are discarded, and hostile custom CSS is neutralised in the
   restricted branch while ordinary CSS (including `>` combinators) survives
6. `CSS_Generator::build()` emits every `css_var` declared in the schema
7. Settings export round-trips, and foreign or malformed import files are rejected
8. Every mapped WooCommerce template override and every referenced template part exists on
   disk, and path traversal is blocked
9. `Plugin::boot()`, `Admin::register_settings()`, `Admin::register_menu()`, all six admin
   screens, all six settings groups and the setup wizard render without fatals
10. All four preview templates render and produce Kanzoo markup
11. All five shortcodes register, render, sanitise hostile attributes and enforce the
    one-checkout-per-page guard

It asserts *wiring*, not WooCommerce behaviour. A green smoke test does not mean an order can
be placed — that is what the manual plan below is for.

To confirm the test is actually load-bearing, reintroduce a bug and watch it fail:

```bash
php tests/smoke-test.php ; echo "exit: $?"   # 0
```

## Manual test plan

### Checkout

- [ ] Guest checkout, physical product, COD → order created, correct status, correct totals
- [ ] Logged in checkout → order attached to the customer
- [ ] Account creation during checkout → user created, logged in, order attached
- [ ] Virtual product only → no shipping section, no delivery address, billing collected
- [ ] Downloadable product → downloads on the order received page and in My Account
- [ ] Variable product → variation attributes shown in the summary line
- [ ] Product without an image → placeholder renders, no layout break
- [ ] Apply coupon from the summary widget → totals update, chip appears
- [ ] Remove coupon → totals revert
- [ ] Invalid coupon → WooCommerce error text shown inline, nothing else breaks
- [ ] Change country/state/postcode → shipping methods and taxes recalculate
- [ ] Multiple shipping packages → each renders its own card group
- [ ] Free shipping, flat rate, local pickup → all selectable, cost shown correctly
- [ ] No shipping methods available → warning renders, checkout still usable
- [ ] Tax inclusive and tax exclusive display modes
- [ ] Cart fee added by another plugin → fee row appears
- [ ] "Same as delivery" billing → order billing address matches delivery
- [ ] "Use a different billing address" → order stores both addresses correctly
- [ ] JavaScript disabled → server side billing mirroring still produces a valid order
- [ ] Redirect gateway (e.g. PayPal, SSLCommerz) → redirect happens, return URL works
- [ ] Hosted field / iframe gateway → gateway fields render inside the payment box
- [ ] Failed validation → first invalid field focused, error announced, button re-enabled
- [ ] Double click on Pay now → only one order created
- [ ] Order received page → number, date, email, total, payment method, items, downloads
- [ ] `/checkout/order-pay/{id}/` → pay for an existing order
- [ ] `/checkout/order-received/{id}/` → thank you page for a direct link
- [ ] Empty cart → designed empty state, not a fatal or a blank page
- [ ] Third-party checkout field plugin → field renders and saves
- [ ] Mobile: summary collapses/expands, totals correct, no horizontal scroll

### Cart

- [ ] Increase / decrease with the stepper
- [ ] Type a quantity directly
- [ ] Set quantity to 0 → row removed
- [ ] Remove item via the × button (AJAX on and off)
- [ ] Apply and remove a coupon
- [ ] Shipping calculator updates the totals
- [ ] Out of stock product → message shown, checkout blocked by WooCommerce
- [ ] Backordered product → backorder notice shown
- [ ] Sold individually product → stepper capped at 1
- [ ] Empty cart → designed empty state with working button
- [ ] Cross-sells on and off
- [ ] Mini cart shortcode → count, subtotal, list, remove, buttons
- [ ] Mini cart updates after an add to cart elsewhere on the site
- [ ] Mobile: stacked cards, usable controls, no table overflow

### My Account

- [ ] Login, wrong password, remember me
- [ ] Registration (both generated and chosen password modes)
- [ ] Lost password flow end to end
- [ ] Dashboard cards show real counts and address
- [ ] Orders list, pagination, order actions
- [ ] View order → items, totals, customer notes
- [ ] Downloads, empty downloads state
- [ ] Edit billing and shipping address → saves
- [ ] Payment methods, add payment method (requires a tokenising gateway)
- [ ] Edit account details, change password
- [ ] Logout
- [ ] An endpoint added by another plugin → appears in the navigation and renders
- [ ] Direct URLs: `/orders/`, `/view-order/1/`, `/downloads/`, `/edit-address/billing/`, `/payment-methods/`, `/edit-account/`, `/customer-logout/`
- [ ] Mobile: dropdown and scroller navigation modes

### Order tracking

- [ ] Valid order id + matching billing email → order shown
- [ ] Valid order id + wrong email → refused, no data leaked
- [ ] Non-existent order id → refused
- [ ] Another customer's order id with a guessed email → refused
- [ ] Completed, processing, on-hold, cancelled, refunded, failed → correct timeline and badge
- [ ] Timeline styles: icons, dots, numbers
- [ ] Addresses hidden when the setting is off
- [ ] A shipment tracking plugin hooking `kcp_order_tracking_details` → rows appear

### Admin

- [ ] Wizard: create pages, reuse pages, skip, apply preset, assign
- [ ] Re-running the wizard does not create duplicate pages
- [ ] Restore original WooCommerce pages
- [ ] Regenerate missing pages after deleting one
- [ ] Each settings screen saves and the frontend reflects it
- [ ] Reset section, reset all
- [ ] Export then import settings on a second site
- [ ] Import a malformed or foreign JSON file → rejected with a clear message
- [ ] Clear CSS cache
- [ ] System Status shows correct values; copy and download work
- [ ] Live preview updates colours/spacing without saving
- [ ] A non-admin shop manager can use every screen; a subscriber cannot reach any of them

### Compatibility matrix

- [ ] Twenty Twenty-Four (block theme) and Twenty Twenty-One (classic theme)
- [ ] Storefront and one popular commercial WooCommerce theme
- [ ] Widths: 1440, 1280, 1024, 820, 768, 480, 390, 360
- [ ] RTL locale (e.g. `ar` or `he_IL`)
- [ ] HPOS enabled and disabled
- [ ] `WP_DEBUG` + `WP_DEBUG_LOG` on → no notices, warnings or deprecations
- [ ] Browser console clean on all four pages
- [ ] Keyboard only: complete a full checkout without a mouse
- [ ] Screen reader: NVDA or VoiceOver through checkout and cart
- [ ] Page caching plugin active → generated CSS version busts correctly

## Automated tests

`tests/smoke-test.php` ships and covers autoloading, activation, sanitising, template
resolution and admin rendering (see above). No PHPUnit suite ships yet. The plugin contains
almost no independent business logic — it delegates to WooCommerce — so the highest value
coverage still missing is:

1. `Page_Manager` integration tests against a WordPress test install (create, adopt, assign,
   restore, regenerate, no duplicates).
2. `Tracking::timeline()` unit tests for each order status, which need real `WC_Order` objects.
3. `Checkout::mirror_billing_from_delivery()` against real posted data, including custom
   billing fields.
4. An end to end checkout run with `wp-env` + Playwright.

These are the recommended next step and are tracked in `KNOWN-LIMITATIONS.md`.
