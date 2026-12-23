# Troubleshooting

Start at **Kanzoo Commerce → System Status**. It reports page assignments, missing shortcodes,
block detection, template drift, cache writability and gateway availability, and its warnings
usually name the problem outright.

## "The plugin could not be activated because it triggered a fatal error"

WordPress prints that sentence without the error itself, which is why this section exists.

### Most likely cause: the plugin is installed twice

Uploading an update before deleting the previous folder leaves two copies in
`wp-content/plugins/`, often `kanzoo-commerce-pages/` and something like
`kanzoo-commerce-pages-2/` or `kanzoo-commerce-pages-main/`. WordPress loads both, and before
1.3.1 that was a fatal `Cannot redeclare` error.

From **1.3.1 onward this no longer crashes**: the second copy stops itself and shows an admin
notice naming both paths. To fix it properly:

1. Go to **Plugins** and look for two Kanzoo Commerce Pages entries.
2. Deactivate and **delete** the one you do not want. Deleting a plugin from this screen never
   touches your settings — they live in the database.
3. Activate the remaining copy.

If you cannot reach the Plugins screen, delete the extra folder over SFTP or the host's file
manager. Settings and page assignments survive.

### Install the release ZIP, not the source ZIP

Install `kanzoo-commerce-pages-<version>.zip` from the release. GitHub's green **Code →
Download ZIP** button produces `kanzoo-commerce-pages-main.zip`, which unpacks to a
differently named folder — so installing it alongside an existing copy is exactly how you end
up with two.

### Read the actual error

If the message persists, get the real reason. Add this to `wp-config.php` above the
`/* That's all, stop editing! */` line:

```php
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
```

Try the activation again, then open `wp-content/debug.log` and read the last entry. It names
the file and line. **Turn these off again afterwards** — `WP_DEBUG_DISPLAY` is already off
here, but leaving debugging on in production is a bad idea.

Many hosts also keep a PHP error log in the control panel; the same entry appears there.

### Check the PHP version

The plugin requires **PHP 8.1 or newer**. On an older version it shows a notice rather than
crashing, but a host that reports one version to WordPress and runs another can still produce
a parse error. **Tools → Site Health → Info → Server** shows what is actually running.

### Verify the upload is complete

A truncated or partially-extracted upload leaves class files missing, which fatals as soon as
one is needed. Reinstalling from a freshly downloaded ZIP rules this out. A complete install
has 147 files, including `includes/bootstrap.php`, `includes/class-legal.php` and
`includes/checkout/class-name-mode.php`.

## The page shows the old WooCommerce design

1. Is the shortcode on the page? System Status says "shortcode MISSING" when it is not.
   Tools → *Regenerate missing pages* puts it back.
2. Is WooCommerce pointed at the Kanzoo page? Pages screen → *Use the Kanzoo pages in the shop*.
3. Does your theme override the same WooCommerce templates? System Status lists theme
   overrides. Either remove them or, if you want the theme to win, enable Tools → Advanced →
   *Use the shop pages of my theme when it has its own* (which keeps the theme design, not the Kanzoo one).
4. Does a builder lay a template of its own over the cart or checkout? Then System Status says that all is well,
   and customers still see the template. Switch it off in the builder, or put the Kanzoo shortcode into it.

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
3. Theme CSS fighting the design: enable Design → *Extra protection against theme styles*, and if the
   theme styles the checkout specifically, *Switch off the theme’s own checkout styles*.
4. If the uploads directory is not writable the CSS is printed inline instead — that works, but
   System Status will tell you so you can fix the permissions.

## Tick boxes, plus and minus buttons or the summary look wrong in my theme

* Themes that draw their own tick boxes hide the real ones. Since 1.5.1 the real ones are shown on Kanzoo pages.
* Does the order summary slide behind a header that stays in view? Enter the height of that header under Design →
  *Height of a header that stays in view*.

* Text links such as "Log in" or "Estimate shipping", and the plus and minus buttons, stay quiet in every theme since
  1.6.0. The big buttons can still have the theme's colour. When the button colour under Design changes nothing, your
  theme forces its own. This in Custom CSS is stronger: `.kcp-page .kcp-button--primary { background: #1a1a1a !important; color: #fff !important; }`

## Checkout totals do not update

The totals refresh is WooCommerce's `update_order_review` AJAX, not the plugin's. Check the
browser console and network tab:

* A JavaScript error from another plugin will stop the WooCommerce checkout script.
* A 403 usually means an expired nonce — reload the page.
* If `wc-checkout` is not enqueued, another plugin has dequeued it.

## "We have not received a payment for order #… yet"

The customer started an order, and the payment provider has not reported a payment. After a cancelled payment that is
right. When the customer has paid, the report is late or did not arrive: look at the order in WooCommerce and at the
provider's own list. Developers can change or remove the sentence with `kcp_unpaid_order_message`.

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
deletes nothing. Where the shortcode took the place of WooCommerce's cart or checkout, the old content of the
page comes back. If you need the interfaces gone immediately without deactivating, use Pages →
*Go back to the earlier pages*.
