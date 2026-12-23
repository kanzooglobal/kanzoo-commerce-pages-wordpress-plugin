# Settings reference

Everything is under **Kanzoo Commerce** in the admin menu. The tabs are the screens; every screen is
one form with one Save button that stays in view.

## How the screens work

* **Sections.** Settings that belong together stand together, the most used ones first. The heading and
  a sentence are always in view. Rarely used sections are folded: click *Show … settings*.
* **Only what counts is shown.** A setting that has no effect at the moment, for example one of Classic
  Checkout while Modern Checkout is chosen, is hidden, and the section says how many there are and why.
  *Show them* brings them back. Hidden settings keep their value.
* **Remarks in blue** say when something outside the plugin decides, such as coupons that are switched
  off in WooCommerce, with a link to the place.
* **Unsaved changes.** The bar at the bottom says *Not saved yet* and offers *Undo changes*. Leaving the
  screen with unsaved changes asks first. After saving, you are back where you were.
* **Empty text fields** show the standard text in gray. That is what customers see.
* Without JavaScript everything still works: all settings are shown, each with the sentence that says when
  it counts.

## Reset and undo

*Start again*, at the end of every screen, puts the settings of that screen back to their standard values.
Your own CSS and your pages stay as they are. Tools has *Reset all Kanzoo settings*, which includes your
own CSS.

Before a reset, a preset, an import or a run of the setup wizard, the plugin keeps a copy of all settings.
**Undo** is in the message right after it, and on the Tools screen until the next such change. Undo itself
can be undone.

## Live preview

The preview beside the settings shows the shop's real page: your theme, your header and footer, your page
builder, with sample products in the cart. It turns to the page and the part that you are editing.

* Widths: desktop (1280 pixels or more), tablet (820) and phone (390). The page is laid out at that
  width and then scaled down to fit the panel, so it looks the way a customer sees it.
* Changes appear while you type, before you save. Unsaved changes are kept on the server for 15
  minutes, for you alone, and nothing on the public site changes.
* Links, forms and orders are switched off inside the preview. It does not touch your own cart, sends
  no e-mail and creates no order. Only users who can manage WooCommerce can open it.
* A sample page is shown instead, with the reason, when the real one cannot be: no page is assigned,
  the shop forbids being shown in a frame, or the page takes too long.

## All settings

Every value is checked against a typed schema when it is saved; anything not declared there is discarded.
They are stored in one option, `kcp_settings`, as group and key (last column). The group is not always the
screen: the payment logos are stored in `legal` and shown on the Checkout screen. Which pages the plugin
uses is stored apart (`kcp_pages`, `kcp_original_pages`, `kcp_page_mode`), so a preset, a reset or an import
can never change them.

<!-- list of settings: written by tools/settings-doc.php, do not edit -->

### Design

**Main colors** — The colors customers notice first. For a complete ready-made look, use Presets.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Button color | The big buttons: place the order, go to checkout, log in. | `design.color_button_bg` |
| Color of the words on buttons | Choose a color that is easy to read on the button. | `design.color_button_text` |
| Button color under the mouse | Change it together with the button color. A slightly darker shade works well. | `design.color_button_hover` |
| Link and highlight color | Links, ticks, the chosen delivery and payment method, icons and the open menu item. | `design.color_accent` |

**Font and text size** — How the letters look on every Kanzoo page.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Font | Choices: The standard font of the customer’s device (fastest) (standard); The same font as my theme; Helvetica / Arial; Georgia (classic, with serifs); Typewriter style; Rounded; A font I name myself; A Google font. | `design.font_family` |
| Font name | Your theme must already load this font, or it must be on the customer’s device. Example: "Inter", Helvetica, sans-serif Used when the font is “A font I name myself”. | `design.font_family_custom` |
| Name of the Google font | Exactly as on fonts.google.com, for example Inter or Open Sans. Check that the font has the letters of your language. Used when the font is “A Google font”. | `design.google_font_family` |
| Load the font from Google for my customers | Standard: off. Until you tick this, no request is made to Google and customers see the standard font. Some countries require you to mention Google Fonts in your privacy policy. Used when the font is “A Google font”. | `design.google_font_enable` |
| Font thicknesses to load | Leave as it is if you are not sure. 400 is normal, 700 is bold. Used when the font is “A Google font”. | `design.google_font_weights` |
| Text size | 11 to 22, standard 15. | `design.font_size_base` |
| Size of section titles | 13 to 44, standard 17. For example “Delivery” and “Payment”. The large page titles have their own size. | `design.font_size_heading` |

