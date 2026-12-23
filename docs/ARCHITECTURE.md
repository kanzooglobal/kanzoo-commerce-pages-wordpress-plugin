# Kanzoo Commerce Pages — Architecture

## 1. Guiding principle: wrap WooCommerce, never replace it

The plugin does **not** re-implement cart, checkout, account or tracking logic. Every
shortcode boots the corresponding **WooCommerce shortcode controller**
(`WC_Shortcode_Checkout`, `WC_Shortcode_Cart`, `WC_Shortcode_My_Account`,
`WC_Shortcode_Order_Tracking`) and then swaps only the **presentation templates** that
those controllers load.

```
[kanzoo_checkout]
      │
      ├─ Template_Loader::activate( 'checkout' )   ← registers wc_get_template filter
      │
      ├─ WC_Shortcode_Checkout::output()           ← real WooCommerce logic
      │     ├─ endpoint routing (order-pay / order-received / checkout)
      │     ├─ WC()->checkout() singleton, session, nonces, validation
      │     └─ wc_get_template( 'checkout/form-checkout.php' )
      │              │
      │              └─ filtered → templates/checkout/form-checkout.php  (dispatcher)
      │                     └─ checkout/layout-modern.php  or  layout-classic.php
      │
      └─ Template_Loader::deactivate( 'checkout' )
```

Consequences:

* Order creation, payment gateways, shipping packages, coupons, taxes, fees, sessions,
  nonces and HPOS all run through unmodified WooCommerce code paths.
* Every `woocommerce_*` action/filter that third-party extensions rely on is still fired,
  because our templates call the same hook sequence the stock templates do.
* Nothing is written to WooCommerce core, WordPress core, the theme, or other plugins.

### Scoped template overrides

`Template_Loader` hooks `wc_get_template` and `wc_get_template_part`. The map is only
consulted while a context is active (a shortcode is rendering, or an AJAX request for a
context we own). Outside that window WooCommerce resolves templates normally — so emails,
product pages and other plugins are untouched.

AJAX is handled by re-activating the context for the requests WooCommerce fires from our
pages: `update_order_review`, `checkout`, `apply_coupon`, `remove_coupon`,
`get_refreshed_fragments`, `add_to_cart` (fragments) and our own `kcp_*` actions. The flag
is stored in the WooCommerce session (`kcp_active_contexts`) when a page renders, so an
AJAX request originating from a Kanzoo page is recognised without inspecting the referer
alone.

The checkout form also carries a hidden field, `kcp_checkout`. WooCommerce sends the whole form with
`update_order_review` and `checkout`, so a request from WooCommerce's own checkout on another page is
left alone, even when the customer has both open. The value of the field says which options of the
`[kanzoo_checkout]` shortcode apply (kept in the session as `kcp_shortcode_options`), because those
requests print parts of the checkout again without knowing the page. The field gives no rights: it
only chooses which templates answer.

A `respect_theme_templates` setting lets a theme's own override win instead of ours; the
System Status screen lists any detected overrides either way.

## 2. File tree

