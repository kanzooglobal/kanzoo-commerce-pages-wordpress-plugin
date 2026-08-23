# Product roadmap

**From:** Kanzoo Commerce Pages 1.3.0 (August 2026)
**Based on:** [`FEATURE-GAP-ANALYSIS.md`](FEATURE-GAP-ANALYSIS.md) ·
[`COMPETITOR-FEATURE-MATRIX.md`](COMPETITOR-FEATURE-MATRIX.md) ·
[`PREMIUM-PLUGIN-RESEARCH.md`](PREMIUM-PLUGIN-RESEARCH.md)

This is a proposal, not a commitment. Sequencing reflects value-to-effort and dependency
order; every version below is sized to be shippable on its own.

---

## The one thing that comes before everything

> **Nothing on this roadmap should ship before Kanzoo has run against a real WooCommerce
> install.**

254 automated checks pass against stubs that faithfully reproduce WooCommerce's logic. No page
has rendered against real WooCommerce, no order has been placed, no gateway has been exercised.
Every feature below adds surface area to something unproven.

**Gate 0 — before 1.4.0 development starts:**

1. A staging store: current WordPress, current WooCommerce, a real theme, a real gateway in
   test mode, and a second gateway that renders its own fields.
2. Work through the full `docs/TESTING.md` plan, including the 1.3.0 manual plan.
3. Place orders in every combination that the code branches on: modern and classic layouts,
   first+last and full name, consent required and not, virtual and physical carts, guest and
   logged in, JavaScript enabled and disabled.
4. Record what breaks. Fix it. That is 1.3.x, not 1.4.0.

Everything after this assumes Gate 0 passed.

---

## 1.4.0 — "Flow" · *the table-stakes release*

**Theme:** the three things every competitor has that Kanzoo does not, all of which are layout
problems Kanzoo is already structured to solve.

### Multi-step checkout — G1

The highest value-to-effort item in the analysis. The checkout is already decomposed into
`section-contact`, `section-delivery`, `section-shipping-methods`, `section-billing`,
`section-notes` and the payment box. A step controller groups them; it does not rewrite them.

- New setting: **Checkout flow** — Single page (default, unchanged) · Multi-step.
- Configurable step grouping with a sensible default: **Contact → Delivery → Payment**.
- Per-step client-side validation before advancing, with **server-side validation unchanged** —
  WooCommerce still validates everything on submit, and a customer with JavaScript disabled
  gets the single-page form. Never gate order creation on a client-side step check.
- Progress indicator with `aria-current="step"`; focus moves to the new step heading on
  advance; the step is reflected in the URL fragment so back/forward behave.
- Both existing layouts keep working; multi-step is a third arrangement, not a replacement.

**Watch out for:** the shipping-methods section depends on the delivery address, and WooCommerce
recalculates it over AJAX. A step boundary between them means the rates step must wait for
`updated_checkout`. Test the "customer goes back and changes country" path explicitly.

### Distraction-free checkout — G2

- New setting: **Hide theme header, footer and sidebar on the checkout page.**
- Implemented as an optional page template plus body classes, not by fighting the theme's CSS.
- Show the store logo (already a setting) and a "back to cart" link so the customer is not
  stranded.
- Off by default; some themes will conflict, and this must never silently break a store.

### Free-shipping progress bar — G3

- Cart page and mini cart. Reads `WC()->cart->get_subtotal()` against a configurable threshold.
- Configurable copy with a `%s` remaining-amount placeholder; a "you have free shipping" state.
- **Never hard-code a currency or an amount** — the threshold is a number, `wc_price()`
  formats it.
- Announce changes through the existing live region rather than only visually.

### Preset gallery — G5

Cheap, and it changes how the product is perceived. CheckoutWC prices by template count;
Kanzoo has eight combinations nobody can see.

- Screenshots of every preset × layout in the Presets admin screen.
- Name and one-line description per preset, visible before applying.
- "Preview this preset" without saving.

