# Testing plan and status

## What has actually been verified

Two kinds of test exist. The PHP suites run against stand-ins for WordPress. The browser suite in
`tests/e2e/` runs a real WordPress and WooCommerce. Anything marked "manual" below has not been
executed.

### The browser suite

```bash
bash tests/e2e/setup.sh /tmp/kcp-store      # WordPress + WooCommerce on SQLite, no database server
npm install --no-save playwright && npx playwright install chromium
node tests/e2e/run.mjs /tmp/kcp-store       # about 10 minutes; add a word to run matching tests
```

It types and picks the way a customer does, places orders, and compares what the page showed with
what the saved order charged. It covers both layouts, separate billing and delivery addresses in
both directions, tax, sign in, account creation, WooCommerce's own address forms, theme overrides,
the mini cart, cart problems, order actions, the settings screens and the PHP error log.

The `layout:` tests open every page at many widths and look for content that sticks out, overlaps, is
cut off, covered or squeezed (`tests/e2e/layout-probe.js`), also on the themes WooCommerce ships its
own checkout styles for, in a page builder's shrinking box, and with a finger instead of a mouse. The
`preview:` tests compare sessions, accounts, posts, post meta, orders and cookies before and after a
preview, also with a plugin in the shop that reacts to every cart it sees.

The `settings:` tests use the settings screens as a shop owner does: every screen with and without
JavaScript, as administrator and as shop manager; an untouched save must not change a single value; what
does not count is hidden and says why; undo, reset, pictures, colors, numbers out of range, and the Pages
screen with pages of several kinds. `tests/e2e/pages-check.php` goes through choosing pages, going back,
regenerating, the wizard, and switching off and on, and looks at what customers get after each step.

Since 1.5.1 it also plays a bad connection, a shop that answers late or not at all, quick changes one after the
other, customers who come back from a payment provider, themes that move or hide parts of the checkout, a page cache,
WordPress's privacy tools, and a settings file from another shop.

It does not cover real payment gateways or commercial themes. Before 1.5.1, the plugins of SSLCommerz, Stripe and PayPal were
tried by hand with stand-ins for their servers; see `KNOWN-LIMITATIONS.md`, 2.

| Check | Status |
| --- | --- |
| PHP syntax (`php -l`) on all PHP files, PHP 8.3 | Passed |
| JavaScript syntax (`node --check`) on all 9 source scripts | Passed |
| Production asset build (esbuild) for 13 CSS/JS files | Passed |
| **Smoke test — 104 checks (`php tests/smoke-test.php`)** | **Passed** |
| **Activation suite — 28 checks (`php tests/activation-test.php`)** | **Passed** |
| **Frontend suite — 53 checks (`php tests/frontend-test.php`)** | **Passed** |
| **Settings suite — 36 checks (`php tests/settings-test.php`)** | **Passed** |
| **Checkout billing suite — 56 checks (`php tests/checkout-billing-test.php`)** | **Passed** |
| **Checkout layout suite — 85 checks (`php tests/checkout-layout-test.php`)** | **Passed** |
| **Browser suite, WordPress 7.2 + WooCommerce 11.4.1 (`tests/e2e/`)** | **Passed** |
| **Browser suite, WordPress 6.3 + WooCommerce 8.0, the oldest supported** | **Passed** — block themes are left out for three tests, because WooCommerce 8.0 shows its own checkout there |
| For 1.5.2, which changes one message and one sentence of the wizard | The browser suites above ran in full for 1.5.1; repeated for 1.5.2: the page checks, the wizard, the Pages screen and both tests of all admin screens |
| The new look of 1.6.0 | Browser suite, all 136 tests, WordPress 7.2 + WooCommerce 11.4.1: seven found something and were repaired or adapted to the new look, then repeated together with every other layout, color and cart test, all passed. After that all 136 on WordPress 6.3 + WooCommerce 8.0, and the 216 page checks on both, passed. In addition looked at by eye: every shop page at 1366 and 390 pixels in Hello Elementor, Storefront and a theme built like the big shop themes, the Classic layout, the dark and a colored preset, right to left, and every admin screen at 1440 and 390 pixels |
| A shop set up from nothing on a new WordPress 7.2: uploading the ZIP, the wizard, switching over, the update from 1.5.2 to 1.6.0 through Plugins → Upload | Passed for 1.6.0 — settings unchanged by the update |
| Orders in that shop: a guest on a phone with a coupon and cash on delivery, tracking it, a guest on a tablet in a second currency with two addresses, a customer with an account, and SSLCommerz's own plugin with a payment that fails, one that is cancelled and one that arrives | Passed for 1.5.2 and 1.6.0 — amounts, status and addresses compared with the saved orders; SSLCommerz's server was played by a stand-in, no real payment was made |
| Setting up beside a cart and checkout made of a theme's own Elementor widgets: pages to look at first, a trial order there, switching over, an order, a builder template laid over the pages, going back | Passed for 1.5.2 — with stand-ins for the widgets and the template |
| Update with the finished ZIP from 1.3.5 and 1.4.0 (replaced) and from 1.5.0 (replaced, and also deleted and uploaded again), with plain and with Elementor pages | Passed — settings and pages kept, an order placed after each, the look compared before and after |
| Switching the plugin off and on again for real, after each of these updates | Passed — a working WooCommerce checkout while it is off, the same Kanzoo pages afterwards |
| Cart, checkout, sign in and tracking in WebKit, the engine of Safari, at four widths | Passed for 1.4.0 — layout only, no orders; single steps repeated for 1.5.1: removing, delivery, coupon, errors, tracking |
| **Upgrade safety suite — 65 checks (`php tests/upgrade-test.php`)** | **Passed** |
| **Stylesheet suite — 153 checks (`php tests/stylesheet-test.php`)** | **Passed** |
| ESLint + Stylelint (`npm run lint`) | Passed |
| WordPress Coding Standards (`composer lint`) | Run, not clean — the remaining messages are about notation and known false alarms; none about PHP 8.1 |
| PHPStan level 5 as PHP 8.1, `includes/` and `admin/` without the screens | Run, not clean — the messages left are about checks that the stand-ins for WooCommerce call needless |
| Everything below | **Not run — manual testing required before production use** |

