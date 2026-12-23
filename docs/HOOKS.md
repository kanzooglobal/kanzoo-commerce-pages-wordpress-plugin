# Developer hook reference

Every hook is prefixed `kcp_`. WooCommerce's own hooks are all still fired by the Kanzoo
templates, in the same order as the stock templates, so existing integrations keep working.

## Actions

### Page level

| Hook | Fired | Parameters |
| --- | --- | --- |
| `kcp_before_checkout` | Inside the checkout wrapper, before any markup | — |
| `kcp_after_checkout` | Inside the checkout wrapper, after the markup | — |
| `kcp_before_cart` | Inside the cart wrapper, before the cart | — |
| `kcp_after_cart` | Inside the cart wrapper, after the cart | — |
| `kcp_before_account` | Inside the account wrapper | — |
| `kcp_after_account` | Inside the account wrapper | — |
| `kcp_before_order_tracking` | Inside the tracking wrapper | — |
| `kcp_after_order_tracking` | Inside the tracking wrapper | — |

```php
add_action( 'kcp_before_checkout', function () {
	echo '<p class="my-checkout-banner">Free returns within 30 days.</p>';
} );
```

### Checkout sections

| Hook | Fired |
| --- | --- |
| `kcp_before_contact_section` / `kcp_after_contact_section` | Around the contact section |
| `kcp_before_delivery_section` / `kcp_after_delivery_section` | Around the delivery section |
| `kcp_before_billing_section` / `kcp_after_billing_section` | Around the billing section |
| `kcp_before_shipping_methods` / `kcp_after_shipping_methods` | Around the shipping method cards |
| `kcp_before_payment_methods` / `kcp_after_payment_methods` | Around the payment section |
| `kcp_before_order_summary` / `kcp_after_order_summary` | Around the order summary column |

### Lifecycle

| Hook | Parameters | Fired |
| --- | --- | --- |
| `kcp_loaded` | `Plugin $plugin` | Once every service is registered |
| `kcp_upgraded` | `string $from`, `string $to` | After the upgrade routine runs |
| `kcp_page_created` | `int $page_id`, `string $context` | After a Kanzoo page is created |
| `kcp_pages_assigned` | `array $results` | After WooCommerce is pointed at the Kanzoo pages |
| `kcp_pages_restored` | — | After the original pages are restored |
| `kcp_preset_applied` | `string $key` | After a design preset is applied |
| `kcp_marketing_optin_recorded` | `bool $opted_in`, `WC_Order $order` | After marketing consent is captured — where a mailing list integration belongs |

## Filters

| Hook | Parameters | Purpose |
| --- | --- | --- |
| `kcp_design_settings` | `array $settings` | Final say over every resolved setting |
| `kcp_generated_css` | `string $css`, `array $settings` | Append to or rewrite the generated stylesheet |
| `kcp_page_wrapper_classes` | `array $classes`, `string $context` | Add classes to the page wrapper |
| `kcp_template_path` | `string $path`, `string $name` | Point a Kanzoo template at a different file |
| `kcp_template_override_map` | `array $map` | Add or remove WooCommerce template overrides |
| `kcp_request_contexts` | `array $contexts` | Force asset loading for a request |
| `kcp_script_data` | `array $data` | Extend the data passed to the frontend scripts |
| `kcp_checkout_button_text` | `string $text` | Change the place order button label |
| `kcp_checkout_contact_fields` | `array $keys` | Choose which billing fields sit in the contact section |
| `kcp_checkout_delivery_extra_fields` | `array $keys`, `WC_Checkout $checkout` | Move extra billing fields into the delivery section |
| `kcp_order_tracking_timeline_events` | `array $events`, `WC_Order $order` | Add or reorder timeline steps. While something is hooked here, an order status of the shop's own is not added to the steps by itself |
| `kcp_order_tracking_details` | `array $rows`, `WC_Order $order` | Supply shipment tracking rows |
| `kcp_account_endpoint_icon` | `string $icon`, `string $endpoint` | Set the icon for an account endpoint |
| `kcp_design_presets` | `array $presets` | Register your own preset |
| `kcp_preview_sample_data` | `array $data` | Change the data of the sample preview |
| `kcp_preview_page_id` | `int $page_id, string $context` | Which page the preview shows for `checkout`, `cart`, `account` or `tracking` |
| `kcp_preview_products` | `int[] $ids` | Products in the sample cart of the preview |
| `kcp_preview_writable_tables` | `string[] $tables` | Database tables that may still change while a preview page is built |
| `kcp_replaced_content` | `string $html`, `string $context`, `string $original` | Adjust Method B content replacement |
| `kcp_checkout_layout_mode` | `string $mode` | Force `modern` or `classic` per request |
| `kcp_checkout_billing_mode` | `string $mode` | Override the resolved billing address behaviour |
| `kcp_checkout_show_billing_selector` | `bool $visible`, `Checkout $checkout` | Hide or force the billing selector |
| `kcp_checkout_full_name_mode` | `bool $active` | Turn the single full name field on or off |
| `kcp_full_name_parts` | `array{first,last} $parts`, `string $full` | Change how a full name is split |
| `kcp_legal_policies` | `array $policies` | Add, remove or relabel the linked policies |
| `kcp_legal_message` | `string $html`, `array $policies` | Rewrite the checkout legal sentence |
| `kcp_legal_consent_label` | `string $html`, `array $policies` | Rewrite the consent checkbox label |
| `kcp_legal_consent_required` | `bool $required`, `Legal $legal` | Require or waive consent conditionally |
| `kcp_legal_suppress_woocommerce_privacy_text` | `bool $suppress`, `string $text` | Keep WooCommerce's privacy paragraph as well |
| `kcp_marketing_optin` | `bool $opted_in`, `WC_Order $order` | Adjust the captured marketing consent |
| `kcp_unpaid_order_message` | `string $message`, `WC_Order $order` | The sentence in the cart and at the checkout about a payment that has not arrived. An empty text leaves it out. Since 1.5.1 |

