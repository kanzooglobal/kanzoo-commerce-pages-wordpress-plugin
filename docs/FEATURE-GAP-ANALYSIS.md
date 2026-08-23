# Feature gap analysis

**Baseline:** Kanzoo Commerce Pages 1.3.0 · **Compiled:** August 2026
**Inputs:** [`PREMIUM-PLUGIN-RESEARCH.md`](PREMIUM-PLUGIN-RESEARCH.md) ·
[`COMPETITOR-FEATURE-MATRIX.md`](COMPETITOR-FEATURE-MATRIX.md) ·
[`KNOWN-LIMITATIONS.md`](KNOWN-LIMITATIONS.md)

---

## The short version

Kanzoo 1.3.0 is a **well-engineered presentation layer with an unusually honest legal system
and no field editor.** It is competitive on design depth, ahead of the field on consent
handling and name modelling, and behind on three things the market treats as table stakes:
adding a checkout field, a multi-step flow, and a free tier.

One structural risk sits above all of it: the plugin is built entirely on a checkout pipeline
that WooCommerce has put into maintenance mode.

The rest of this document sorts every gap by whether it is a **threat**, a **table-stakes
gap**, a **differentiator to press**, or a **thing not to build**.

---

## 1. Threats — things that could make the product irrelevant

### 1.1 The classic checkout is in maintenance mode · **Severity: existential, timeline: years**

Block cart and checkout became the default for new WooCommerce installations in 8.3. The
shortcode checkout is now "classic", receives security fixes only, and existing stores are
prompted to migrate. Kanzoo's entire architecture — `wc_get_template` interception, PHP
template overrides, `woocommerce_checkout_*` actions — is the pipeline being frozen. Kanzoo
additionally *declares itself incompatible* with `cart_checkout_blocks`, which means on a
block-based store it does not degrade; it refuses.

**Why it is not an emergency:**

- Plugin incompatibility is described as the main blocker to block adoption. Gateways without
  block integration render as fallbacks or not at all. The stores that cannot move to blocks
  are exactly the stores Kanzoo sells to.
- The entire competitive set is equally exposed. Of everything surveyed, only Kustom Checkout
  had confirmed block support. CheckoutWC, FunnelKit, Fluid Checkout and CartFlows all appear
  to be classic-only.
- WooCommerce has not announced removal, only maintenance.

**Why it is still the top risk:** the addressable market shrinks every quarter as new stores
launch on blocks, and Kanzoo is the *only* product in its class that actively blocks itself on
those stores rather than merely not helping.

**The three possible answers, honestly stated:**

| Option | What it means | Cost | Verdict |
| --- | --- | --- | --- |
| **A. Stay classic, say so loudly** | Position as *the* premium classic checkout, target migrations away from EOL products | ~0 | Correct for 12 months, insufficient beyond |
| **B. Ship a block theme layer** | Style the block checkout with the same design tokens; no custom fields, no layout control | Medium — the token system already exists and is portable | **Recommended first step** |
| **C. Full Store API blocks implementation** | Rebuild the checkout as registered blocks with Store API integration | Very high; the brief explicitly rules it out | Not now |

Option B is under-appreciated. Kanzoo's `CSS_Generator` emits scoped custom properties. The
block checkout is styleable. **A "Kanzoo design tokens applied to the block checkout" mode
would make the plugin useful on block stores without a single line of Store API code** — and
would let it stop declaring incompatibility, which is currently costing installs.

### 1.2 No free tier in a category with strong free tiers · **Severity: high**

Fluid Checkout Lite is described by an independent review as delivering a polished multi-step
checkout "without major limitations". CheckoutWC ships a Lite. XootiX's free side cart has
80,000 installs at 4.9 stars. FunnelKit's cart is free.

Kanzoo has no distribution channel at all. It is a ZIP. Every competitor's funnel starts with
a WordPress.org listing.

