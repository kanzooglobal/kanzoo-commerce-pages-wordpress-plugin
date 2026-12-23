/**
 * Kanzoo Commerce Pages — cart behaviour.
 *
 * Vanilla JavaScript only. Quantity steppers, optional AJAX quantity updates and item
 * removal, plus the shipping calculator disclosure. Every request goes through the
 * plugin's nonce protected endpoints, and WooCommerce recalculates the totals.
 */
( function ( window, document ) {
	'use strict';

	var settings = window.KanzooCommercePages || {};
	var i18n = settings.i18n || {};
	var cartSettings = settings.cart || {};

	var KanzooCart = {

		init: function () {
			this.bindStepper();
			this.bindCalculator();
			this.bindMiniCartRemoval();
			this.measureTotals();

			if ( cartSettings.ajaxUpdates ) {
				this.bindAjaxQuantity();
				this.bindAjaxRemoval();
			}
		},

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

		/**
		 * Returns the quantity input inside a stepper.
		 *
		 * @param {Element} wrapper Stepper wrapper.
		 * @return {HTMLInputElement|null} Input.
		 */
		inputOf: function ( wrapper ) {
			return wrapper ? wrapper.querySelector( 'input.qty, input[type="number"]' ) : null;
		},

		bindStepper: function () {
			var self = this;

			document.addEventListener( 'click', function ( event ) {
				var button = event.target.closest ? event.target.closest( '[data-kcp-qty-step]' ) : null;

				if ( ! button ) {
					return;
				}

				event.preventDefault();

				var wrapper = button.closest( '[data-kcp-qty]' );
				var input = self.inputOf( wrapper );

				if ( ! input ) {
					return;
				}

				var step = parseFloat( input.getAttribute( 'step' ) ) || 1;
				var min = '' !== input.getAttribute( 'min' ) && null !== input.getAttribute( 'min' ) ? parseFloat( input.getAttribute( 'min' ) ) : 0;
				var max = input.getAttribute( 'max' ) ? parseFloat( input.getAttribute( 'max' ) ) : null;
				var current = parseFloat( input.value ) || 0;
				var next = current + ( step * parseFloat( button.getAttribute( 'data-kcp-qty-step' ) ) );

				if ( next < min ) {
					next = min;
				}

				if ( null !== max && next > max ) {
					next = max;
				}

				if ( next === current ) {
					return;
				}

				input.value = next;
				input.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
			} );
		},

		/**
		 * Debounced AJAX quantity updates.
		 */
		bindAjaxQuantity: function () {
			var self = this;
			var timers = {};

			document.addEventListener( 'change', function ( event ) {
				var input = event.target;

				if ( ! input || ! input.matches || ! input.matches( 'input.qty, .kcp-qty input[type="number"]' ) ) {
					return;
				}

				var row = input.closest( '[data-kcp-cart-item]' );

				if ( ! row ) {
					return;
				}

				var key = row.getAttribute( 'data-kcp-cart-item' );

				window.clearTimeout( timers[ key ] );
				timers[ key ] = window.setTimeout( function () {
					self.updateQuantity( key, input.value, row );
				}, 450 );
			} );
		},

		bindAjaxRemoval: function () {
			var self = this;

			document.addEventListener( 'click', function ( event ) {
				var link = event.target.closest ? event.target.closest( '.kcp-cart__table .kcp-remove' ) : null;

				if ( ! link ) {
					return;
				}

				var row = link.closest( '[data-kcp-cart-item]' );

				if ( ! row ) {
					return;
				}

				event.preventDefault();
				self.removeItem( row.getAttribute( 'data-kcp-cart-item' ), row );
			} );
		},

		/**
		 * Mini cart removal falls back to the standard WooCommerce link, which already
		 * refreshes the fragments, so nothing is intercepted here beyond a busy state.
		 */
		bindMiniCartRemoval: function () {
			document.addEventListener( 'click', function ( event ) {
				var link = event.target.closest ? event.target.closest( '.kcp-mini-cart .kcp-remove' ) : null;

				if ( link ) {
					link.classList.add( 'is-loading' );
				}
			} );
		},

		request: function ( action, data ) {
			var body = new window.FormData();

			body.append( 'action', action );
			body.append( 'nonce', settings.nonce || '' );

			Object.keys( data ).forEach( function ( key ) {
				body.append( key, data[ key ] );
			} );

			return window.fetch( settings.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			} ).then( function ( response ) {
				return response.json();
			} );
		},

		setBusy: function ( row, busy ) {
			if ( ! row ) {
				return;
			}

			row.classList.toggle( 'is-busy', !! busy );
			row.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
		},

		applyFragments: function ( fragments ) {
			if ( ! fragments ) {
				return;
			}

			Object.keys( fragments ).forEach( function ( selector ) {
				var target = document.querySelector( selector );

				if ( target ) {
					target.outerHTML = fragments[ selector ];
				}
			} );
		},

		/**
		 * Asks WooCommerce to refresh the small carts on the page, the theme's in the header as
		 * well as the Kanzoo mini cart. Without its script on the page nobody listens.
		 */
		refreshMiniCarts: function () {
			if ( window.jQuery ) {
				window.jQuery( document.body ).trigger( 'wc_fragment_refresh' );
			}
		},

		updateQuantity: function ( key, quantity, row ) {
			var self = this;

			this.setBusy( row, true );
			this.announce( i18n.updating || '' );

			this.request( 'kcp_update_quantity', { cart_item_key: key, quantity: quantity } )
				.then( function ( response ) {
					if ( ! response || ! response.success ) {
						self.fallbackReload();
						return;
					}

					if ( response.data.isEmpty ) {
						self.fallbackReload();
						return;
					}

					if ( response.data.item && response.data.item.subtotal ) {
						var cell = row.querySelector( '[data-kcp-item-subtotal]' );
						if ( cell ) {
							cell.innerHTML = response.data.item.subtotal;
						}
					}

					if ( 0 === parseFloat( quantity ) ) {
						row.parentNode.removeChild( row );
					}

					self.applyFragments( response.data.fragments );
					self.refreshMiniCarts();
					self.announce( i18n.totalsUpdated || '' );
				} )
				.catch( function () {
					self.fallbackReload();
				} )
				.then( function () {
					self.setBusy( row, false );
				} );
		},

		removeItem: function ( key, row ) {
			var self = this;

			this.setBusy( row, true );

			this.request( 'kcp_remove_item', { cart_item_key: key } )
				.then( function ( response ) {
					if ( ! response || ! response.success ) {
						self.fallbackReload();
						return;
					}

					if ( response.data.isEmpty ) {
						self.fallbackReload();
						return;
					}

					if ( row.parentNode ) {
						row.parentNode.removeChild( row );
					}

					self.applyFragments( response.data.fragments );
					self.refreshMiniCarts();
					self.announce( i18n.itemRemoved || '' );
				} )
				.catch( function () {
					self.fallbackReload();
				} );
		},

		/**
		 * When anything unexpected happens the page is reloaded so the customer always
		 * sees the authoritative WooCommerce cart.
		 */
		fallbackReload: function () {
			window.location.reload();
		},

		/**
		 * Tells the stylesheet how tall the totals are, so that on a low screen they stop
		 * where the checkout button can still be seen.
		 */
		measureTotals: function () {
			var panel = document.querySelector( '.kcp-cart__totals--sticky' );

			if ( ! panel || ! window.ResizeObserver ) {
				return;
			}

			new window.ResizeObserver( function () {
				panel.style.setProperty( '--kcp-panel-height', panel.offsetHeight + 'px' );
			} ).observe( panel );
		},

		bindCalculator: function () {
			document.addEventListener( 'click', function ( event ) {
				var toggle = event.target.closest ? event.target.closest( '[data-kcp-calc-toggle]' ) : null;

				if ( ! toggle ) {
					return;
				}

				var panel = document.getElementById( toggle.getAttribute( 'aria-controls' ) );

				if ( ! panel ) {
					return;
				}

				var expanded = 'true' === toggle.getAttribute( 'aria-expanded' );

				toggle.setAttribute( 'aria-expanded', expanded ? 'false' : 'true' );
				panel.hidden = expanded;
			} );
		}
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			KanzooCart.init();
		} );
	} else {
		KanzooCart.init();
	}

	window.KanzooCommercePages = window.KanzooCommercePages || {};
	window.KanzooCommercePages.cartApi = KanzooCart;
}( window, document ) );
