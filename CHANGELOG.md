# Changelog

All notable changes to Kanzoo Commerce Pages are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.0] — 2026-08-03

### Fixed

- **The "use a different billing address" option was missing at checkout.** The billing
  section was gated on `WC()->cart->needs_shipping_address()`, which is
  `needs_shipping() && ! wc_ship_to_billing_address_only()`. The selector therefore vanished
  whenever WooCommerce stopped collecting a delivery address — with **no shipping method
  reachable in any zone** (the most likely trigger in a live store), with **shipping disabled
  store-wide**, or with **"force shipping to the customer billing address"**. Billing
  behaviour is now driven by an explicit, configurable model instead of an implicit gate, and
  when WooCommerce genuinely collects only one address the reason is reported on the System
  Status screen instead of the section silently disappearing.
- **The billing fieldset ignored the `hidden` attribute.** `.kcp-billing-fields` also carries
  `.kcp-fields`, whose `display: grid` outranks the user-agent `[hidden] { display: none }`
  rule, so the fields stayed visible and the radio toggle had no visible effect. A
  `.kcp-page [hidden] { display: none !important }` rule now closes this for every element.
- **The desktop order summary shipped collapsed and unreachable.** With the default
  `mobile_summary: collapsed`, `form-checkout.php` wrote the `hidden` attribute on every
  viewport while the reveal button is `display:none` above the mobile breakpoint — so line
  items, the discount field and the totals were invisible on desktop. The collapse is now a
  CSS class scoped to the mobile media query and is never applied server-side.
- The billing choice is now read from the serialised `post_data` that WooCommerce sends during
  `update_order_review`, so the selection survives AJAX refreshes and validation errors.

### Added

- **Checkout → Billing address behaviour** setting with five modes: selector with "same as
  delivery" preselected (default), selector with "different billing" preselected, always show
  the full billing form, always use the delivery address, and use WooCommerce default
  behaviour.
- Configurable billing labels: section title, "same as delivery" label, "different billing
  address" label, and an optional helper sentence.
- System Status now reports the shipping destination setting, the enabled shipping method
  count, and whether the billing selector is showing — with the exact reason when it is not.
- `kcp_checkout_billing_mode` and `kcp_checkout_show_billing_selector` filters.
- **`tests/checkout-billing-test.php`** — 56 checks that render the real checkout chain
  (`WC_Shortcode_Checkout::output()` → `wc_get_template()` → Kanzoo templates) across seven
  cart shapes and all five billing modes, asserting selector visibility, delivery/billing
  field collection, absence of duplicate field ids, and that the summary is never hidden
  server-side. It reproduces every defect fixed above.
- `docs/CURRENT-PLUGIN-AUDIT.md` — full audit of the 1.0.1 source.

### Accessibility

- The billing radios now carry `aria-controls` and `aria-expanded` pointing at the fieldset
  they reveal, and focus moves to the first billing field when a separate address is chosen.
- The order summary toggle's `aria-expanded` can no longer disagree with the visual state on
  desktop.

## [1.0.1] — 2026-08-03

### Fixed

- **Plugin could not be activated — fatal error.** The autoloader applied both an
  underscore-to-hyphen conversion *and* a camelCase splitter to class names, so every class
  with an underscore or an acronym resolved to a file that does not exist:
  `Page_Manager` → `class-page--manager.php`, `CSS_Generator` → `class-c-s-s--generator.php`.
  Activation calls `Page_Manager::snapshot_original_pages()`, which raised
  `Class "Kanzoo\CommercePages\Page_Manager" not found`. Five classes were affected:
  `Page_Manager`, `Template_Loader`, `CSS_Generator`, `System_Status` and `Settings_Page`.
  Class names follow the WordPress underscore convention, so the slug conversion is now a
  plain lowercase plus underscore-to-hyphen.

### Security

- **Custom CSS: `@import` was not stripped for users without `unfiltered_html`.** The filter
  only matched `@import` when immediately followed by `:` or `(`, so the common
  `@import url("//host/x.css");` form passed through and could pull in remote CSS. `@import`
  at-rules are now removed in full, along with `expression()`, `behavior`, `binding` and
  script-like URL schemes. Unsafe `data:` URIs are neutralised while image data URIs are kept.
