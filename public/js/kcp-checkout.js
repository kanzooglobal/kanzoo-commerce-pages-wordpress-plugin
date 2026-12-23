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

			// Billing values that the delivery address was copied over, by field id.
			this.ownBilling = {};

			// Delivery values that a billing field does not take, by field id.
			this.refusedBilling = {};
			this.statesReady = false;

			this.bindSummary();
			this.measureSummary();
			this.bindLoginToggle();
			this.bindBillingToggle();
			this.bindShipToDifferent();
			this.bindCoupon();
			this.keepConsent();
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

			// What the shopper chose. The wide layout is always open and must not change it.
			var open = 'collapsed' !== summary.getAttribute( 'data-kcp-summary-mode' );

			var sync = function ( expanded ) {
				summary.classList.toggle( 'is-open', expanded );
				toggle.setAttribute( 'aria-expanded', expanded ? 'true' : 'false' );

				if ( label ) {
					label.textContent = expanded
						? ( i18n.summaryHide || 'Hide order summary' )
						: ( i18n.summaryShow || 'Show order summary' );
				}
			};

			var applyLayout = function () {
				if ( ! isCollapsible() ) {
					// Two columns: always expanded, and report it as such to assistive tech.
					summary.classList.add( 'is-open' );
					toggle.setAttribute( 'aria-expanded', 'true' );
					return;
				}

				sync( open );
			};

			applyLayout();

			toggle.addEventListener( 'click', function () {
				open = ! summary.classList.contains( 'is-open' );
				sync( open );
			} );

			this.watchWidth( summary, applyLayout );
		},

		/**
		 * Tells the stylesheet how tall the order summary is.
		 *
		 * A summary that stays in view while the form scrolls has to stop higher up when it is
		 * taller than the screen, or its total could not be reached until the end of the form.
		 */
		measureSummary: function () {
			var panel = document.querySelector( '.kcp-summary--sticky' );

			if ( ! panel || ! window.ResizeObserver ) {
				return;
			}

			new window.ResizeObserver( function () {
				panel.style.setProperty( '--kcp-panel-height', panel.offsetHeight + 'px' );
			} ).observe( panel );
		},

		/**
		 * Runs a callback when the space the page is given changes.
		 *
		 * The layout follows its own width, which can change while the window does not: a theme
		 * sidebar opens, or a page builder tab becomes visible.
		 *
		 * @param {Element}  element  Element inside the page.
		 * @param {Function} callback Callback.
		 */
		watchWidth: function ( element, callback ) {
			var box = element.closest( '.kcp-fit' ) || element.parentNode;

			if ( window.ResizeObserver ) {
				new window.ResizeObserver( function () {
					window.requestAnimationFrame( callback );
				} ).observe( box );
			}

			window.addEventListener( 'resize', callback );
		},

		/**
		 * Keeps the collapsed summary total in step with the order review.
		 */
		refreshSummaryTotal: function () {
			var target = document.querySelector( '[data-kcp-summary-total]' );
			var source = document.querySelector( '.kcp-summary__total td' );

			if ( target && source ) {
				// The amount only. Other plugins add a sentence to the total, and the bar has one line.
				var amount = source.querySelector( '.woocommerce-Price-amount' );

				target.innerHTML = amount ? amount.outerHTML : source.innerHTML;
			}
		},

		/* ------------------------------------------------------------------
		 * Inline sign in
		 * --------------------------------------------------------------- */

		bindLoginToggle: function () {
			var toggle = document.querySelector( '[data-kcp-login-toggle]' );
			var panel = document.getElementById( 'kcp-login-panel' );

			var show = function ( open ) {
				panel.hidden = ! open;

				if ( toggle ) {
					toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				}

				if ( open ) {
					var field = panel.querySelector( 'input:not([type="hidden"])' );
					if ( field ) {
						// The panel sits above the checkout form, so bring it into view.
						field.focus();
					}
				}
			};

			// "An account is already registered with your email address. Please log in." WooCommerce's
			// script would open its own form, which is not on this page or is inside our panel.
			document.addEventListener( 'click', function ( event ) {
				var link = event.target.closest ? event.target.closest( 'a.showlogin' ) : null;

				if ( ! link || ! link.closest( '.kcp-page' ) ) {
					return;
				}

				if ( panel ) {
					event.preventDefault();
					event.stopPropagation();
					show( true );
				} else if ( ! document.querySelector( 'form.login, form.woocommerce-form--login' ) && settings.accountUrl ) {
					event.preventDefault();
					event.stopPropagation();
					window.location.href = settings.accountUrl;
				}
			}, true );

			if ( ! toggle || ! panel ) {
				return;
			}

			toggle.addEventListener( 'click', function () {
				show( panel.hidden );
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

			if ( ! fields ) {
				return;
			}

			var opening = separate && fields.hidden;

			fields.hidden = ! separate;

			if ( opening ) {
				this.restoreBilling();
			}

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

			var self = this;
			var changes = [];
			var copy = document.querySelector( '[data-kcp-billing-fields]' );

			Array.prototype.forEach.call( this.form.querySelectorAll( '[id^="shipping_"]' ), function ( field ) {
				var id = field.id.replace( /^shipping_/, 'billing_' );
				var billing = document.getElementById( id );

				// Only the hidden copy. An email or phone on screen is the customer's own, even when the
				// shop asks for the recipient's as well.
				if ( ! billing || ! copy || ! copy.contains( billing ) || 'checkbox' === billing.type || 'radio' === billing.type || billing.value === field.value ) {
					return;
				}

				// A list without this value, such as a country the shop does not sell to. Trying again
				// after each refresh would cause the next refresh, for ever. The server copies it anyway.
				if ( self.refusedBilling[ id ] === field.value ) {
					return;
				}

				if ( ! ( id in self.ownBilling ) ) {
					self.ownBilling[ id ] = billing.value;
				}

				changes.push( [ id, field.value ] );
			} );

			// Only now, because another country empties the state before it could be read.
			changes.forEach( function ( change ) {
				self.setAddressField( change[ 0 ], change[ 1 ] );
			} );

			changes.forEach( function ( change ) {
				var billing = document.getElementById( change[ 0 ] );

				if ( self.statesReady && billing && billing.value !== change[ 1 ] ) {
					self.refusedBilling[ change[ 0 ] ] = change[ 1 ];
				}
			} );
		},

		/**
		 * Puts back the billing address that the delivery address was copied over: the one from
		 * the customer's account, or the one typed before choosing "same as delivery".
		 */
		restoreBilling: function () {
			var own = this.ownBilling;
			var country = document.getElementById( 'billing_country' );

			this.ownBilling = {};
			this.refusedBilling = {};

			// Without a street there was no address, only the shop's default country. That one is needed
			// when the shop does not sell to the delivery country, or sells to one country only.
			if ( 'billing_address_1' in own && '' === own.billing_address_1 ) {
				if ( own.billing_country && country && ( '' === country.value || 'hidden' === country.type ) ) {
					this.setAddressField( 'billing_country', own.billing_country );
				}

				return;
			}

			// The country first, because it decides which states there are.
			Object.keys( own ).sort( function ( a, b ) {
				return ( 'billing_country' === b ) - ( 'billing_country' === a );
			} ).forEach( function ( id ) {
				this.setAddressField( id, own[ id ] );
			}, this );
		},

		/**
		 * Fills in one part of an address.
		 *
		 * @param {string} id    Field id.
		 * @param {string} value Value.
		 */
		setAddressField: function ( id, value ) {
			var field = document.getElementById( id );

			if ( ! field ) {
				return;
			}

			field.value = value;

			// Rebuilds the list of states for the country, so that the state has a matching option.
			if ( $ && ( 'billing_country' === id || ( 'billing_state' === id && field.value !== value ) ) ) {
				if ( 'billing_country' === id ) {
					this.refusedBilling = {};
				}

				this.refreshStates();
				document.getElementById( id ).value = value;
			}
		},

		/**
		 * Asks WooCommerce for the states of the billing country. Its event for this can put another
		 * field in place of the state.
		 */
		refreshStates: function () {
			var country = document.getElementById( 'billing_country_field' );
			var state = document.getElementById( 'billing_state_field' );
			var place = null;

			// A shop without a state in the delivery address has its billing state apart from the
			// hidden billing country, where WooCommerce does not look for it.
			if ( country && state && state.closest( '.kcp-billing-own-fields' ) ) {
				place = document.createComment( '' );
				state.parentNode.replaceChild( place, state );
				country.parentNode.insertBefore( state, country.nextSibling );
			}

			$( '#billing_country' ).trigger( 'refresh' );

			if ( place ) {
				place.parentNode.replaceChild( document.getElementById( 'billing_state_field' ), place );
			}
		},

		/**
		 * Asks WooCommerce to recalculate the order review.
		 *
		 * @param {Object} [options] Options of WooCommerce's `update_checkout` event.
		 */
		triggerUpdate: function ( options ) {
			if ( $ ) {
				$( document.body ).trigger( 'update_checkout', options );
			}
		},

		/**
		 * The same after a discount code, which can bring free delivery. WooCommerce then chooses the
		 * delivery method again, unless the page insists on the one that is selected now.
		 */
		updateAfterCoupon: function () {
			this.triggerUpdate( { update_shipping_method: false } );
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

			document.addEventListener( 'focusin', function ( event ) {
				self.couponActive = event.target.matches( '[data-kcp-coupon-input]' );

				if ( self.couponActive ) {
					self.couponField = event.target;
				}
			} );

			document.addEventListener( 'focusout', function ( event ) {
				var field = event.target;

				// The field also loses focus when WooCommerce replaces it, a moment before it is
				// gone. Only a shopper who left a field that is still there is done with it.
				window.setTimeout( function () {
					if ( field === self.couponField && field.isConnected && field !== document.activeElement ) {
						self.couponActive = false;
					}
				}, 0 );
			} );
		},

		/**
		 * Puts back the discount code being typed.
		 *
		 * WooCommerce replaces the whole order review after every change of address, delivery or
		 * payment, and the coupon field is part of it.
		 */
		keepCoupon: function () {
			var before = this.couponField;
			var field = document.querySelector( '[data-kcp-coupon-input]' );

			if ( ! before || ! field || before === field ) {
				return;
			}

			this.couponField = field;

			if ( '' === field.value ) {
				field.value = before.value;
			}

			if ( this.couponActive && ( ! document.activeElement || document.activeElement === document.body ) ) {
				field.focus( { preventScroll: true } );
				field.setSelectionRange( before.selectionStart, before.selectionEnd );
			}
		},

		/**
		 * Keeps the box for the store policies ticked when WooCommerce prints the payment box
		 * again. It does so itself for its own terms box, but does not know about this one.
		 */
		keepConsent: function () {
			var before = this.consentField;
			var field = document.getElementById( 'kcp_legal_consent' );

			if ( field && before && field !== before ) {
				field.checked = before.checked;
			}

			this.consentField = field;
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
				this.feedback( i18n.enterCoupon || '', 'error' );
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

			// A code can be limited to certain customers, whom WooCommerce knows by this.
			var email = document.getElementById( 'billing_email' );

			if ( email && email.value ) {
				body.append( 'billing_email', email.value );
			}

			var refused = true;

			window.fetch( this.wcEndpoint( 'apply_coupon' ), {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			} )
				.then( function ( response ) {
					return response.text();
				} )
				.then( function ( html ) {
					// Block themes get their notices with other class names.
					var isError = /\b(woocommerce-error|is-error)\b/.test( html );

					refused = isError;
					self.feedback( self.textFromHtml( html ), isError ? 'error' : 'success' );

					if ( ! isError ) {
						// The review may have been replaced while the code was being checked.
						[ input, self.couponField, document.querySelector( '[data-kcp-coupon-input]' ) ].forEach( function ( field ) {
							if ( field ) {
								field.value = '';
							}
						} );
					}

					self.updateAfterCoupon();
				} )
				.catch( function () {
					self.feedback( i18n.errorGeneric || '', 'error' );
				} )
				.then( function () {
					button.classList.remove( 'is-loading' );
					button.disabled = false;

					// Switching the button off took the keyboard focus away from it. After a code that was
					// accepted there is nothing to correct, and a phone would open its keyboard.
					if ( refused && ( ! document.activeElement || document.activeElement === document.body ) ) {
						( document.querySelector( '[data-kcp-coupon-input]' ) || button ).focus( { preventScroll: true } );
					}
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
					self.updateAfterCoupon();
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

			// WooCommerce marks the form as `processing` while an order is being placed. A payment
			// script can stop the submit to check a card and hand the form back without any event,
			// so the button follows that mark and not the submit itself. It is never disabled: the
			// `is-loading` class removes pointer events instead.
			var form = this.form;

			new window.MutationObserver( function () {
				var button = document.getElementById( 'place_order' );
				var busy = form.classList.contains( 'processing' );

				if ( ! button || busy === button.classList.contains( 'is-loading' ) ) {
					return;
				}

				if ( ! busy ) {
					self.resetSubmitState();
					return;
				}

				button.classList.add( 'is-loading' );
				button.setAttribute( 'aria-busy', 'true' );
				self.announce( i18n.processing || '' );
			} ).observe( form, { attributes: true, attributeFilter: [ 'class' ] } );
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

		/**
		 * Asks for the totals again when an answer was lost.
		 *
		 * WooCommerce leaves its grey layer over the payment methods and the order button then,
		 * and nothing takes it away until the customer changes the address once more.
		 */
		refreshAgain: function () {
			var self = this;
			var box = document.getElementById( 'payment' );

			this.lost = ( this.lost || 0 ) + 1;

			if ( this.lost > 12 ) {
				return;
			}

			if ( 2 === this.lost && box && i18n.totalsLost ) {
				this.lostNotice = document.createElement( 'div' );
				this.lostNotice.className = 'woocommerce-error';
				this.lostNotice.setAttribute( 'role', 'alert' );
				this.lostNotice.textContent = i18n.totalsLost;
				box.parentNode.insertBefore( this.lostNotice, box );
			}

			window.clearTimeout( this.lostTimer );
			this.lostTimer = window.setTimeout( function () {
				self.askAgain();
			}, Math.min( 15000, 2000 * this.lost ) );

			if ( ! this.hearsOnline ) {
				this.hearsOnline = true;
				window.addEventListener( 'online', function () {
					if ( self.lost ) {
						self.askAgain();
					}
				} );
			}
		},

		/**
		 * Asks now, or later when an order is on its way at this moment.
		 */
		askAgain: function () {
			var self = this;

			window.clearTimeout( this.lostTimer );

			if ( $( 'form.checkout' ).is( '.processing' ) ) {
				this.lostTimer = window.setTimeout( function () {
					self.askAgain();
				}, 2000 );
				return;
			}

			$( document.body ).trigger( 'update_checkout' );
		},

		/**
		 * The totals are up to date again.
		 */
		refreshed: function () {
			this.lost = 0;
			window.clearTimeout( this.lostTimer );

			if ( this.lostNotice && this.lostNotice.parentNode ) {
				this.lostNotice.parentNode.removeChild( this.lostNotice );
			}

			this.lostNotice = null;
		},

		bindWooEvents: function () {
			var self = this;

			if ( ! $ ) {
				return;
			}

			// From here on WooCommerce's script for countries and states answers to `refresh`.
			$( document.body ).on( 'country_to_state_changing', function () {
				self.statesReady = true;
			} );

			$( document ).on( 'ajaxError', function ( event, xhr, options, reason ) {
				if ( 'abort' !== reason && options && -1 !== String( options.url ).indexOf( 'update_order_review' ) ) {
					self.refreshAgain();
				}
			} );

			$( document.body ).on( 'updated_checkout', function () {
				self.form = document.querySelector( 'form.checkout' );
				self.refreshed();
				self.keepCoupon();
				self.keepConsent();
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
