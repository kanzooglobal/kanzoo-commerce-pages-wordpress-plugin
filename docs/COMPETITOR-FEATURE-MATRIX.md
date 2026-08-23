# Competitor feature matrix

**Compiled:** August 2026 · **Baseline:** Kanzoo Commerce Pages 1.3.0
**Companion to:** [`PREMIUM-PLUGIN-RESEARCH.md`](PREMIUM-PLUGIN-RESEARCH.md)

---

## Reading the matrix

| Symbol | Meaning |
| --- | --- |
| **✅** | Present, confirmed by a source in the research document |
| **➕** | Present in a paid tier or a separately-sold add-on |
| **🟡** | Partial — present but materially limited, or achievable only indirectly |
| **❌** | Absent, or no evidence of it in any source consulted |
| **?** | Could not be determined; vendor sites were unreachable from this environment |

**A `?` is not a `❌`.** The egress proxy blocked `checkoutwc.com`, `fluidcheckout.com`,
`barn2.com` and `wordpress.org`, so absence of evidence here is often just absence of a search
result. Where an absence is *asserted* rather than merely unobserved, the row says so in the
notes.

Kanzoo's column is the only one filled in from primary knowledge of the code, so it is the
only column that is reliably complete in both directions.

---

## A. Checkout presentation

| Capability | Kanzoo 1.3.0 | CheckoutWC | FunnelKit | Fluid Checkout | CartFlows | Flux (EOL) | Quicker | Fast Cart |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Replaces the checkout page design | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Multiple named design templates | ✅ 2 layouts × 6 presets | ✅ 5–all by tier | ✅ template library | ✅ 4 (Classic/Boxed/Split/Minimalist) | ✅ | 🟡 one style | ? | 🟡 |
| Distraction-free checkout (no header/footer) | ❌ | ✅ | ✅ | ? | ✅ | ✅ | ? | ✅ popup |
| Multi-step checkout | ❌ | ✅ | ✅ | ✅ | 🟡 max 2 steps | ✅ 3 steps | ✅ | ❌ |
| One-page / single-step checkout | ✅ both layouts | ✅ Pro | ✅ | ✅ | ✅ | ❌ | ✅ | ✅ |
| Cart merged into the checkout page | ❌ | ✅ Pro | ? | ❌ | ? | ❌ | ? | ✅ |
| Popup / modal checkout | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ? | ✅ |
| Sticky order summary | ✅ | ? | ? | ? | ? | ? | ? | ? |
| Mobile-collapsible order summary | ✅ 3 modes | ✅ | ? | ✅ | ? | ? | ? | ? |
| Live admin preview | ✅ | ? | 🟡 WP Customizer | ? | ? | ? | ? | ? |
| Design tokens / custom CSS with capability gating | ✅ | ? | ? | ? | ? | ? | ? | ? |
| RTL support | ✅ | ? | ? | ? | ? | ? | ? | ? |

**Reading:** Kanzoo is competitive on *design system depth* — presets, tokens, live preview,
RTL — and behind on *flow*. Multi-step and distraction-free are near-universal and Kanzoo has
neither.

---

## B. Checkout fields and data

| Capability | Kanzoo 1.3.0 | ThemeHigh CFE | Acowebs | WP Desk FCF | YITH CM | CheckoutWC | Fluid | Kadence Shop Kit |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Reorder core fields | ✅ | ✅ | ✅ | ✅ | ✅ | ? | ✅ | ✅ |
| Show/hide core fields | 🟡 company, notes only | ✅ | ✅ | ✅ | ✅ | ? | ✅ | ✅ |
| **Add custom fields** | ❌ | ✅ 20 types free | ✅ | ✅ | ✅ | ? | ? | ✅ |
| Conditional field logic | ❌ | ➕ | ✅ | ➕ | ➕ | ? | ? | ? |
| Fees tied to a field choice | ❌ | ➕ | ✅ | ➕ | ? | ? | ? | ? |
| Drag-and-drop field ordering UI | ❌ | ✅ | ✅ | ✅ | ✅ | ? | ? | ? |
| Optional fields hidden behind a link | ❌ | ❌ | ❌ | ❌ | ❌ | ? | ✅ PRO | ❌ |
| Instant client-side field validation | 🟡 WooCommerce default | ? | ? | ? | ? | ? | ✅ PRO | ? |
| Persist entered data across a page refresh | ❌ | ❌ | ❌ | ❌ | ❌ | ? | ✅ PRO | ❌ |
| Address autocomplete | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ Pro | ➕ add-on | ❌ |
| Address book / multiple saved addresses | ❌ | ❌ | ❌ | ❌ | ❌ | ? | ➕ add-on | ❌ |
| **Single "Full name" field with a safe data model** | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| Separate billing address, explicitly modelled | ✅ 5 modes | 🟡 WC default | 🟡 | 🟡 | 🟡 | 🟡 | 🟡 | 🟡 |