**Corners and shadow** — 0 gives square corners, a higher number gives rounder ones.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Rounded corners of buttons | 0 to 60, standard 8. | `design.radius_button` |
| Rounded corners of fields | 0 to 40, standard 8. Also the items of the account menu. | `design.radius_input` |
| Rounded corners of boxes | 0 to 40, standard 10. Address, payment and summary boxes, messages and tables. | `design.radius` |
| Shadow under boxes and buttons | Choices: None (standard); Light; Medium; Strong. | `design.shadow` |

**Text, background and line colors** — Normal text, titles, boxes, fields and the thin lines around them.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Text color |  | `design.color_text` |
| Title color |  | `design.color_heading` |
| Small text color | Dates, field names and explanations. | `design.color_text_muted` |
| Background behind the Kanzoo part of the page | Only the part Kanzoo draws. The rest of the page belongs to your theme. | `design.color_page_bg` |
| Background of boxes | Address, delivery and payment boxes, and the boxes in My Account. | `design.color_content_bg` |
| Background of fields |  | `design.color_input_bg` |
| Lines and frames |  | `design.color_border` |

**Order summary colors** — For a summary that stands out from the page. Change the three together, so the text stays readable.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Summary background | Also used for the cart total, table headings and messages. | `design.color_summary_bg` |
| Summary text | Choose a light color when the background is dark. | `design.color_summary_text` |
| Summary small text | Choose a light color when the background is dark. | `design.color_summary_muted` |

**Message and small detail colors** — Success, warning and error messages, and the small number on product pictures.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Success | For example “Coupon applied” and completed orders. | `design.color_success` |
| Warning | Orders waiting for payment, products on backorder. | `design.color_warning` |
| Error | Missing or wrong information, failed orders. | `design.color_error` |
| Quantity badge and small details | The small number on product pictures, and a few details such as the “Update cart” link. | `design.color_secondary` |

**Page width and spacing** — How wide the pages are, how much room there is between things, and when a page changes to one column.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Page width | Choices: Up to the width I choose (standard); As wide as my theme allows. Your theme can still make the page narrower. | `design.page_width_mode` |
| Greatest page width | 720 to 1800, standard 1160. A theme with a narrower page wins over this number. A few themes, such as Twenty Twenty-One, set the width of every page themselves; then this changes nothing. Not used while the page is as wide as the theme allows. | `design.container_width` |
| Change to one column below this width | 480 to 1000, standard 900. Counts the room your theme gives the page, not the size of the screen. A sidebar makes that room smaller. | `design.mobile_breakpoint` |
| Space between the two columns | 0 to 160, standard 64. Modern Checkout and cart only. On most pages it stops growing at about 70. | `design.column_gap` |
| Height of a header that stays in view | 0 to 300, standard 0. For themes whose header stays at the top while scrolling. The order summary and the cart totals then stop below it. Leave it at 0 when nothing is covered. | `design.header_height` |
| Space between the parts of the checkout | 8 to 96, standard 32. Checkout only. | `design.section_spacing` |
| Space between fields | 4 to 40, standard 12. | `design.field_spacing` |
| Height of fields | 34 to 72, standard 48. At the checkout a field is never lower than about 48, because its name stands inside it. | `design.input_height` |
| Height of buttons | 36 to 80, standard 52. | `design.button_height` |

