<?php
/**
 * Legal and policy handling for the checkout.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the store's policy pages and owns the single checkout consent.
 *
 * Policy pages are inherited rather than duplicated: privacy comes from WordPress and
 * terms from WooCommerce unless a shop explicitly overrides them here. A policy that does
 * not resolve to a real published page is simply omitted — the checkout never renders a
 * dead `#` link.
 *
 * There is exactly one consent control. When WooCommerce is already configured to require
 * terms acceptance, that native checkbox is authoritative and Kanzoo adds none of its own,
 * so a customer is never asked to agree twice.
 */
final class Legal {

	/**
	 * Field name of the Kanzoo consent checkbox.
	 */
	public const CONSENT_FIELD = 'kcp_legal_consent';

	/**
	 * Order meta key recording the accepted policy snapshot.
	 */
	public const CONSENT_META = '_kcp_legal_consent';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_consent' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'record_consent' ), 10, 2 );
		add_filter( 'woocommerce_get_privacy_policy_text', array( $this, 'filter_privacy_policy_text' ), 20, 2 );
		add_action( 'woocommerce_review_order_before_submit', array( $this, 'render_in_theme_checkout' ), 5 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'render_admin_note' ), 11 );
	}

	/**
	 * Shows on the order screen what the customer accepted, and when.
	 *
	 * @since 1.5.1
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	public function render_admin_note( $order ): void {
		$stored = $order instanceof \WC_Order ? $order->get_meta( self::CONSENT_META ) : null;
		$time   = is_array( $stored ) ? strtotime( (string) ( $stored['accepted_at'] ?? '' ) ) : false;

		if ( ! $time ) {
			return;
		}

		$names = array(
			'terms'   => __( 'Terms & Conditions', 'kanzoo-commerce-pages' ),
			'privacy' => __( 'Privacy Policy', 'kanzoo-commerce-pages' ),
			'returns' => __( 'Return & Refund Policy', 'kanzoo-commerce-pages' ),
		);
		$links = array();

		foreach ( (array) ( $stored['policies'] ?? array() ) as $key => $url ) {
			$links[] = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( (string) $url ), esc_html( $names[ $key ] ?? (string) $key ) );
		}

		printf(
			'<p class="form-field form-field-wide"><strong>%1$s</strong> %2$s%3$s</p>',
			esc_html__( 'Store policies accepted:', 'kanzoo-commerce-pages' ),
			esc_html( wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $time ) ),
			$links ? ' (' . wp_kses_post( implode( ', ', $links ) ) . ')' : ''
		);
	}

	/**
	 * Prints the legal area when the theme's checkout form is used.
	 *
	 * The Kanzoo payment template prints it otherwise. Without this a required consent would
	 * be checked on the server while the checkbox was nowhere on the page.
	 *
	 * @return void
	 */
	public function render_in_theme_checkout(): void {
		$loader = Template_Loader::instance();

		if ( $loader->is_active( 'checkout' ) && $loader->theme_owns_checkout() ) {
			kcp_get_template( 'checkout/section-legal', array( 'legal' => $this ) );
		}
	}

	/**
	 * Suppresses WooCommerce's own checkout privacy paragraph when Kanzoo prints one.
	 *
	 * WooCommerce renders its privacy text from `checkout/terms.php`, immediately above the
	 * Kanzoo legal area. Leaving both in place is the duplicate-legal-paragraph problem
	 * this system exists to solve, so exactly one of them speaks — and only on the Kanzoo
	 * checkout. Everywhere else WooCommerce's text is untouched, also on the page where an
	 * existing order is paid: that form is WooCommerce's and has no Kanzoo legal area.
	 *
	 * @param string $text Privacy text.
	 * @param string $type Context, for example `checkout`.
	 * @return string
	 */
	public function filter_privacy_policy_text( $text, $type = '' ): string {
		$text = (string) $text;

		if ( 'checkout' !== $type || ! Template_Loader::instance()->is_active( 'checkout' ) || is_wc_endpoint_url( 'order-pay' ) ) {
			return $text;
		}

		if ( '' === $this->message() && ! $this->is_said_by_woocommerce() ) {
			return $text;
		}

		/**
		 * Filters whether WooCommerce's checkout privacy paragraph is suppressed.
		 *
		 * @since 1.3.0
		 *
		 * @param bool   $suppress Whether to suppress the WooCommerce text.
		 * @param string $text     The text that would be shown.
		 */
		return apply_filters( 'kcp_legal_suppress_woocommerce_privacy_text', true, $text ) ? '' : $text;
	}

	/**
	 * Whether WooCommerce itself is asking the customer to accept terms.
	 *
	 * When it is, WooCommerce renders and validates its own checkbox and Kanzoo defers to
	 * it entirely.
	 *
	 * @return bool
	 */
	public function woocommerce_terms_active(): bool {
		if ( ! function_exists( 'wc_terms_and_conditions_checkbox_enabled' ) ) {
			return false;
		}

		return (bool) wc_terms_and_conditions_checkbox_enabled();
	}

	/**
	 * Whether WooCommerce's box already asks for a policy, with a link to the same page.
	 *
	 * A shop can link to other terms here than those that WooCommerce asks for.
	 *
	 * @since 1.5.1
	 *
	 * @param string                         $key    Policy key.
	 * @param array{label:string,url:string} $policy Policy.
	 * @return bool
	 */
	private function asked_by_woocommerce( string $key, array $policy ): bool {
		return 'terms' === $key && $this->woocommerce_terms_active() && get_permalink( wc_terms_and_conditions_page_id() ) === $policy['url'];
	}

	/**
	 * Whether the standard sentence is left out only because WooCommerce's box names all of it.
	 *
	 * The sentence still stands in for WooCommerce's privacy text then, as the setting says.
	 *
	 * @since 1.5.1
	 *
	 * @return bool
	 */
	private function is_said_by_woocommerce(): bool {
		$policies = $this->policies();

		return Settings::flag( 'legal', 'show_message' ) && $policies && '' === $this->own_sentence() && ! $this->left_to_name( $policies );
	}

	/**
	 * The policies that WooCommerce's box does not name.
	 *
	 * @since 1.5.1
	 *
	 * @param array<string,array{label:string,url:string}> $policies Resolved policies.
	 * @return array<string,array{label:string,url:string}>
	 */
	private function left_to_name( array $policies ): array {
		return array_filter( $policies, fn( array $policy, string $key ): bool => ! $this->asked_by_woocommerce( $key, $policy ), ARRAY_FILTER_USE_BOTH );
	}

	/**
	 * Returns the sentence that the owner has written, if any.
	 *
	 * @since 1.5.1
	 *
	 * @return string
	 */
	private function own_sentence(): string {
		// Wording from the pre-1.3.0 settings is honoured so existing stores keep their text.
		foreach ( array( array( 'legal', 'message' ), array( 'checkout', 'privacy_text' ), array( 'checkout', 'terms_text' ) ) as list( $group, $key ) ) {
			$text = trim( (string) Settings::get( $group, $key, '' ) );

			if ( '' !== $text ) {
				return $text;
			}
		}

		return '';
	}

	/**
	 * Whether Kanzoo should render its own consent checkbox.
	 *
	 * @return bool
	 */
	public function consent_required(): bool {
		if ( $this->woocommerce_terms_active() ) {
			// WooCommerce owns the acceptance; adding a second checkbox would be a bug.
			return false;
		}

		$required = Settings::flag( 'legal', 'require_consent' );

		/**
		 * Filters whether the Kanzoo legal consent checkbox is required.
		 *
		 * @since 1.3.0
		 *
		 * @param bool  $required Whether consent is required.
		 * @param Legal $legal    Legal service.
		 */
		return (bool) apply_filters( 'kcp_legal_consent_required', $required, $this );
	}

	/**
	 * Resolves the configured policy pages that actually exist.
	 *
	 * @return array<string,array{label:string,url:string}>
	 */
	public function policies(): array {
		$policies = array();

		$terms = $this->resolve_page(
			(string) Settings::get( 'legal', 'terms_source', 'woocommerce' ),
			absint( Settings::get( 'legal', 'terms_page', 0 ) ),
			static function (): int {
				return absint( get_option( 'woocommerce_terms_page_id', 0 ) );
			}
		);

		if ( '' !== $terms ) {
			$policies['terms'] = array(
				'label' => __( 'Terms & Conditions', 'kanzoo-commerce-pages' ),
				'url'   => $terms,
			);
		}

		$privacy = $this->resolve_page(
			(string) Settings::get( 'legal', 'privacy_source', 'wordpress' ),
			absint( Settings::get( 'legal', 'privacy_page', 0 ) ),
			static function (): int {
				return absint( get_option( 'wp_page_for_privacy_policy', 0 ) );
			}
		);

		if ( '' !== $privacy ) {
			$policies['privacy'] = array(
				'label' => __( 'Privacy Policy', 'kanzoo-commerce-pages' ),
				'url'   => $privacy,
			);
		}

		$returns_id = absint( Settings::get( 'legal', 'returns_page', 0 ) );
		$returns    = $returns_id > 0 ? $this->page_url( $returns_id ) : '';

		if ( '' !== $returns ) {
			$policies['returns'] = array(
				'label' => __( 'Return & Refund Policy', 'kanzoo-commerce-pages' ),
				'url'   => $returns,
			);
		}

		/**
		 * Filters the policies linked from the checkout.
		 *
		 * Each entry is an array with `label` and `url`. Entries without a usable URL are
		 * dropped before rendering.
		 *
		 * @since 1.3.0
		 *
		 * @param array<string,array{label:string,url:string}> $policies Resolved policies.
		 */
		$policies = (array) apply_filters( 'kcp_legal_policies', $policies );

		return array_filter(
			$policies,
			static fn( $policy ): bool => is_array( $policy ) && ! empty( $policy['url'] ) && ! empty( $policy['label'] )
		);
	}

	/**
	 * Resolves one policy page URL from a source setting.
	 *
	 * @param string   $source   wordpress|woocommerce|custom|none.
	 * @param int      $custom   Page id used when the source is `custom`.
	 * @param callable $inherited Returns the inherited page id.
	 * @return string URL or an empty string.
	 */
	private function resolve_page( string $source, int $custom, callable $inherited ): string {
		if ( 'none' === $source ) {
			return '';
		}

		$page_id = 'custom' === $source ? $custom : (int) $inherited();

		return $this->page_url( $page_id );
	}

	/**
	 * Returns the permalink of a published page, or an empty string.
	 *
	 * @param int $page_id Page id.
	 * @return string
	 */
	private function page_url( int $page_id ): string {
		if ( $page_id < 1 ) {
			return '';
		}

		$post = get_post( $page_id );

		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
			return '';
		}

		$url = get_permalink( $page_id );

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Builds the anchor markup for one policy.
	 *
	 * @param array{label:string,url:string} $policy Policy.
	 * @return string
	 */
	private function link( array $policy ): string {
		return sprintf(
			'<a href="%1$s" class="kcp-legal__link" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_url( $policy['url'] ),
			esc_html( $policy['label'] )
		);
	}

	/**
	 * Renders a template string, replacing policy placeholders with links.
	 *
	 * Unresolved placeholders are removed rather than left as literal text.
	 *
	 * @param string                                       $template Template containing {terms}, {privacy}, {returns}.
	 * @param array<string,array{label:string,url:string}> $policies Resolved policies.
	 * @return string
	 */
	private function fill( string $template, array $policies ): string {
		foreach ( array( 'terms', 'privacy', 'returns' ) as $key ) {
			$replacement = isset( $policies[ $key ] ) ? $this->link( $policies[ $key ] ) : '';
			$template    = str_replace( '{' . $key . '}', $replacement, $template );
		}

		// Tidy the punctuation left behind by any omitted policy.
		$template = (string) preg_replace( '/\s*,(\s*,)+/', ',', $template );
		$template = (string) preg_replace( '/,\s*(and|&)\s*([.,]|$)/u', '$2', $template );
		$template = (string) preg_replace( '/\s*,\s*\./', '.', $template );
		$template = (string) preg_replace( '/\s{2,}/', ' ', $template );

		return trim( $template );
	}

	/**
	 * Joins the resolved policy links into a readable list.
	 *
	 * @param array<string,array{label:string,url:string}> $policies Resolved policies.
	 * @return string
	 */
	private function join( array $policies ): string {
		$links = array_map( fn( array $policy ): string => $this->link( $policy ), array_values( $policies ) );

		if ( ! $links ) {
			return '';
		}

		if ( 1 === count( $links ) ) {
			return $links[0];
		}

		$last = array_pop( $links );

		return implode( ', ', $links ) . ' ' . __( 'and', 'kanzoo-commerce-pages' ) . ' ' . $last;
	}

	/**
	 * Explains what the checkout will actually show, and why.
	 *
	 * The legal area has several honest reasons to render nothing — the message is switched
	 * off, no policy page resolves, WooCommerce already owns the consent — and a shop owner
	 * looking at an empty checkout cannot tell which applies. This turns that into a
	 * readable answer for the settings screen and System Status.
	 *
	 * @return array{shows:bool,reason:string,instead:string,policies:array<string,array{label:string,url:string}>,unresolved:array<int,string>,consent:string}
	 */
	public function status(): array {
		$policies   = $this->policies();
		$message    = $this->message();
		$has_links  = false !== stripos( $message, '<a ' );
		$linked     = $policies;
		$unresolved = array();

		// A sentence of the owner's own can leave a policy out.
		if ( $has_links ) {
			foreach ( $policies as $key => $policy ) {
				if ( $this->asked_by_woocommerce( $key, $policy ) ) {
					// Its box has the link.
					continue;
				}

				if ( ! str_contains( $message, esc_url( $policy['url'] ) ) ) {
					unset( $linked[ $key ] );
					/* translators: 1: policy name, 2: a word in curly brackets, for example {privacy}. */
					$unresolved[] = sprintf( __( '%1$s: your own sentence does not link to it. Write %2$s where the link should appear.', 'kanzoo-commerce-pages' ), $policy['label'], '{' . $key . '}' );
				}
			}
		}

		foreach ( array(
			'terms'   => array( __( 'Terms & Conditions', 'kanzoo-commerce-pages' ), 'terms_source', 'woocommerce_terms_page_id', __( 'WooCommerce → Settings → Advanced → Terms and conditions', 'kanzoo-commerce-pages' ) ),
			'privacy' => array( __( 'Privacy Policy', 'kanzoo-commerce-pages' ), 'privacy_source', 'wp_page_for_privacy_policy', __( 'Settings → Privacy', 'kanzoo-commerce-pages' ) ),
		) as $key => $meta ) {
			if ( isset( $policies[ $key ] ) ) {
				continue;
			}

			list( $label, $source_key, $option, $where ) = $meta;
			$source = (string) Settings::get( 'legal', $source_key, '' );

			if ( 'none' === $source ) {
				/* translators: %s: policy name. */
				$unresolved[] = sprintf( __( '%s: set to “do not link”.', 'kanzoo-commerce-pages' ), $label );
			} elseif ( 'custom' === $source ) {
				/* translators: %s: policy name. */
				$unresolved[] = sprintf( __( '%s: the chosen page is missing or not published.', 'kanzoo-commerce-pages' ), $label );
			} elseif ( absint( get_option( $option, 0 ) ) > 0 && get_post( absint( get_option( $option, 0 ) ) ) instanceof \WP_Post ) {
				$unresolved[] = sprintf(
					/* translators: 1: policy name, 2: page title, 3: where to set it in wp-admin. */
					__( '%1$s: the page “%2$s”, set under %3$s, is not published, so customers cannot open it.', 'kanzoo-commerce-pages' ),
					$label,
					wp_strip_all_tags( get_the_title( absint( get_option( $option, 0 ) ) ) ),
					$where
				);
			} else {
				$unresolved[] = sprintf(
					/* translators: 1: policy name, 2: where to set it in wp-admin. */
					__( '%1$s: no page is set under %2$s.', 'kanzoo-commerce-pages' ),
					$label,
					$where
				);
			}
		}

		if ( ! isset( $policies['returns'] ) ) {
			$unresolved[] = __( 'Return & Refund Policy: no page chosen on this screen.', 'kanzoo-commerce-pages' );
		}

		if ( $this->woocommerce_terms_active() ) {
			$consent = __( 'WooCommerce asks customers to accept your terms with its own box, so Kanzoo adds none.', 'kanzoo-commerce-pages' );
		} elseif ( $this->consent_required() ) {
			$consent = __( 'Customers must tick a box from Kanzoo before they can order.', 'kanzoo-commerce-pages' );
		} else {
			$consent = __( 'Customers do not have to tick a box.', 'kanzoo-commerce-pages' );
		}

		$reason = '';

		if ( ! Settings::flag( 'legal', 'show_message' ) ) {
			$reason = __( '“Show a sentence with links to your policies” is switched off. Updating from a version before 1.3.0 leaves it off on purpose, so an update never adds words to a checkout that was already live. Tick it below to turn it on.', 'kanzoo-commerce-pages' );
		} elseif ( ! $policies ) {
			$reason = __( 'The sentence is switched on, but none of your policies has a published page, so there is nothing to link to.', 'kanzoo-commerce-pages' );
		} elseif ( $this->is_said_by_woocommerce() ) {
			$reason = __( 'WooCommerce’s own box already links to your terms, and there is no other published policy to name.', 'kanzoo-commerce-pages' );
		} elseif ( ! $has_links ) {
			$reason = __( 'Your own sentence has no link to a published policy page. Write {terms}, {privacy} and {returns} in it where the links should appear.', 'kanzoo-commerce-pages' );
		}

		return array(
			'shows'      => '' === $reason,
			'reason'     => $reason,
			'instead'    => '' === $message && ! $this->is_said_by_woocommerce() ? $this->woocommerce_privacy_note() : '',
			'policies'   => $linked,
			'unresolved' => $unresolved,
			'consent'    => $consent,
		);
	}

	/**
	 * Returns what customers see when Kanzoo prints no sentence: the one of WooCommerce, if any.
	 *
	 * @return string
	 */
	private function woocommerce_privacy_note(): string {
		$page_id = function_exists( 'wc_privacy_policy_page_id' ) ? absint( wc_privacy_policy_page_id() ) : 0;

		if ( $page_id < 1 || '' === trim( (string) wc_get_privacy_policy_text( 'checkout' ) ) ) {
			return '';
		}

		return 'publish' === get_post_status( $page_id )
			? __( 'Customers see the privacy sentence of WooCommerce instead.', 'kanzoo-commerce-pages' )
			: __( 'Customers see the privacy sentence of WooCommerce instead. Its link goes to a page that is not published, so they cannot open it. Publish that page, or choose another one under Settings → Privacy.', 'kanzoo-commerce-pages' );
	}

	/**
	 * Returns the legal sentence shown above the place order button.
	 *
	 * @return string Escaped HTML, or an empty string when nothing should render.
	 */
	public function message(): string {
		if ( ! Settings::flag( 'legal', 'show_message' ) ) {
			return '';
		}

		$policies = $this->policies();

		if ( ! $policies ) {
			// Nothing is configured, so there is nothing honest to say.
			return '';
		}

		$custom = $this->own_sentence();

		if ( '' !== $custom ) {
			$filled = $this->fill( wp_kses_post( $custom ), $policies );
		} else {
			$named = $this->left_to_name( $policies );

			if ( ! $named ) {
				return '';
			}

			$filled = sprintf(
				/* translators: %s: list of policy links, for example "Terms & Conditions, Privacy Policy and Return & Refund Policy". */
				__( 'By placing your order, you confirm that you have read and agree to our %s.', 'kanzoo-commerce-pages' ),
				$this->join( $named )
			);
		}

		/**
		 * Filters the checkout legal message.
		 *
		 * @since 1.3.0
		 *
		 * @param string                                       $filled   Message HTML.
		 * @param array<string,array{label:string,url:string}> $policies Resolved policies.
		 */
		return (string) apply_filters( 'kcp_legal_message', $filled, $policies );
	}

	/**
	 * Returns the consent checkbox label.
	 *
	 * @return string Escaped HTML.
	 */
	public function consent_label(): string {
		$policies = $this->policies();
		$custom   = trim( (string) Settings::get( 'legal', 'consent_label', '' ) );

		if ( '' !== $custom ) {
			$label = $this->fill( wp_kses_post( $custom ), $policies );
		} elseif ( $policies ) {
			$label = sprintf(
				/* translators: %s: list of policy links. */
				__( 'I have read and agree to the %s.', 'kanzoo-commerce-pages' ),
				$this->join( $policies )
			);
		} else {
			$label = __( 'I have read and agree to the store policies.', 'kanzoo-commerce-pages' );
		}

		/**
		 * Filters the consent checkbox label.
		 *
		 * @since 1.3.0
		 *
		 * @param string $label    Label HTML.
		 * @param array  $policies Resolved policies.
		 */
		return (string) apply_filters( 'kcp_legal_consent_label', $label, $policies );
	}

	/**
	 * Returns the validation message shown when consent is missing.
	 *
	 * @return string
	 */
	public function consent_error(): string {
		$custom = trim( (string) Settings::get( 'legal', 'consent_error', '' ) );

		if ( '' !== $custom ) {
			return $custom;
		}

		return __( 'Please read and accept the store policies to proceed with your order.', 'kanzoo-commerce-pages' );
	}

	/**
	 * Server side validation of the consent checkbox.
	 *
	 * Runs with WooCommerce's own checks of the form, so the failure surfaces as a normal
	 * checkout error and the order is never created. Payment plugins that check the form before
	 * they open their window, such as PayPal, stop there as well. This does not rely on
	 * JavaScript in any way.
	 *
	 * @param array<string,mixed> $data   Posted checkout data.
	 * @param mixed               $errors Errors that WooCommerce shows.
	 * @return void
	 */
	public function validate_consent( $data, $errors ): void {
		unset( $data );

		// Another checkout form in the shop has no such box to tick.
		if ( ! $this->consent_required() || ! Template_Loader::instance()->is_active( 'checkout' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout nonce before this action fires.
		$accepted = ! empty( $_POST[ self::CONSENT_FIELD ] );

		if ( ! $accepted && $errors instanceof \WP_Error ) {
			$errors->add( 'kcp_legal_consent', $this->consent_error() );
		}
	}

	/**
	 * Records what the customer accepted, on the order.
	 *
	 * Storing the policy URLs alongside the timestamp means the shop can later show which
	 * version of its policies an order was placed against.
	 *
	 * @param \WC_Order           $order Order being created.
	 * @param array<string,mixed> $data  Posted checkout data.
	 * @return void
	 */
	public function record_consent( $order, $data ): void {
		unset( $data );

		if ( ! $order instanceof \WC_Order || ! $this->consent_required() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout nonce before this action fires.
		if ( empty( $_POST[ self::CONSENT_FIELD ] ) ) {
			return;
		}

		$snapshot = array(
			'accepted_at' => gmdate( 'c' ),
			'policies'    => array_map(
				static fn( array $policy ): string => (string) $policy['url'],
				$this->policies()
			),
		);

		$order->update_meta_data( self::CONSENT_META, $snapshot );
	}
}
