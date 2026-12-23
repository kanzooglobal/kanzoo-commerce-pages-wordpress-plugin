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

		/** Changes that wait for the customer to stop typing, by cart item key. */
		waiting: {},

		/** The request that is on its way, and those behind it. One at a time: see queue(). */
		line: window.Promise.resolve(),

		/** How many requests have not been answered yet. */
		open: 0,

		/** Whether one of the requests in this line was refused. */
		refused: false,

		/** Whether the page is about to be loaded again. */
		reloading: false,

		/** Whether something that has waited is being done at this moment. */
		passing: false,

		init: function () {
			this.bindStepper();
			this.bindCalculator();
			this.bindMiniCartRemoval();
			this.bindEmptied();
			this.measureTotals();
			this.explainReload();

			if ( cartSettings.ajaxUpdates ) {
				this.bindUpdateButton();
				this.bindAjaxQuantity();
				this.bindAjaxRemoval();
				this.bindWooCommerce();
				this.bindLeaving();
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
				var up = parseFloat( button.getAttribute( 'data-kcp-qty-step' ) ) > 0;

				// To the next allowed quantity, counted from the lowest one as browsers do.
				var steps = ( current - min ) / step;
				var next = min + ( step * ( up ? Math.floor( steps + 1e-6 ) + 1 : Math.ceil( steps - 1e-6 ) - 1 ) );

				// Computers add 0.1 and 0.2 up to 0.30000000000000004.
				next = parseFloat( next.toFixed( 6 ) );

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
		 * Sends a new quantity shortly after the customer has stopped changing it.
		 */
		/**
		 * Quantities are saved by themselves, so "Update cart" stays out of sight until a field that
		 * another plugin added to the cart is changed: that one is only saved by the button.
		 */
		bindUpdateButton: function () {
			Array.prototype.forEach.call( document.querySelectorAll( '.kcp-cart' ), function ( cart ) {
				cart.classList.add( 'kcp-cart--live' );
			} );

			var changed = function ( event ) {
				var field = event.target;
				var form = field && field.closest ? field.closest( '.kcp-cart__form' ) : null;
				var button = form ? form.querySelector( '.kcp-cart__update' ) : null;

				if ( button && ! field.matches( 'input.qty, .kcp-qty input, .kcp-coupon__input, [type="hidden"]' ) ) {
					button.classList.add( 'is-needed' );
					button.disabled = false;
				}
			};

			document.addEventListener( 'input', changed );
			document.addEventListener( 'change', changed );
		},

		bindAjaxQuantity: function () {
			var self = this;
			var changed = function ( event ) {
				var input = event.target;

				if ( ! input || ! input.matches || ! input.matches( 'input.qty, .kcp-qty input[type="number"]' ) ) {
					return;
				}

				var row = input.closest( '[data-kcp-cart-item]' );

				if ( ! row ) {
					return;
				}

				var key = row.getAttribute( 'data-kcp-cart-item' );

				self.forget( key );

				// The cross next to it takes a product out too, and offers to undo it.
				if ( 0 === parseFloat( input.value ) && self.removeByLink( row ) ) {
					return;
				}

				// An empty box is not a wish to take the product out: the quantity comes back.
				if ( '' === input.value.trim() && ( ! input.validity || ! input.validity.badInput ) ) {
					input.value = input.defaultValue;
					return;
				}

				// The highest quantity is left to the server, which knows the stock of this moment.
				if ( input.validity && ! input.validity.valid && ! input.validity.rangeOverflow ) {
					var reason = input.validationMessage;

					input.value = input.defaultValue;
					self.showMessage( reason );
					return;
				}

				self.waiting[ key ] = {
					quantity: input.value,
					timer: window.setTimeout( function () {
						self.send( key );
					}, 450 )
				};
			};

			// Buttons of a theme or a plugin often say so through jQuery, which only jQuery hears.
			if ( window.jQuery ) {
				window.jQuery( document ).on( 'change', changed );
			} else {
				document.addEventListener( 'change', changed );
			}
		},

		/**
		 * Lets what WooCommerce's own script does wait for the changes before it: the cross, a
		 * coupon, another way of delivery. Each request reads the whole cart and writes it back, so
		 * of two at the same time one is lost.
		 */
		bindWooCommerce: function () {
			var self = this;

			document.addEventListener( 'submit', function ( event ) {
				var form = event.target;

				if ( ! form.matches || ! form.matches( '.kcp-cart__form' ) ) {
					return;
				}

				var button = event.submitter || form.querySelector( '[type="submit"][clicked="true"]' );
				var active = document.activeElement;

				// WooCommerce's own update, for example with the Enter key, takes the quantities along.
				if ( ! button || 'apply_coupon' !== button.name || ( active && active.matches( 'input.qty' ) ) ) {
					Object.keys( self.waiting ).forEach( function ( key ) {
						self.forget( key );
					} );
					return;
				}

				var waits = self.wait( event, function () {
					button.classList.remove( 'is-loading' );

					// The message about the quantity would be gone with the one about the coupon.
					if ( self.refused ) {
						return;
					}

					if ( form.requestSubmit ) {
						form.requestSubmit( button );
					} else {
						button.click();
					}
				} );

				if ( waits ) {
					button.classList.add( 'is-loading' );
				}
			}, true );

			document.addEventListener( 'click', function ( event ) {
				var link = event.target.closest ? event.target.closest( '.kcp-cart__form .product-remove > a, .kcp-cart a.woocommerce-remove-coupon' ) : null;

				if ( ! link || ! self.hasCartScript() ) {
					return;
				}

				var row = link.closest( '[data-kcp-cart-item]' );
				var key = row ? row.getAttribute( 'data-kcp-cart-item' ) : '';
				var code = link.getAttribute( 'data-coupon' );

				if ( row ) {
					// How many there were to be of it does not matter any more.
					self.forget( key );
				}

				self.wait( event, function () {
					// Printed again in the meantime, or gone after a second click.
					var now = Array.prototype.filter.call( document.querySelectorAll( '.kcp-cart__form .product-remove > a, .kcp-cart a.woocommerce-remove-coupon' ), function ( other ) {
						return row ? self.rowOf( key ) && self.rowOf( key ).contains( other ) : other.getAttribute( 'data-coupon' ) === code;
					} )[ 0 ];

					if ( now ) {
						now.click();
					}
				} );
			}, true );

			document.addEventListener( 'change', function ( event ) {
				var field = event.target;

				if ( ! field.matches || ! field.matches( '.kcp-cart [name^="shipping_method"]' ) || ! self.hasCartScript() ) {
					return;
				}

				var name = field.name;
				var value = field.value;

				self.wait( event, function () {
					// The totals, and the ways of delivery in them, have been printed again.
					Array.prototype.forEach.call( document.querySelectorAll( '.kcp-cart [name^="shipping_method"]' ), function ( now ) {
						if ( now.name !== name || ( 'SELECT' !== now.nodeName && now.value !== value ) ) {
							return;
						}

						if ( 'SELECT' === now.nodeName ) {
							now.value = value;
						} else {
							now.checked = true;
						}

						now.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
					} );
				} );
			}, true );
		},

		/**
		 * Stops an event while changes are waiting or on their way, and does it again after them.
		 *
		 * @param {Event}    event Event.
		 * @param {Function} again What to do when they are through.
		 * @return {boolean} Whether it has to wait.
		 */
		wait: function ( event, again ) {
			var self = this;

			if ( this.passing ) {
				return false;
			}

			Object.keys( this.waiting ).forEach( function ( key ) {
				self.send( key );
			} );

			if ( ! this.open ) {
				return false;
			}

			event.preventDefault();
			event.stopImmediatePropagation();
			this.after( again );

			return true;
		},

		/**
		 * Gives something that WooCommerce's script does its place behind our requests, and lets
		 * those that come later wait for it.
		 *
		 * @param {Function} act What to do.
		 */
		after: function ( act ) {
			var self = this;

			if ( ! this.open ) {
				this.refused = false;
			}

			this.open++;

			this.line = this.line.then( function () {
				return self.quiet();
			} ).then( function () {
				if ( self.reloading ) {
					return;
				}

				self.passing = true;

				try {
					act();
				} finally {
					self.passing = false;
				}

				return self.quiet();
			} ).catch( function () {
				// The next one in line has nothing to do with it.
			} ).then( function () {
				self.open--;
			} );
		},

		/**
		 * Waits until WooCommerce's script has an answer. It marks what it works on.
		 *
		 * @return {Promise} Resolved then, or after eight seconds.
		 */
		quiet: function () {
			return new window.Promise( function ( resolve ) {
				var tries = 0;
				var look = function () {
					tries++;

					if ( tries > 160 || ! document.querySelector( '.kcp-cart .woocommerce-cart-form.processing, .kcp-cart .cart_totals.processing' ) ) {
						resolve();
						return;
					}

					window.setTimeout( look, 50 );
				};

				look();
			} );
		},

		/**
		 * Drops a change that has not been sent yet.
		 *
		 * @param {string} key Cart item key.
		 */
		forget: function ( key ) {
			if ( this.waiting[ key ] ) {
				window.clearTimeout( this.waiting[ key ].timer );
				delete this.waiting[ key ];
			}
		},

		/**
		 * Sends a waiting change now.
		 *
		 * @param {string} key Cart item key.
		 */
		send: function ( key ) {
			var change = this.waiting[ key ];

			if ( change ) {
				this.forget( key );
				this.updateQuantity( key, change.quantity );
			}
		},

		/**
		 * Lets a customer who goes on to the checkout right after a change take it along.
		 */
		bindLeaving: function () {
			var self = this;

			document.addEventListener( 'click', function ( event ) {
				var link = event.target.closest ? event.target.closest( 'a.checkout-button, a.checkout' ) : null;

				if ( ! link || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey ) {
					return;
				}

				Object.keys( self.waiting ).forEach( function ( key ) {
					self.send( key );
				} );

				if ( ! self.open ) {
					return;
				}

				event.preventDefault();
				link.classList.add( 'is-loading' );
				link.setAttribute( 'aria-busy', 'true' );

				// A shop that does not answer at all is no reason to keep the customer here for ever.
				var patience = new window.Promise( function ( resolve ) {
					window.setTimeout( resolve, 8000 );
				} );

				window.Promise.race( [ self.line, patience ] ).then( function () {
					if ( ! self.refused ) {
						window.location.href = link.href;
						return;
					}

					// The totals, and the button with them, are new. This one may still be the theme's.
					link.classList.remove( 'is-loading' );
					link.removeAttribute( 'aria-busy' );
				} );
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

				// WooCommerce's cart script removes the product itself, and offers to undo it.
				if ( ! row || self.hasCartScript() ) {
					return;
				}

				event.preventDefault();
				self.removeItem( row.getAttribute( 'data-kcp-cart-item' ), row );
			} );
		},

		/**
		 * Whether WooCommerce's own cart script is on this page.
		 *
		 * @return {boolean} True when it is.
		 */
		hasCartScript: function () {
			return Boolean( window.jQuery && window.wc_cart_params );
		},

		/**
		 * Takes a product out the way the cross in its row does.
		 *
		 * @param {Element} row Row of the product.
		 * @return {boolean} False when there is no such cross, or nobody listens to it.
		 */
		removeByLink: function ( row ) {
			var self = this;
			var key = row.getAttribute( 'data-kcp-cart-item' );
			var cross = '.product-remove > a';

			if ( ! row.querySelector( cross ) || ! this.hasCartScript() ) {
				return false;
			}

			this.after( function () {
				var now = self.rowOf( key );

				if ( now ) {
					window.jQuery( now.querySelector( cross ) ).trigger( 'click' );
				}
			} );

			return true;
		},

		/**
		 * Shows the empty cart after WooCommerce's script has taken out the last product. That
		 * script looks for a wrapper that this page does not have, and would leave the products
		 * and the total where they were.
		 */
		bindEmptied: function () {
			var self = this;

			if ( ! window.jQuery ) {
				return;
			}

			window.jQuery( document.body ).on( 'wc_cart_emptied', function () {
				var grid = document.querySelector( '.kcp-cart .kcp-cart__grid' );

				if ( ! grid || ! grid.querySelector( '.woocommerce-cart-form' ) ) {
					return;
				}

				self.setBusy( grid, true );

				// With removed_item WooCommerce keeps what was taken out. Without it, "Undo" brings nothing back.
				window.fetch( self.address( { removed_item: '1' } ), { credentials: 'same-origin' } ).then( function ( response ) {
					return response.text();
				} ).then( function ( html ) {
					var empty = new window.DOMParser().parseFromString( html, 'text/html' ).querySelector( '.kcp-empty--cart' );
					var title = document.querySelector( '.kcp-cart__title' );

					if ( ! empty ) {
						self.fallbackReload();
						return;
					}

					// The script has put the title of the empty cart among the messages.
					Array.prototype.forEach.call( document.querySelectorAll( '.woocommerce-notices-wrapper > .kcp-empty__title' ), function ( node ) {
						node.parentNode.removeChild( node );
					} );

					if ( title ) {
						title.parentNode.removeChild( title );
					}

					grid.parentNode.replaceChild( document.importNode( empty, true ), grid );

					// "Undo" loads the page again. A link that added a product would then add another.
					window.history.replaceState( window.history.state, '', self.address() );
				} ).catch( function () {
					self.fallbackReload();
				} );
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

			var url = settings.cartUrl ? settings.cartUrl.replace( '%%endpoint%%', action ) : settings.ajaxUrl;

			return window.fetch( url, {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			} ).then( function ( response ) {
				return response.json();
			}, function () {
				return { offline: true };
			} );
		},

		/**
		 * Sends one request after the other. Two at the same time would both start from the cart
		 * as it was, and the later one would undo what the first one changed.
		 *
		 * @param {string}   action Action name.
		 * @param {Object}   data   Request data.
		 * @param {Function} done   Called with the answer.
		 * @param {Function} undone Called when the shop could not be reached.
		 */
		queue: function ( action, data, done, undone ) {
			var self = this;

			if ( ! this.open ) {
				this.refused = false;
			}

			this.open++;

			this.line = this.line.then( function () {
				return self.quiet();
			} ).then( function () {
				return self.request( action, data );
			} ).then( function ( response ) {
				if ( response && response.offline ) {
					// Without a connection a new page would be the browser's error page.
					undone();
					self.showMessage( i18n.errorGeneric || '' );
				} else if ( response && response.success && ! response.data.isEmpty ) {
					done( response.data );
				} else {
					self.fallbackReload( ! response || ! response.success );
				}
			} ).catch( function () {
				self.fallbackReload( true );
			} ).then( function () {
				self.open--;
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

		/**
		 * Tells payment plugins that the totals were printed again, so that they draw their
		 * buttons there again.
		 */
		tellTotals: function () {
			if ( window.jQuery ) {
				window.jQuery( document.body ).trigger( 'updated_cart_totals' );
			}
		},

		rowOf: function ( key ) {
			return document.querySelector( '[data-kcp-cart-item="' + key + '"]' );
		},

		updateQuantity: function ( key, quantity ) {
			var self = this;

			this.setBusy( this.rowOf( key ), true );
			this.announce( i18n.updating || '' );

			this.queue( 'kcp_update_quantity', { cart_item_key: key, quantity: quantity }, function ( cart ) {
				self.setBusy( self.rowOf( key ), false );
				self.showCart( cart, key, quantity );
			}, function () {
				var row = self.rowOf( key );
				var input = row ? self.inputOf( row ) : null;

				self.setBusy( row, false );

				if ( input && ! self.waiting[ key ] ) {
					input.value = input.defaultValue;
				}
			} );
		},

		removeItem: function ( key, row ) {
			var self = this;

			this.forget( key );
			this.setBusy( row, true );

			this.queue( 'kcp_remove_item', { cart_item_key: key }, function ( cart ) {
				self.showCart( cart, key, '' );
			}, function () {
				self.setBusy( self.rowOf( key ), false );
			} );
		},

		/**
		 * Shows the cart as the server has it now.
		 *
		 * @param {Object} cart    Answer of the server.
		 * @param {string} changed Key of the product that was changed.
		 * @param {string} sent    Quantity that was asked for.
		 */
		showCart: function ( cart, changed, sent ) {
			var self = this;
			var items = cart.items || {};
			var rows = {};

			document.querySelectorAll( '[data-kcp-cart-item]' ).forEach( function ( row ) {
				rows[ row.getAttribute( 'data-kcp-cart-item' ) ] = row;
			} );

			if ( ! items[ changed ] && rows[ changed ] ) {
				this.removeRow( rows[ changed ] );
				delete rows[ changed ];
			}

			// Another product came or went as well, for example a gift.
			if ( Object.keys( items ).sort().join() !== Object.keys( rows ).sort().join() ) {
				this.fallbackReload();
				return;
			}

			Object.keys( rows ).forEach( function ( key ) {
				self.showItem( rows[ key ], items[ key ], key === changed ? sent : null );
			} );

			this.applyFragments( cart.fragments );
			this.tellTotals();
			this.refreshMiniCarts();

			this.showNotices( cart.notices || '', ( items[ changed ] ? i18n.totalsUpdated : i18n.itemRemoved ) || '' );
		},

		/**
		 * Takes a row out without losing the place of somebody who uses the keyboard.
		 *
		 * @param {Element} row Row of the product.
		 */
		removeRow: function ( row ) {
			var table = row.closest( 'table' );
			var inside = row.contains( document.activeElement );

			row.parentNode.removeChild( row );

			if ( inside && table ) {
				table.setAttribute( 'tabindex', '-1' );
				table.focus( { preventScroll: true } );
			}
		},

		/**
		 * Shows one product as the server has it.
		 *
		 * @param {Element}     row  Row of the product.
		 * @param {Object}      item Quantity, price and subtotal.
		 * @param {string|null} sent Quantity that was asked for, when this product was changed.
		 */
		showItem: function ( row, item, sent ) {
			var input = this.inputOf( row );
			var key = row.getAttribute( 'data-kcp-cart-item' );

			[ 'price', 'subtotal' ].forEach( function ( name ) {
				var cell = row.querySelector( '[data-kcp-item-' + name + ']' );

				if ( cell ) {
					cell.innerHTML = item[ name ];
				}
			} );

			if ( ! input ) {
				return;
			}

			// Somebody who has gone on typing in this box is not interrupted.
			var typing = input === document.activeElement && input.value !== input.defaultValue && input.value !== sent;
			var shown = this.waiting[ key ] || typing ? input.value : item.quantity;

			input.defaultValue = item.quantity;
			input.value = shown;
		},

		/**
		 * Shows what WooCommerce or another plugin has to say about the change.
		 *
		 * @param {string} html    Printed messages, or an empty text.
		 * @param {string} message What to announce when there are none.
		 */
		showNotices: function ( html, message ) {
			var cart = document.querySelector( '.kcp-cart' );
			var wrapper = cart ? cart.querySelector( '.woocommerce-notices-wrapper' ) : null;
			var errors = '.woocommerce-error, .is-error';

			if ( ! cart ) {
				return;
			}

			if ( ! html ) {
				// What was wrong before this change is not wrong any more.
				if ( ! this.refused ) {
					cart.querySelectorAll( errors ).forEach( function ( notice ) {
						notice.parentNode.removeChild( notice );
					} );
				}

				this.announce( message );
				return;
			}

			if ( ! wrapper ) {
				wrapper = document.createElement( 'div' );
				wrapper.className = 'woocommerce-notices-wrapper';
				cart.insertBefore( wrapper, cart.firstChild );
			}

			if ( ! this.refused ) {
				wrapper.innerHTML = '';
			}

			wrapper.insertAdjacentHTML( 'beforeend', html );
			this.refused = this.refused || null !== wrapper.querySelector( errors );

			// Most messages are read out by themselves.
			if ( ! wrapper.querySelector( '[role="alert"], [role="status"]' ) ) {
				this.announce( wrapper.textContent.replace( /\s+/g, ' ' ).trim() );
			}

			// The quantity boxes are further down, on a phone often a whole screen.
			var top = wrapper.getBoundingClientRect().top;

			if ( top < 0 || top > window.innerHeight - 80 ) {
				wrapper.style.scrollMarginTop = '120px';
				wrapper.scrollIntoView( { block: 'start' } );
			}
		},

		/**
		 * Shows a message of the browser itself, such as "Please enter a number".
		 *
		 * @param {string} text Message.
		 */
		showMessage: function ( text ) {
			var list = document.createElement( 'ul' );
			var line = document.createElement( 'li' );

			list.className = 'woocommerce-error';
			list.setAttribute( 'role', 'alert' );
			line.textContent = text;
			list.appendChild( line );

			if ( ! this.open ) {
				this.refused = false;
			}

			// Several changes can fail for the same reason.
			var known = Array.prototype.some.call( document.querySelectorAll( '.kcp-cart .woocommerce-notices-wrapper li' ), function ( item ) {
				return item.textContent === text;
			} );

			if ( ! this.refused || ! known ) {
				this.showNotices( list.outerHTML, '' );
			}
		},

		/**
		 * When anything unexpected happens the page is reloaded so the customer always
		 * sees the authoritative WooCommerce cart.
		 *
		 * @param {boolean} lost Whether the change was lost, which the new page then says.
		 */
		fallbackReload: function ( lost ) {
			this.refused = true;
			this.reloading = true;

			if ( lost ) {
				try {
					window.sessionStorage.setItem( 'kcpCartLost', '1' );
				} catch ( error ) {
					// Without storage there is only the old quantity to see.
				}
			}

			var address = this.address();

			if ( address === window.location.href ) {
				window.location.reload();
			} else {
				window.location.replace( address );
			}
		},

		/**
		 * Returns the address of this page without what would change the cart once more, such as
		 * the link that added a product on the way in.
		 *
		 * @param {Object} extra Parameters to add.
		 * @return {string} Address.
		 */
		address: function ( extra ) {
			var url = new window.URL( window.location.href );

			[ 'add-to-cart', 'quantity', 'remove_item', 'undo_item', 'removed_item', '_wpnonce' ].forEach( function ( name ) {
				if ( url.searchParams.has( name ) ) {
					url.searchParams.delete( name );
				}
			} );

			Object.keys( extra || {} ).forEach( function ( name ) {
				url.searchParams.set( name, extra[ name ] );
			} );

			return url.toString();
		},

		/**
		 * Says after a reload why the quantity is the old one again.
		 */
		explainReload: function () {
			try {
				if ( document.querySelector( '.kcp-cart' ) && window.sessionStorage.getItem( 'kcpCartLost' ) ) {
					window.sessionStorage.removeItem( 'kcpCartLost' );
					this.showMessage( i18n.errorGeneric || '' );
				}
			} catch ( error ) {
				// Storage is switched off.
			}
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
