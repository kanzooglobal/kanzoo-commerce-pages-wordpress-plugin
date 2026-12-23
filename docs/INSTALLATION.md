# Installation and setup

## Requirements

| | Minimum |
| --- | --- |
| PHP | 8.1 |
| WordPress | 6.3 |
| WooCommerce | 8.0 |

The plugin refuses to boot below these versions and explains why in an admin notice rather
than throwing errors.

## Install

**From a ZIP**

1. Plugins → Add New → Upload Plugin.
2. Choose `kanzoo-commerce-pages.zip`, install, activate.

**Manually**

1. Unzip into `wp-content/plugins/` so you have `wp-content/plugins/kanzoo-commerce-pages/`.
2. Activate under Plugins.

**From this repository**

```bash
cd wp-content/plugins
git clone <repo-url> kanzoo-commerce-pages
cd kanzoo-commerce-pages
composer install   # dev tooling only, not needed at runtime
npm install && npm run build   # rebuilds the .min assets
```

The plugin runs without Composer or npm — both are development conveniences. The minified
assets are committed, and the plugin falls back to the readable sources if they are absent.

## Setup wizard

The wizard opens automatically the first time you activate the plugin, and is always
available at **Kanzoo Commerce → Dashboard → Run the setup wizard**.

**Step 1 — Choose your pages.** For each interface pick *Create a new page*, an existing page,
or *Skip for now*. Creating a page adds the matching shortcode inside a Shortcode block.
Choosing an existing page adds the shortcode to it if it is missing. A page the plugin already
created is reused, so re-running the wizard never produces duplicates.

Suggested pages: Cart, Checkout, My Account, Track Order.

**Step 2 — Pick a starting design.** Modern Split (the default), Minimal Checkout or Soft
Commerce. You can change or re-apply presets later; a preset only touches design values.

**Step 3 — Activate.** Leave *Use the Kanzoo pages as the WooCommerce cart, checkout and
account pages* ticked to point WooCommerce at them. Your current WooCommerce page settings are
snapshotted first.

You can skip the wizard entirely and do everything from Kanzoo Commerce → Pages.

## Replacement methods

**With a shortcode on the page (recommended).** Kanzoo pages hold the shortcodes and the
WooCommerce page id options are pointed at them. This is the cleanest option and keeps every
WooCommerce endpoint working.

**Without a shortcode.** Keep your existing WooCommerce pages and swap only what
they render. The filter is scoped to the specific assigned page, in the main query, in the
loop — no other page on the site is affected.

Switch between them under Kanzoo Commerce → Pages.

## Restoring the original WooCommerce pages

Three ways, all non destructive:

1. **Kanzoo Commerce → Pages → Go back to the earlier pages.**
2. **Deactivate the plugin** — the same happens automatically. A page that WooCommerce still uses then
   gets WooCommerce's own shortcode in place of the Kanzoo one, so that customers can order. Switch the
   plugin on again, and the shop uses the Kanzoo pages as before, unless you chose other pages in
   WooCommerce in the meantime. The plugin cannot change a page that a page builder made. If your checkout is
   such a page, the shop uses another published page with WooCommerce's checkout for that time. If you have
   none, make one and choose it under *WooCommerce → Settings → Advanced* before you deactivate.
3. **WooCommerce → Settings → Advanced** — set the page ids back by hand.

No page is ever deleted by the plugin, so your original cart and checkout pages, including
block based ones, are still there exactly as you left them. The one exception is a page that you
choose yourself on the Pages screen: the Kanzoo shortcode takes the place of WooCommerce's cart or
checkout on it. The plugin keeps the old content and puts it back in both cases above. If you edited the
page since, only the shortcode is exchanged and your edits stay. With *Without a shortcode* the pages stay as
they are. Only a second cart or checkout that version 1.4.0 or older put on a page is taken off when you save.

Going back leads to the last page that showed WooCommerce's own version; the table on the Pages screen says
which one. Earlier pages that are deleted, in the trash or not published are skipped, and a page you chose
yourself in WooCommerce is left alone.

## Uninstall behaviour

Deleting the plugin removes the generated stylesheet cache in
`wp-content/uploads/kanzoo-commerce-pages/` and nothing else — unless you tick
**Kanzoo Commerce → Tools → Advanced → Delete all Kanzoo settings together with the plugin**, in
which case the plugin's own options are removed too.

Pages, orders, customers and WooCommerce settings are never deleted, under any setting.

## Updating safely

1. Take a backup, as with any plugin update.
2. Update through the normal WordPress plugin flow, or replace the folder.
3. On the first admin request after an update the plugin tops up any new settings with their
   defaults, bumps the generated CSS version and clears the stylesheet cache. Your existing
   values are preserved.
4. The best way to update is to upload the new ZIP and choose *Replace current with uploaded*. If you delete
   the plugin first, WordPress switches it off, and the shop uses its earlier pages until the new one is
   active. From 1.5.0 on it then uses the Kanzoo pages again by itself. Coming from 1.4.0 or older, choose
   **Pages → Use the Kanzoo pages in the shop**; the dashboard reminds you.
5. If you have copied Kanzoo templates into your theme, re-check them against
   `templates/` after a minor or major update — that is the only part of the plugin an update
   cannot maintain for you. Kanzoo Commerce → System Status lists template drift for you.
