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
| `layout` | `split`, `single` | Checkout → Number of columns |
| `sticky_summary` | `yes`, `no` | Checkout → Keep the order summary in view while scrolling |
| `show_coupon` | `yes`, `no` | Checkout → Show the coupon box |
| `button_text` | any text | Checkout → Words on the order button |
| `mobile_summary` | `collapsed`, `expanded`, `static` | Checkout → Order summary on phones |

```
[kanzoo_checkout layout="split" sticky_summary="yes"]
```

A page can hold only one form of each kind. When the same shortcode is on the page twice, for example in one
section for phones and one for computers, the form appears once, in the first of the places that is visible on
the screen. Shop managers see a notice about it that customers do not.

## `[kanzoo_cart]`

| Attribute | Values | Default |
| --- | --- | --- |
| `layout` | `split`, `stacked` | Cart → Place of the total |
| `show_coupon` | `yes`, `no` | Cart → Show the coupon box |
| `sticky_totals` | `yes`, `no` | Cart → Keep the total in view while scrolling |
| `show_cross_sells` | `yes`, `no` | Cart → Suggest other products |
| `show_shipping_calculator` | `yes`, `no` | Cart → Let customers estimate the delivery cost |

```
[kanzoo_cart show_coupon="yes" sticky_totals="yes"]
```

## `[kanzoo_my_account]`

| Attribute | Values | Default |
| --- | --- | --- |
| `navigation` | `sidebar`, `tabs` | My Account → Place of the menu on computers |
| `sidebar` | `left`, `right` | My Account → Side of the menu |
| `dashboard_cards` | `yes`, `no` | My Account → Show the boxes: orders, downloads, addresses, account |
| `recent_orders` | `0`–`20` | My Account → Number of latest orders |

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
| `show_timeline` | `yes`, `no` | Tracking → Show the steps of the order |
| `show_images` | `yes`, `no` | Tracking → Show product pictures |
| `show_addresses` | `yes`, `no` | Tracking → Show addresses |
| `heading` | any text | Tracking → Title |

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