```
kanzoo-commerce-pages/
├── kanzoo-commerce-pages.php        bootstrap, HPOS/blocks declarations, constants
├── uninstall.php                    optional data removal (opt-in)
├── readme.txt / README.md / LICENSE
├── composer.json / package.json / phpcs.xml.dist / phpstan.neon.dist
├── languages/kanzoo-commerce-pages.pot
├── includes/
│   ├── class-autoloader.php         PSR-ish → WP file naming
│   ├── functions.php                kcp_* helpers (icons, settings accessor, templates)
│   ├── class-plugin.php             container + wiring
│   ├── class-requirements.php       PHP/WP/WC gate
│   ├── class-activator.php          pages, defaults, rewrite flush, wizard redirect
│   ├── class-deactivator.php        restore original pages, flush
│   ├── class-defaults.php           full settings schema + defaults
│   ├── class-sanitizer.php          type-aware sanitising/validation
│   ├── class-settings.php           get/set/reset/export/import, cache busting
│   ├── class-page-manager.php       create/assign/restore/regenerate WC pages
│   ├── class-template-loader.php    scoped wc_get_template overrides + kcp_get_template
│   ├── class-assets.php             conditional enqueue, min/source resolution
│   ├── class-css-generator.php      CSS custom properties → cached file
│   ├── class-shortcodes.php         5 shortcodes, attribute validation, guards
│   ├── class-ajax.php               kcp_* AJAX (cart qty/remove, mini cart, tracking)
│   ├── class-compatibility.php      block detection, HPOS, theme wrappers, notices
│   ├── class-system-status.php      report builder
│   ├── class-preview.php            preview views, sample frame, drafts endpoint
│   ├── preview/                     the real page as a preview: signed request, in-memory session,
│   │                                read-only database, sample cart and order, unsaved settings
│   ├── class-legal.php              policy resolution + the single checkout consent
│   ├── checkout/class-checkout.php  checkout controller + field/layout filters
│   ├── checkout/class-name-mode.php single full name field ⇄ WooCommerce name pair
│   ├── checkout/class-marketing.php marketing consent capture (no external service)
│   ├── cart/class-cart.php          cart controller
│   ├── account/class-account.php    account controller + endpoint helpers
│   └── tracking/class-tracking.php  tracking controller + timeline builder
├── admin/
│   ├── class-admin.php              menu, screens, notices, asset loading
│   ├── class-settings-layout.php    which setting is on which screen, when it counts, remarks
│   ├── class-settings-page.php      draws the sections and fields
│   ├── class-wizard.php             activation setup wizard
│   ├── class-presets.php            6 design presets
│   ├── class-tools.php              restore/regenerate/export/import/reset/undo/clear cache
│   ├── views/*.php                  screen markup
│   ├── css/kcp-admin.css  js/kcp-admin.js
├── public/
│   ├── class-public.php             body classes, wrappers, theme-style neutraliser
│   ├── css/kcp-frontend.css (+ .min, + -rtl)
│   ├── css/kcp-responsive.css       narrow layouts; copied into the generated CSS
│   └── js/kcp-checkout.js kcp-cart.js kcp-account.js kcp-tracking.js (+ .min)
├── templates/                       our overrides + wrappers
└── assets/icons                     inline SVG helpers
```

## 3. Settings structure

One option, `kcp_settings`, grouped so partial saves and section resets are cheap:

```php
[
  'design'   => [ colors, typography, radii, spacing, custom_css, isolation … ],
  'checkout' => [ layout, widths, toggles, copy, background … ],
  'cart'     => [ layout, qty style, toggles, copy … ],
  'account'  => [ nav style, cards, greeting, labels … ],
  'tracking' => [ copy, timeline, toggles … ],
  'advanced' => [ css_mode, respect_theme_templates, remove_data_on_uninstall … ],
]
```

### Where a setting is shown

`Defaults::schema()` says what a setting is: type, default, range, label, help. Where it is shown is a
second question, answered by `Admin\Settings_Layout::screens()`: screens → sections → keys. The two are
kept apart on purpose. A setting never moves in storage, so shortcodes, presets, exports and older versions
keep finding it; the payment logos, for example, are stored in `legal` and shown on the Checkout screen.

`Settings_Layout::conditions()` says when a setting counts, as alternatives of `group.key => value`. The
server marks fields that do not count and prints the reason under them; the admin script applies the same
rule while the form is edited and folds them away. Rules that keep this safe:

* A folded field stays in the form and is never `disabled`, so its value is sent as it is.
* `Sanitizer::tree()` keeps the stored value of everything that is not in the request. A box that is not
  ticked therefore needs the hidden `0` in front of it. A form may hold any part of the settings.
* The form is drawn from `Settings::stored()`, not from `Settings::all()`: values that a filter changes at
  run time must not be written into the database by saving.
* When a filter can decide the layout, the billing mode or the consent, nothing is folded
  (`Settings_Layout::can_fold()`), because the form cannot know the outcome.

`tests/settings-test.php` checks that every setting is on exactly one screen, that every rule can be true,
and that saving an untouched screen changes nothing. To add a setting: add it to the schema, put its key in
a section, run `php tools/settings-doc.php`.

A setting with `'retired' => true` has no effect and is not shown. It stays in the schema so that its value
survives saving, export and a return to an older version.

`Settings::back_up()` keeps one copy of all settings before a reset, a preset, an import or a wizard run;
`Settings::undo()` swaps it with the present ones.

Separate options keep functional state away from design state so presets can never clobber
it:

| Option | Purpose |
| --- | --- |
| `kcp_pages` | Kanzoo page IDs per context |
| `kcp_original_pages` | WooCommerce page IDs captured before replacement |
| `kcp_page_mode` | `assign` (Method A) or `content` (Method B) |
| `kcp_version`, `kcp_db_version` | upgrade routines |
| `kcp_css_version` | cache-buster for generated CSS |
| `kcp_left_pages` | the pages in use when the plugin was switched off, and those that took their place |
| `kcp_content_paused` | `yes` after going back in Method B |
| `kcp_settings_backup` | the settings before the last large change, for Undo |
| `kcp_wizard_complete`, `kcp_activation_redirect` | wizard state |

## 4. Page replacement strategy

