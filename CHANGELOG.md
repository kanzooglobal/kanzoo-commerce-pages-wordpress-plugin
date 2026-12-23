# Changelog

All notable changes to Kanzoo Commerce Pages are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.6.0] — 2026-12-23

A new look for the shop pages and for the screens in WordPress. Updating changes no setting: your colors, sizes, words,
pages and Custom CSS stay as they are. Version 1.5.3 was never published; its repairs are part of this version.

### Changed: the shop pages

- **Checkout.** The name of a field stands inside it and moves up when it is filled in. Every way of delivery, billing
  address and payment is a card of its own, and the chosen one has a clear edge and a light tint. The order summary is a
  box with even spacing. The line between the columns is gone.
- **Cart.** Bigger product names, everything in line, one quiet order summary. *Update cart* is only there when another
  plugin adds a field that needs it, because quantities are saved by themselves. The empty cart is one clear message.
- **My account.** The menu is a box beside the page, the overview has four even cards, tables have an outline, and the
  names of fields stand above them.
- **Thank-you page and tracking.** Narrower and easier to read, with the steps of the order in one row, or below each
  other on phones.
- **Messages** all look the same: one sign, a quiet edge, and the button as a link in the text.
- A page with a background color of its own has room around its contents, and the lines in a dark order summary are no
  longer glaring.
- **Links, tabs, plus and minus and small buttons always stay quiet**, also in themes that give every button their color
  by force. Until now that needed *Extra protection against theme styles*. The big buttons still take the color of such
  a theme, and whatever your Custom CSS styles is left to it.

### Changed: the screens in WordPress

- One header with clear tabs, in the color you have chosen for WordPress, and the same boxes, fields and buttons on
  every screen, also on a phone.
- **Dashboard**: first whether customers see the Kanzoo pages, then what needs a look, the common tasks, and your pages
  with links to view and edit them.
- **Settings**: every section is a box; those that are seldom needed open with a click anywhere on their title line.
- **Presets and setup wizard** show a small drawing of each design in its own colors instead of four dots.

### Fixed

- **Delivery and payment choices in capitals** in themes that write every label that way. They now look like the rest
  of the page, as titles and buttons already did.
- **Long names of payment methods broke in the middle of a word on phones**, such as "MobileBankin" and "g". A new
  line now starts after a slash or before a bracket.
- The cart was a little wider than the screen on some phones.
- In languages written from right to left, the lines between the steps of an order were in the wrong place.

## [1.5.2] — 2026-12-23

A small version, after a look at a shop where Kanzoo was not on any page. Updating changes no setting.

### Fixed

- **"Everything looks healthy" while customers saw nothing of Kanzoo.** When the plugin is active but none of the
  shop's cart, checkout and account pages has it, *Things to check* and System Status now say so, and what to do.

### Changed

- The setup wizard says how to look at the Kanzoo pages first: without the box in step 3 they are made, and the shop
  stays as it is.

## [1.5.1] — 2026-12-23

A version of repairs, found by trying the plugin with the real SSLCommerz, Stripe and PayPal plugins (their
servers were played by a stand-in: no real payment was made), with currency switchers, on slow connections, with
themes that work like the big shop themes, without a mouse, and as a new shop owner. Updating changes no setting.

### Fixed: taking orders

- **The totals could stay grey, and the order button dead**, when one answer of the shop got lost on the way, for
  example on a train. The checkout now asks again by itself and says so when it takes longer.
- **Two order buttons**, and two boxes to log in or for a coupon, in themes that move WooCommerce's payment box
  or forms to another place. Where such a theme puts the delivery address beside the billing address, no order
  went through at all.
- **An empty checkout, cart or account page** when a theme or an SEO plugin reads the page before it is shown, for
  example to make a description of it.
- A field that a plugin writes into WooCommerce's own list of fields was missing on the page, but the order was refused
  without it, when another plugin such as Stripe asked for the checkout early.
- **A page with one section for phones and one for computers**, each with the shortcode, was empty on one of
  them. The form is now in the place that can be seen.
- **"Full name" was not on the page**, or asked for a first name that was not there, when a payment plugin or
  WooCommerce's setting *Hide shipping costs until an address is entered* asked for the fields early.
- **The box to accept the terms, and other tick boxes, could not be seen** in themes that hide the real box and
  draw their own.
- Customers who come back from a payment provider after a while found an empty cart. And when the payment has
  not arrived, the cart and the checkout now say so.
- Your own *I agree* box is checked before a payment window such as PayPal's opens, not after the customer has
  approved the payment there.
- The reasons why the cart cannot be ordered were missing on the page that says so.
- The terms were asked for twice when WooCommerce already had a box for the same page. A box for another page
  than WooCommerce's stays. With that box and no other policy to name, no sentence about privacy is added.
- Error messages call a field what it is called on the page, and no longer "Shipping Street address" when
  there is only one address.

### Fixed: cart

- **Two quick changes of a quantity could overwrite each other**, and *Proceed to checkout* right after a change
  could order the old quantity. The same goes for a coupon, a way of delivery or the cross of a product right after a
  change.
- **Changing a quantity ignored the rules of other plugins**, such as a minimum or a pack size, and left a coupon
  in place that no longer counted. Prices that change with the quantity were not updated in the other rows.
- **Removing a product was sent twice.** Depending on which was faster, "Undo?" was missing or the whole page was
  loaded again. After the last product the empty cart appears at once, with *Undo*. The minus button at one, and
  a zero, do the same as the cross.
- Without a connection the browser's error page appeared instead of the cart. The cart now stays, with the old
  quantity and a message.
- An emptied quantity box took the product out of the cart. Its quantity now comes back.
- The plus and minus of a theme stood beside those of Kanzoo and did not update the cart.
- The shipping calculator showed fields without a frame in some themes, and the cart did not say for which place
  a delivery price is.
- Pictures in the mini cart kept their full size in some themes.

### Fixed: order received, tracking and account

