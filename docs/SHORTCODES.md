# Shortcode reference

All five shortcodes return their markup (they never echo unexpectedly), work in the block
editor via the Shortcode block, in Elementor via the Shortcode widget, and in classic page
content. Assets load only on pages where a shortcode is present or on an assigned
WooCommerce page.

Attributes override the global settings **for that instance only**; they never change what is
saved.

## `[kanzoo_checkout]`

Renders the full WooCommerce checkout, including the `order-pay` and `order-received`
endpoints. On block themes WooCommerce shows its own order received page instead.

| Attribute | Values | Default |
| --- | --- | --- |
| `layout` | `split`, `single` | Checkout → Desktop layout |
| `sticky_summary` | `yes`, `no` | Checkout → Sticky order summary |
| `show_coupon` | `yes`, `no` | Checkout → Show discount code field |
| `button_text` | any text | Checkout → Place order button text |
| `mobile_summary` | `collapsed`, `expanded`, `static` | Checkout → Mobile order summary behaviour |

```
[kanzoo_checkout layout="split" sticky_summary="yes"]
```

Only one checkout form may run on a page. A second `[kanzoo_checkout]` renders nothing, and
shop managers see an explanatory notice that customers do not.

## `[kanzoo_cart]`

| Attribute | Values | Default |
| --- | --- | --- |
| `layout` | `split`, `stacked` | Cart → Cart layout |
| `show_coupon` | `yes`, `no` | Cart → Show coupon field |
| `sticky_totals` | `yes`, `no` | Cart → Sticky totals |
| `show_cross_sells` | `yes`, `no` | Cart → Show cross-sells |
| `show_shipping_calculator` | `yes`, `no` | Cart → Show shipping calculator |

```
[kanzoo_cart show_coupon="yes" sticky_totals="yes"]
```

## `[kanzoo_my_account]`

| Attribute | Values | Default |
| --- | --- | --- |
| `navigation` | `sidebar`, `tabs` | My Account → Navigation style |
| `sidebar` | `left`, `right` | My Account → Sidebar position |
| `dashboard_cards` | `yes`, `no` | My Account → Show dashboard summary cards |
| `recent_orders` | `0`–`20` | My Account → Recent orders on the dashboard |

```
[kanzoo_my_account navigation="sidebar"]
```

For the account endpoints (`/orders/`, `/view-order/{id}/`, `/downloads/`, `/edit-address/`,
`/payment-methods/`, `/add-payment-method/`, `/edit-account/`, `/lost-password/`,
`/customer-logout/`) to resolve, the page holding this shortcode must be the page selected in
**WooCommerce → Settings → Advanced → My account page**. Use Kanzoo Commerce → Pages to set
that, which also schedules the single rewrite flush that endpoint changes require.

## `[kanzoo_order_tracking]`

| Attribute | Values | Default |
| --- | --- | --- |
| `show_timeline` | `yes`, `no` | Order Tracking → Show status timeline |
| `show_images` | `yes`, `no` | Order Tracking → Show product images |
| `show_addresses` | `yes`, `no` | Order Tracking → Show addresses |
| `heading` | any text | Order Tracking → Form heading |

```
[kanzoo_order_tracking show_timeline="yes"]
```

## `[kanzoo_mini_cart]`

| Attribute | Values | Default |
| --- | --- | --- |
| `show_buttons` | `yes`, `no` | `yes` |
| `title` | any text | none |

```
[kanzoo_mini_cart show_buttons="yes" title="Your bag"]
```

The mini cart refreshes through the standard WooCommerce cart fragments, so it stays in step
with add-to-cart actions elsewhere on the page.

## Behaviour notes

* If WooCommerce is inactive, the shortcodes render nothing for customers and a short
  explanation for users who can manage WooCommerce.
* Shortcodes stay silent in feeds and REST requests (the admin preview endpoint excepted).
* Repeated cart, account or tracking shortcodes on one page render once.
