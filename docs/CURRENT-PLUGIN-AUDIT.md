# Kanzoo Commerce Pages — current plugin audit

**Audit date:** 3 August 2026
**Version audited:** 1.0.1
**Files audited:** 125 tracked source files (133 in the distributed ZIP)
**Method:** static review of every source file, plus two executable harnesses that boot the
plugin against WordPress/WooCommerce stubs and render the real checkout template chain.

> The supplied `kanzoocommercepages (2).zip` did not reach this environment. The audit was
> performed against the v1.0.1 source in this repository, whose distributed ZIP contains
> exactly the 133 files described, and whose file paths match the ones quoted in the brief.
> If your ZIP differs from this repository, say so and this audit must be redone.

## 1. Current capabilities

| Area | State |
| --- | --- |
| Shortcodes | 5 registered: `kanzoo_checkout`, `kanzoo_cart`, `kanzoo_my_account`, `kanzoo_order_tracking`, `kanzoo_mini_cart` |
| Checkout | Split layout, contact / delivery / shipping / billing / payment, sticky summary, coupon widget, thank-you page |
| Cart | Split layout, stepper quantities, AJAX quantity + removal, sticky totals, shipping calculator, cross-sells, empty state |
| My Account | Sidebar or tab navigation, dashboard cards, orders table, login/register, addresses, downloads, view-order |
| Order tracking | WooCommerce-validated lookup, status timeline, shipment-tracking hooks, customer notes |
| Page management | Create/adopt pages, Method A assignment, Method B content replacement, snapshot + restore, regenerate |
| Design system | 126 settings across 6 groups, CSS custom properties, cached generated stylesheet, 3 presets, live preview |
| Admin | 10 screens, setup wizard, tools, system status, export/import |
| Platform | HPOS declared and implemented, blocks incompatibility declared, RTL sheet, 597-string POT |

## 2. Current architecture

Sound, and worth keeping. The plugin never re-implements commerce logic:

```
[kanzoo_checkout] → Template_Loader::activate('checkout')
                  → WC_Shortcode_Checkout::output()      ← real WooCommerce
                  → wc_get_template(...)                 ← filtered to Kanzoo templates
                  → Template_Loader::deactivate('checkout')
```

Template overrides are scoped to an active context, so emails, product pages and other
plugins are untouched. 27 classes, PSR-ish autoloading onto WordPress file names, one
settings option with a typed schema driving sanitising, the admin field renderer and the CSS
generator.

**Verdict: do not rewrite.** The defects below are localised bugs and missing features, not
architectural failures.

## 3. Functional problems

### 3.1 — Billing address selector missing (P0, the reported bug)

**Root cause.** `templates/checkout/section-billing.php` returned early when
`Checkout::delivery_uses_shipping()` was false, and that method returned
`WC()->cart->needs_shipping_address()`, which is:

```php
needs_shipping() && ! wc_ship_to_billing_address_only()
```

Reproduced with `tests/checkout-billing-test.php`. The selector disappeared in **four**
real configurations:

| Configuration | `needs_shipping_address()` | Selector before fix |
| --- | --- | --- |
| Physical cart, WooCommerce defaults | true | shown |
| **Force shipping to customer billing address** | false | **missing** |
| **No enabled shipping method in any zone** | false | **missing** |
| **Shipping disabled store-wide** | false | **missing** |
| Virtual / downloadable only | false | missing (correct) |

The most likely trigger in a live store is *no reachable shipping method* — a zone that does
not match the customer's country makes `wc_get_shipping_method_count( true )` return 0, so
WooCommerce stops collecting a delivery address and the plugin silently collapsed to a single
address section with no explanation.

### 3.2 — `hidden` attribute defeated by `display: grid` (P0)

`.kcp-billing-fields` also carries `.kcp-fields`, which sets `display: grid`. That has higher
specificity than the user-agent `[hidden] { display: none }` rule, so **the billing fieldset
stayed visible even when the markup marked it hidden** and the radio toggle did nothing
visible. Same class of bug applies to any Kanzoo element that combines `hidden` with a
`display` rule.

### 3.3 — Desktop order summary shipped collapsed (P0)

`form-checkout.php` applied the `hidden` attribute whenever `mobile_summary` was `collapsed`
— which is the **default** — on every viewport. The reveal button is `display:none` above the
breakpoint. Net effect with stock settings: **the entire order summary (line items, coupon
field, totals) was invisible on desktop and unreachable.** This alone explains a large part of
"the designs look unfinished".

### 3.4 — Other functional observations

| Issue | Severity | Note |
| --- | --- | --- |
| Billing choice not read from `post_data` during `update_order_review` | High | The selection could be lost on an AJAX refresh |
| No admin control over billing behaviour | High | No way to force a full billing form |
| `Settings::text()` has no entries for the billing radio labels | Medium | Labels were hardcoded, not translatable via settings |
| Coupon widget requires JavaScript | Medium | Documented; cart page remains a fallback |
| Marketing checkbox captured but never delivered | Low | Documented as deliberate |

