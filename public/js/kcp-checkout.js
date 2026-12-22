/**
 * Kanzoo Commerce Pages — checkout behaviour.
 *
 * This script never submits the order itself. WooCommerce's own checkout script owns the
 * transport, the nonces and the gateway lifecycle; everything here is presentation:
 * collapsible summary, inline sign in, billing address mirroring, the discount widget and
 * accessible error handling.
 *
 * jQuery is used only to listen to the WooCommerce checkout events, which are jQuery
 * custom events and cannot be observed any other way.
 */
( function ( window, document, $ ) {
	'use strict';

	var settings = window.KanzooCommercePages || {};
	var i18n = settings.i18n || {};

	var KanzooCheckout = {

		/**
		 * Boots the checkout enhancements.
		 */
		init: function () {
			this.form = document.querySelector( 'form.checkout' );

			this.bindSummary();
			this.bindLoginToggle();
			this.bindBillingToggle();
			this.bindShipToDifferent();
			this.bindCoupon();
			this.bindSubmitState();
			this.bindWooEvents();
			this.syncBillingChoice( false );
		},

		/**
		 * Applies whatever billing option is currently selected in the markup.
		 *
		 * Called on load and after every WooCommerce order review refresh so the choice
		 * survives AJAX updates and validation errors.
		 *
		 * @param {boolean} moveFocus Whether to move focus into a revealed fieldset.
		 */
		syncBillingChoice: function ( moveFocus ) {
			var chosen = document.querySelector( '[data-kcp-billing-same]:checked' );

			if ( ! chosen ) {
				this.mirrorBilling();
				return;
			}

			this.applyBillingChoice( '0' === chosen.value, !! moveFocus );
		},

		/**
		 * Announces a message through the shared live region.
		 *
		 * @param {string} message Message.
		 */
		announce: function ( message ) {
			var region = document.getElementById( 'kcp-live-region' );

			if ( ! region || ! message ) {
				return;
			}

			region.textContent = '';
			window.setTimeout( function () {
				region.textContent = message;
			}, 60 );
		},

		/* ------------------------------------------------------------------
		 * Order summary
		 * --------------------------------------------------------------- */

		bindSummary: function () {
			var summary = document.querySelector( '[data-kcp-summary]' );
			var toggle = document.querySelector( '[data-kcp-summary-toggle]' );
			var body = document.getElementById( 'kcp-summary-body' );

			if ( ! summary || ! toggle || ! body ) {
				return;
			}

			var label = toggle.querySelector( '.kcp-summary__toggle-text' );

			// The collapse is a CSS class scoped to the mobile breakpoint. The hidden
			// attribute is never used here: on desktop the toggle is display:none, so a
			// hidden summary would be unreachable.
			var isCollapsible = function () {
				return window.getComputedStyle( toggle ).display !== 'none';
			};

			var sync = function ( expanded ) {
				summary.classList.toggle( 'is-open', expanded );
				toggle.setAttribute( 'aria-expanded', expanded ? 'true' : 'false' );

				if ( label ) {
					label.textContent = expanded
						? ( i18n.summaryHide || 'Hide order summary' )
						: ( i18n.summaryShow || 'Show order summary' );
				}
			};

			var applyViewport = function () {
				if ( ! isCollapsible() ) {
					// Desktop: always expanded, and report it as such to assistive tech.
					summary.classList.add( 'is-open' );
					toggle.setAttribute( 'aria-expanded', 'true' );
					return;
				}

				sync( summary.classList.contains( 'is-open' ) );
			};

			if ( 'collapsed' !== summary.getAttribute( 'data-kcp-summary-mode' ) ) {
				summary.classList.add( 'is-open' );
			}

			applyViewport();

			toggle.addEventListener( 'click', function () {
				sync( ! summary.classList.contains( 'is-open' ) );
			} );

			window.addEventListener( 'resize', applyViewport );
		},

		/**
		 * Keeps the collapsed summary total in step with the order review.
		 */
		refreshSummaryTotal: function () {
			var target = document.querySelector( '[data-kcp-summary-total]' );
			var source = document.querySelector( '.kcp-summary__total td' );

			if ( target && source ) {
				target.innerHTML = source.innerHTML;
			}
		},

		/* ------------------------------------------------------------------
		 * Inline sign in
		 * --------------------------------------------------------------- */

		bindLoginToggle: function () {
			var toggle = document.querySelector( '[data-kcp-login-toggle]' );
			var panel = document.getElementById( 'kcp-login-panel' );

			if ( ! toggle || ! panel ) {
				return;
			}

			toggle.addEventListener( 'click', function () {
				var expanded = 'true' === toggle.getAttribute( 'aria-expanded' );

				toggle.setAttribute( 'aria-expanded', expanded ? 'false' : 'true' );
				panel.hidden = expanded;

				if ( ! expanded ) {
					var field = panel.querySelector( 'input:not([type="hidden"])' );
					if ( field ) {
						// The panel sits above the checkout form, so bring it into view.
						field.focus();
					}
				}
			} );

			// Starts open after a failed sign in.
			toggle.setAttribute( 'aria-expanded', panel.hidden ? 'false' : 'true' );
		},

		/* ------------------------------------------------------------------
		 * Classic layout: ship to a different address
		 * --------------------------------------------------------------- */

		/**
		 * Keeps the ARIA state of WooCommerce's ship-to-different-address checkbox in step.
		 *
		 * WooCommerce's own checkout script shows and hides the shipping fields; it does
		 * not manage ARIA, so that is all this adds. When that script is absent the fields
		 * simply stay visible, which is the correct no-JavaScript behaviour.
		 */
		bindShipToDifferent: function () {
			var checkbox = document.getElementById( 'ship-to-different-address-checkbox' );

			if ( ! checkbox ) {
				return;
			}

			var sync = function () {
				checkbox.setAttribute( 'aria-expanded', checkbox.checked ? 'true' : 'false' );
			};

			checkbox.addEventListener( 'change', sync );
			sync();
		},

		/* ------------------------------------------------------------------
		 * Billing address
		 * --------------------------------------------------------------- */

		bindBillingToggle: function () {
			var self = this;

			document.addEventListener( 'change', function ( event ) {
				var input = event.target;

				if ( ! input || ! input.matches || ! input.matches( '[data-kcp-billing-same]' ) ) {
					return;
				}

				self.applyBillingChoice( '0' === input.value, true );
				self.triggerUpdate();
			} );

			// Keep billing in step with delivery while "same as delivery" is active.
			var onDeliveryChange = function ( event ) {
				var field = event.target;

				if ( field && field.id && 0 === field.id.indexOf( 'shipping_' ) ) {
					self.mirrorBilling();
				}
			};

			// WooCommerce's country and state dropdowns announce a change through jQuery only,
			// which a native listener never hears. jQuery hears both kinds.
			if ( $ ) {
				$( document ).on( 'change', onDeliveryChange );
			} else {
				document.addEventListener( 'change', onDeliveryChange );
			}
		},

		/**
		 * Shows or hides the billing fieldset and keeps the ARIA state in step.
		 *
		 * @param {boolean} separate  Whether a separate billing address was chosen.
		 * @param {boolean} moveFocus Whether to move focus into the revealed fieldset.
		 */
		applyBillingChoice: function ( separate, moveFocus ) {
			var fields = document.querySelector( '[data-kcp-billing-fields]' );
			var inputs = document.querySelectorAll( '[data-kcp-billing-same]' );

			Array.prototype.forEach.call( inputs, function ( input ) {
				input.setAttribute( 'aria-expanded', separate ? 'true' : 'false' );
			} );

			if ( ! fields ) {
				return;
			}

			var opening = separate && fields.hidden;

			fields.hidden = ! separate;

			// Only on opening: redrawing again would close a dropdown the customer has open.
			if ( opening && $ ) {
				// WooCommerce only upgrades dropdowns that are visible, and these were not when
				// the page loaded. This is the event it redraws them on.
				$( document.body ).trigger( 'country_to_state_changed' );
			}

			if ( separate && moveFocus ) {
				var first = fields.querySelector( 'input:not([type="hidden"]), select, textarea' );

				if ( first ) {
					first.focus( { preventScroll: true } );
				}
			}

			if ( ! separate ) {
				this.mirrorBilling();
			}
		},

		/**
		 * Whether billing should mirror the delivery address.
		 *
		 * @return {boolean} True when the addresses are the same.
		 */
		billingIsSame: function () {
			var separate = document.querySelector( '[data-kcp-billing-same][value="0"]' );

			if ( ! separate ) {
				return false;
			}

			return ! separate.checked;
		},

		/**
		 * Copies delivery values into the matching billing inputs.
		 *
		 * The billing inputs stay in the DOM (hidden) so WooCommerce receives a complete
		 * billing address. A server side mirror in PHP covers visitors without JavaScript.
		 */
		mirrorBilling: function () {
			if ( ! this.form || ! this.billingIsSame() ) {
				return;
			}

			var shippingFields = this.form.querySelectorAll( '[id^="shipping_"]' );

			Array.prototype.forEach.call( shippingFields, function ( field ) {
				if ( ! field.id ) {
					return;
				}

				var billing = document.getElementById( field.id.replace( /^shipping_/, 'billing_' ) );

				if ( ! billing || billing === field ) {
					return;
				}

				if ( 'checkbox' === billing.type || 'radio' === billing.type ) {
					return;
				}

				if ( billing.value === field.value ) {
					return;
				}

				billing.value = field.value;

				// Rebuilds the list of states for the new country, so the state copied next
				// has a matching option. `refresh` is WooCommerce's own event for this.
				if ( $ && 'billing_country' === billing.id ) {
					$( billing ).trigger( 'refresh' );
				}
			} );
		},

		/**
		 * Asks WooCommerce to recalculate the order review.
		 */
		triggerUpdate: function () {
			if ( $ ) {
				$( document.body ).trigger( 'update_checkout' );
			}
		},

		/* ------------------------------------------------------------------
		 * Discount code
		 * --------------------------------------------------------------- */

		bindCoupon: function () {
			var self = this;

			document.addEventListener( 'click', function ( event ) {
				var apply = event.target.closest ? event.target.closest( '[data-kcp-coupon-apply]' ) : null;
				var remove = event.target.closest ? event.target.closest( '[data-kcp-coupon-remove]' ) : null;

				if ( apply ) {
					event.preventDefault();
					self.applyCoupon( apply );
				} else if ( remove ) {
					event.preventDefault();
					self.removeCoupon( remove );
				}
			} );

			document.addEventListener( 'keydown', function ( event ) {
				if ( 'Enter' !== event.key ) {
					return;
				}

				var input = event.target;

				if ( input && input.matches && input.matches( '[data-kcp-coupon-input]' ) ) {
					event.preventDefault();
					var button = document.querySelector( '[data-kcp-coupon-apply]' );
					if ( button ) {
						button.click();
					}
				}
			} );
		},

		/**
		 * Builds a WooCommerce AJAX endpoint URL.
		 *
		 * @param {string} action WC-AJAX action.
		 * @return {string} Endpoint URL.
		 */
		wcEndpoint: function ( action ) {
			if ( window.wc_checkout_params && window.wc_checkout_params.wc_ajax_url ) {
				return window.wc_checkout_params.wc_ajax_url.toString().replace( '%%endpoint%%', action );
			}

			return '/?wc-ajax=' + action;
		},

		feedback: function ( message, state ) {
			var box = document.querySelector( '[data-kcp-coupon-feedback]' );

			if ( ! box ) {
				return;
			}

			box.className = 'kcp-coupon__feedback' + ( state ? ' is-' + state : '' );
			box.textContent = message || '';
			this.announce( message );
		},

		applyCoupon: function ( button ) {
			var self = this;
			var input = document.querySelector( '[data-kcp-coupon-input]' );
			var code = input ? input.value.trim() : '';

			if ( ! code ) {
				this.feedback( i18n.reviewErrors || '', 'error' );
				if ( input ) {
					input.focus();
				}
				return;
			}

			button.classList.add( 'is-loading' );
			button.disabled = true;

			var body = new window.FormData();
			body.append( 'security', button.getAttribute( 'data-nonce' ) || '' );
			body.append( 'coupon_code', code );

			window.fetch( this.wcEndpoint( 'apply_coupon' ), {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			} )
				.then( function ( response ) {
					return response.text();
				} )
				.then( function ( html ) {
					var isError = html.indexOf( 'woocommerce-error' ) !== -1;

					self.feedback( self.textFromHtml( html ), isError ? 'error' : 'success' );

					if ( ! isError && input ) {
						input.value = '';
					}

					self.triggerUpdate();
				} )
				.catch( function () {
					self.feedback( i18n.errorGeneric || '', 'error' );
				} )
				.then( function () {
					button.classList.remove( 'is-loading' );
					button.disabled = false;
				} );
		},

		removeCoupon: function ( button ) {
			var self = this;
			var code = button.getAttribute( 'data-kcp-coupon-remove' );

			button.disabled = true;

			var body = new window.FormData();
			body.append( 'security', button.getAttribute( 'data-nonce' ) || '' );
			body.append( 'coupon', code );

			window.fetch( this.wcEndpoint( 'remove_coupon' ), {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			} )
				.then( function ( response ) {
					return response.text();
				} )
				.then( function ( html ) {
					self.feedback( self.textFromHtml( html ), 'success' );
					self.triggerUpdate();
				} )
				.catch( function () {
					self.feedback( i18n.errorGeneric || '', 'error' );
					button.disabled = false;
				} );
		},

		/**
		 * Extracts readable text from a WooCommerce notice fragment.
		 *
		 * @param {string} html Response HTML.
		 * @return {string} Plain text.
		 */
		textFromHtml: function ( html ) {
			var holder = document.createElement( 'div' );
			holder.innerHTML = html;

			return ( holder.textContent || '' ).replace( /\s+/g, ' ' ).trim();
		},

		/* ------------------------------------------------------------------
		 * Submission state
		 * --------------------------------------------------------------- */

		bindSubmitState: function () {
			var self = this;

			if ( ! this.form ) {
				return;
			}

			this.form.addEventListener( 'submit', function () {
				var button = document.getElementById( 'place_order' );

				if ( ! button ) {
					return;
				}

				// WooCommerce blocks the form while it validates; this only reflects that
				// state visually. The button is never disabled, because a native (non
				// AJAX) submit needs its name and value to reach the server — the
				// is-loading class removes pointer events instead.
				button.classList.add( 'is-loading' );
				button.setAttribute( 'aria-busy', 'true' );
				self.announce( i18n.processing || '' );
			} );
		},

		/**
		 * Restores the submit button after a failed validation round.
		 */
		resetSubmitState: function () {
			var button = document.getElementById( 'place_order' );

			if ( ! button ) {
				return;
			}

			button.classList.remove( 'is-loading' );
			button.removeAttribute( 'aria-busy' );
		},

		/* ------------------------------------------------------------------
		 * WooCommerce events
		 * --------------------------------------------------------------- */

		bindWooEvents: function () {
			var self = this;

			if ( ! $ ) {
				return;
			}

			$( document.body ).on( 'updated_checkout', function () {
				self.form = document.querySelector( 'form.checkout' );
				self.refreshSummaryTotal();
				// The payment box is re-rendered by WooCommerce on every refresh, so the
				// place order button and its total come back correct on their own; only
				// the loading state has to be cleared.
				self.resetSubmitState();
				// Re-apply without moving focus: an order review refresh must never steal
				// the caret from the field the customer is typing in.
				self.syncBillingChoice( false );
				self.announce( i18n.totalsUpdated || '' );
			} );

			$( document.body ).on( 'checkout_error', function () {
				self.resetSubmitState();
				self.syncBillingChoice( false );
				self.focusFirstError();
			} );

			$( document.body ).on( 'applied_coupon removed_coupon', function () {
				self.refreshSummaryTotal();
			} );
		},

		/**
		 * Moves focus to the first field WooCommerce marked as invalid and links the
		 * message to it so screen readers announce the reason.
		 */
		focusFirstError: function () {
			var row = document.querySelector( '.kcp-checkout .form-row.woocommerce-invalid' );
			var notices = document.querySelector( '.woocommerce-NoticeGroup-checkout, .woocommerce-error' );

			if ( notices ) {
				notices.setAttribute( 'role', 'alert' );
				notices.setAttribute( 'tabindex', '-1' );
			}

			if ( ! row ) {
				if ( notices && notices.focus ) {
					notices.focus();
				}
				return;
			}

			var field = row.querySelector( 'input, select, textarea' );

			if ( field ) {
				field.setAttribute( 'aria-invalid', 'true' );

				if ( field.scrollIntoView ) {
					field.scrollIntoView( { block: 'center', behavior: 'smooth' } );
				}

				field.focus( { preventScroll: true } );
			}

			this.announce( i18n.reviewErrors || '' );
		}
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			KanzooCheckout.init();
		} );
	} else {
		KanzooCheckout.init();
	}

	window.KanzooCommercePages = window.KanzooCommercePages || {};
	window.KanzooCommercePages.checkoutApi = KanzooCheckout;
}( window, document, window.jQuery ) );
