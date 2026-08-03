# Compatibility notes

## What is genuinely supported

| Area | Status |
| --- | --- |
| Classic WooCommerce checkout, cart, account, tracking | Supported — this is what the plugin renders |
| High-Performance Order Storage (custom order tables) | Declared and implemented: orders are only ever touched through `wc_get_order()`, `wc_get_orders()` and CRUD objects. No direct post table queries anywhere |
| Payment gateways | Rendered from the gateway objects; no gateway id is hardcoded. Redirect, hosted field and offline gateways all work because the payment box keeps WooCommerce's markup, classes, nonce and submit button |
| Shipping methods and zones | Rendered from `wc_cart_totals_shipping_html()`, keeping the `cart/cart-shipping.php` contract and the `woocommerce_after_shipping_rate` action |
| Coupons, taxes, fees | Handled entirely by WooCommerce; the templates only display the results |
| Third-party checkout fields | `woocommerce_checkout_fields` and every before/after form action are fired in the stock order |
| Custom My Account endpoints | Navigation is built from `wc_get_account_menu_items()`, content from `woocommerce_account_content` |
| Product variations, virtual, downloadable, backorders, sold individually | Supported |
| Multicurrency plugins using standard WooCommerce APIs | Supported (prices are always rendered through WooCommerce formatters) |
| WordPress multisite | Works per site; the uninstall routine iterates sites |
| RTL | Supported (logical CSS properties plus an RTL sheet) |

## What is not supported

**WooCommerce Cart and Checkout Blocks.** The plugin declares itself *incompatible* with the
`cart_checkout_blocks` feature. It renders the classic interfaces and ships no block variants.
This is a deliberate, declared limitation rather than a silent one:

* Block based pages are detected with `has_block()`.
* The wizard, the Pages screen and the System Status screen all warn before and after you
  replace one.
* The original page is never deleted, so switching back is one click.

**WooCommerce Subscriptions and similar extensions** work to the extent that they use the
standard checkout hooks and templates. They are not separately tested here — see
`KNOWN-LIMITATIONS.md`.

## How the plugin integrates

Each shortcode activates a template override scope, calls the matching WooCommerce shortcode
controller and deactivates the scope again:

```
[kanzoo_checkout] → Template_Loader::activate('checkout')
                  → WC_Shortcode_Checkout::output()
                  → wc_get_template('checkout/form-checkout.php') → Kanzoo template
                  → Template_Loader::deactivate('checkout')
```

Outside that scope `wc_get_template()` resolves normally, so emails, product pages and other
plugins are never affected. AJAX requests originating from a Kanzoo page are recognised
through a WooCommerce session flag.

### Templates overridden

`checkout/form-checkout.php`, `checkout/review-order.php`, `checkout/payment.php`,
`checkout/payment-method.php`, `checkout/form-coupon.php`, `checkout/cart-errors.php`,
`checkout/thankyou.php`, `cart/cart.php`, `cart/cart-empty.php`, `cart/cart-totals.php`,
`cart/cart-shipping.php`, `cart/shipping-calculator.php`, `cart/cross-sells.php`,
`cart/mini-cart.php`, `cart/proceed-to-checkout-button.php`, `myaccount/my-account.php`,
`myaccount/navigation.php`, `myaccount/dashboard.php`, `myaccount/orders.php`,
`myaccount/form-login.php`, `myaccount/my-address.php`, `myaccount/downloads.php`,
`myaccount/view-order.php`, `order/form-tracking.php`, `order/tracking.php`,
`order/order-details.php`, `order/order-details-item.php`.

The WooCommerce version each override was written against is recorded in
`Template_Loader::template_versions()`. System Status compares those against the installed
WooCommerce templates and warns when WooCommerce ships a newer one.

### WooCommerce callbacks that are swapped

To achieve the split layout, four stock presentation callbacks are detached **only while the
Kanzoo checkout renders**, and re-attached immediately afterwards. The actions themselves keep
firing, so third-party callbacks are untouched:

| Detached | Replaced by | Why |
| --- | --- | --- |
| `woocommerce_checkout_login_form` on `woocommerce_before_checkout_form` | Inline sign-in panel in the contact section | The reference layout puts sign-in beside the email field, not above the form |
| `woocommerce_checkout_coupon_form` on `woocommerce_before_checkout_form` | Discount widget inside the order summary | A `<form>` cannot be nested inside the checkout form, so the widget posts to WooCommerce's own `apply_coupon` / `remove_coupon` AJAX endpoints instead |
| `WC_Checkout::checkout_form_billing` on `woocommerce_checkout_billing` | `Checkout::render_billing_section()` | Billing becomes a "same as delivery" choice |
| `WC_Checkout::checkout_form_shipping` on `woocommerce_checkout_shipping` | `Checkout::render_delivery_section()` | The delivery address moves above the shipping methods |
| `woocommerce_checkout_payment` on `woocommerce_checkout_order_review` | Called directly in the left column | Payment belongs in the left column, the summary on the right |

### Address model

The delivery section always collects the **shipping** fieldset when the cart needs shipping,
with `ship_to_different_address` forced on. Billing then defaults to "same as delivery":

* With JavaScript, the (hidden) billing inputs are mirrored from the delivery fields so
  WooCommerce AJAX and validation see a complete billing address.
* Without JavaScript, a `woocommerce_checkout_posted_data` filter performs the same mirroring
  server side, before validation runs.

Choosing "Use a different billing address" reveals the real billing fieldset and stops the
mirroring. When the cart needs no shipping, the delivery section collects the billing fieldset
directly and the billing section renders nothing extra.

## Themes

* All CSS is namespaced under `.kcp-page` / `kcp-` classes. No element outside the plugin
  wrappers is styled, and no global reset is applied.
* Generic class names (`.container`, `.button`, `.card`, `.row`, `.column`) are never used.
* *Maximum style isolation* is available for themes that fight the design.
* *Disable theme checkout styles* dequeues theme checkout stylesheets, on Kanzoo pages only.
* Body classes `kcp-active`, `kcp-has-{context}` are added for your own targeting.

## Page builders

Gutenberg (Shortcode block) and Elementor (Shortcode widget) both work. If a builder renders
shortcodes in a way the asset detector cannot see, enable **Tools → Advanced → Load frontend
assets on every page**, or filter `kcp_request_contexts`.