**Method A (default, recommended).** Plugin pages hold the shortcodes; their IDs are written
to `woocommerce_cart_page_id`, `woocommerce_checkout_page_id`, `woocommerce_myaccount_page_id`
and `woocommerce_terms_page_id`-style options via `update_option`. Originals are snapshotted
into `kcp_original_pages` first, and restored on deactivate or via **Go back to the earlier pages**.
Pages are never deleted. When the owner chooses an existing page, the shortcode takes the place of
WooCommerce's own block or shortcode on it. A page that a page builder made is not changed; the screen says
what to put there.

What the page held before is kept in its post meta `_kcp_before` (content before, content after, and the
part that was replaced), because revisions can be switched off. Going back and deactivating put it back: the
whole content when the page is still what the plugin wrote, only the replaced part when somebody edited it
since. Uninstalling leaves `_kcp_before` alone, as it may be the only copy.

Shortcodes are exchanged only where they stand as text (`wp_html_split()`), never in or across a tag. The
filter of WordPress for users without `unfiltered_html` is off while a page is written, because it would take
maps and scripts of others off the page; so the exchange itself must not be able to make a new tag.

`Page_Manager::leave_shop()` runs on deactivation. It goes back to the earlier pages, puts WooCommerce's
shortcode in Kanzoo pages that stay in use (`_kcp_lent`), and notes in `kcp_left_pages` what it did.
`return_to_shop()` undoes that on activation, except where a page was edited or another one was chosen.
WordPress loads a plugin for its activation after `init`, so nothing in there may depend on registered
shortcodes: look for ours with `Assets::holds_shortcode()`, not with `has_shortcode()`.

`kcp_original_pages` is noted again right before each switch. Its key `_without` holds the last page per
context that had, or gets back, WooCommerce's version. `Page_Manager::earlier_page()` is the one place that
decides where going back leads: the noted page, else the one in `_without`, else the page before this one. A
page that the owner chose in WooCommerce, without Kanzoo on it, stays. Pages that are not published, and page builder pages without the shortcode, never become a WooCommerce
page, and a page is written only for somebody who may edit it.

**Method B (content replacement).** The existing WooCommerce page keeps its ID; a
`the_content` filter — scoped to `is_page( $id ) && in_the_loop() && is_main_query()` — swaps
the rendered body for the Kanzoo output. Never global, never on other pages.

Endpoint safety: because we delegate to `WC_Shortcode_Checkout::output()`, `order-pay`,
`order-received`, `add-payment-method` and every My Account endpoint keep working. Rewrite
rules are flushed only on activation, deactivation and page-assignment changes.

## 5. Checkout AJAX strategy

We keep WooCommerce's `checkout.js` (`wc-checkout`) as the transport — it owns
`update_order_review`, form submission, gateway hooks and nonce handling. `kcp-checkout.js`
only layers UI behaviour on top and listens to the standard events:

`update_checkout` · `updated_checkout` · `checkout_error` · `applied_coupon`
· `payment_method_selected` · `updated_shipping_method`

It re-binds radio cards, re-applies collapsed/expanded summary state, moves focus to the
first invalid field, announces changes in an ARIA live region and blocks double submits.
No custom order endpoint exists; the form posts exactly where WooCommerce expects.

## 6. Generated CSS

`CSS_Generator` renders design settings into `:root`-scoped custom properties under the
`.kcp-page` wrapper, writes them to
`wp-content/uploads/kanzoo-commerce-pages/kcp-design-{version}.css`, and enqueues that file.
If the directory is not writable it falls back to `wp_add_inline_style`. The version bumps on
every settings save, which invalidates browser and page caches. Custom CSS is only stored raw
for users with `unfiltered_html`; otherwise it goes through a restrictive CSS sanitiser.

### Layout: containers and specificity

`kcp_open_wrapper()` prints `.kcp-page` with a `.kcp-fit` inside it. `.kcp-fit` is a size container, so
the rules in `kcp-responsive.css` are written as `@container`. A container query cannot read a custom
property, so the generator writes the breakpoint setting into them and adds a second copy as `@media`
for browsers without support. `@supports (container-type: inline-size) and (writing-mode:
sideways-lr)` is the test for support: the second half leaves out versions in which a container
positions `position: fixed` content, which would trap the windows of payment gateways.

Plugin rules carry `:not(#kcp):not(#k)`, which matches everything and adds the weight of two ids. They
beat theme rules without `!important`. Resets and defaults are wrapped in `:where()` and weigh no more
than those two ids. The generator raises Custom CSS from the settings by the same two ids, so a shop's
rule for one class still wins where it won in 1.3.5. Put `:where()` around a selector before giving it
a property the plugin did not set before, or that CSS stops working.