**Also in 1.4.0:** persist entered checkout data across a page refresh (G8) — a conversion
feature that is also WCAG 2.2 criterion 3.3.7, Redundant Entry. Session-scoped, cleared on
order completion, never storing payment fields.

---

## 1.5.0 — "Compliance" · *the release that defines the positioning*

**Theme:** turn the strongest unoccupied position in the category into something a buyer can
verify.

### Publish accessibility evidence — G4

The claim already exists. The evidence does not, and in a compliance purchase an unevidenced
claim is worth less than silence.

- Automated axe-core run against rendered output at 375 / 768 / 1024 / 1440, for every preset
  and both layouts. The `tools/render-previews.php` + `tools/screenshot.mjs` pipeline already
  produces the pages; this adds an assertion pass to it, in CI.
- Publish the results, including what fails and why.
- A **WCAG 2.2 AA conformance statement** naming which criteria are met, which are the theme's
  responsibility, and which are not met.
- Keyboard-only and screen-reader walkthrough of the full checkout, documented.
- **Commission a third-party audit** if this is to be sold on. Self-assessment is a starting
  point, not a compliance artefact.

### Named legal checkboxes — G12

Generalise 1.3.0's single consent into what Germanized proved merchants need, without becoming
jurisdiction-specific.

- An admin-managed list of consent controls, each with a label, a required flag, an error
  message and its own order-meta key.
- The existing single consent becomes the default first entry — **a migration, not a reset.**
- Each recorded separately on the order with its timestamp and the policy URLs in force.
- Keep the 1.3.0 guarantee: when WooCommerce owns terms acceptance, Kanzoo does not duplicate it.

### Consent versioning — G16

Record a hash and a revision timestamp of each policy page at the moment of acceptance, so a
merchant can later answer "what did this customer actually agree to". This closes known
limitation #16 and is precisely what the official Terms & Conditions Tracker extension sells.

### Tested tracking integrations — G11

Kanzoo already exposes `kcp_order_tracking_details` and `kcp_order_tracking_timeline_events`.
Prove they work.

- Ship and document tested integrations with **Advanced Shipment Tracking**, **TrackShip** and
  **AfterShip** — the three that between them cover 900–1010+ carriers.
- Detect an installed tracking plugin and populate the timeline automatically.
- A System Status row saying which was detected and whether data is flowing.

---

## 1.6.0 — "Fields" · *the biggest functional gap*

**Theme:** stop being a skin.

### Custom checkout fields — G7

Deliberately the high-value 20%, not a competitor to a five-product category.

- Field types: text, textarea, select, checkbox, radio, date, number, tel, email.
- Placement into a named Kanzoo section (contact / delivery / billing / notes) and a position
  within it.
- Required flag, label, placeholder, help text, CSS class.
- Sanitised on the way in by type; stored in namespaced order meta; **shown on the admin order
  screen and in order emails** — a field a merchant cannot read is not a field.
- Export and import with the rest of the settings.

**Explicitly not in scope:** conditional logic, per-field fees, per-role visibility, repeaters.
Those are ThemeHigh's and Acowebs' product. Document that Kanzoo styles their fields correctly
and stay out of it.

### Custom My Account endpoints — G10

- Add an endpoint with a slug, a title, an icon and content (editor or shortcode).
- Reorder and relabel WooCommerce's own endpoints.
- Custom links, group headings and separators in the navigation.
- Rewrite rules flushed correctly on save — the classic way to break a site with this feature.

### In-cart cross-sells — G15

WooCommerce already knows a product's cross-sells. Render them in the cart drawer and on the
cart page. This is not an upsell engine and should not grow into one.

---

## 1.7.0 — "Reach" · *distribution and the platform question*

**Theme:** the two structural threats.

### Free tier on WordPress.org — G6

Every serious competitor's funnel starts here; Kanzoo has no funnel at all.

- **Free:** modern layout, two presets, the cart and mini cart, the account skin, order
  tracking, the full accessibility work, the legal system with one consent.
- **Pro:** classic layout, all six presets, multi-step, distraction-free mode, custom fields,
  custom endpoints, named legal checkboxes, progress bar, preset gallery.
