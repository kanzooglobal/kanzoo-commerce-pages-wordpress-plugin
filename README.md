# Kanzoo Commerce Pages

Modern, premium **Cart**, **Checkout**, **My Account** and **Order Tracking** interfaces for
WooCommerce — available as shortcodes, with optional page replacement.

* **Requires** PHP 8.1 · WordPress 6.3 · WooCommerce 8.0
* **Version** 1.5.2 · GPL-2.0-or-later
* **Text domain** `kanzoo-commerce-pages`

## The idea

The plugin does not re-implement commerce logic. Every shortcode boots the matching
WooCommerce shortcode controller and swaps only the presentation templates while it renders:

```
[kanzoo_checkout] → Template_Loader::activate('checkout')
                  → WC_Shortcode_Checkout::output()        ← real WooCommerce
                  → wc_get_template('checkout/form-checkout.php') → Kanzoo design
                  → Template_Loader::deactivate('checkout')
```

Order creation, payment gateways, shipping packages, coupons, taxes, sessions, nonces and HPOS
all run through unmodified WooCommerce code. Outside that scope templates resolve normally, so
emails, product pages and other plugins are untouched.

No WordPress core, WooCommerce core, theme or third-party file is ever modified.

## Two checkout layouts

**Modern** — the historic Kanzoo split: contact, delivery, shipping method, billing and
payment on the left, a sticky order summary on the right. This is the default, and stays the
default when you update.

**Classic** — the arrangement shoppers already know: address details on the left, one framed
panel on the right holding the order, the shipping method, the payment methods and the place
order button. Field order is name → company → country → street → town/city → state/district
→ postcode → email → phone, with nothing locale specific baked in: the country field decides
which of those WooCommerce shows and what it calls them.

Choose under **Kanzoo Commerce → Checkout → Checkout design**.

## Names, policies and consent

* **Name** — keep WooCommerce's first + last pair, or show one *Full name* field.
  The form changes; the data model does not. WooCommerce, gateways, emails and the admin order
  screen always receive a normal first/last pair, and the exact text the customer typed is
  stored verbatim on the order because splitting a name is lossy. A single word name is
  accepted, and `kcp_full_name_parts` is there for gateways that insist on a surname.
* **Legal & Policies** — privacy inherited from WordPress, terms from WooCommerce, an optional
  return and refund page. A policy that does not resolve to a published page is dropped, never
  linked to nothing. There is exactly one legal area on the checkout and at most one consent
  control: when WooCommerce already requires terms acceptance, its checkbox is authoritative
  and Kanzoo adds none. Consent is validated server-side and recorded on the order.
* **Marketing opt-in** — never pre-checked, never required, recorded on the order either way.
  No external service is contacted; hook `kcp_marketing_optin_recorded` to your mailing list.

## Shortcodes

```
[kanzoo_checkout layout="split" sticky_summary="yes"]
[kanzoo_cart show_coupon="yes" sticky_totals="yes"]
[kanzoo_my_account navigation="sidebar"]
[kanzoo_order_tracking show_timeline="yes"]
[kanzoo_mini_cart show_buttons="yes"]
```

## Quick start

1. Install and activate. The setup wizard opens automatically.
2. Create or pick a page for each interface, choose a preset, tick *use as WooCommerce pages*. To look at the pages
   first, leave the box unticked: the shop stays as it is until you choose *Use the Kanzoo pages in the shop* on the
   Pages screen.
3. Tune the design under **Kanzoo Commerce → Design** with the live preview open.

Your original WooCommerce page settings are snapshotted first and restore with one click.
No page is ever deleted.

## Documentation