**Text thickness and line spacing** — Fine-tuning. The standard values suit most shops.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Thickness of the text | Choices: Light (300); Normal (400); Slightly bold (500); Half bold (600). | `design.font_weight_base` |
| Thickness of titles | Choices: Slightly bold (500); Half bold (600); Bold (700); Extra bold (800). | `design.font_weight_heading` |
| Space between lines of text | 1 to 2.4, standard 1.5. 1.5 is normal. | `design.line_height` |

**Theme problems and your own CSS** — Only when your theme disturbs the Kanzoo pages, or when a developer gives you CSS code to paste.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Extra protection against theme styles | Standard: off. Try this when titles, spacing or tables look wrong on Kanzoo pages. Often it changes nothing. | `design.style_isolation` |
| Switch off the theme’s own checkout styles | Standard: off. Leaves out theme style files with “checkout” in their name, on Kanzoo pages only. Most themes have none, and then this changes nothing. | `design.dequeue_theme_checkout_styles` |
| Your own CSS | Used on every page with a Kanzoo part, after all other Kanzoo styles. | `design.custom_css` |

### Checkout

**Checkout design** — Start here: this choice decides which of the other settings are used. The settings of the other design are kept.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Checkout design | Choices: Modern Checkout (standard); Classic Checkout. | `checkout.layout_mode` |

**Order button** — The button that places the order. Its color is under Design → Main colors.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Words on the order button | For cash on delivery, “Place order” fits better than “Pay now”. Some payment methods show their own words. | `checkout.button_text` |
| Show the total on the button | Standard: off. The total follows delivery, coupons, taxes and currency. | `checkout.button_show_total` |

**What you ask the customer** — Name, company, notes and the billing address. Some other fields are set in WooCommerce: see the box below.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Name | Choices: Two fields: first name and last name (standard); One field: full name. With one field, the last word becomes the last name on the order, and the exact text is kept too. Customers who type one word have no last name on the order. | `checkout.name_mode` |
| Ask for order notes | Standard: on. A free text field, for example for delivery instructions. | `checkout.show_order_notes` |
| Ask for a company name | Standard: off. Off removes the field, even when WooCommerce makes it required. | `checkout.show_company` |
| Billing address | Choices: Ask, with “same as delivery address” chosen (standard); Ask, with “different billing address” chosen; Always show both addresses; Do not ask: use the delivery address; Use the address forms of WooCommerce. When nothing is delivered, customers fill in one address only. A customer whose account has another billing address starts with that address. Used by Modern Checkout only. Classic Checkout always asks for the billing address and offers a box for another delivery address. | `checkout.billing_mode` |

**Order summary** — The list of products with the total.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Show product pictures | Standard: on. | `checkout.show_thumbnails` |
| Show the quantity on the picture | Standard: on. Used when “Show product pictures” is on. | `checkout.show_qty_badge` |
| Show the coupon box | Standard: on. | `checkout.show_coupon` |
| Show a link back to the cart | Standard: on. Used by Classic Checkout only. | `checkout.show_edit_cart` |
| Words of the link back to the cart | Used by Classic Checkout when “Show a link back to the cart” is on. | `checkout.edit_cart_text` |

**Columns and place of the order summary** — One or two columns, which side the summary is on, and what phones show.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Number of columns | Choices: Two: form and order summary side by side (standard); One: everything below each other. Phones always get one column. Used by Modern Checkout only. | `checkout.layout` |
| Width of the form | 30 to 75, standard 55. The order summary gets the rest, but never less than 360 pixels. Used by Modern Checkout with two columns. | `checkout.col_left_width` |
| Show the order summary on the left | Standard: off. Used only with two columns. | `checkout.reverse_columns` |
| Keep the order summary in view while scrolling | Standard: on. Used by Modern Checkout with two columns. | `checkout.sticky_summary` |
| Order summary on phones | Choices: Above the form, closed: customers tap to open it (standard); Above the form, open; Below the form, always open. Used by Modern Checkout only. | `checkout.mobile_summary` |