## 7. Security plan

* All screens: `current_user_can( 'manage_woocommerce' )` + nonces on every mutation.
* Settings run through `Sanitizer` with a per-field type map; imports are validated against the
  same schema and unknown keys are dropped.
* Output escaped at the point of echo (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`).
* Order tracking uses `WC_Shortcode_Order_Tracking` so the order id + billing email pairing is
  validated by WooCommerce; no order data is rendered before that check passes.
* Previews require `manage_woocommerce` + a signed nonce. The sample frame renders sample data only.
  The real page is built with an in-memory session and a read-only database, and is inert in the
  browser, so no order, cart or customer can change.
* Media is chosen through the WordPress media library (attachment IDs only) — no uploads.
* AJAX endpoints check nonce + context and return `wp_send_json_error` with generic messages.

## 8. Compatibility risks (and mitigations)

| Risk | Mitigation |
| --- | --- |
| Cart/Checkout **Blocks** on the assigned pages | Detected via `has_block()`; admin warned before replacement; incompatibility declared to WooCommerce |
| Theme template overrides of the same templates | Detected and listed in System Status; `respect_theme_templates` toggle |
| Gateways that print raw markup | Rendered inside `.kcp-gateway-fields`, styles are additive only |
| Aggressive theme CSS | Namespaced `kcp-` selectors, optional Maximum Style Isolation, optional theme-checkout-style dequeue |
| WooCommerce template version drift | Recorded per template; System Status warns when the shipped version is behind |

## 9. Implementation phases

1. Foundation — bootstrap, requirements, settings, pages, assets, template loader, shortcodes
2. Checkout (functional first, then visual)
3. Cart
4. My Account
5. Order Tracking
6. Customisation system — settings screens, presets, generated CSS, preview
7. QA, docs, packaging

## 10. Checkout layouts

`templates/checkout/form-checkout.php` is a dispatcher, not markup. It fires
`woocommerce_before_checkout_form`, applies the registration guard, then includes
`checkout/layout-modern.php` or `checkout/layout-classic.php` depending on
`Checkout::layout_mode()`, and finally fires `woocommerce_after_checkout_form`. Both layouts
fire `woocommerce_checkout_billing` and `woocommerce_checkout_shipping` exactly once, so a
third-party callback on either runs in both, and either file can be overridden from a theme.

The two layouts model addresses differently, and the controller reflects that rather than
papering over it:

| | Modern | Classic |
| --- | --- | --- |
| Primary address | Delivery (shipping fieldset) | Billing |
| Second address | Billing, behind the Kanzoo selector | Shipping, behind WooCommerce's own `ship_to_different_address` checkbox |
| `Billing address` setting | Applies | Ignored — `billing_entered_directly()` is true |
| Billing mirroring | Yes, unless a separate billing address is chosen | Never; the customer typed it |

The `wc_default` billing mode is a third case: Kanzoo does not swap
`WC_Checkout::checkout_form_billing` / `checkout_form_shipping` at all, so WooCommerce renders
both address forms itself and the two actions fire in WooCommerce's own order.

## 11. Name mode

`Checkout\Name_Mode` changes the *form*, never the data model.

```
woocommerce_checkout_fields   (30)  remove first/last, insert one full_name field
                                    at the priority the first name field held
WC_Checkout::get_posted_data()      ← WooCommerce has already verified the nonce
woocommerce_checkout_posted_data (30)  split the full name back into
                                       billing_first_name / billing_last_name
… validation, customer object, order creation, gateways: all see a normal name pair
woocommerce_checkout_create_order   store the verbatim input in namespaced order meta
```

The split is deliberately simple — last token is the surname — and deliberately lossy-aware:
the original string is kept because no split rule is right for every locale.
`kcp_full_name_parts` is the extension point.

## 12. Legal and consent

`Legal` resolves at most three policies, each of which must point at a **published** page or is
dropped. It renders one area, `templates/checkout/section-legal.php`, inside the payment box
above the place order button.

There is at most one consent control:

* WooCommerce's terms checkbox is enabled → `Legal::consent_required()` returns false, Kanzoo
  renders nothing, and WooCommerce validates.
* Otherwise, if the shop turned consent on → Kanzoo renders its checkbox and validates on
  `woocommerce_checkout_process`, so the order is never created without it and no JavaScript is
  involved.

While the Kanzoo message is showing, `woocommerce_get_privacy_policy_text` is filtered to empty
for the `checkout` context only, so WooCommerce's own paragraph does not print alongside it.
Everywhere else WooCommerce's text is untouched.