- **Amounts were cut off on phones** when a payment method has a long name without spaces, such as the standard
  name of SSLCommerz. Classic Checkout was wider than the screen for the same reason, and so were cart and checkout
  with such a name for a way of delivery.
- **The logo of SSLCommerz**, and others with a width in percent, was a few pixels small.
- A badge that a theme puts below the order button stuck to it.
- **Tracking said "Payment confirmed" for orders that are paid on delivery.** It now says "Order confirmed". A
  status of your own is shown by its name.
- An order on hold is "received" and not "confirmed", and a refunded order says so.
- The list of orders did not take refunded products off the number of products, and said "1 items".
- Downloads of an order are shown as cards that fit on a phone.
- With log in and register as two tabs, a mistake while registering led to the other tab. Without JavaScript the
  second form could not be opened at all.
- Where customers need an account to order but cannot make one at the checkout, the checkout has a button "Create an
  account" to the account page. Before, only the login form stood there.

### Fixed: speed and caches

- **On some servers every Kanzoo page was a "critical error"**: where the files of WordPress belong to another
  user, saving the design file failed. Importing settings did not work there either.
- **Pages from a page cache lost their colours** after a setting was saved. The earlier design file now stays for
  30 days.
- Behind a proxy that adds https, the browser refused the design file.
- The tracking page and pages with the shortcode in a synced pattern were kept by page caches. *If the tracking
  form stands on every page of your shop, for example in the footer, page caches now leave all of them out;
  link to a tracking page instead.*
- Browsers may load a page before a link is clicked. They no longer do that with cart, checkout and account, which
  then showed an old cart.
- Five questions to the database on every page of the shop are now one.

### Fixed: for the shop owner

- **A settings file from another shop** put the wrong logo and policy pages in place, because it only had their
  numbers. Pages and pictures are now taken over only when they are the same here; otherwise yours stay, and the
  message says so. *A file that was saved before this version does not say which shop it is from: after importing one, look
  at the logo, the pictures and the policy pages. Export your settings again after updating.*
- After the setup wizard, a menu could still lead to the earlier cart or checkout. The wizard and System Status now
  say so.
- Switching the plugin off turned links to the Kanzoo pages, also in emails that were already sent, into pages with a
  shortcode as text. They show WooCommerce's pages while the plugin is off. What you change in such a page in the
  meantime stays when the plugin is switched on again.
- Switched on or off for a whole network, the plugin changed only the first site.
- WooCommerce's status report said that the pages do not contain the right shortcode.
- WordPress's tools to export and to erase personal data left out what Kanzoo notes: the full name, the answer about
  news and the accepted policies. After updating, the notes of orders that were erased earlier are erased as well,
  also of those in the trash.
- The Google font was missing in the preview.

### Added

- The order screen shows which policies the customer accepted, and when.
- A button to show the password while typing it, on the login, register and account pages.
- *Design → Height of a header that stays in view*: the order summary then stops below it and not behind it.
- On phones, the panel with the payment logos stands at the order button. Before, it was in the closed order summary
  far above.
- `kcp_unpaid_order_message`, a filter for the sentence about a payment that has not arrived.

### Accessibility

- After a quantity, a removal or a tracking search the keyboard stays where the customer was, and screen readers are
  told what happened. The same links in a list of orders say which order they are for. The buttons in the quantity
  box show the keyboard focus. Muted labels have enough contrast.

## [1.5.0] — 2026-12-23

The settings screens are arranged anew, in plain words, and every setting on them does something.
Updating changes no setting. What customers see changes only where something is listed under "Fixed".

### Changed: settings

- **Settings are in sections**, the most used ones first. Checkout was one list of 54 settings with the
  choice between Modern and Classic near the end; that choice now comes first, with a drawing of each.
- **Only the settings that count are shown.** A setting without effect at the moment, for example one of
  Classic Checkout while Modern Checkout is chosen, is hidden, with the reason and a link to show it. It
  keeps its value.
- **Every name and explanation is rewritten** for a shop owner instead of a developer.
- **Remarks where WooCommerce decides**, such as "Coupons are switched off in WooCommerce", with a link to
  the place. Checkout has a list of what WooCommerce decides about phone, company and address fields.
- **The Save button stays in view**, says *Not saved yet*, and has *Undo changes*. Leaving the screen with
  unsaved changes asks first. After saving, the screen is where it was.
- The preview goes to the page and the part that is being edited.
- The payment logos and the security message moved from Legal to Checkout. In exports, presets and code
  they are where they were.
- "Primary colour" and "Right column width" never did anything and are not shown any more.

### Added

- **Undo** for a reset, a preset, an import and the setup wizard: in the message right after it, and on
  the Tools screen.
- **A switch for the sentence beside "Payment"**; emptying the sentence only brought the standard one back.
- **Start again** puts one screen back to its standard values. It leaves your own CSS alone.
- A number outside its range is corrected as before, and now the screen says so.
- A notice when the shortcode on the page has attributes that win over the settings, also in Elementor,
  and when the theme brings its own checkout.

### Fixed: admin

- **The Pages screen was empty** since version 1.0.0, on every shop.
- **Choosing an existing page on the Pages screen or in the wizard could show two checkouts**, WooCommerce's
  and Kanzoo's, one below the other. The shortcode now takes the place of WooCommerce's block or
  shortcode, and the old content is kept. **Go back to the earlier pages** and switching the plugin off put
  it back. Where an earlier version left two on a page, the screen says so, and saving leaves one.
  Backslashes in the page were lost.
- **A page made with a page builder** is left alone, and the screen says what to put there. Until the
  shortcode is in it, the shop does not start using that page; before, customers had no checkout at all.
- **Go back to the earlier pages** returned to the pages of the very first day, even when the shop had
  changed them since, and to pages that are in the trash or not published. After installing Kanzoo before
  WooCommerce it left the shop without a checkout. With *Without a shortcode* it changed nothing. It now
  leads to the last published page that had WooCommerce's version, and the screen says which page that is.