## 4. Design problems

Beyond 3.3, the default design is under-specified rather than broken:

- Only 3 presets; the brief asks for 6.
- Weak hierarchy in the order summary: line items, totals and the grand total share one
  visual weight.
- Section headings are uniform — no visual rhythm between "Contact" and "Payment".
- Empty states exist but are plain centred cards.
- Radio cards rely on `:has()` for the selected state, with no fallback for older engines.
- Shipping method cards are inside a presentational table, constraining layout.
- No loading/skeleton state while `update_order_review` runs — the summary just blocks.
- My Account dashboard cards are visually flat and identical in weight.

## 5. Security review

No new findings. The 1.0.1 hardening holds: capability + nonce on every mutation, typed
sanitising schema that discards undeclared keys, `@import`/`expression`/`behavior` stripped
from restricted custom CSS, order tracking delegated to WooCommerce's id + email pairing, no
custom SQL, no card data. One note:

- `posted_billing_choice()` (added by this fix) parses `$_POST['post_data']`. It only reads a
  presentation flag, is sanitised, and cannot reach order data — WooCommerce verifies its own
  checkout nonce before any of it is processed into an order.

## 6. Compatibility risks

| Risk | Status |
| --- | --- |
| Cart/Checkout Blocks | Declared incompatible, detected, warned. Honest. |
| Theme template overrides | Detected and listed; `respect_theme_templates` toggle exists |
| Five WooCommerce presentation callbacks swapped | Documented; actions still fire |
| Custom billing fields with no `shipping_` counterpart | Not mirrored — real limitation, documented |
| Shipping extensions rendering into the summary shipping row | Sees a static cost, not a chooser |
| Stale minified assets | **Checked: `.min` files matched their sources at audit time.** The build is reproducible with `npm run build` |

## 7. Accessibility

Good foundations (real radios, fieldset/legend, live region, reduced-motion, 44px targets).
Gaps found:

- Billing radios had no `aria-expanded` / `aria-controls` relationship to the fieldset they
  reveal — **fixed**.
- Focus was not moved into the billing fieldset when revealed — **fixed**.
- `aria-expanded` on the summary toggle could disagree with the visual state on desktop —
  **fixed**.
- Contrast is only guaranteed for shipped presets; no contrast checker in the admin.

## 8. Performance

No regressions found. Assets load only on detected contexts, generated CSS is cached to
uploads with version busting, no jQuery outside the checkout script. Minor observations:

- `Defaults::localized_all()` runs 26 `__()` calls on every `admin_init` via
  `register_setting`'s `default`. Negligible, but avoidable.
- `System_Status::report()` enumerates shipping zones on every System Status render; fine for
  an on-demand screen.

## 9. Broken or incomplete settings

Audited all 126 settings by rendering every group and cross-checking each against its
consumer. **No setting saves without effect** — every declared `css_var` is emitted by the
generator (asserted in `tests/smoke-test.php`), and every toggle is read by a template.

Gaps rather than breakage:

- No billing behaviour control (**added**).
- No billing label controls (**added**).
- `google_font_weights` accepts free text with no validation beyond a character filter.
- `nav_labels` only lists endpoints that exist at render time.

## 10. Missing premium-level features

Relative to the products named in the brief, the significant absences are: checkout field
editor with conditional logic, side cart, multistep checkout, address autocomplete/validation,
order bumps and upsells, express payment placement zones, My Account endpoint builder,
Thank-You page builder, A/B testing, abandonment recovery, and per-page design overrides.
These are catalogued and prioritised in `docs/FEATURE-GAP-ANALYSIS.md` once Phase 2 research
is complete.

## 11. Files responsible for the billing problem

| File | Role |
| --- | --- |
| `includes/checkout/class-checkout.php` | `delivery_uses_shipping()` gate, `billing_is_separate()` |
| `templates/checkout/section-billing.php` | Early `return` that removed the whole section |
| `templates/checkout/section-delivery.php` | Switches to the billing fieldset when no delivery address |
| `public/css/kcp-frontend.css` | `.kcp-fields { display: grid }` defeating `[hidden]` |
| `public/js/kcp-checkout.js` | Toggle wrote `hidden`, which CSS ignored |
| `templates/checkout/form-checkout.php` | Fires `woocommerce_checkout_billing`; also the summary collapse defect |

## 12. Recommended upgrade strategy

1. **Keep the architecture.** Scoped template overrides are the right call.
2. **Fix defects first** — done for 3.1, 3.2, 3.3 in 1.1.0, with executable regression tests.
3. **Make behaviour diagnosable.** Where WooCommerce legitimately collects one address, say so
   in System Status rather than silently rendering less.
4. **Design pass next**, guided by the three defects above being fixed — much of the
   "unfinished" impression came from the invisible desktop summary.
5. **Then features**, in the P0/P1 order set by the research phase, preferring integration
   over duplication for anything needing an external API.
