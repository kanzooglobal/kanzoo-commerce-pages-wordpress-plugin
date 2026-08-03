# Troubleshooting

Start at **Kanzoo Commerce → System Status**. It reports page assignments, missing shortcodes,
block detection, template drift, cache writability and gateway availability, and its warnings
usually name the problem outright.

## The page shows the old WooCommerce design

1. Is the shortcode on the page? System Status says "shortcode MISSING" when it is not.
   Tools → *Regenerate missing pages* puts it back.
2. Is WooCommerce pointed at the Kanzoo page? Pages screen → *Use Kanzoo pages as WooCommerce
   defaults*.
3. Does your theme override the same WooCommerce templates? System Status lists theme
   overrides. Either remove them or, if you want the theme to win, enable Tools → Advanced →
   *Let theme template overrides win* (which keeps the theme design, not the Kanzoo one).

## The page shows the block based cart or checkout

The page still contains a `woocommerce/cart` or `woocommerce/checkout` block, which takes
priority over the shortcode. Either edit the page and replace the block with the Kanzoo
shortcode, or assign a different page. System Status flags this.

## Styles look broken or unstyled

1. Are the assets loading? View source and look for `kcp-frontend.css`. If it is absent, the
   detector did not see a shortcode — enable Tools → Advanced → *Load frontend assets on every
   page*, or filter `kcp_request_contexts`.
2. A caching or optimisation plugin may be serving an old stylesheet: Tools → *Clear generated
   CSS cache*, then purge your cache plugin.
3. Theme CSS fighting the design: enable Global Design → *Maximum style isolation*, and if the
   theme styles the checkout specifically, *Disable theme checkout styles*.
4. If the uploads directory is not writable the CSS is printed inline instead — that works, but
   System Status will tell you so you can fix the permissions.

## Checkout totals do not update

The totals refresh is WooCommerce's `update_order_review` AJAX, not the plugin's. Check the
browser console and network tab:

* A JavaScript error from another plugin will stop the WooCommerce checkout script.
* A 403 usually means an expired nonce — reload the page.
* If `wc-checkout` is not enqueued, another plugin has dequeued it.

## Shipping methods do not appear

1. The address must be complete enough for WooCommerce to match a zone.
2. Check WooCommerce → Settings → Shipping for a zone that covers the address.
3. If the cart has no shippable items, the section is hidden by design.
4. "No shipping options are available" is WooCommerce's own verdict, shown as a warning card.

## The billing address on the order is wrong

The delivery section fills the shipping address; billing mirrors it unless the customer chose
a separate billing address. If you have added a required custom **billing** field with no
`shipping_` counterpart, it will not be mirrored — see limitation 5 in
`KNOWN-LIMITATIONS.md` and use the `kcp_checkout_delivery_extra_fields` filter.

## A coupon cannot be applied at checkout

The summary widget needs JavaScript. Check the console, and confirm coupons are enabled in
WooCommerce → Settings → General. Customers can always apply coupons on the cart page.

## My Account endpoints 404

Endpoints only resolve below the page selected as the WooCommerce My Account page.

1. Pages screen → set the My Account page and save (this schedules a rewrite flush).
2. If they still 404, visit Settings → Permalinks and press Save once.

The plugin flushes rewrite rules only on activation, deactivation and page assignment changes
— never on a normal page load.

## Order tracking says the order cannot be found

WooCommerce requires the order id **and** the billing email used on that order to match. That
is the security control, and it is deliberate. Check for a leading `#`, and note that a custom
order number plugin may display a number different from the id.

## Duplicate pages after re-activating

They should not appear: the plugin looks for a page carrying its `_kcp_page` marker before
creating anything. If duplicates do exist (for example a page was copied), pick the right one
on the Pages screen and delete the spare yourself — the plugin never deletes pages.

## PHP errors after an update

1. Confirm PHP ≥ 8.1, WordPress ≥ 6.3, WooCommerce ≥ 8.0 in System Status.
2. Enable `WP_DEBUG_LOG` and read `wp-content/debug.log`.
3. If you copied Kanzoo templates into your theme, they may be out of date — compare against
   `templates/` in the plugin.

## Rolling back

Deactivating the plugin restores your original WooCommerce page assignments automatically and
deletes nothing. If you need the interfaces gone immediately without deactivating, use Pages →
*Restore original WooCommerce pages*.