**Reading:** this is the block where Kanzoo is weakest and strongest at once. It cannot add a
field — the single most expected capability in the category — while shipping the only real
Full Name implementation found anywhere. On the Full Name row, the `❌`s are *asserted*: a
targeted search for a plugin implementation returned only snippet tutorials that relabel the
first-name field and leave the data model broken.

---

## C. Legal, consent and compliance

| Capability | Kanzoo 1.3.0 | Germanized | T&C Tracker | CheckoutWC | Fluid | FunnelKit | Field editors |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Terms & conditions consent checkbox | ✅ defers to WC | ✅ | 🟡 | 🟡 WC | 🟡 WC | 🟡 WC | 🟡 WC |
| Privacy policy consent | ✅ same control | ✅ separate | ❌ | ❌ | ❌ | ❌ | ❌ |
| Right-of-revocation consent | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |
| Return / refund policy linked at checkout | ✅ | 🟡 | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Arbitrary named legal checkboxes, admin-managed** | ❌ | ✅ Legal Checkboxes UI | ❌ | ❌ | ❌ | ❌ | ❌ |
| Server-side consent validation (no JS) | ✅ | ✅ | ? | ? | ? | ? | ? |
| Consent recorded on the order | ✅ timestamp + URLs | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| **Consent recorded against a policy *version*** | ❌ | ? | ✅ | ❌ | ❌ | ❌ | ❌ |
| Guarantees exactly one consent control | ✅ | 🟡 by design multiple | ❌ | ❌ | ❌ | ❌ | ❌ |
| No duplicate privacy paragraph | ✅ suppresses WC's | ? | ❌ | ❌ | ❌ | ❌ | ❌ |
| Jurisdiction button text (German *Button-Lösung*) | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |
| Delivery time / tax notices at checkout | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |
| Double opt-in on registration | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |
| Marketing consent captured and stored | ✅ | ✅ | ❌ | ? | ? | ? | ? |

**Reading:** outside Germanized, **the category essentially ignores legal presentation**.
Kanzoo 1.3.0 is now second only to Germanized on the rows that matter to a general store, and
ahead of everyone including Germanized on *not asking twice*. Germanized is a
jurisdiction-specific product; Kanzoo's opportunity is the generalised version.

---

## D. Trust, reassurance and conversion

| Capability | Kanzoo 1.3.0 | CheckoutWC | FunnelKit | Fluid | CartFlows | Trust Badges | Merchant |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Trust message / secure-checkout text | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Secure checkout image block | ✅ own media only | ? | ? | ✅ | ? | ✅ 400+ badges | ✅ |
| **Bundled badge library** | ❌ deliberate | ? | ? | ? | ? | ✅ | ✅ |
| Trust symbols at multiple positions | 🟡 2 positions | ? | ✅ | ✅ PRO | ? | ✅ | ✅ |
| Express checkout buttons (Apple/Google/PayPal) | 🟡 gateway renders it | ✅ | ✅ | ✅ PRO | ✅ | ❌ | ❌ |
| Order total inside the place-order button | ✅ | ? | ? | ? | ? | ❌ | ❌ |
| Order bumps | ❌ out of scope | ✅ 2–∞ by tier | ✅ | ❌ | 🟡 1 per checkout | ❌ | ✅ |
| One-click post-purchase upsells | ❌ out of scope | ? | ✅ | ❌ | ✅ | ❌ | ✅ |
| A/B testing | ❌ out of scope | ? | ✅ | ❌ | ✅ | ❌ | ? |
| Funnel / conversion analytics | ❌ out of scope | ? | ✅ | ❌ | ✅ | ❌ | ? |
| Abandoned cart recovery | ❌ out of scope | ✅ 2–∞ emails | ✅ | ❌ | ✅ free add-on | ❌ | ✅ |