**Payment logos and security message** — What tells customers that paying in your shop is safe.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Show a panel with your payment logos | Standard: off. A title, a picture and one sentence. Modern Checkout shows it in the order summary, and on phones under the order button. Classic Checkout shows it under the payment methods. | `legal.secure_enable` |
| Title of the panel | Used when “Show a panel with your payment logos” is on. | `legal.secure_heading` |
| Picture with payment logos | One picture from your media library with the logos of the payment methods your shop really accepts. Used when “Show a panel with your payment logos” is on. | `legal.secure_image_id` |
| Width of the picture | 80 to 900, standard 320. A smaller picture is enlarged to this width and can look blurred. Used when the panel with payment logos is on and has a picture. | `legal.secure_image_width` |
| Sentence in the panel | Used when “Show a panel with your payment logos” is on. | `legal.secure_caption` |
| Show a one-line security message | Standard: on. Below the total in the order summary. Used by Modern Checkout, and only while the panel with payment logos is off: the panel takes its place. | `checkout.show_trust` |
| Words of the security message | Used by Modern Checkout when “Show a one-line security message” is on and the panel with payment logos is off. | `checkout.trust_text` |
| Show the logos that payment methods bring along | Standard: on. Cash on delivery and bank transfer have no logo of their own. | `checkout.show_payment_icons` |

**Logo and page title** — What stands at the top of the checkout.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Show a logo | Standard: off. | `checkout.show_logo` |
| Logo | Used when “Show a logo” is on. | `checkout.logo_id` |
| Logo width at most | 40 to 480, standard 150. A smaller picture is not enlarged. Used when “Show a logo” is on. | `checkout.logo_width` |
| Page title | Leave empty for no title, for example when your theme already shows one. | `checkout.heading_text` |
| Show the steps: Cart, Details, Payment | Standard: on. | `checkout.show_breadcrumb` |

**Log in link and newsletter** — The link for customers with an account, and the box to receive news by email.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Show a log in link | Standard: on. For customers who are not logged in. On this page it replaces the WooCommerce setting for a log in link. | `checkout.show_signin` |
| Words of the log in link | Used when “Show a log in link” is on. | `checkout.signin_text` |
| Ask if you may send news by email | Standard: on. The answer is saved on the order. Kanzoo sends no emails and adds nobody to a mailing list. | `checkout.show_marketing` |
| Words beside the news box | Used when “Ask if you may send news by email” is on. | `checkout.marketing_label` |
| Also save the answer in the customer’s account | Standard: off. Only useful with a newsletter plugin or a developer who reads it. Used when “Ask if you may send news by email” is on. | `checkout.marketing_save_user` |

**Titles and other words** — In the order the customer reads them. Use this to write your checkout in your own language. An empty field shows the standard text, in gray.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Title: contact | Used by Modern Checkout with the Kanzoo address forms. | `checkout.contact_title` |
| Sentence below “Contact” | Leave empty for no sentence. Used by Modern Checkout with the Kanzoo address forms. | `checkout.contact_help` |
| Title: delivery address | Used by Modern Checkout with the Kanzoo address forms. | `checkout.delivery_title` |
| Title: billing address | Not used while “Billing address” is set to the address forms of WooCommerce. | `checkout.billing_title` |
| Sentence below “Billing address” | Leave empty for no sentence. Not used while “Billing address” is set to the address forms of WooCommerce. | `checkout.billing_help` |
| Choice: same address | Used by Modern Checkout when customers are asked which billing address to use. | `checkout.billing_same_label` |
| Choice: different address | Used by Modern Checkout when customers are asked which billing address to use. | `checkout.billing_different_label` |
| Box: deliver to another address | Used by Classic Checkout only. | `checkout.ship_different_label` |
| Title: delivery methods |  | `checkout.shipping_title` |
| Title: order notes | Used when you ask for order notes, or when another plugin adds a field in the same place. The address forms of WooCommerce have a title of their own. | `checkout.notes_title` |
| Title: payment |  | `checkout.payment_title` |
| Show a sentence beside “Payment” | Standard: on. | `checkout.show_payment_help` |
| Sentence beside “Payment” | Used when “Show a sentence beside “Payment”” is on. | `checkout.payment_help` |
| Title: order summary | On phones Modern Checkout shows a button, “Show order summary”, instead, unless the summary is always open below the form. | `checkout.summary_title` |