- Closing `</style>` sequences are now stripped for **all** users, including those with
  `unfiltered_html`, so stored CSS can never break out of the style element.

### Changed

- The restricted custom CSS filter no longer strips `>`, which was silently breaking child
  combinators (`.a > .b`) for users without `unfiltered_html`. Only `<` is removed, which is
  enough to make tag formation impossible and has no meaning in CSS.

### Added

- **`tests/smoke-test.php`** — a dependency-free smoke test that loads the plugin against
  minimal WordPress and WooCommerce stubs and runs 90 checks: class autoloading, activation
  and deactivation, the settings schema, sanitising (including hostile CSS), CSS generation,
  settings import/export, template resolution, every admin screen, every settings group, the
  setup wizard, all four preview templates and the shortcode guards. Run with
  `composer test` or `php tests/smoke-test.php`; it exits non-zero on failure. This test
  reproduces the 1.0.0 activation fatal, so the regression cannot return unnoticed.

## [1.0.0] — 2026-08-03

Initial release.

### Added

**Interfaces**

- Split checkout: contact, delivery, shipping methods, billing choice and payment in the left
  column, sticky order summary on the right, collapsible summary on mobile.
- Cart with stepper quantity controls, optional AJAX quantity and removal, sticky totals card,
  shipping calculator, coupon field and a designed empty state.
- My Account with sidebar or tab navigation, dashboard summary cards, responsive order cards,
  designed login and registration, and support for endpoints added by other plugins.
- Order tracking with a status timeline, shipment tracking hooks and customer facing notes.
- Matching order received (thank you) page, order details and view-order designs.
- Mini cart shortcode wired to the WooCommerce cart fragments.

**Shortcodes**

- `[kanzoo_checkout]`, `[kanzoo_cart]`, `[kanzoo_my_account]`, `[kanzoo_order_tracking]`,
  `[kanzoo_mini_cart]`, each with validated attributes that override global settings per
  instance.

**Pages**

- Setup wizard: create or adopt pages, apply a preset, assign WooCommerce pages, or skip.
- Method A page assignment and Method B scoped content replacement.
- Snapshot of the original WooCommerce page ids, restored on deactivation or on demand.
- Regenerate missing pages and shortcodes; no page is ever deleted.

**Customisation**

- Full design system: 17 colours, typography, radii, shadows, spacing, container width,
  input and button heights, mobile breakpoint, custom CSS.
- Per interface settings for layout, toggles and every user facing string.
- Three original presets: Modern Split, Minimal Checkout, Soft Commerce.
- Live preview at desktop, tablet and mobile widths, with debounced token updates.
- Export, import, section reset and global reset.

**Platform**

- High-Performance Order Storage compatibility declared and implemented.
- Scoped WooCommerce template overrides that leave every other page untouched.
- Conditional asset loading, cached generated stylesheet with version busting, minified builds.
- Full internationalisation with the `kanzoo-commerce-pages` text domain, RTL stylesheet and
  WooCommerce locale aware address fields.
- System Status report with a copy and download button.
- Documented `kcp_` actions and filters for developers.

### Security

- Capability and nonce checks on every admin screen, action and AJAX endpoint.
- Typed sanitising schema; unknown keys dropped on save and on import.
- Tiered custom CSS filtering based on the `unfiltered_html` capability.
- Order tracking authorisation delegated to WooCommerce's order id + billing email pairing.
- No custom SQL, no custom tables, no card data, no secrets in the system report.

### Known limitations

- WooCommerce Cart and Checkout Blocks are not supported; incompatibility is declared and the
  administrator is warned before a block page is replaced.
- No runtime testing has been performed yet — see `docs/TESTING.md` and
  `docs/KNOWN-LIMITATIONS.md`.
- No automated test suite ships with this release.

[1.0.0]: https://github.com/kanzooglobal/Wordpress-Plugins/releases/tag/v1.0.0