### Examples

**Add a shipment tracking row from your own plugin**

```php
add_filter( 'kcp_order_tracking_details', function ( array $rows, WC_Order $order ): array {
	$number = $order->get_meta( '_my_tracking_number' );

	if ( $number ) {
		$rows[] = array(
			'carrier' => 'DHL',
			'number'  => $number,
			'url'     => 'https://example.test/track/' . rawurlencode( $number ),
			'date'    => $order->get_date_modified()->date_i18n( get_option( 'date_format' ) ),
		);
	}

	return $rows;
}, 10, 2 );
```

**Add a step to the tracking timeline**

```php
add_filter( 'kcp_order_tracking_timeline_events', function ( array $events, WC_Order $order ): array {
	array_splice( $events, 3, 0, array(
		array(
			'key'   => 'handover',
			'label' => __( 'Handed to the carrier', 'my-plugin' ),
			'icon'  => 'truck',
			'state' => 'done',
			'date'  => $order->get_date_modified(),
		),
	) );

	return $events;
}, 10, 2 );
```

**Change the checkout button text conditionally**

```php
add_filter( 'kcp_checkout_button_text', function ( string $text ): string {
	return WC()->cart && WC()->cart->needs_payment() ? $text : __( 'Complete order', 'my-plugin' );
} );
```

**Override a Kanzoo template from a child theme**

Copy any file from `templates/` into `yourtheme/kanzoo-commerce-pages/` keeping the same path,
for example `yourtheme/kanzoo-commerce-pages/checkout/section-contact.php`. Nothing else is
required — the loader checks the child theme, then the parent theme, then the plugin.

**Append to the generated CSS**

```php
add_filter( 'kcp_generated_css', function ( string $css ): string {
	return $css . '.kcp-checkout__title{letter-spacing:-.02em}';
} );
```

**Send marketing opt-ins to your own mailing list**

The plugin captures consent and stops there. Contacting an external service is a decision for
the shop, so it happens in your code, not in this plugin.

```php
add_action( 'kcp_marketing_optin_recorded', function ( bool $opted_in, WC_Order $order ): void {
	if ( ! $opted_in ) {
		return;
	}

	my_newsletter_subscribe( $order->get_billing_email(), $order->get_billing_first_name() );
}, 10, 2 );
```

**Give a gateway the non-empty surname it insists on**

The full name field stores a single word name as the first name with an empty last name,
because duplicating the word would show a visibly wrong name in emails and the admin order
screen. If one specific gateway rejects that, fix it for that gateway rather than for everyone.

```php
add_filter( 'kcp_full_name_parts', function ( array $parts, string $full ): array {
	if ( '' === $parts['last'] && '' !== $parts['first'] ) {
		$parts['last'] = '.';
	}

	return $parts;
}, 10, 2 );
```

**Require consent only for first-time customers**

```php
add_filter( 'kcp_legal_consent_required', function ( bool $required ): bool {
	return $required || ! is_user_logged_in();
} );
```

**Add your own policy to the checkout legal message**

```php
add_filter( 'kcp_legal_policies', function ( array $policies ): array {
	$policies['shipping'] = array(
		'label' => __( 'Shipping Policy', 'my-plugin' ),
		'url'   => get_permalink( 42 ),
	);

	return $policies;
} );
```