- The free plugin must be genuinely useful on its own. Fluid Checkout Lite set that bar and a
  crippled free tier now reads as a worse product, not a cheaper one.
- Requires: a `.org`-compliant readme, no bundled Pro upsell nagging, a clean update path.

### Block checkout design-token layer — G9

The pragmatic answer to the maintenance-mode risk, at a fraction of the cost of a Store API
implementation.

- Detect a block-based cart or checkout page.
- Emit the generated design tokens scoped to the block checkout's own class names so colour,
  typography, spacing and radius apply.
- **Stop declaring blanket incompatibility.** Declare precisely: layouts, custom fields and
  section reordering are classic-only; the design system works on both.
- The admin must say plainly which features are unavailable on a block page and why.

This does not make Kanzoo a block checkout plugin. It makes it useful on a block store instead
of refusing to run, which is the difference between a shrinking market and a smaller feature set.

---

## 1.8.0 and beyond — candidates, unsequenced

| Item | Gap | Note |
| --- | --- | --- |
| Address autocomplete as an opt-in add-on | G14 | Merchant supplies their own Google key; every request, and what is sent, disclosed in the settings screen and the docs. Ship it honestly or not at all |
| Save for later in the cart | G17 | XootiX has it free; needs a persistence model for guests |
| Customer spending dashboard | G18 | SysBasics' 12-month chart is the reference. Demos well |
| Popup / modal checkout | G19 | PeachPay and Fast Cart's model. High effort, unclear fit |
| Express checkout button slots | — | Mostly a layout problem: give gateways a well-placed, well-styled slot above the form |
| Delivery date / time slot field | — | Common request; naturally follows custom fields |
| Store credit / partial payment display | — | Presentation only |

**Still not building**, and this should stop being revisited: order bumps, one-click upsells,
A/B testing, funnel analytics, abandoned cart recovery, a drag-and-drop builder, carrier
integrations, a bundled trust-badge library, full conditional-logic field rules, and a full
Store API block checkout. Reasons in
[`FEATURE-GAP-ANALYSIS.md` §4](FEATURE-GAP-ANALYSIS.md).

---

## Commercial proposal

**Position:**

> The checkout plugin for stores that have to be accessible, have to be legally correct, and do
> not want to be sold a funnel. Built on WooCommerce's own hooks, with the templates and the
> tests in the open.

**Price:** $99–$149/year for one site. That is the band where design-led checkout plugins live
— Flux was $99, FunnelKit Basic $99.50, Fluid PRO $115, Kadence Shop Kit $119. Above $249 the
market is buying revenue tooling, which Kanzoo does not sell.

**Three campaigns the research directly supports:**

1. **The IconicWP migration.** `iconicwp.com` redirects to a hosting page; Flux Checkout is no
   longer a standalone product; security patches are reported to end April 2027. Those stores
   bought a $99 three-step checkout built on native WooCommerce hooks. Write the migration
   guide, ship a Flux-alike preset, and say the thing they now care about: this one cannot be
   switched off by an acquirer, because the source and the tests are public.
2. **The EAA deadline.** In force since 28 June 2025. No competitor mentions accessibility.
   This needs 1.5.0's evidence first — do not run it on the current unevidenced claim.
3. **Names that are not two words.** Nobody else implements a real Full Name field. This is a
   small, specific, genuinely underserved audience that will recognise the difference
   immediately.

---

## Summary

| Release | Theme | Headline items |
| --- | --- | --- |
| **1.3.x** | **Gate 0** | Runtime testing against real WooCommerce. Blocks everything |
| **1.4.0** | Flow | Multi-step, distraction-free mode, progress bar, preset gallery, form persistence |
| **1.5.0** | Compliance | Accessibility evidence, named legal checkboxes, consent versioning, tracking integrations |
| **1.6.0** | Fields | Custom checkout fields, custom account endpoints, in-cart cross-sells |
| **1.7.0** | Reach | Free tier on WordPress.org, block checkout design-token layer |
