<?php
/**
 * Full name field mode.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Checkout;

use Kanzoo\CommercePages\Settings;
use Kanzoo\CommercePages\Template_Loader;

defined( 'ABSPATH' ) || exit;

/**
 * Presents a single "Full name" field while keeping WooCommerce's data model intact.
 *
 * WooCommerce, every payment gateway, the admin order screen, order emails and the REST
 * API all expect `billing_first_name` and `billing_last_name`. This class therefore does
 * not remove those from the data model — it removes them from the *form*, collects one
 * visible field instead, and populates the standard pair from it before WooCommerce
 * validates anything.
 *
 * The exact text the customer typed is preserved verbatim in order meta, because splitting
 * a name is lossy and the original is the only trustworthy record.
 */
final class Name_Mode {

	/**
	 * Visible field key for billing.
	 */
	public const BILLING_FIELD = 'billing_full_name';

	/**
	 * Visible field key for shipping.
	 */
	public const SHIPPING_FIELD = 'shipping_full_name';

	/**
	 * Order meta key holding the exact billing name the customer typed.
	 */
	public const BILLING_META = '_kcp_billing_full_name';

	/**
	 * Order meta key holding the exact shipping name the customer typed.
	 */
	public const SHIPPING_META = '_kcp_shipping_full_name';