- **Switching the plugin off left a shop with its shortcodes in Elementor pages without a checkout**: the
  page showed the name of the shortcode as text. The shop now uses its earlier WooCommerce pages for that
  time, or else another published page with WooCommerce's cart or checkout. When the plugin is switched on
  again, the shop uses the same Kanzoo pages as before.
- **Regenerate missing pages** made a new page for a deleted one, but the shop kept pointing at the deleted one.
  *Create a new page* wrote into the shop's own checkout when that was chosen before.
- A page that is not published could become the checkout without a word. The lists now say so, and the shop
  keeps using the page before it.
- Pages are changed only by people who may edit them in WordPress. A shop manager's save no longer removes
  maps, videos and scripts from the page.
- A mistyped color was replaced by the standard color without a word. Now the old one stays, and the screen
  says so; the same for a web address. An emptied button color, which made the order button invisible, becomes
  the standard color.
- The dashboard and System Status said that a page made with a page builder had no shortcode, and "not
  active" when the shortcodes were in pages of the shop's own. They said nothing at all when the shop did not
  use the Kanzoo pages. The setup wizard offered to make new pages for shops that had them already.
- An export held values that code on the site sets for a moment only.
- **Running the setup wizard again replaced the design** with a preset without asking. It now offers "Keep
  my present design" first.
- Settings saved by code, or by a form that holds only some of them, switched off every tick box that was
  not in it.
- An export from an older version is brought up to date when it is imported.
- The Legal screen said that no privacy page was set when the page was only not published yet. It now also
  says when customers see WooCommerce's own privacy sentence, and when the link in it does not work.
- The dashboard was printed twice.
- On phones, three screens were wider than the screen.

### Fixed: shop

- **A greeting with a percent sign**, such as "50% off, %1$s", could stop every My Account page with a
  critical error. The name can now also be written as `{name}`.
- **The shipping calculator disappeared from the cart** as soon as a quantity was changed.
- A quantity above the stock, typed in the cart, went back to the old one without a word.
- After a quantity was changed in the cart, the box with the total was drawn inside another one and
  became narrower. The small cart in the header kept the old number and amount.
- **Google fonts with a space in the name**, such as Open Sans or Hind Siliguri, were never loaded, nor was
  a font whose list of thicknesses had a comma or a repeated number.
- Order tracking showed the customer's own note twice, and once when it was switched off.
- An empty cart had two messages, WooCommerce's and the one from the settings.
- Mini cart: "1 items", and buttons that payment providers add were put inside the line with the total.
- **On a dark summary color, texts could not be read** in the cart, Classic Checkout, order tracking, the
  thank you page and the list of orders: they were dark on dark. Shops where they can be read keep their
  colors.
- **After the preset Dark Summary, every other preset kept its white summary text**, on a white
  background.
- The cross that removes a product from the cart was white under the mouse, so hardly visible, in four
  WordPress themes from Twenty Seventeen to Twenty Twenty-One.
- With the columns reversed, the line beside the order summary was on the outside, and the summary off
  its edge.
- "Full width" made the page narrower than "Contained" in most themes.
- **The checkout logo ignored its width** in themes such as Twenty Twenty-One, could not be wider than 300
  pixels, and an SVG logo was not visible at all.
- **Checkout with "You must be logged in"** always has the login form now, also when the theme brings its
  own checkout and when both reminders to log in are off.
- Orders from a checkout without the newsletter box were noted as "no", and a customer's earlier "yes" was
  taken back.
- On the page where an existing order is paid, WooCommerce's privacy text was missing.
- A billing sentence without any billing fields left a heading with nothing below it.
- The customer's order note on the tracking page is shown only to that customer, logged in. Before,
  everybody with the order number and the email address could read it.
- Order notes that code on the site switches off are now gone from the checkout on older WooCommerce too.

## [1.4.0] — 2026-12-22

The pages now follow the room the theme gives them, and the settings preview shows the real page.

### Fixed: checkout

- **WooCommerce's "I have read and agree to the terms" box could not be ticked** with a mouse or a
  finger, so with a Terms page set in WooCommerce nobody could order, or pay for an earlier order.
- **A required billing field without a counterpart in the delivery address**, such as a tax number or a
  national ID, was hidden while "Same as delivery address" was chosen. The order was then refused for a
  field that was not on the page. Such fields are now always shown.
- **A shop where customers must have an account** and cannot make one at checkout showed only "You must be
  logged in", without a form or a link to log in.
- **On a page that is not selected as the WooCommerce checkout page, the checkout ran without
  WooCommerce's scripts.** This is easy to have with Elementor: the shortcode is on one page and
  WooCommerce → Settings → Advanced points at another. The delivery price did not follow the address,
  dropdowns could not be searched, and payment gateways did not load their fields. The cart and
  account shortcodes had the same fault. These pages are now also kept out of page caches.
- **With "Replace page content" the same happened on block themes** when the page held WooCommerce's
  Checkout block: one total was shown and another charged.
- **On phones the order summary was below Pay now.** It is now above the form, behind a bar that shows
  the total. To have it at the end, set Checkout → Mobile order summary behaviour to "Always visible at
  the bottom". The setting "Collapsible, expanded by default" had a button that did nothing.
- **A discount code being typed was wiped** whenever the totals refreshed. On block themes a wrong code
  was shown as a success, and a code meant for one customer's email address was refused for guests.
- **The tick for the shop policies was lost** when the totals refreshed after it, and the order was
  refused. The same tick was demanded by other checkout pages in the shop, which do not show it.
- **With prices that include VAT, the total and the prices ran out of the order summary**, and off the
  screen on phones. A long discount code squeezed product names to a few letters per line.
- The order summary said "Free!" for delivery to an address the shop does not deliver to.
- **A signed in customer lost the billing address and phone number saved in the account.** An order placed
  with the choice that was already made, "Same as delivery address", put the delivery address on the bill
  and into the account, and an empty phone number with it. A customer whose account has another billing
  address now starts with that one, as in WooCommerce's own Checkout block, and the saved phone number
  is filled in.
- **A signed in customer who typed a new delivery address and came back to the checkout**, for example
  after a look at the cart, found the old address there again, and the order went to it.
