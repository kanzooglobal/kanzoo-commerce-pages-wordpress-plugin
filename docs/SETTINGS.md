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

The *mobile breakpoint* is compared with the room the theme gives the page, not with the size of
the screen: a page next to a sidebar switches to one column sooner. It goes up to 1000 pixels, so
that a computer always gets two columns.

**Theme handling**

* *Maximum style isolation* — neutralises inherited theme styling inside Kanzoo wrappers only.
* *Page width mode* — contained by the theme, or full width.
* *Disable theme checkout styles* — dequeues theme stylesheets whose handle or path contains
  "checkout", on Kanzoo pages only.
* *Custom CSS* — loaded after the generated stylesheet and stronger than the theme. Use the class of
  the part to change, such as `.kcp-section__title { … }`; a rule for every `h2` stays weaker than the
  Design settings. Rules for Kanzoo pages belong here: the same rule in the theme's Additional CSS may
  lose. Users without `unfiltered_html` get a restrictive filter applied
  on save.

## Checkout

Checkout layout: **Modern** (the default — split layout with a sticky order summary) or
**Classic** (billing left, order and payment right). Existing installations stay on Modern.

Name field mode: **First name + Last name** (the WooCommerce standard, and the default) or a
single **Full name** field. In full name mode WooCommerce still receives a first and last name;
the exact text the customer typed is stored on the order in `_kcp_billing_full_name`. A
one-word name is accepted and leaves the last name empty — see `kcp_full_name_parts` in
`docs/HOOKS.md` if a gateway rejects that.

Order summary: show an *Edit cart* link and its text. Quantities are displayed but never
editable at checkout; changing what is being bought belongs in the cart.

Place order button: label, and optionally the order total inside the button. The total comes
from WooCommerce's own `update_order_review` fragment, so it stays correct when shipping,
coupons, taxes, fees, currency or the selected gateway change.

Marketing: show the consent checkbox, its label, and whether to also store the answer on the
customer account. The box is never pre-checked and never required. Consent is recorded on the
order either way and shown on the admin order screen. No external service is contacted.

Layout: one or two columns, left and right column widths, reverse columns, sticky summary,
mobile order summary behaviour. On a narrow page *collapsed* and *expanded* put the summary above
the form, behind a "Show order summary" bar that shows the total. *Always visible at the bottom*
puts it after the form, always open.

Header: show/hide logo, logo image, logo width, show/hide breadcrumb, checkout heading.

Fields and blocks: discount code, company field, order notes, marketing consent checkbox,
sign-in link, product thumbnails, quantity badges, trust message, payment icons.

Copy: contact title and helper text, sign-in link text, marketing label, delivery title,
shipping title, payment title and helper text, billing title, summary title, order notes
title, place order button text, trust message, empty cart message and button. (Privacy text and
terms text are deprecated — see Legal & Policies below.)

Background: image, position, size, repeat, opacity.

## Legal & Policies

The screen opens with a panel reporting what your checkout shows right now, and if it shows
nothing, which of the reasons below applies. Start there.

**Updating from a version before 1.3.0 leaves the legal message switched off on purpose**, so
an update never adds new wording to a checkout that was already live. Tick *Show the legal
message above the place order button* to turn it on. A fresh install has it on by default.

Privacy policy source: the WordPress privacy policy page (default), a page you choose, or none.
Terms and conditions source: the WooCommerce terms page (default), a page you choose, or none.
Return and refund policy: an optional page. A source that does not resolve to a **published**
page is simply omitted — the checkout never renders a link that goes nowhere.

Legal message: shown above the place order button. Leave the wording empty for the default
sentence, or write your own using `{terms}`, `{privacy}` and `{returns}` where the links should
appear. Punctuation is tidied when a policy is missing. Nothing renders when no policy resolves.

Consent: optionally require an explicit checkbox, with its own label and error message.
Validation is server-side, on `woocommerce_checkout_process`, so an order is never created
without it and no JavaScript is involved. **When WooCommerce is already configured to require
terms acceptance, WooCommerce's own checkbox is authoritative and Kanzoo adds none** — a
customer is never asked to agree twice. Off by default, so updating the plugin never starts
blocking orders on a store that was not asking for consent before.

Secure checkout section: enable it, set a heading, choose an image from the media library, cap
its width and set a caption. No payment marks ship with the plugin, because which cards or
wallets a store genuinely accepts is decided by its gateways.

**Deprecated:** `Checkout → Privacy text` and `Checkout → Terms text` are no longer rendered
directly. If either holds text, it is used as fallback wording for the legal message so an
existing store keeps what it wrote.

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

The design, checkout, cart, account, tracking and legal screens show the shop's real page: your
theme, your header and footer, your page builder, with sample products in the cart.

* Widths: desktop (1280 pixels or more), tablet (820) and phone (390). The page is laid out at that
  width and then scaled down to fit the panel, so it looks the way a customer sees it.
* Changes appear while you type, before you save. Unsaved changes are kept on the server for 15
  minutes, for you alone, and nothing on the public site changes.
* Links, forms and orders are switched off inside the preview. It does not touch your own cart, sends
  no e-mail and creates no order. Only users who can manage WooCommerce can open it.
* A sample page is shown instead, with the reason, when the real one cannot be: no page is assigned,
  the shop forbids being shown in a frame, or the page takes too long.

## Reset controls

Each settings screen has **Reset this section**; Tools has **Reset all styles to defaults**.
Neither touches page assignments or the replacement mode.