### 1.3 Front-end flows have never run against real WooCommerce · **Severity: high, and known**

Already documented as limitation #2. 254 automated checks pass against faithful stubs; no order
has been placed, no gateway exercised. Every competitor in Tier 1 has thousands of live stores.
This is not a feature gap — it is the gap that decides whether the feature gaps matter.

---

## 2. Table-stakes gaps — expected by buyers, absent in 1.3.0

Ordered by how often they appeared as a headline feature across the surveyed products.

### 2.1 Cannot add a checkout field · **Impact: highest single functional gap**

Five separate products exist *solely* to do this, one with 100,000+ installs offering 20 field
types in its free version. Kanzoo restyles and reorders WooCommerce's fields and can hide
company and order notes — it cannot add a text field, a date picker, a select or a checkbox.

Every store eventually needs one: a VAT number, a delivery date, a gift message, a
"how did you hear about us". Today the answer is "install ThemeHigh alongside", which works —
Kanzoo styles whatever WooCommerce renders — but it means Kanzoo is not the checkout plugin,
it is the checkout skin.

**Scope caution:** a *full* field editor with conditional logic and fee rules is a product in
itself and would take the plugin far past its brief. The high-value 20% is: add a field of a
handful of types, place it in a named section, mark it required, store it on the order, show it
in the admin and the order email.

### 2.2 No multi-step checkout · **Impact: high**

Present in CheckoutWC, FunnelKit, Fluid Checkout, CartFlows, Flux, Quicker, YITH, ThemeHigh
and ShopLentor. A $39/year plugin does nothing else. Both Kanzoo layouts are single-page.

Kanzoo is unusually well placed to build it: the checkout is already decomposed into
`section-contact`, `section-delivery`, `section-shipping-methods`, `section-billing`,
`section-notes` and the payment box. A step controller that groups existing sections and
validates per-step is a layout feature, not a re-architecture. **This is the highest
value-to-effort item in the entire analysis.**

### 2.3 No distraction-free checkout mode · **Impact: medium-high**

CheckoutWC, FunnelKit, CartFlows and Flux all strip the theme header, footer and sidebar during
checkout. Kanzoo renders inside the theme's page template. This is a page-template or body-class
concern, cheap to build, and it is the single most visible thing that makes a checkout "look
like Shopify".

### 2.4 No free-shipping / rewards progress bar in the cart · **Impact: medium-high**

In XootiX Pro, FunnelKit Cart free tier, and implied in Fast Cart. Purely presentational,
reads directly off `WC()->cart->get_subtotal()` against a configurable threshold, demos
instantly. Cheap.

### 2.5 No custom endpoints in My Account · **Impact: medium-high in that category**

YITH, SysBasics and ThemeHigh all have it. It is the entry ticket to being an account plugin
rather than an account skin.

### 2.6 No address autocomplete · **Impact: medium**

Bundled or sold as an add-on by every Tier-1 product; an entire sub-category exists around it.
Fluid Checkout's add-on claims a ~40% reduction in fields typed.

**But it requires an external service** — a Google API key — and Kanzoo's stated posture is
that it contacts no third party. The honest resolutions are (a) build it as an optional,
clearly-labelled add-on the merchant opts into with their own key, or (b) don't build it and
document that ELEX/AutoComplete Address Checkout work alongside. Option (b) costs a checkbox
in a comparison table; option (a) costs a principle. **Prefer (a) done properly with the key,
the requests and the data flow all disclosed** — the principle is about not doing it silently,
not about never doing it.

### 2.7 No persistence of entered data across a refresh · **Impact: medium, rising**

Fluid Checkout PRO auto-saves customer data between page refreshes. This is not only a
conversion feature: **WCAG 2.2 criterion 3.3.7 (Redundant Entry)** requires not making users
re-enter information already provided in the same session. Given §3.1 below, this is an
accessibility feature that happens to also increase conversion.