**Background picture** — A picture behind the whole checkout. It can make the text harder to read.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Picture | Shown behind the checkout, the order payment page and the thank-you page. | `checkout.bg_image_id` |
| Size of the picture | Choices: Fill the whole checkout (standard); Show the whole picture; Original size. Used once a picture is chosen. | `checkout.bg_size` |
| Part that stays visible | Choices: Middle (standard); Top; Bottom; Left; Right. Used once a picture is chosen. | `checkout.bg_position` |
| Repeat the picture | Choices: No (standard); In all directions; Side by side; Below each other. Used when the picture does not fill the whole checkout. | `checkout.bg_repeat` |
| Strength of the picture | 0 to 1, standard 1. 0 is invisible, 1 is full strength. About 0.15 keeps the text easy to read. Used once a picture is chosen. | `checkout.bg_opacity` |

**Checkout opened with an empty cart** — Rarely seen: WooCommerce normally sends these customers to the cart page. The text they usually see is under Cart → When the cart is empty.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Message |  | `checkout.empty_cart_text` |
| Words on the button |  | `checkout.empty_cart_button_text` |
| Where the button goes | Leave empty for the shop page. | `checkout.empty_cart_button_url` |

### Cart

**How the cart looks** — The products and the box with the total.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Place of the total | Choices: Beside the products (standard); Below the products. Phones always show it below. | `cart.layout` |
| Keep the total in view while scrolling | Standard: on. Used when the total stands beside the products. | `cart.sticky_totals` |
| Size of the product pictures | 48 to 200, standard 88. On computers and tablets. Phones have a fixed size. | `cart.image_size` |
| Changing the quantity | Choices: With + and − buttons (standard); Type a number. | `cart.qty_style` |

**What customers can do in the cart** — Switch parts on or off.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Save a new quantity at once | Standard: on. Off: customers have to press “Update cart”. | `cart.ajax_updates` |
| Show the coupon box | Standard: on. | `cart.show_coupon` |
| Let customers estimate the delivery cost | Standard: on. | `cart.show_shipping_calculator` |
| Suggest other products | Standard: off. Shows the “cross-sells” you set on a product, under Linked Products. Without them nothing shows. | `cart.show_cross_sells` |

**Title, button and link** — An empty field shows the standard text, in gray.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Page title |  | `cart.heading_text` |
| Words on the button to the checkout | Also used in the small cart. | `cart.checkout_button_text` |
| Words of the link back to the shop |  | `cart.continue_text` |
| Where the link back to the shop goes | Leave empty for the shop page. The button of the empty cart goes there too, unless you set another page for it. | `cart.continue_url` |

**When the cart is empty** — What customers see before they have added a product.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Title | Also used in the small cart. | `cart.empty_text` |
| Sentence below the title |  | `cart.empty_subtext` |
| Words on the button |  | `cart.empty_button_text` |
| Where the button goes | Leave empty for the same page as the link back to the shop. | `cart.empty_button_url` |

### My Account

**Account menu** — The list with Orders, Addresses and so on.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Place of the menu on computers | Choices: Beside the page (standard); Above the page. | `account.nav_style` |
| Side of the menu | Choices: Left (standard); Right. Used when the menu stands beside the page. | `account.sidebar_position` |
| Menu on phones | Choices: A button that opens the list (standard); A row to swipe. | `account.mobile_nav` |
| Show icons in the menu | Standard: on. | `account.nav_icons` |

**First page after logging in** — The greeting stands on every account page, the rest on the first page only.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Greeting | Write {name} where the name of the customer should appear. | `account.greeting_text` |
| Show the boxes: orders, downloads, addresses, account | Standard: on. | `account.show_dashboard_cards` |
| Number of latest orders | 0 to 20, standard 3. 0 hides the list. | `account.recent_orders` |

