# Accessibility review summary

Target: WCAG 2.2 level AA. This is a design and code review — it has not yet been validated
with a screen reader on a live install, which is listed as a required manual test in
`TESTING.md`.

## What is implemented

### Structure and semantics

* Each interface uses real landmarks and headings: `<section aria-labelledby>` for every
  checkout section, `<nav aria-label>` for the breadcrumb and account navigation, `<table>`
  with `<caption class="screen-reader-text">` and `scope` attributes for order data.
* Heading order is linear: one `h1` per page, `h2` per section, `h3` for sub-blocks.
* Decorative icons are inline SVG with `aria-hidden="true"` and `focusable="false"`.
* The quantity badge on a thumbnail is `aria-hidden` because the quantity is also present as
  text — it is never the only source of that information.

### Forms

* Every input has an associated `<label for>`. WooCommerce's own field renderer produces the
  association; the Kanzoo layout only moves the label visually.
* Required fields keep WooCommerce's `required` attribute and its visible marker; the marker
  asterisk is `aria-hidden` and the required state is conveyed by the attribute.
* Invalid fields get `aria-invalid="true"`, and after a failed submission focus moves to the
  first invalid field (`preventScroll` plus a smooth `scrollIntoView`, so reduced-motion users
  are not thrown around).
* The WooCommerce notice group receives `role="alert"` and `tabindex="-1"` so errors are
  announced even when no single field is at fault.
* Labels sit inside the field box in a fixed raised position rather than as placeholders, so
  the label never disappears when the field has content.

### Selection controls

* Shipping methods, payment gateways and the billing choice are **real `<input type="radio">`
  elements** inside a `<fieldset>` with a `<legend>`. The card is the `<label>`. Nothing is
  faked with `div`s and click handlers.
* Selected state is conveyed three ways: the native checked state, a background change **and**
  a 2px inset border — never colour alone.
* `:focus-visible` gives a 2px accent outline with 2px offset on every interactive element,
  and the radio cards forward focus styling from the input to the card.

### Dynamic regions

* A single polite `aria-live` region (`#kcp-live-region`) announces: totals updated, item
  removed, coupon result, processing, and "please review the highlighted fields".
* After a product is taken out of the cart, also the last one, WooCommerce's message with *Undo* stays on the page and
  gets the focus. The result of a tracking search gets it as well.
* Collapsible regions use `aria-expanded` + `aria-controls` on a real `<button>`, with the
  target toggled by the `hidden` attribute: the mobile order summary, the inline sign-in
  panel, the account navigation dropdown and the shipping calculator.
* The login/register tabs implement the ARIA tabs pattern: `role="tablist"`, `role="tab"`,
  `aria-selected`, roving `tabindex`, and Left/Right arrow key navigation. After a mistake while registering, that
  tab is in front. Without JavaScript both forms are shown.

### Motion, targets, contrast

* `@media (prefers-reduced-motion: reduce)` reduces every animation and transition to
  effectively zero, including the button spinner and the summary chevron.
* Interactive targets are at least 44×44 CSS pixels below 600px (buttons, quantity steppers,
  remove buttons, navigation links), meeting WCAG 2.2 SC 2.5.8 Target Size (Minimum).
* Default palette contrast on white: text `#1f2328` 15.3:1, muted `#6b7280` 4.83:1, accent
  `#1773b0` 4.66:1, button `#ffffff` on `#1773b0` 4.66:1 — all pass 4.5:1 for normal text.
  **Changing colours in the admin can break this** — verify your own palette.
* Nothing relies on colour alone: status badges carry text, the badge dot is supplementary,
  error fields get text and `aria-invalid`, selected cards get a border.

### Keyboard and no-JavaScript

* Every control is reachable and operable by keyboard; there are no click-only handlers on
  non-interactive elements.
* DOM order matches visual order, with one exception: on a narrow page the order summary is shown
  above the form with CSS `order` while it follows the form in the document. It is a complementary
  block, and the sections to fill in stay in reading order. "Always visible at the bottom" removes
  the exception.
* On touch screens fields use at least 16px text, so that a phone does not zoom into the page, and
  links, checkboxes and small buttons react on an area larger than they look.
* The button that shows a password is a real `<button>`, and its name says what it does next: show or hide.
* The discount code being typed, and the focus, survive a refresh of the totals.
* Without JavaScript the checkout still works: WooCommerce's native submit path is intact, the
  billing mirror runs server side, and the mobile summary renders expanded because the
  `hidden` attribute is only applied where the script can undo it.

## Known gaps

1. Not yet validated with NVDA, JAWS or VoiceOver on a real install.
2. Contrast is only guaranteed for the shipped presets. The admin can configure a failing
   palette; a contrast checker in the design screen is a candidate for a future release.
3. Third-party gateway markup is rendered as the gateway provides it and may not meet AA.
4. Select2 (WooCommerce's country/state enhancer) is styled but its accessibility is
   WooCommerce's, not this plugin's.
