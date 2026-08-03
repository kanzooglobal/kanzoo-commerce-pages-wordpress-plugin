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
| `kcp_order_tracking_timeline_events` | `array $events`, `WC_Order $order` | Add or reorder timeline steps |
| `kcp_order_tracking_details` | `array $rows`, `WC_Order $order` | Supply shipment tracking rows |
| `kcp_account_endpoint_icon` | `string $icon`, `string $endpoint` | Set the icon for an account endpoint |
| `kcp_design_presets` | `array $presets` | Register your own preset |
| `kcp_preview_sample_data` | `array $data` | Change the admin preview sample data |
| `kcp_replaced_content` | `string $html`, `string $context`, `string $original` | Adjust Method B content replacement |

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