**Reading:** the `❌ out of scope` rows are a deliberate product decision, not an oversight —
the brief rules them out. They are shown because they explain the pricing ceiling: products
above $249/yr are selling this block, not design.

---

## E. Cart and mini cart

| Capability | Kanzoo 1.3.0 | XootiX Side Cart | FunnelKit Cart | Fast Cart | CheckoutWC |
| --- | --- | --- | --- | --- | --- |
| Slide-out side cart | ✅ mini cart | ✅ | ✅ | ✅ | ➕ |
| Popup / centred cart | ❌ | ✅ | ❌ | ✅ | ❌ |
| AJAX quantity update without reload | ✅ | ✅ | ✅ | ✅ | ? |
| Stepper quantity controls | ✅ | ? | ✅ | ✅ | ? |
| Coupon field in the drawer | ✅ | ? | ✅ | ? | ? |
| **Free-shipping / rewards progress bar** | ❌ | ✅ Pro | ✅ | ? | ? |
| **Upsells or recommendations in the cart** | ❌ | ✅ Pro | ✅ | ✅ | ? |
| Save for later | ❌ | ✅ | ❌ | ❌ | ❌ |
| Shipping calculator inside the cart | 🟡 cart page only | ✅ | ? | ? | ? |
| Checkout inside the cart drawer | ❌ | ✅ Pro | ❌ | ✅ | ❌ |
| Cross-sells on the cart page | 🟡 WooCommerce default | ? | ? | ✅ | ? |

**Reading:** three of Kanzoo's four gaps here — progress bar, in-cart upsells, save for later
— are the free-tier features of an 80,000-install free plugin. The progress bar in particular
is cheap to build and highly visible.

---

## F. My Account

| Capability | Kanzoo 1.3.0 | YITH CMAP | SysBasics | ThemeGrill | ThemeHigh |
| --- | --- | --- | --- | --- | --- |
| Restyle the account area | ✅ | ✅ | ✅ | ✅ | ✅ |
| Sidebar / tab navigation choice | ✅ | ✅ | ✅ | 🟡 | ✅ |
| Dashboard summary cards | ✅ | ✅ | ✅ | ❌ | ✅ |
| **Add custom endpoints / tabs** | ❌ | ✅ | ✅ | ❌ | ✅ |
| Custom links, groups, separators, headings | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Role-based section visibility** | ❌ | ✅ | ? | ❌ | ? |
| **Customer spending dashboard / chart** | ❌ | ❌ | ✅ 12-month | ❌ | ❌ |
| Live frontend customizer | 🟡 admin preview | ❌ | ✅ | ❌ | ❌ |
| Avatar upload | ❌ | ? | ✅ webcam + crop | ❌ | ? |
| Social login | ❌ | ? | ✅ Google | ❌ | ? |
| Shipment tracking in the account | 🟡 via tracking page | ❌ | ✅ built in | ❌ | ❌ |
| Endpoint icons | ✅ + filter | ✅ | ✅ | ❌ | ✅ |

**Reading:** Kanzoo's account area is a *skin*; every dedicated competitor is a *builder*.
Custom endpoints are the entry ticket to this category and Kanzoo does not have them.

---

## G. Order tracking

| Capability | Kanzoo 1.3.0 | AfterShip | TrackShip | AST (ZorEm) |
| --- | --- | --- | --- | --- |
| Branded on-site tracking page | ✅ | ✅ | ✅ | ✅ |
| Status timeline UI | ✅ | 🟡 | 🟡 | 🟡 |
| Guest tracking by order number + email | ✅ | ✅ | ✅ | ✅ |
| Carrier network | ❌ none | ✅ 900+ | ✅ 1010+ | ✅ |
| Auto-import of tracking numbers | ❌ | ✅ | ✅ | ✅ |
| Fulfilment-platform integrations | ❌ | ✅ | ✅ ShipStation, Sendcloud, Pirate Ship, Printful… | ✅ |
| Email / SMS shipment notifications | ❌ | ✅ both | ✅ | ✅ |
| Item-level tracking | ❌ | ❌ | ❌ | ✅ |
| **Hooks for a tracking plugin to feed the timeline** | ✅ 2 filters | n/a | n/a | n/a |