**Page to log in or register** — What customers see before they are logged in.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Log in and register forms | Choices: Side by side (standard); One at a time, with two tabs. | `account.auth_layout` |
| Title of the log in form |  | `account.login_heading` |
| Title of the register form |  | `account.register_heading` |

**Rename the menu items** — Give the items of the account menu your own names.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Your own names | Leave a field empty to keep the name shown in gray. The titles of the pages do not change. | `account.nav_labels` |

### Tracking

**Form to look up an order** — The page customers open to find their order. An empty field shows the standard text, in gray.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Title |  | `tracking.heading` |
| Explanation |  | `tracking.instructions` |
| Words on the button |  | `tracking.button_text` |

**What customers see about their order** — After they have found it.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Show the steps of the order | Standard: on. From “Order placed” to “Completed”. | `tracking.show_timeline` |
| How the steps are marked | Choices: Icons (standard); Dots; Numbers. Used when “Show the steps of the order” is on. | `tracking.timeline_style` |
| Show the messages you sent about the order | Standard: on. The notes to the customer that you write on the order. | `tracking.show_notes` |
| Show product pictures | Standard: on. Also changes the thank-you page and the orders in My Account. | `tracking.show_images` |
| Show the note the customer wrote with the order | Standard: on. Only customers who are logged in and look at their own order see it. | `tracking.show_customer_note` |
| Show the addresses | Standard: on. Only customers who are logged in and look at their own order see them. Someone who types an order number and email never does. | `tracking.show_addresses` |

### Legal

**Your policy pages** — The pages the checkout links to. The box above shows what customers see now.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Privacy policy | Choices: The privacy page set in WordPress (standard); Another page; No link. | `legal.privacy_source` |
| Privacy policy page | Used when you choose “Another page” above. | `legal.privacy_page` |
| Terms and conditions | Choices: The terms page set in WooCommerce (standard); Another page; No link. | `legal.terms_source` |
| Terms and conditions page | Used when you choose “Another page” above. | `legal.terms_page` |
| Return and refund policy page | WooCommerce creates this page as a draft: publish it first. “Not set” means no link. | `legal.returns_page` |

**Sentence above the order button** — One sentence with links to the policy pages.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Show a sentence with links to your policies | Standard: on. Shows when at least one policy page is published. It replaces the privacy text of WooCommerce. | `legal.show_message` |
| Your own sentence | Leave empty for the standard sentence. Write {terms}, {privacy} and {returns} where the links should appear. Used when “Show a sentence with links to your policies” is on. | `legal.message` |
| Older text for this sentence | From before version 1.3. Customers see it while “Your own sentence” is empty. To use one place only, copy the words there, with {privacy} and {terms} where the links go, and empty this field. Used when “Show a sentence with links to your policies” is on. | `checkout.privacy_text` |
| Second older text for this sentence | From before version 1.3. Customers see it only while “Your own sentence” and the older text above are empty. Used when “Show a sentence with links to your policies” is on. | `checkout.terms_text` |

**Box the customer must tick** — When this is on, orders are refused until the box is ticked.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Customers must tick a box to accept your policies | Standard: off. Off is normal. On: nobody can order without ticking it. | `legal.require_consent` |
| Words beside the box | Leave empty for the standard text. {terms}, {privacy} and {returns} work here too. Used when “Customers must tick a box to accept your policies” is on. | `legal.consent_label` |
| Message when the box is not ticked | Leave empty for the standard text. Used when “Customers must tick a box to accept your policies” is on. | `legal.consent_error` |

### Tools → Advanced

**Technical settings** — Leave these as they are unless support asks you to change one.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Use the shop pages of my theme when it has its own | Standard: off. If your theme has its own checkout form, it replaces the whole Kanzoo checkout, and most settings on the Checkout screen stop working. | `advanced.respect_theme_templates` |
| Load the Kanzoo styles on every page of the site | Standard: off. Makes other pages slower. Only for a Kanzoo page that appears without its design. | `advanced.load_assets_everywhere` |
| How the design reaches the browser | Choices: As a file (recommended) (standard); Inside every page. Customers see no difference. Change it only when support asks. | `advanced.css_mode` |
| Use the small, fast versions of the Kanzoo files | Standard: on. Leave this on. Off is only useful for a developer who looks for a fault. | `advanced.use_minified_assets` |