- **A discount code that brings free delivery** was accepted, but delivery was still charged until the
  customer chose the free method.
- **"Please log in" in the message "An account is already registered with your email address"** did
  nothing. It now opens the log in form.
- **An order that was not paid was called "confirmed"**, with a promise of an email, for example after a
  customer left the payment page. The page now says that the payment has not arrived. Guests get a link
  to pay there, as they do in WooCommerce.
- Phones zoomed into the page on every field, because the text in them was smaller than 16px. Small
  links and buttons were hard to hit.
- The order summary could be taller than the screen, with the total out of reach until the end of the
  form. It now stops where the total can be seen.
- Every missing field was reported twice in the Modern layout, the second time for a hidden billing
  field.
- Classic layout: with "Force shipping to the customer billing address" there was no way to choose a
  delivery method.
- Payment options had no visible radio button, or two, in several themes.
- Payment providers: logos drawn as SVG or data images were missing or broken, labels lay over the
  provider's own fields, choices lay over each other and "Save this card" could not be ticked. After a
  refused card the order button could stay switched off.
- **"Show the order total in the place order button" did nothing**, and the button never showed that an
  order was being sent. WooCommerce empties the button when the page loads.
- After a visit to the Kanzoo checkout, a WooCommerce checkout on another page got Kanzoo's parts put
  into it, and could save the delivery address as the billing address.
- `button_text` and `show_coupon` in the shortcode were forgotten as soon as the totals refreshed.
- Address fields were not in the order used in the chosen country, such as postcode before city in
  Germany.
- Text that plugins add to delivery methods ("arrives in 2 days") and quantities such as 1.5 were cut
  off.
- With delivery to a country the shop does not sell to, "Use a different billing address" opened with an
  empty country. In a shop that took the state out of the delivery address, customers in another country
  could not choose their state.
- "Always use the delivery address" left an empty heading "Billing address".
- In a shop that also asks for the recipient's email in the delivery address, that email replaced the
  customer's own, and the order confirmation went to the recipient.
- Without JavaScript, a part of an earlier address, such as an apartment number, could stay on the bill.
- Keyboard: tick boxes did not show that they had the focus, a wrong discount code lost the focus, and on
  phones the order summary came after Pay now although it is above the form.
- The names of all products were repeated under each delivery option ("Items: …").
- On the order received page guests did not see their address, and HTML that plugins add to the message
  was shown as code. A refunded quantity was not marked, and a long email address was printed over the
  total.
- The pay for order page, where customers land after a failed payment, had almost no design. Nor had the
  buttons WooCommerce shows when a customer must log in or confirm an email address to see an order.
- Twenty Twenty-Two and Twenty Twenty-Three laid the checkout over itself.

### Fixed: all pages

- **My Account stopped half way on WooCommerce 8.0 to 9.2** with a fatal error, because the menu used a
  function that WooCommerce added in 9.3.
- **Layouts were chosen by the width of the screen.** Next to a sidebar, or in a page builder column,
  a page was squeezed into two columns. It now looks at its own width.
- **Themes could replace the colours, fields, headings, buttons and tables chosen under Design.**
- **On a dark design error messages, discounts and payment instructions could not be read.** Their pale
  backgrounds are now mixed with the page background chosen under Design. On Storefront the list of
  errors was white on pale pink.
- The cart's "Estimate shipping" button was hidden when the page loaded.
- In the cart, prices could cover the quantity buttons, the coupon box could become very tall, and
  product photos disappeared on phones.
- On Storefront the "Edit" link of an address was off the screen. On Twenty Twenty-One the first cart
  row was grey.
- Saving settings by import or code did not always refresh the design stylesheet.
- Right to left: the breadcrumb arrow pointed the wrong way, and some prices had the currency on the
  other side.

### Changed

- **The settings preview shows the shop's real page**, in the shop's theme, with sample products, laid
  out at a true 1280, 820 or 390 pixels. "Desktop" used to be about 674 pixels wide and showed the
  phone layout. Changes show while you type, before saving. Nothing in the preview can place an order,
  change a cart, send an e-mail or set a cookie.
- **Mobile breakpoint** is compared with the width of the page instead of the screen, and goes up to
  1000. A higher saved value becomes 1000, because themes give a page about 1140 pixels on a computer.
- **Custom CSS under Design keeps working as it did, and theme styles no longer override it.** A rule
  that was too weak to change anything before may now show. CSS for Kanzoo pages that was written
  somewhere else, such as the theme's Additional CSS, may no longer be strong enough: move it to
  Design → Custom CSS.

### Added

- Filters `kcp_preview_page_id`, `kcp_preview_products` and `kcp_preview_writable_tables`.
- Browser tests that measure every page at many widths on the themes WooCommerce has its own styles
  for, and that compare the shop's data before and after a preview.

## [1.3.5] — 2026-12-22

The first release tested by placing orders on a real WordPress 7.2 + WooCommerce 11.4.1 store.

### Fixed

- **The delivery price was one step behind the chosen district (Modern layout).** WooCommerce's
  checkout script works out the live price from the billing fields unless a ticked checkbox
  inside `#ship-to-different-address` says otherwise. Kanzoo printed a hidden input instead, and
  its copy of the delivery address into billing missed changes made through WooCommerce's
  dropdowns, which are announced through jQuery only. The page could show one total and the order
  charge another.
- **"Use a different billing address" priced delivery to the billing address.** Same cause.
- **The Login button on the checkout placed the order.** The login form was nested in the checkout
  form. Browsers discard a nested form, so its button submitted the order. The panel is now
  rendered above the checkout form, in both layouts, and stays open after a failed sign in.
- **Customers could not create an account at checkout.** When accounts are optional WooCommerce
  needs a "Create an account?" checkbox, and it was missing.
- **"Hand the address forms back to WooCommerce" repeated the email and order notes fields** in the
  Modern layout.
- **"Let theme template overrides win" could remove the payment methods and Place Order button.**
  The checkout form, order review, payment box, coupon and delivery templates are now one set: the
  theme's checkout form is used whole, or Kanzoo's is. The Kanzoo legal area, including a required
  consent checkbox, is printed in the theme's form too.