### 2.8 No in-cart upsells or recommendations · **Impact: medium**

Free in FunnelKit Cart, Pro in XootiX, present in Fast Cart. The brief rules out order bumps
and post-purchase upsells; a "you might also like" row in the cart drawer, driven by
WooCommerce's own cross-sell data, is a different and much smaller thing.

---

## 3. Differentiators — real advantages, currently under-claimed

### 3.1 Accessibility · **The single best unoccupied position**

Not one surveyed competitor markets WCAG conformance. Meanwhile:

- The **European Accessibility Act took effect 28 June 2025**, covering EU-operating businesses
  with 10+ employees or €2M+ turnover, with penalties reported up to €250,000.
- **WooCommerce 10.0 shipped 140+ accessibility improvements** targeting WCAG 2.2 AA — so core
  is now a *compliant* foundation that a badly-built checkout plugin actively breaks.
- The WCAG 2.2 criteria that bite are checkout criteria: target size, focus not obscured by
  sticky elements, drag alternatives, and redundant entry.

Kanzoo already claims WCAG 2.2 AA for its six presets, ships an `ACCESSIBILITY-REVIEW.md`, and
has made accessibility-driven engineering decisions visible in its history — the `aria-expanded`
sync on the billing selector, `aria-disabled` instead of `disabled` on preview buttons, focus
management on validation errors, a live region for AJAX updates.

**Every other product in this category is a compliance liability for an EU merchant, and none of
them know it.** This is a legally-motivated purchase with a deadline already passed, in a
category selling conversion-rate folklore.

**What is missing to actually claim it:** a third-party audit or at least an automated axe-core
run against rendered output at all four breakpoints, published. A claim without evidence is
worth less than no claim in a compliance purchase.

### 3.2 The Full Name field · **Genuinely unique**

A targeted search for a plugin implementation returned only snippet tutorials that remove the
last-name field and relabel the first. None handle the data model. Kanzoo repopulates the
WooCommerce pair inside `get_posted_data()` before validation, preserves the verbatim input in
namespaced order meta, accepts a one-word name without duplicating it, and exposes
`kcp_full_name_parts` for locales and gateways that need different rules.

This matters most in markets where mononyms and non-Western name structures are common — which
is a large share of the world and a segment every competitor handles badly.

### 3.3 The legal and consent system · **Second only to a jurisdiction-specific product**

Outside Germanized, the category ignores legal presentation entirely. Kanzoo 1.3.0 inherits
policy pages from WordPress and WooCommerce rather than duplicating them, drops policies that
do not resolve to a published page, validates consent server-side with no JavaScript,
records it on the order, **and guarantees the customer is never asked to agree twice** — which
not even Germanized does, because Germanized's model is deliberately multiple checkboxes.

### 3.4 Engineering posture as a marketing asset · **Under-used**

- Scoped template overrides — outside an active context WooCommerce resolves templates
  normally, so emails and product pages are untouched.
- 254 automated checks that run with no database, no WordPress and no Composer.
- 40+ documented filters and actions.
- Every template overridable from a theme.
- A `KNOWN-LIMITATIONS.md` that says what the product does not do.

In a category where an established competitor was just discontinued by its corporate owner and
`iconicwp.com` now redirects to a hosting page, **"no lock-in, native hooks, public tests,
honest limitations"** is a message with an unusually receptive audience.

### 3.5 Design system depth · **Real, but poorly presented**

Six presets, two layouts, tokenised colour/typography/spacing/radius, live preview, RTL,
capability-gated custom CSS. CheckoutWC tiers its *pricing* by template count. Kanzoo buries
its equivalent in a settings screen with no gallery, no screenshots in the admin, and no name
recognition for the presets.

---

## 4. Things not to build

Named explicitly so they stop being re-litigated.

