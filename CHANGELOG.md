# Changelog

All notable changes to Kanzoo Commerce Pages are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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