| Document | What it covers |
| --- | --- |
| [`docs/INSTALLATION.md`](docs/INSTALLATION.md) | Install, setup wizard, replacement methods, restore, uninstall, safe updates |
| [`docs/SHORTCODES.md`](docs/SHORTCODES.md) | All five shortcodes and their attributes |
| [`docs/SETTINGS.md`](docs/SETTINGS.md) | Every admin setting |
| [`docs/HOOKS.md`](docs/HOOKS.md) | Actions, filters and worked examples |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | File tree, data model, integration strategy |
| [`docs/COMPATIBILITY.md`](docs/COMPATIBILITY.md) | What is supported, what is not, and how |
| [`docs/TESTING.md`](docs/TESTING.md) | Test plan and what has actually been verified |
| [`docs/SECURITY-REVIEW.md`](docs/SECURITY-REVIEW.md) | Security review summary |
| [`docs/ACCESSIBILITY-REVIEW.md`](docs/ACCESSIBILITY-REVIEW.md) | WCAG 2.2 AA review summary |
| [`docs/KNOWN-LIMITATIONS.md`](docs/KNOWN-LIMITATIONS.md) | Honest list of what this release does not do |
| [`docs/TROUBLESHOOTING.md`](docs/TROUBLESHOOTING.md) | Symptom → fix |
| [`docs/CURRENT-PLUGIN-AUDIT.md`](docs/CURRENT-PLUGIN-AUDIT.md) | Full source audit, defects and upgrade strategy |
| [`docs/PREMIUM-PLUGIN-RESEARCH.md`](docs/PREMIUM-PLUGIN-RESEARCH.md) | 40+ competing products surveyed, with the market context that matters |
| [`docs/COMPETITOR-FEATURE-MATRIX.md`](docs/COMPETITOR-FEATURE-MATRIX.md) | Feature-by-feature comparison against the field |
| [`docs/FEATURE-GAP-ANALYSIS.md`](docs/FEATURE-GAP-ANALYSIS.md) | Where Kanzoo leads, where it lags, and what not to build |
| [`docs/PRODUCT-ROADMAP.md`](docs/PRODUCT-ROADMAP.md) | Proposed 1.4.0 → 1.7.0 sequencing |
| [`docs/screenshots/`](docs/screenshots/) | Before/after captures at 375/768/1024/1440, all six presets, and the classic layout |
| [`CHANGELOG.md`](CHANGELOG.md) | Release history |

## Read this before shipping to production

**Cart and Checkout Blocks are not supported.** The plugin renders the classic interfaces,
declares itself incompatible with `cart_checkout_blocks`, and warns before replacing a block
based page.

**Tested on a real store since 1.3.5.** `tests/e2e/` places Cash on Delivery orders in a real
browser on WordPress 7.2 and WooCommerce 11.4.1, and since 1.4.0 measures the layout on Storefront,
Hello Elementor and the WordPress default themes. Real payment gateways and commercial themes are not
covered, so place a test order on a staging site first.

## Development

```bash
php tests/smoke-test.php            # 103 checks, no dependencies required
php tests/activation-test.php       #  28 checks, the ways activation can fatal
php tests/frontend-test.php         #  53 checks, inert on pages that aren't Kanzoo's
php tests/settings-test.php         #  36 checks, settings render, save and take effect
php tests/checkout-billing-test.php #  56 checks, renders the real checkout chain
php tests/checkout-layout-test.php  #  85 checks, layouts, names, legal, consent
php tests/upgrade-test.php          #  65 checks, upgrading changes nothing
php tests/stylesheet-test.php       # 137 checks, breakpoint, old browsers, custom CSS
bash tests/e2e/setup.sh <empty-dir> && node tests/e2e/run.mjs <same-dir>   # real store, real browser
composer install          # phpcs, phpstan, WooCommerce stubs
composer check            # smoke test + WordPress Coding Standards + PHPStan level 5
npm install
npm run build             # rebuild the .min assets
npm run lint              # eslint + stylelint
npm run make-pot          # regenerate the POT (php tools/make-pot.php — no WP-CLI needed)
```

`tests/smoke-test.php` loads the plugin against minimal WordPress and WooCommerce stubs and
checks that every class autoloads, activation runs, the settings schema is well formed,
hostile input is sanitised, every template referenced actually exists, and every admin screen
and preview renders. It needs no database and no WordPress — just PHP 8.1+ — and exits
non-zero on failure, so it drops straight into CI.

Neither Composer nor npm is required at runtime — both are development conveniences, and the
minified assets are committed.

### Conventions

| Thing | Prefix |
| --- | --- |
| PHP namespace | `Kanzoo\CommercePages` |
| Functions | `kcp_` |
| Options, transients, hooks | `kcp_` |
| CSS classes | `kcp-` |
| Script handles | `kcp-` |
| JavaScript namespace | `KanzooCommercePages` |

Generic class names (`.container`, `.button`, `.card`, `.row`, `.column`) are never used.

## Overriding templates

Copy any file from `templates/` into `yourtheme/kanzoo-commerce-pages/`, keeping the path:

```
yourtheme/kanzoo-commerce-pages/checkout/section-contact.php
```

Child theme wins, then parent theme, then the plugin. **Kanzoo Commerce → System Status**
warns when a WooCommerce template the plugin overrides has moved on to a newer version.

## Design credit

All six presets are original Kanzoo designs. The layout takes inspiration from the
conventions of modern hosted checkouts — two columns, a compact field stack, a sticky order
summary — but contains no third-party logos, trademarks, icons, code or brand assets.

## License

GPL-2.0-or-later.