| Not building | Why |
| --- | --- |
| Order bumps, one-click upsells, A/B testing, funnel analytics | Ruled out by the brief. Also the $249–$699 tier — a different product with a different sales motion. FunnelKit and CartFlows own it and bundle CRM |
| Abandoned cart recovery | Same. CartFlows gives it away free; competing means competing with free |
| Drag-and-drop page builder | ShopEngine, ShopLentor (100k+ installs) and JetWooBuilder own this, mature and cheap. Kanzoo's value is *good defaults*, the opposite proposition |
| Carrier integrations for tracking | AfterShip (900+ carriers), TrackShip (1010+) and AST own it. Kanzoo owns presentation and provides the hooks — the right division |
| A bundled trust-badge image library | Which marks a store may display is determined by its gateways and its actual certifications. Shipping 400 badge images invites merchants to display marks they have not earned |
| A full conditional-logic field editor with fee rules | Five products do this well and cheaply. Build the 20%, integrate with the rest |
| Full Store API block checkout | Very high cost, explicitly out of scope. Revisit only if block adoption forces it |

---

## 5. Gap register

| # | Gap | Category | Impact | Effort | Ratio |
| --- | --- | --- | --- | --- | --- |
| G1 | Multi-step checkout | Table stakes | High | **Low** — sections already decomposed | **★★★★★** |
| G2 | Distraction-free checkout mode | Table stakes | Med-High | **Low** | **★★★★★** |
| G3 | Free-shipping progress bar | Table stakes | Med-High | **Low** | **★★★★★** |
| G4 | Publish accessibility evidence | Differentiator | High | **Low** | **★★★★★** |
| G5 | Preset gallery / templates as the product | Differentiator | Med-High | **Low** | **★★★★☆** |
| G6 | Free tier on WordPress.org | Threat 1.2 | High | Medium | **★★★★☆** |
| G7 | Add custom checkout fields (the 20%) | Table stakes | **Highest** | Medium-High | **★★★★☆** |
| G8 | Persist form data across refresh (WCAG 3.3.7) | Both | Medium | Low-Med | **★★★★☆** |
| G9 | Block checkout design-token layer | Threat 1.1 | High | Medium | **★★★★☆** |
| G10 | Custom My Account endpoints | Table stakes | Medium | Medium | **★★★☆☆** |
| G11 | Tested integrations with AST / TrackShip / AfterShip | Table stakes | Medium | Low-Med | **★★★☆☆** |
| G12 | Named legal checkboxes (Germanized-style) | Differentiator | Medium | Medium | **★★★☆☆** |
| G13 | Runtime testing against real WooCommerce | Threat 1.3 | **Highest** | Medium | **must** |
| G14 | Address autocomplete as an opt-in add-on | Table stakes | Medium | Medium | **★★★☆☆** |
| G15 | In-cart cross-sell row | Table stakes | Medium | Low-Med | **★★★☆☆** |
| G16 | Consent recorded against a policy version | Differentiator | Low-Med | Medium | **★★☆☆☆** |
| G17 | Save for later in the cart | Table stakes | Low-Med | Medium | **★★☆☆☆** |
| G18 | Customer spending dashboard | Differentiator | Low-Med | Medium | **★★☆☆☆** |
| G19 | Popup / modal checkout | Nice to have | Low | High | **★☆☆☆☆** |

---

## 6. Where this leaves the positioning

Kanzoo should not try to be CheckoutWC (design + revenue at $199–$699) or FunnelKit (a
platform). The defensible position the research points at is narrower and currently vacant:

> **The checkout plugin for stores that have to be accessible, have to be legally correct, and
> do not want to be sold a funnel.** Built on WooCommerce's own hooks, with the templates and
> the tests in the open, so nobody can take it away from you.

That reads directly onto three facts established above: nobody markets accessibility, the EAA
is already in force, and a $99/year competitor was just switched off by its corporate owner.

It also sets the price. Design-led, no revenue tooling, one site: **$99–$149/year**, with a
free tier on WordPress.org carrying the modern layout and two presets.