- **The theme's own mini cart was replaced with Kanzoo's** on every page after any cart change. The
  Kanzoo mini cart now has its own cart fragment, `div.kcp-mini-cart__content`.
- **Saving settings gave no confirmation.**
- **The "WooCommerce has newer templates" check never found anything**, because it looked for
  `Version:` and WooCommerce writes `@version`. It now works, and reports once, not once per
  template.
- The separate billing address dropdowns were plain, unsearchable lists.
- "Remember me" was drawn on top of the Login button.
- The order summary ran off the page in themes that float WooCommerce's order review.
- Checkout did not say which cart item was the problem when one blocked the order.
- An admin label was translated before WordPress was ready, which logged a notice.

### Changed

- Every replaced template was compared with WooCommerce 11.4.1 and brought up to date. That adds
  the missing extension hooks (including `woocommerce_cart_item_quantity`,
  `woocommerce_review_order_before_payment` and `woocommerce_review_order_after_payment`),
  order actions such as Pay and Cancel on the order page, and the "Copy address" link. Order
  actions are shown only to the signed in owner, because their links carry the order key.

### Added

- `tests/e2e/`: builds a throwaway store and drives it in a real browser, comparing the total shown
  with the total charged. See `docs/TESTING.md`.
- `Template_Loader::theme_owns_checkout()`.

## [1.3.4] — 2026-08-23

### Fixed

- **The checkout legal message was invisible on upgraded stores, with nothing to say why.**
  1.3.1 added a migration that leaves `legal.show_message` off when updating from before
  1.3.0, so an update could never add new wording to a checkout that was already live. That
  reasoning still holds — but it made a headline 1.3.0 feature silently absent, and the only
  place that hinted at it was a System Status row. A shop owner who configured their policy
  pages and saw nothing at checkout had no way to find out that a checkbox was off.
- The Secure Checkout caption and the older trust message stacked when both were enabled,
  showing two sentences that say the same thing. The trust message now stands down when the
  Secure Checkout block is carrying a caption.

### Added

- **A "what your checkout shows right now" panel at the top of Legal & Policies.** It states
  whether the legal message renders, and if not, exactly why — the setting is off, or no
  policy source resolves to a published page. It lists the policies that do resolve with
  their live URLs, lists the ones that do not with the specific reason for each, reports
  which consent mechanism is in force, and links straight to the WordPress privacy setting,
  the WooCommerce terms setting and the new-page screen.
- `Legal::status()`, the same diagnosis as structured data, for System Status and for
  anything else that needs it.
- Four more checks in `tests/settings-test.php` covering each reason the legal area can be
  empty: upgraded-and-switched-off, switched-on-and-rendering, switched-on-with-no-pages, and
  WooCommerce owning the consent checkbox.

## [1.3.3] — 2026-08-23

### Fixed

- **The interface rendered unstyled when placed with a page builder.** Asset detection only
  searched `post_content`, but Elementor, Beaver Builder, Oxygen, Bricks, SiteOrigin and
  Themify keep the page layout in post meta and leave `post_content` empty. A shortcode in an
  Elementor Shortcode widget was therefore invisible to detection, nothing was enqueued in
  `wp_head`, and the page rendered with no stylesheet at all — which also made every design
  setting look like it did nothing, because they are all custom properties in that
  stylesheet. Detection now reads the builder meta too, and `kcp_builder_meta_keys` adds
  your own.
- **The three policy page settings rendered no control whatsoever on a site with no published
  pages.** `wp_dropdown_pages()` returns an empty string rather than an empty `<select>` when
  there is nothing to list, so the field showed a label, its help text and nothing else — and
  because no input was posted, the value could not be set at all. It now falls back to a
  hidden field and says what to do.

### Added

- `tests/settings-test.php` — 12 checks against the three ways a setting can appear not to
  work: it renders no control (all 154 fields are now asserted to render one, on a site with
  content and on an empty one), it does not survive sanitising (all 154 are round tripped
  through the real sanitiser), or the stylesheet never reaches the page (detection is
  asserted for the classic editor, Elementor, Beaver Builder, Bricks and Oxygen, and asserted
  to stay quiet on a page with no Kanzoo shortcode).
- **System Status → Theme and page builders**: active theme and parent theme with versions,
  which page builders are active, which contexts were detected for the request, and the state
  of the two theme-conflict settings. These are the questions behind "it looks wrong on my
  theme".
- `docs/COMPATIBILITY.md` gains a payment gateway section documenting exactly which hooks and
  class names `checkout/payment.php` preserves, and why that means no gateway needs Kanzoo
  support; plus the page builder meta key table and a theme conflict section.

### Changed

- The test bootstrap gained post meta, attachments, and a `get_post()` that returns the post
  being rendered. Without those no test could describe a builder-built page, which is why
  this class of bug was reachable.

## [1.3.2] — 2026-08-23

### Fixed

- **Critical error on the shop page, and on any page rendering a WooCommerce template.**
  `Template_Loader::filter_template()` and `filter_template_part()` are hooked to
  `wc_get_template` and `wc_get_template_part`, and declared their parameters as `string` and
  `array` under `declare( strict_types = 1 )`. WordPress hooks are duck typed: any theme or
  plugin can fire a filter with whatever it holds, and passing `null` — from
  `wc_get_template_part( 'content', get_post_type() )`, from an unset variable, from a theme
  that omits a template path — became an uncaught `TypeError`. That is a white screen, or
  WordPress's "There has been a critical error on this website" in the middle of a product
  grid.

  Kanzoo does not swap any template on those pages, so it was crashing pages it had no
  business touching at all. All seven strictly typed hook callbacks are now untyped and
  validate their input instead, which is what `Frontend::filter_checkout_script_data()`
  already did correctly.

### Added