**Reading:** Kanzoo is not, and should not become, a competitor here. It owns presentation and
provides the integration points. The gap is that the integration is *theoretical* — documented
filters, no tested integration with any of the three.

---

## H. Platform position and engineering posture

| Property | Kanzoo 1.3.0 | CheckoutWC | FunnelKit | Fluid | CartFlows | Kustom |
| --- | --- | --- | --- | --- | --- | --- |
| Classic shortcode checkout | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **WooCommerce Checkout Block support** | ❌ declared incompatible | ❌ | ❌ | ❌ | ❌ | ✅ 2.16.0+ |
| HPOS declared compatible | ✅ | ? | ? | ? | ? | ? |
| Built on native WooCommerce hooks | ✅ | ? | ? | ✅ | ? | ? |
| Templates overridable from a theme | ✅ | ? | ? | ✅ | ? | ? |
| Public filter/action API, documented | ✅ 40+ | ? | ? | ✅ | ? | ? |
| Open source / public repo | ✅ | 🟡 Lite | ❌ | ✅ GitHub | ❌ | ? |
| **WCAG 2.2 AA claimed** | ✅ presets | ❌ | ❌ | ❌ | ❌ | ❌ |
| Ships an executable test suite | ✅ 254 checks | ? | ? | ? | ? | ? |
| Free tier on WordPress.org | ❌ | ✅ Lite | ✅ Cart | ✅ Lite | ✅ | ? |

**Reading:** two rows decide the next two years. **Block support** is the risk; **accessibility**
is the opportunity. Kanzoo is also the only product in the survey with no free tier, in a
category where the free tiers are strong.

---

## I. Commercial shape

| Product | Entry price | Top price | Sites at entry | Free tier |
| --- | --- | --- | --- | --- |
| **Kanzoo Commerce Pages** | *unpriced* | — | — | ❌ |
| ThemeHigh Multistep | $39/yr | ? | 1 | ✅ |
| Quicker | $49/yr | ? | ? | ? |
| Acowebs Field Editor | $49/yr | ? | 1 | ✅ |
| YITH Checkout Manager | $69.99/yr | ? | 1 | ❌ |
| Barn2 Fast Cart | $79 | ? | 1 | ❌ |
| Flux Checkout *(EOL)* | $99/yr | — | 1 | ❌ |
| FunnelKit | $99.50/yr | $249.50/yr | 1 | ✅ |
| Fluid Checkout PRO | $115/yr | ? | 1 | ✅ |
| Kadence Shop Kit | $119/yr | ? | ? | ❌ |
| CartFlows | $189/yr | $199/yr | ? | ✅ |
| CheckoutWC | $199/yr | $699/yr | 1 | ✅ |
| YITH Customize My Account | €79.99/yr | — | 1 | ❌ |

All figures are third-party reported; see the caveat at the top of
[`PREMIUM-PLUGIN-RESEARCH.md`](PREMIUM-PLUGIN-RESEARCH.md).

---

## Summary scorecard

| Block | Kanzoo's position | One-line verdict |
| --- | --- | --- |
| A. Presentation | **Strong, with a hole** | Best-in-class design system; no multi-step, no distraction-free mode |
| B. Fields | **Weakest block** | Cannot add a field; owns the only real Full Name implementation |
| C. Legal | **Strongest block** | Second to Germanized overall, first on not asking twice |
| D. Conversion | **Deliberately absent** | Correct scope decision; explains the price ceiling |
| E. Cart | **Behind a free plugin** | No progress bar, no in-cart upsells, no save for later |
| F. My Account | **A skin, not a builder** | No custom endpoints — the category's entry ticket |
| G. Tracking | **Right role, untested** | Owns presentation, provides hooks, has proven no integration |
| H. Platform | **One risk, one opening** | Block checkout is the exposure; accessibility is unoccupied |
| I. Commercial | **Undefined** | No price, no free tier, in a category with strong free tiers |