	/**
	 * Registers hooks.
	 *
	 * Every callback is inert unless full name mode is on and the Kanzoo checkout is
	 * rendering, so nothing changes for stores that keep the WooCommerce standard.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( $this, 'filter_fields' ), 30 );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'expand_posted_data' ), 30 );
		add_filter( 'woocommerce_checkout_get_value', array( $this, 'prefill' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'store_original' ), 10, 2 );
	}

	/**
	 * Whether full name mode is active.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		if ( ! Template_Loader::instance()->is_active( 'checkout' ) ) {
			return false;
		}

		$active = 'full' === Settings::get( 'checkout', 'name_mode', 'first_last' );

		/**
		 * Filters whether the single full name field is used.
		 *
		 * @since 1.3.0
		 *
		 * @param bool $active Whether full name mode is active.
		 */
		return (bool) apply_filters( 'kcp_checkout_full_name_mode', $active );
	}

	/**
	 * Splits a full name into a first and last name.
	 *
	 * The last whitespace separated token becomes the last name and everything before it
	 * becomes the first name, so "Mohammed Muneebur Rahman" maps to "Mohammed Muneebur" and
	 * "Rahman".
	 *
	 * A single word name is never rejected. It is placed in the first name and the last
	 * name is left empty, which keeps the name rendered correctly everywhere WooCommerce
	 * formats it. Gateways that insist on a non-empty surname can supply one through the
	 * `kcp_full_name_parts` filter rather than having a duplicated word forced on every
	 * store.
	 *
	 * @param string $full Raw customer input.
	 * @return array{first:string,last:string}
	 */
	public static function split( string $full ): array {
		$full  = trim( (string) preg_replace( '/\s+/u', ' ', $full ) );
		$parts = array(
			'first' => $full,
			'last'  => '',
		);

		if ( '' === $full ) {
			/** This filter is documented below. */
			return (array) apply_filters( 'kcp_full_name_parts', $parts, $full );
		}

		$tokens = explode( ' ', $full );

		if ( count( $tokens ) > 1 ) {
			$last           = (string) array_pop( $tokens );
			$parts['first'] = implode( ' ', $tokens );
			$parts['last']  = $last;
		}

		/**
		 * Filters how a full name is split into first and last names.
		 *
		 * Useful for locales where the family name comes first, or for gateways that
		 * reject an empty surname.
		 *
		 * @since 1.3.0
		 *
		 * @param array{first:string,last:string} $parts Parsed parts.
		 * @param string                          $full  Original input.
		 */
		return (array) apply_filters( 'kcp_full_name_parts', $parts, $full );
	}

	/**
	 * Recombines a first and last name for display in the single field.
	 *
	 * @param string $first First name.
	 * @param string $last  Last name.
	 * @return string
	 */
	public static function combine( string $first, string $last ): string {
		return trim( trim( $first ) . ' ' . trim( $last ) );
	}

	/**
	 * Replaces the first and last name fields with a single full name field.
	 *
	 * @param array<string,array<string,array<string,mixed>>> $fields Checkout fields.
	 * @return array<string,array<string,array<string,mixed>>>
	 */
	public function filter_fields( $fields ): array {
		$fields = is_array( $fields ) ? $fields : array();

		if ( ! $this->is_active() ) {
			return $fields;
		}

		foreach ( array( 'billing', 'shipping' ) as $set ) {
			if ( ! isset( $fields[ $set ] ) || ! is_array( $fields[ $set ] ) ) {
				continue;
			}

			$first_key = $set . '_first_name';
			$last_key  = $set . '_last_name';

			if ( ! isset( $fields[ $set ][ $first_key ] ) ) {
				continue;
			}

			$template = $fields[ $set ][ $first_key ];
			$required = ! empty( $template['required'] );

			// Inherit the priority of the field being replaced so third-party reordering
			// of the name still applies.
			$full = array(
				'label'        => __( 'Full name', 'kanzoo-commerce-pages' ),
				'required'     => $required,
				'type'         => 'text',
				'priority'     => isset( $template['priority'] ) ? $template['priority'] : 10,
				'autocomplete' => 'billing' === $set ? 'name' : 'shipping name',
				'class'        => array( 'kcp-field', 'kcp-col-12', 'kcp-field--full-name' ),
			);

			unset( $fields[ $set ][ $first_key ], $fields[ $set ][ $last_key ] );

			$field_key                  = 'billing' === $set ? self::BILLING_FIELD : self::SHIPPING_FIELD;
			$fields[ $set ][ $field_key ] = $full;

			if ( function_exists( 'wc_checkout_fields_uasort_comparison' ) ) {
				uasort( $fields[ $set ], 'wc_checkout_fields_uasort_comparison' );
			}
		}

		return $fields;
	}

	/**
	 * Populates the standard first and last name from the single field.
	 *
	 * Runs inside `WC_Checkout::get_posted_data()`, after WooCommerce has verified the
	 * checkout nonce and before validation, so required-field checks, the customer object,
	 * the order and every gateway all see a normal WooCommerce name pair.
	 *
	 * @param array<string,mixed> $data Posted data.
	 * @return array<string,mixed>
	 */
	public function expand_posted_data( $data ): array {
		$data = is_array( $data ) ? $data : array();

		if ( ! $this->is_active() ) {
			return $data;
		}

		foreach ( array( 'billing' => self::BILLING_FIELD, 'shipping' => self::SHIPPING_FIELD ) as $set => $field ) {
			if ( ! array_key_exists( $field, $data ) ) {
				continue;
			}

			$parts = self::split( (string) $data[ $field ] );

			$data[ $set . '_first_name' ] = $parts['first'];
			$data[ $set . '_last_name' ]  = $parts['last'];
		}

		return $data;
	}

	/**
	 * Prefills the single field from a saved or posted first and last name.
	 *
	 * Covers the logged in customer's saved address, a page reload and the re-render that
	 * follows a validation failure.
	 *
	 * @param mixed  $value Current value.
	 * @param string $input Field key.
	 * @return mixed
	 */
	public function prefill( $value, $input ) {
		if ( ! $this->is_active() ) {
			return $value;
		}

		if ( self::BILLING_FIELD !== $input && self::SHIPPING_FIELD !== $input ) {
			return $value;
		}

		if ( is_string( $value ) && '' !== trim( $value ) ) {
			return $value;
		}

		$set = self::BILLING_FIELD === $input ? 'billing' : 'shipping';

		// A failed submission re-renders the form; keep exactly what was typed.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- repopulating a form field, sanitised immediately.
		if ( isset( $_POST[ $input ] ) && is_scalar( $_POST[ $input ] ) ) {
			return sanitize_text_field( wp_unslash( (string) $_POST[ $input ] ) );
		}

		$checkout = function_exists( 'WC' ) ? \WC()->checkout() : null;

		if ( ! $checkout ) {
			return $value;
		}

		return self::combine(
			(string) $checkout->get_value( $set . '_first_name' ),
			(string) $checkout->get_value( $set . '_last_name' )
		);
	}

	/**
	 * Stores the exact text the customer typed on the order.
	 *
	 * Splitting a name is lossy — "Mohammed Muneebur Rahman" cannot be reconstructed from
	 * the pair with certainty — so the original is kept verbatim.
	 *
	 * @param \WC_Order           $order Order being created.
	 * @param array<string,mixed> $data  Posted checkout data.
	 * @return void
	 */
	public function store_original( $order, $data ): void {
		if ( ! $order instanceof \WC_Order || ! $this->is_active() ) {
			return;
		}

		$data = is_array( $data ) ? $data : array();

		foreach ( array( self::BILLING_FIELD => self::BILLING_META, self::SHIPPING_FIELD => self::SHIPPING_META ) as $field => $meta ) {
			if ( empty( $data[ $field ] ) ) {
				continue;
			}

			$order->update_meta_data( $meta, sanitize_text_field( (string) $data[ $field ] ) );

			// WooCommerce copies unrecognised billing_/shipping_ keys into an unnamespaced
			// meta key of its own; drop it so the name is stored exactly once.
			$order->delete_meta_data( '_' . $field );
		}
	}
}