- `tests/frontend-test.php` — 29 checks establishing two guarantees nothing else covered:
  that Kanzoo is completely inert on the shop archive, a single product, a product category,
  the front page and the blog (no template swapped, no body class, no filtered content,
  nothing printed into `wp_head` or `wp_footer`), and that no hook callback can be crashed by
  an unexpected argument type. The second runs both ways: a fuzzer fires every registered
  callback with `null`, `false`, `true`, `0`, `''`, `array()`, `'0'` and a float across 472
  calls, and a static scan fails the build if any registered callback declares a typed
  parameter at all.

### Changed

- The test bootstrap's request predicates — `is_page()`, `in_the_loop()`, `is_main_query()`,
  and the WooCommerce conditional tags — now read from `$GLOBALS['kcp_request']` instead of
  returning a hard-coded `false`. They could not previously describe any front-end request,
  which is why no test had ever rendered a shop page.

## [1.3.1] — 2026-08-23

### Fixed

- **Fatal error on activation when two copies of the plugin are installed.** Uploading an
  update before deleting the previous folder leaves both installed, and WordPress loads both
  plugin files in the same request. The main plugin file declared two functions and three
  namespaced constants, so the second load was a `Cannot redeclare` fatal and WordPress
  reported "the plugin could not be activated because it triggered a fatal error".

  An early `return` could never have fixed this: PHP binds top level functions and constants
  when a file is *compiled*, not when it runs, so the declarations happened whether the guard
  returned or not. The main plugin file now declares nothing at all — every constant is
  defined at runtime with `define()`, and everything declarable moved to
  `includes/bootstrap.php`, which the guard can genuinely skip. A second copy now stops
  itself and explains the situation in an admin notice naming both paths, instead of taking
  the site down.

### Added

- `tests/activation-test.php` — 28 checks covering the ways activation can fatal, none of
  which the other suites could reach: loading the plugin file twice from two installed
  copies, the main file declaring anything that could collide, the main file using syntax
  newer than the PHP version it claims to support (which would be a parse error *before* its
  own version guard could run), and the version matching across all six places it is
  declared.
- A troubleshooting section explaining how to read the real error behind WordPress's generic
  activation message.

### Changed

- The version-consistency check is now enforced by a test rather than by remembering. It
  caught two files still on 1.3.0 while writing this release.

## [1.3.0] — 2026-08-21

### Added

- **Classic Checkout layout.** A second layout, selectable under Checkout → Checkout layout:
  address details on the left, one framed panel on the right holding the order, the shipping
  method, the payment methods and the place order button. Modern remains the default, so an
  existing store sees no change when it updates. `checkout/form-checkout.php` is now a
  dispatcher; the markup lives in `checkout/layout-modern.php` and `checkout/layout-classic.php`,
  both overridable from a theme.
- **Name field mode.** A single "Full name" field can replace the WooCommerce first/last pair.
  The form changes; the data model does not. The pair is repopulated inside
  `WC_Checkout::get_posted_data()` — after the checkout nonce is verified, before validation —
  so validation, the customer object, the order, emails, the admin order screen, the REST API
  and every payment gateway see a normal WooCommerce name. The exact text the customer typed is
  kept verbatim in `_kcp_billing_full_name` / `_kcp_shipping_full_name`, because splitting a
  name is lossy. A single word name is accepted: it becomes the first name and the last name is
  left empty, and the `kcp_full_name_parts` filter is available for gateways that reject an
  empty surname. First + last remains the default.
- **Legal & Policies.** One coherent system with its own admin screen. Privacy is inherited from
  WordPress and terms from WooCommerce unless a different page is chosen; a return and refund
  policy page can be selected. A policy that does not resolve to a published page is dropped
  rather than linked to nothing. Wording supports `{terms}`, `{privacy}` and `{returns}`
  placeholders, and the punctuation is tidied when a policy is omitted. Filters:
  `kcp_legal_policies`, `kcp_legal_message`, `kcp_legal_consent_label`,
  `kcp_legal_consent_required`.
- **One consent mechanism.** An optional required consent checkbox, validated server-side on
  `woocommerce_checkout_process` so the order is never created without it, and recorded on the
  order with a timestamp and the policy URLs accepted. When WooCommerce is already configured to
  require terms acceptance, its own checkbox is authoritative and Kanzoo adds none. Off by
  default, so updating never starts blocking orders on an existing store.
- **Secure checkout section.** Optional block with a heading, a media-library image, a maximum
  width and a caption. No payment marks are bundled: which cards or wallets a store accepts is
  decided by its gateways.
- **Order total in the place order button.** Optional. The figure is rendered server-side on
  every pass and WooCommerce replaces the whole `.woocommerce-checkout-payment` block through its
  own `update_order_review` fragment, so a change of shipping method, coupon, tax, fee, country
  or gateway brings back a freshly calculated total. Off by default.
- **Marketing consent is now persisted.** The checkbox existed but was never stored. It is never
  pre-checked, never required, recorded on the order either way, optionally on the customer
  account, and shown on the admin order screen. No external service is contacted;
  `kcp_marketing_optin_recorded` is there for mailing list integrations.
- **"Edit cart" link** in the checkout order summary. Quantities are shown, never edited:
  changing what is being bought belongs in the cart.
- System Status gains a **Checkout setup** section: active layout, name field mode, which
  policies actually resolve, which consent mechanism is in force, and the state of the
  total-in-button, secure block and marketing capture.
- `tests/checkout-layout-test.php` — 42 checks covering the classic layout and its field order,
  the name split, the posted-data round trip through WooCommerce's own filter chain, the single
  legal area, server-side consent enforcement without JavaScript, and the `wc_default` hand-back.

### Fixed

- **`wc_default` billing mode now means what it says.** It previously rendered a Kanzoo billing
  section with no selector, which is not WooCommerce's default behaviour. It now hands the
  address forms back to WooCommerce entirely — WooCommerce's own billing form and its native
  "Ship to a different address?" checkbox.
- **Duplicated legal paragraphs at checkout.** `checkout/payment.php` printed its own privacy
  text directly below WooCommerce's. There is now one authoritative legal area, and WooCommerce's
  checkout privacy paragraph is suppressed while it is showing.
