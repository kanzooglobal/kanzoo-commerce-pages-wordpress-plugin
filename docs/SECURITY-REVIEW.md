# Security review summary

Reviewed against the WordPress Plugin Handbook security guidelines and the WooCommerce
extension requirements. This is a design and code review; it is not a substitute for a
penetration test on a live install.

## Trust boundaries

| Boundary | Control |
| --- | --- |
| Public shortcode rendering | No request input is trusted; all order and cart data comes from WooCommerce APIs for the current session |
| Order tracking lookup | Delegated to `WC_Shortcode_Order_Tracking`, which pairs the order id with the billing email. No order data is rendered before that check passes |
| Frontend AJAX (`kcp_update_quantity`, `kcp_remove_item`, `kcp_cart_fragments`) | `check_ajax_referer( 'kcp_frontend', 'nonce' )`, then the cart item key is verified to exist in the *current session's* cart before anything is mutated |
| Admin screens | `current_user_can( 'manage_woocommerce' )` on every render and every action |
| Admin actions (`admin-post.php`) | Capability check plus `check_admin_referer()` with a per-action nonce |
| Settings save | WordPress Settings API with `option_page_capability_*` raised to `manage_woocommerce`, plus a typed sanitise callback |
| Preview endpoint | `manage_woocommerce` + nonce, sample data only, `X-Robots-Tag: noindex`, no order can be placed |
| Preview `postMessage` bridge | Origin checked against `window.location.origin`; property names must match `^--kcp-[a-z0-9-]+$` and values a restrictive character class |

## Input handling

* Every settings value passes through `Sanitizer::field()` with a declared type. Values not
  declared in the schema are **dropped**, which is what makes settings import safe.
* Numeric settings are clamped to the schema's min/max, so a hostile value cannot produce a
  broken or enormous layout.
* Colours go through `sanitize_hex_color()` and fall back to the default when invalid.
* Attachment fields store an id only, and the id is verified to be an actual attachment.
* URLs use `esc_url_raw()` on save and `esc_url()` on output.
* Shortcode attributes are validated against allow lists (`enum`) or a tri-state yes/no
  parser; free text attributes go through `sanitize_text_field()`. An unknown value falls back
  to the stored setting rather than being used.
* `wp_unslash()` is applied before sanitising every superglobal read.
* The few direct `$_POST` reads in the checkout flow are documented in place and happen after
  WooCommerce has verified its own checkout nonce.

## Output handling

* All output is escaped at the point of echo: `esc_html`, `esc_attr`, `esc_url`,
  `esc_textarea`, `wp_kses_post`.
* The handful of unescaped echoes are WooCommerce core filter output (`woocommerce_order_button_html`,
  `woocommerce_cart_item_remove_link`, `woocommerce_cart_item_subtotal`) or static inline SVG
  from `kcp_icon()`. Each carries an inline `phpcs:ignore` with a justification.
* `kcp_icon()` only emits from a fixed internal path table — the `$name` argument selects a
  key, it is never interpolated into the SVG.

## Custom CSS

Stored CSS is the classic stored-XSS risk in a design plugin, so it is handled in two tiers:

* Users **with** `unfiltered_html` store CSS verbatim, minus any `</style` sequence so the
  value can never break out of the style element.
* Users **without** it get tags stripped, comments removed, and `javascript:`, `vbscript:`,
  `data:`, `expression(`, `behavior:`, `binding:` and `@import` neutralised, plus `<`, `>` and
  backslashes removed.
* In the preview frame the value is written with `textContent`, which never parses markup.

## Data exposure

* No card data, payment token or gateway credential is read, stored or logged anywhere.
* The System Status report is built from a fixed list of fields — versions, page ids, feature
  flags, gateway ids and titles. No API keys, secrets, passwords, customer records or order
  contents are included.
* Order addresses on the tracking and order-details templates follow WooCommerce's own rule:
  they are only shown to a logged in customer who owns the order, and the shop owner can hide
  them entirely on the tracking page.
* Errors are never surfaced raw to customers. Gateway failures and AJAX failures produce
  friendly messages; debug detail goes to the WooCommerce logger only under `WP_DEBUG`.

## File handling

* No arbitrary file uploads. Images are selected through the WordPress media library and only
  the attachment id is stored.
* Settings import accepts one file, requires `is_uploaded_file()`, caps the size at 500 KB,
  requires a `.json` extension via `wp_check_filetype()`, reads it through `WP_Filesystem` and
  then validates the decoded structure against the schema.
* Generated CSS is written through `WP_Filesystem` to a dedicated uploads subdirectory with an
  `index.html` guard; file names are `sanitize_file_name()`d.
* `Template_Loader::locate()` strips `..` and null bytes before resolving a template path.

## Database

* No custom tables, no custom SQL, no `$wpdb` usage anywhere in the plugin.
* Orders are read exclusively through `wc_get_order()` / `wc_get_orders()`, which is what makes
  the HPOS claim true rather than aspirational.
* The one `get_posts()` meta query uses WordPress's own prepared query builder.

## WooCommerce session and nonce integrity

* The checkout form keeps `woocommerce-process-checkout-nonce` exactly where WooCommerce puts
  it, and the plugin never handles order submission itself.
* The coupon widget posts to WooCommerce's own `apply_coupon` / `remove_coupon` WC-AJAX
  endpoints with `wp_create_nonce( 'apply-coupon' )` / `'remove-coupon'`.
* Cart and shipping calculator forms keep their WooCommerce nonces.

## Residual risks

1. **Custom CSS by an `unfiltered_html` user** is trusted by design, consistent with how
   WordPress treats that capability. On a multisite install only super admins hold it.
2. **Third-party gateway markup** is rendered inside the payment box as WooCommerce provides
   it. A gateway that emits unsafe HTML is a risk in stock WooCommerce too.
3. **`manage_woocommerce` is a powerful capability.** Anyone holding it can repoint the shop's
   page assignments. That is the intended audience, but worth knowing when granting the role.