**If you delete this plugin** — Decide what happens to your settings.

| Setting | What to know | Stored as |
| --- | --- | --- |
| Delete all Kanzoo settings together with the plugin | Standard: off. Also forgets which pages Kanzoo uses. The pages themselves, orders and customers always stay. | `advanced.remove_data_on_uninstall` |

<!-- end of the list -->

Two settings of earlier versions never had an effect and are not shown any more: `design.color_primary`
(“Primary colour”) and `checkout.col_right_width` (“Right column width”; the summary gets the room the form
leaves). Their values are kept, in exports too.

## Good to know

**Fonts.** Nothing is requested from Google unless the font is “A Google font” *and* loading it is allowed.

**When a page changes to one column.** The width is compared with the room the theme gives the page, not
with the size of the screen: a page next to a sidebar changes sooner. It goes up to 1000 pixels, so that a
computer always gets two columns.

**Your own CSS** is loaded after the design and is stronger than the theme. Use the class of the part to
change, such as `.kcp-section__title { … }`; a rule for every `h2` stays weaker than the Design settings.
Rules for Kanzoo pages belong here: the same rule in the theme's Additional CSS may lose. For users without
`unfiltered_html`, risky parts are taken out when they change the field.

**One field for the name.** WooCommerce still receives a first and a last name; the exact text the
customer typed is stored on the order in `_kcp_billing_full_name`. A one-word name is accepted and leaves
the last name empty — see `kcp_full_name_parts` in `docs/HOOKS.md` if a gateway rejects that.

**Quantities** are shown in the order summary but cannot be changed at checkout; that belongs in the cart.

**Total on the order button.** It comes from WooCommerce's own refresh of the order summary, so it stays
right when delivery, coupons, taxes, fees or the currency change.

**Newsletter.** The box is never ticked in advance and never required. The answer is stored on the order
and shown there. No outside service is contacted.

**Policies.** The Legal screen opens with a box that says what your checkout shows now and, when it shows
nothing, why. A page that is not published is left out, so the checkout never has a link that goes nowhere.
Updating from a version before 1.3.0 leaves the sentence switched off, so an update never adds words to a
checkout that was already live.

**The box customers must tick** is checked on the server (`woocommerce_checkout_process`), so no order is
made without it. When WooCommerce asks customers to accept your terms itself, its box is used and Kanzoo
adds none: nobody is asked twice.

**Old texts.** `checkout.privacy_text` and `checkout.terms_text`, from before 1.3.0, are used as the sentence
above the order button when there is no newer one. Only shops that wrote something there see them, on the
Legal screen.

## Tools

* **Regenerate missing pages** makes deleted Kanzoo pages again and puts a removed shortcode back.
* **Clear generated CSS cache** is for when a cache serves an old stylesheet.
* **Export and import settings.** A file from an older version is brought up to date while it is imported.
  The cart, checkout, account and tracking pages are not in the file, so it can be used in another shop. Pictures and
  policy pages of another shop are taken over only when this shop has the same ones; the message says where to look.
* **Undo the last large change** — see above.

## Presets

Six designs, each defining the complete look — colors, fonts, corners, spacing, widths and cart and
checkout layout.

| Preset | Character |
| --- | --- |
| Modern Split | Two clean columns, a neutral summary that stays in view, near-black button. The standard. |
| Minimal Checkout | White throughout, generous spacing, almost square corners. |
| Soft Commerce | Pale lavender background, rounded cards, soft shadows, roomier spacing. |
| Compact Checkout | Tighter rows, slightly smaller text and fields, a narrower page. |
| Premium Editorial | Serif text, warm paper background, bronze accent. |
| Dark Summary | Light form column against a deep summary panel. |

A preset never changes your words, your pages or the tracking page. Rendered examples of all six are in
`docs/screenshots/`.