- **The checkout filters were inert for customers without JavaScript.** WooCommerce processes a
  non-AJAX checkout submission from `wp_loaded`, long before any shortcode renders, so the
  template context was never active and the billing mirror never ran. The context is now restored
  from the session for that request.
- **The Legal settings group had no admin screen**, so it saved options nobody could reach. It
  now has its own page and tab, and the smoke test asserts that every settings group does.
- The live preview always drew the modern layout regardless of the setting, and showed sample
  legal text rather than the store's own. It now follows the layout and name field settings and
  renders the real legal message, secure block and button total.
- The test harness stubbed out `woocommerce_checkout_payment()` and never registered
  `woocommerce_order_review`, so `checkout/payment.php` and `checkout/review-order.php` were
  never exercised. Both now render for real in every scenario.

### Changed

- `checkout.privacy_text` and `checkout.terms_text` are deprecated. Both are kept and are used as
  fallback wording for the legal message, so existing sites keep their text.
- The classic ship-to-different-address control has its own label setting; reusing the delivery
  section title read as a heading rather than a question.
- Stylelint configuration now reflects the codebase's deliberate choices (single-line token
  declarations, font-name casing, `-moz-appearance`, and `max-width` media queries for Safari 15
  and earlier) instead of leaving 53 standing errors.

- `tests/upgrade-test.php` — 59 checks that run the real upgrade routine from 1.0.0, 1.0.1,
  1.1.0 and 1.2.0 and assert that every configured setting survives, every new key exists, and
  every customer-visible default matches the previous behaviour.

### Compatibility

Nothing changes for an existing installation. Every new setting defaults to the previous
behaviour, activation and upgrade only top up missing keys and never reset configuration, and no
database schema was added or altered.

One default is migrated rather than applied: the legal message is on for a fresh install, but an
upgrading store keeps it off unless it was already showing the legacy privacy text. Otherwise a
store with a WordPress privacy page — which is most of them — would find a new sentence on its
checkout after an update it did not ask for.

## [1.2.0] — 2026-08-03

### Fixed

- **Every design setting was inert on the front end.** The generated stylesheet declared its
  custom properties on `:root`, while the base stylesheet declares the same properties on
  `.kcp-page`. Because `.kcp-page` is a *closer ancestor* than `:root` for everything inside
  the wrapper, the base fallbacks always won and no colour, spacing, radius or typography
  setting — nor any preset — had any visible effect. The generated sheet is now scoped to
  `.kcp-page`, matching the base sheet, and the smoke test asserts the two selectors agree.
  This is why the plugin appeared to offer no real customisation.

### Added

- **Three further design presets, for six in total:** Compact Checkout (dense rows, narrow
  container), Premium Editorial (serif headings, warm paper, bronze accent) and Dark Summary
  (light form column against a deep summary panel).
- `color_summary_text` and `color_summary_muted` design tokens so a dark order summary stays
  readable without any preset overriding individual selectors.
- `tools/render-previews.php` and `tools/screenshot.mjs` — render the interfaces to standalone
  HTML and capture screenshots at 375/768/1024/1440 with the bundled Chromium, so design work
  can be reviewed without a WordPress install.
- `docs/screenshots/` — before/after captures at all four widths plus all six presets.

### Changed

- **Visual system pass.** Section headings drop to 17px with tighter tracking and a rhythm
  between sections; the column divider is a fading hairline instead of a full-height rule;
  selected radio cards use an accent ring and rail rather than a saturated fill, with a hover
  state; the order summary gains a hairline border, an uppercase eyebrow title and a much
  stronger total; line-item thumbnails and quantity badges are calmer; prices use tabular
  figures so columns align; gateway descriptions are indented against a rail instead of a
  full-bleed grey band; buttons gain a press state.
- The default accent moves to `#1a56db` and the default call to action to near-black
  `#111827`, which lifts the primary button from 4.66:1 to 16.1:1 contrast.
- Preview templates use `aria-disabled` rather than `disabled` for their decorative buttons,
  so the preview shows the true button colour instead of a 65% dimmed version.

## [1.1.0] — 2026-08-03

### Fixed

- **The "use a different billing address" option was missing at checkout.** The billing
  section was gated on `WC()->cart->needs_shipping_address()`, which is
  `needs_shipping() && ! wc_ship_to_billing_address_only()`. The selector therefore vanished
  whenever WooCommerce stopped collecting a delivery address — with **no shipping method
  reachable in any zone** (the most likely trigger in a live store), with **shipping disabled
  store-wide**, or with **"force shipping to the customer billing address"**. Billing
  behaviour is now driven by an explicit, configurable model instead of an implicit gate, and
  when WooCommerce genuinely collects only one address the reason is reported on the System
  Status screen instead of the section silently disappearing.
- **The billing fieldset ignored the `hidden` attribute.** `.kcp-billing-fields` also carries
  `.kcp-fields`, whose `display: grid` outranks the user-agent `[hidden] { display: none }`
  rule, so the fields stayed visible and the radio toggle had no visible effect. A
  `.kcp-page [hidden] { display: none !important }` rule now closes this for every element.
- **The desktop order summary shipped collapsed and unreachable.** With the default
  `mobile_summary: collapsed`, `form-checkout.php` wrote the `hidden` attribute on every
  viewport while the reveal button is `display:none` above the mobile breakpoint — so line
  items, the discount field and the totals were invisible on desktop. The collapse is now a
  CSS class scoped to the mobile media query and is never applied server-side.
- The billing choice is now read from the serialised `post_data` that WooCommerce sends during
  `update_order_review`, so the selection survives AJAX refreshes and validation errors.

### Added

- **Checkout → Billing address behaviour** setting with five modes: selector with "same as
  delivery" preselected (default), selector with "different billing" preselected, always show
  the full billing form, always use the delivery address, and use WooCommerce default
  behaviour.
- Configurable billing labels: section title, "same as delivery" label, "different billing
  address" label, and an optional helper sentence.