Run these before going live:

```bash
php tests/smoke-test.php               # no dependencies needed
php tests/checkout-billing-test.php    # renders the real checkout chain
php tests/checkout-layout-test.php     # layouts, name mode, legal, consent
php tests/upgrade-test.php             # upgrading changes nothing
php tests/stylesheet-test.php          # breakpoint, old browsers, custom CSS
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
- [ ] Redirect gateway (whichever your store uses) → redirect happens, return URL works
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
- [ ] Go back to the earlier pages (Pages screen)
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

## Manual test plan for 1.3.0

Beyond what the browser suite covers, the following has not been exercised on a real store. Work through it on
staging before going live.

### Classic checkout layout

1. Set **Checkout → Checkout design** to *Classic*. Confirm the billing form is on the left and
   the order, shipping method, payment methods and place order button are in one panel on the
   right.
2. Confirm the field order top to bottom: name, company (if enabled), country, street address,
   town/city, state/district, postcode, email, phone, then order notes.
3. Change the country. Confirm WooCommerce relabels and reorders the locale fields, and that
   state becomes a select, a text field or disappears as that country requires.
4. Tick **Ship to a different address?**. Confirm the shipping fields appear, and that with
   JavaScript disabled they are visible and still submit.
5. Place an order with billing only, then one with a separate shipping address. Confirm both
   addresses are stored correctly on the order.
6. Confirm the order summary shows quantities but offers no way to change them, and that
   **Edit cart** goes to the cart.
7. Apply and remove a coupon. Confirm the totals, shipping and taxes all recalculate.
8. Switch back to *Modern* and confirm nothing about it has changed.

### Full name mode

1. Set **Checkout → Name** to *One field: full name*. Confirm one field replaces
   the pair, in both billing and shipping.
2. Submit `Mohammed Muneebur Rahman`. Confirm the order shows first name `Mohammed Muneebur`,
   last name `Rahman`, and that `_kcp_billing_full_name` holds the original string.
3. Submit a single word name. Confirm the order is accepted and the name renders correctly in
   the order email, the admin order screen and the customer's account.
4. Submit an empty name. Confirm WooCommerce rejects it as a required field.
5. Trigger a validation error elsewhere on the form. Confirm the name field is repopulated with
   exactly what was typed.
6. Complete a payment through each gateway you actually use, and confirm the name reaches the
   gateway. Gateways vary in how strictly they treat an empty surname.

### Legal and consent

1. With no policy pages set anywhere, confirm no legal message and no dead links render.
2. Set the WordPress privacy page and the WooCommerce terms page. Confirm both are linked once,
   and that WooCommerce's own privacy paragraph is not also printed.
3. Set a return policy page. Confirm three links, correctly punctuated.
4. Point a source at an unpublished or deleted page. Confirm it is silently omitted.
5. Turn on **Customers must tick a box to accept your policies**. Submit without ticking it, **with
   JavaScript disabled**. Confirm the order is refused and the error appears.
6. Tick it and place an order. Confirm `_kcp_legal_consent` holds a timestamp and the policy
   URLs.
7. Now enable WooCommerce's own terms checkbox (WooCommerce → Settings → Advanced → Terms and
   conditions). Confirm only one checkbox is on screen — WooCommerce's — and that it is what
   blocks the order.

### Place order button and secure section

1. Turn on **Show the total on the button**. Change the shipping method, then
   apply a coupon, then change the country so tax changes. Confirm the figure in the button
   updates each time and matches the summary total.
2. Confirm the button still submits with each gateway, including any that replace it through
   `woocommerce_order_button_html`.
3. Turn on the **Secure checkout section**, choose an image and set a width. Confirm it renders
   below the payment methods and scales on mobile.

### Marketing consent

1. Confirm the checkbox is never pre-ticked, including after a validation failure.
2. Place an order without ticking it. Confirm the admin order screen says *Declined*.
3. Place one with it ticked. Confirm *Opted in*, and — with the account option on and a logged
   in customer — that `kcp_marketing_optin` user meta is set.

### Upgrade safety

1. On a copy of a store already running 1.2.0, update to 1.3.0 without changing any setting.
   Confirm the checkout is byte-for-byte the layout it was, no consent is suddenly required, and
   no configuration was reset.
