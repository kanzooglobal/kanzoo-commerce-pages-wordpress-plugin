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
| WordPress multisite | Works per site. Switching on, switching off and deleting for the whole network reaches every site |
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

To achieve the split layout, five stock presentation callbacks are detached **only while the
Kanzoo checkout renders**, and re-attached immediately afterwards. Since 1.5.1 they are found wherever a theme has
moved them, and put back in that place. The actions themselves keep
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


## Payment gateways

**Kanzoo names no gateway, and has no per-gateway code.** There is no allow list, no
integration, and no gateway id anywhere in the source — you can verify that with a grep.

The payment section is rendered by WooCommerce itself. `templates/checkout/payment.php`
overrides WooCommerce's own template and keeps every hook and class name the platform and its
gateways depend on:

* the `#payment` container and its `woocommerce-checkout-payment` class, which is the exact
  selector WooCommerce replaces on every `update_order_review` AJAX refresh;
* the `.wc_payment_methods.payment_methods.methods` list, and one `<li class="wc_payment_method payment_method_{id}">` per gateway, produced by looping `$available_gateways` — whatever WooCommerce puts in it;
* each gateway's own `payment_box`, so gateways that render card fields, iframes or hosted
  fields get the DOM they expect;
* `#place_order` with its `name="woocommerce_checkout_place_order"` and value, passed through
  the `woocommerce_order_button_html` filter so a gateway can replace the button entirely;
* the `woocommerce-process-checkout-nonce` field, unmodified;
* `woocommerce_review_order_before_submit` and `woocommerce_review_order_after_submit`, where
  express checkout buttons and gateway notices are normally injected.

So Stripe, PayPal, SSLCommerz, bKash, Razorpay, Mollie, Klarna, Square, offline methods and
anything else that is a normal `WC_Payment_Gateway` all render through their own code. If a
gateway works on the stock WooCommerce checkout, the same markup is what it gets here.

Two honest caveats:

1. **No gateway has been exercised against a live payment.** See `KNOWN-LIMITATIONS.md`. The
   markup contract is preserved deliberately and is covered by tests; an actual transaction is
   not something this project has been able to run. For 1.5.1 the real plugins of SSLCommerz, Stripe and PayPal
   ran on these pages with stand-ins for the providers' servers.
2. **Gateways that only support the Checkout *block* will not appear**, because Kanzoo renders
   the classic checkout. That is a platform-level limitation, not a Kanzoo one — the same
   gateway is missing from any classic checkout.

### SSLCommerz: what customers see after a failed or cancelled payment

Found with version 6.3.1 of its plugin, and the same with WooCommerce's own checkout. In its settings, choose the
**checkout page** as *Fail / Cancel Page*: customers then come back to their filled-in form. SSLCommerz sends them
back with a form from its own website, and browsers leave out the shop's cookies there after two minutes. The cart
then looks empty for a moment; since 1.5.1 a Kanzoo page asks again by itself and shows the products.

## Page builders

Kanzoo detects its shortcodes in `post_content` and, since 1.3.3, in the layout data that page
builders store in post meta instead:

| Builder | Meta key |
| --- | --- |
| Elementor | `_elementor_data` |
| Beaver Builder | `_fl_builder_data` |
| Oxygen | `ct_builder_shortcodes` |
| Bricks | `_bricks_page_content_2` |
| SiteOrigin Page Builder | `panels_data` |
| Themify | `_themify_builder_settings_json` |

Divi and WPBakery keep their layout in `post_content`, so they were already covered.

Detection decides **when** the stylesheet is enqueued. Before 1.3.3 a shortcode placed in an
Elementor widget was invisible to detection, so nothing was enqueued in `wp_head`; the
interface then rendered with no styling until the shortcode itself forced a late enqueue, and
on setups that defer or combine CSS it could be dropped entirely. That is the "it looks
completely broken in Elementor" symptom.

If your builder is not listed, add its meta key:

```php
add_filter( 'kcp_builder_meta_keys', function ( array $keys ): array {
	$keys[] = '_my_builder_layout';

	return $keys;
} );
```

Or, if detection is hopeless on your setup, load the assets everywhere:
**Kanzoo Commerce → Advanced → Load assets on every page**.

## Themes

Kanzoo renders inside whatever page template the theme provides, and styles WooCommerce's own
markup. Most themes need nothing.

**The layout follows the page, not the screen.** Since 1.4.0 the pages respond to the room the theme
or page builder gives them, through CSS container queries. A checkout beside a sidebar becomes one
column even on a large monitor. Browsers without the needed support (Chrome before 132, Safari before
18.4) measure the screen instead, as before 1.4.0. The test is stricter than container queries alone
because older versions of them trap the full-screen windows that payment gateways open.

**Design settings win over the theme.** Before 1.4.0 a theme could override button colours, fields,
headings and table styles inside Kanzoo pages. Colours that a theme used to replace are now the ones
chosen under Design.

Checked in a real browser with 1.4.0, from phone to desktop width: Hello Elementor (with pages
built in Elementor 4.5), Storefront and every WordPress default theme from Twenty Ten to Twenty
Twenty-Five.

Two behaviours are worth knowing about, and both are
reported on **Kanzoo Commerce → System Status → Theme and page builders**:

**The theme overrides the same WooCommerce templates.** Premium WooCommerce themes — XStore,
Flatsome, Woodmart, Astra Pro, Porto and others — commonly ship their own
`woocommerce/checkout/*.php`. Kanzoo's overrides are applied at priority 20 on
`wc_get_template`, so inside a Kanzoo page Kanzoo wins by default. If you would rather keep the
theme's version, enable **Tools → Use the shop pages of my theme when it has its own**. System Status lists
every theme override it finds.

Leave that setting off if you want the Kanzoo checkout. With it on, a theme that ships its own
`woocommerce/checkout/form-checkout.php` — XStore and most of the themes above — shows its own
checkout and none of Kanzoo's checkout design. The checkout is all or nothing because its
templates only work as a set. A theme that ships only some of them, without `form-checkout.php`,
still gets the whole Kanzoo checkout.

**The theme's own checkout CSS fights Kanzoo's.** Enable **Design → Remove theme checkout
styles**, which dequeues stylesheets that belong to the theme *and* are checkout-specific. It
deliberately leaves everything else alone, so the header, footer and typography stay yours.

**How Kanzoo stays out of the theme's way.** All CSS is namespaced under `.kcp-page` and
`kcp-` classes; nothing outside the plugin's own wrappers is styled and no global reset is
applied. Generic class names (`.container`, `.button`, `.card`, `.row`, `.column`) are never
used. *Extra protection against theme styles* is available under Design for themes that still fight it, and
the body classes `kcp-active` and `kcp-has-{context}` are there for your own targeting.

Kanzoo has **not been tested against any commercial theme**, XStore included. The mechanisms above
exist so a theme conflict is adjustable rather than fatal, not because a particular theme is
certified.