- System Status now reports the shipping destination setting, the enabled shipping method
  count, and whether the billing selector is showing — with the exact reason when it is not.
- `kcp_checkout_billing_mode` and `kcp_checkout_show_billing_selector` filters.
- **`tests/checkout-billing-test.php`** — 56 checks that render the real checkout chain
  (`WC_Shortcode_Checkout::output()` → `wc_get_template()` → Kanzoo templates) across seven
  cart shapes and all five billing modes, asserting selector visibility, delivery/billing
  field collection, absence of duplicate field ids, and that the summary is never hidden
  server-side. It reproduces every defect fixed above.
- `docs/CURRENT-PLUGIN-AUDIT.md` — full audit of the 1.0.1 source.

### Accessibility

- The billing radios now carry `aria-controls` and `aria-expanded` pointing at the fieldset
  they reveal, and focus moves to the first billing field when a separate address is chosen.
- The order summary toggle's `aria-expanded` can no longer disagree with the visual state on
  desktop.

## [1.0.1] — 2026-08-03

### Fixed

- **Plugin could not be activated — fatal error.** The autoloader applied both an
  underscore-to-hyphen conversion *and* a camelCase splitter to class names, so every class
  with an underscore or an acronym resolved to a file that does not exist:
  `Page_Manager` → `class-page--manager.php`, `CSS_Generator` → `class-c-s-s--generator.php`.
  Activation calls `Page_Manager::snapshot_original_pages()`, which raised
  `Class "Kanzoo\CommercePages\Page_Manager" not found`. Five classes were affected:
  `Page_Manager`, `Template_Loader`, `CSS_Generator`, `System_Status` and `Settings_Page`.
  Class names follow the WordPress underscore convention, so the slug conversion is now a
  plain lowercase plus underscore-to-hyphen.

### Security

- **Custom CSS: `@import` was not stripped for users without `unfiltered_html`.** The filter
  only matched `@import` when immediately followed by `:` or `(`, so the common
  `@import url("//host/x.css");` form passed through and could pull in remote CSS. `@import`
  at-rules are now removed in full, along with `expression()`, `behavior`, `binding` and
  script-like URL schemes. Unsafe `data:` URIs are neutralised while image data URIs are kept.
- Closing `</style>` sequences are now stripped for **all** users, including those with
  `unfiltered_html`, so stored CSS can never break out of the style element.

### Changed

- The restricted custom CSS filter no longer strips `>`, which was silently breaking child
  combinators (`.a > .b`) for users without `unfiltered_html`. Only `<` is removed, which is
  enough to make tag formation impossible and has no meaning in CSS.

### Added

- **`tests/smoke-test.php`** — a dependency-free smoke test that loads the plugin against
  minimal WordPress and WooCommerce stubs and runs 90 checks: class autoloading, activation
  and deactivation, the settings schema, sanitising (including hostile CSS), CSS generation,
  settings import/export, template resolution, every admin screen, every settings group, the
  setup wizard, all four preview templates and the shortcode guards. Run with
  `composer test` or `php tests/smoke-test.php`; it exits non-zero on failure. This test
  reproduces the 1.0.0 activation fatal, so the regression cannot return unnoticed.

## [1.0.0] — 2026-08-03

Initial release.

### Added

**Interfaces**

- Split checkout: contact, delivery, shipping methods, billing choice and payment in the left
  column, sticky order summary on the right, collapsible summary on mobile.
- Cart with stepper quantity controls, optional AJAX quantity and removal, sticky totals card,
  shipping calculator, coupon field and a designed empty state.
- My Account with sidebar or tab navigation, dashboard summary cards, responsive order cards,
  designed login and registration, and support for endpoints added by other plugins.
- Order tracking with a status timeline, shipment tracking hooks and customer facing notes.
- Matching order received (thank you) page, order details and view-order designs.
- Mini cart shortcode wired to the WooCommerce cart fragments.

**Shortcodes**

- `[kanzoo_checkout]`, `[kanzoo_cart]`, `[kanzoo_my_account]`, `[kanzoo_order_tracking]`,
  `[kanzoo_mini_cart]`, each with validated attributes that override global settings per
  instance.

**Pages**

- Setup wizard: create or adopt pages, apply a preset, assign WooCommerce pages, or skip.
- Method A page assignment and Method B scoped content replacement.
- Snapshot of the original WooCommerce page ids, restored on deactivation or on demand.
- Regenerate missing pages and shortcodes; no page is ever deleted.

**Customisation**

- Full design system: 17 colours, typography, radii, shadows, spacing, container width,
  input and button heights, mobile breakpoint, custom CSS.
- Per interface settings for layout, toggles and every user facing string.
- Three original presets: Modern Split, Minimal Checkout, Soft Commerce.
- Live preview at desktop, tablet and mobile widths, with debounced token updates.
- Export, import, section reset and global reset.

**Platform**

- High-Performance Order Storage compatibility declared and implemented.
- Scoped WooCommerce template overrides that leave every other page untouched.
- Conditional asset loading, cached generated stylesheet with version busting, minified builds.
- Full internationalisation with the `kanzoo-commerce-pages` text domain, RTL stylesheet and
  WooCommerce locale aware address fields.
- System Status report with a copy and download button.
- Documented `kcp_` actions and filters for developers.

### Security

- Capability and nonce checks on every admin screen, action and AJAX endpoint.
- Typed sanitising schema; unknown keys dropped on save and on import.
- Tiered custom CSS filtering based on the `unfiltered_html` capability.
- Order tracking authorisation delegated to WooCommerce's order id + billing email pairing.
- No custom SQL, no custom tables, no card data, no secrets in the system report.

### Known limitations

- WooCommerce Cart and Checkout Blocks are not supported; incompatibility is declared and the
  administrator is warned before a block page is replaced.
- No runtime testing has been performed yet — see `docs/TESTING.md` and
  `docs/KNOWN-LIMITATIONS.md`.
- No automated test suite ships with this release.

[1.0.0]: https://github.com/kanzooglobal/Wordpress-Plugins/releases/tag/v1.0.0
