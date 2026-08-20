# Settings reference

Everything lives under **Kanzoo Commerce** in the admin menu. All values are sanitised
against a typed schema on save; anything not declared in the schema is discarded.

Storage: one option, `kcp_settings`, grouped by screen. Page assignments live in separate
options (`kcp_pages`, `kcp_original_pages`, `kcp_page_mode`) so a design preset can never
touch them.

## Global Design

Design tokens are emitted as CSS custom properties on the `.kcp-page` wrapper, which is why
they are cheap to change and never leak outside the plugin markup.

**Colours** — primary, secondary, accent, text, muted text, heading, page background, content
background, order summary background, border, error, success, warning, input background,
button background, button text, button hover.

**Typography** — font family (system stack, theme inherit, Helvetica/Arial, Georgia,
monospace, rounded sans, a custom stack, or a Google Font), base and heading size, base and
heading weight, line height.

*Google Fonts are off by default.* No request is made to `fonts.googleapis.com` unless you
both set the family to "Google Font" and tick **Allow loading a Google Font**.

**Shape and spacing** — border radius, input radius, button radius, box shadow, container
width, column gap, section spacing, field spacing, input height, button height, mobile
breakpoint.

**Theme handling**

* *Maximum style isolation* — neutralises inherited theme styling inside Kanzoo wrappers only.
* *Page width mode* — contained by the theme, or full width.
* *Disable theme checkout styles* — dequeues theme stylesheets whose handle or path contains
  "checkout", on Kanzoo pages only.
* *Custom CSS* — loaded after the generated stylesheet. Users without `unfiltered_html` get a
  restrictive filter applied on save.

## Checkout

Layout: one or two columns, left and right column widths, reverse columns, sticky summary,
mobile order summary behaviour (collapsed, expanded, always visible).

Header: show/hide logo, logo image, logo width, show/hide breadcrumb, checkout heading.

Fields and blocks: discount code, company field, order notes, marketing consent checkbox,
sign-in link, product thumbnails, quantity badges, trust message, payment icons.

Copy: contact title and helper text, sign-in link text, marketing label, delivery title,
shipping title, payment title and helper text, billing title, summary title, order notes
title, place order button text, trust message, privacy text, terms text, empty cart message
and button.

Background: image, position, size, repeat, opacity.

## Cart

Layout (items + totals, or stacked), sticky totals, product image size, quantity control style
(stepper or plain), AJAX updates, coupon field, shipping calculator, cross-sells, continue
shopping URL and text, checkout button text, empty cart text, sub-text, button text and URL.

## My Account

Navigation style (sidebar or tabs), sidebar position, mobile navigation (dropdown or
horizontal scroller), navigation icons, dashboard summary cards, greeting text, number of
recent orders, logged out layout (side by side or tabbed), login and register headings, and a
label override for every account endpoint — including endpoints registered by other plugins.

## Order Tracking

Form heading, instructions, button text, status timeline on/off, timeline marker style (icons,
dots or numbers), product images, addresses, customer facing order notes, and the customer's
own note.

## Tools

* **Regenerate missing pages** — recreates deleted Kanzoo pages and restores a removed shortcode.
* **Clear generated CSS cache** — for when a caching layer serves a stale stylesheet.
* **Export settings** — JSON download. Page ids are excluded so an export is portable.
* **Import settings** — validated against the schema; unknown keys are dropped.
* **Reset all styles** — design and interface settings only; page assignments survive.

## Presets

Six original presets, each defining the complete visual system — colours, typography, radii,
spacing, layout widths and cart/checkout options — not just checkout colours.

| Preset | Character |
| --- | --- |
| Modern Split | Two clean columns, compact fields, neutral summary, near-black CTA. The default. |
| Minimal Commerce | White throughout, fewer borders, squared corners, generous measure. |
| Soft Commerce | Warm background, rounded cards, soft shadows, pill buttons. |
| Compact Checkout | Dense rows, 42px inputs, 1040px container — fits above the fold on a laptop. |
| Premium Editorial | Serif headings, warm paper background, bronze accent, squared corners. |
| Dark Summary | Light form column against a deep summary panel; totals as the focal point. |

Applying a preset only writes design values. Page assignments, replacement mode, copy and
tracking configuration are never touched.

Rendered examples of all six are in `docs/screenshots/`.

**Advanced** — generated CSS delivery (cached file or inline), let theme template overrides
win, load frontend assets everywhere, use minified assets, delete plugin settings on uninstall.

## Live preview

The design, checkout, cart, account and tracking screens each carry a preview iframe.

* Colours, spacing, typography and radii update as you type (debounced, via `postMessage`
  restricted to the same origin).
* Layout and copy changes appear after saving or pressing Refresh.
* Preview widths: desktop, tablet (820px), mobile (390px).
* The preview always renders sample data, is gated on `manage_woocommerce` plus a nonce, and
  cannot place an order.

## Reset controls

Each settings screen has **Reset this section**; Tools has **Reset all styles to defaults**.
Neither touches page assignments or the replacement mode.
