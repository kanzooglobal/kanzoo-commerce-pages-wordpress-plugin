/**
 * Kanzoo Commerce Pages — switches the real page off inside the preview.
 *
 * Printed as the first script of a signed preview page, before the theme's and
 * WooCommerce's own. What only changes the page keeps working: panels, tabs, payment boxes.
 * What would leave the page or reach the shop does not: links, forms, scripted requests,
 * cookies and browser storage. The server refuses such requests as well.
 */
( function ( window, document ) {
	'use strict';

	var config = window.KanzooPreview || {};
	var origin = window.location.origin;
	var touched = false;
	var lastNote = 0;

	/**
	 * Tells the settings screen that something was switched off, at most every two seconds.
	 */
	var note = function () {
		var now = Date.now();

		if ( window.parent === window || now - lastNote < 2000 ) {
			return;
		}

		lastNote = now;
		window.parent.postMessage( { type: 'kcp-preview-inert' }, origin );
	};

	/* ------------------------------------------------------------------
	 * Requests
	 * --------------------------------------------------------------- */

	/**
	 * Whether a scripted request may go out: only for plain files of this site. The page's
	 * security policy holds everything else back too; an answer from here keeps the script
	 * that asked from failing.
	 *
	 * @param {string} method HTTP method.
	 * @param {string} url    Address.
	 * @return {boolean} True when allowed.
	 */
	var isAllowed = function ( method, url ) {
		var target;

		try {
			target = new window.URL( url, document.baseURI );
		} catch ( error ) {
			return false;
		}

		if ( 'blob:' === target.protocol || 'data:' === target.protocol ) {
			return true;
		}

		if ( -1 === [ 'GET', 'HEAD' ].indexOf( String( method || 'GET' ).toUpperCase() ) ) {
			return false;
		}

		return ( config.files || [] ).some( function ( folder ) {
			return 0 === ( target.origin + target.pathname ).indexOf( folder );
		} ) && /\.(css|js|mjs|json|svg|woff2?|ttf|png|jpe?g|gif|webp|avif|html)$/i.test( target.pathname );
	};

	/**
	 * Returns the current HTML of a part of the page, including what was ticked.
	 *
	 * @param {string} selector CSS selector.
	 * @return {string} HTML, or an empty string.
	 */
	var snapshot = function ( selector ) {
		var live = document.querySelector( selector );

		if ( ! live ) {
			return '';
		}

		var copy = live.cloneNode( true );
		var fields = live.querySelectorAll( 'input' );

		Array.prototype.forEach.call( copy.querySelectorAll( 'input' ), function ( field, index ) {
			field.toggleAttribute( 'checked', fields[ index ].checked );
		} );

		// Traces of WooCommerce's grey "please wait" cover.
		Array.prototype.forEach.call( copy.querySelectorAll( '.blockUI' ), function ( cover ) {
			cover.parentNode.removeChild( cover );
		} );

		// Open the box of the chosen payment method, as the server would. The boxes on screen
		// may be half way through sliding, so their own state says nothing.
		Array.prototype.forEach.call( copy.querySelectorAll( '.payment_box' ), function ( box ) {
			var method = box.closest( '.wc_payment_method' );
			var radio = method && method.querySelector( 'input[name="payment_method"]' );

			box.style.cssText = radio && ! radio.hasAttribute( 'checked' ) ? 'display:none' : '';
		} );
		copy.removeAttribute( 'style' );

		return copy.outerHTML;
	};

	/**
	 * Returns the action a request is for.
	 *
	 * @param {string} url  Address.
	 * @param {*}      body Request body.
	 * @return {string} Action name.
	 */
	var actionOf = function ( url, body ) {
		var match = /[?&]wc-ajax=([^&#]+)/.exec( url );

		if ( match ) {
			return match[ 1 ];
		}

		if ( body && 'function' === typeof body.get ) {
			return String( body.get( 'action' ) || '' );
		}

		match = 'string' === typeof body ? /(?:^|&)action=([^&]+)/.exec( body ) : null;

		return match ? match[ 1 ] : '';
	};

	/**
	 * Answers a request in the page, so that the script waiting for it carries on.
	 *
	 * @param {string} url  Address.
	 * @param {*}      body Request body.
	 * @return {{status: number, type: string, text: string}} Answer.
	 */
	var answer = function ( url, body ) {
		var json = function ( status, data ) {
			return { status: status, type: 'application/json', text: JSON.stringify( data ) };
		};
		var fragments = {};

		switch ( actionOf( url, body ) ) {
			case 'update_order_review':
				// WooCommerce covers these two until they come back.
				[ '.woocommerce-checkout-review-order-table', '.woocommerce-checkout-payment' ].forEach( function ( selector ) {
					var html = snapshot( selector );

					if ( html ) {
						fragments[ selector ] = html;
					}
				} );

				return json( 200, { result: 'success', messages: '', reload: false, has_errors: false, fragments: fragments } );

			case 'kcp_update_quantity':
			case 'kcp_remove_item':
				note();
				return json( 200, { success: true, data: { fragments: {}, item: {}, notices: '', isEmpty: false } } );

			case 'apply_coupon':
			case 'remove_coupon':
				note();
				var list = document.createElement( 'ul' );
				list.className = 'woocommerce-error';
				list.appendChild( document.createElement( 'li' ) ).textContent = config.message || '';
				return { status: 200, type: 'text/html', text: list.outerHTML };

			default:
				return json( 403, { success: false, data: { message: config.message || '' } } );
		}
	};

	var Xhr = window.XMLHttpRequest && window.XMLHttpRequest.prototype;

	if ( Xhr ) {
		var native = {
			open: Xhr.open,
			send: Xhr.send,
			abort: Xhr.abort,
			setRequestHeader: Xhr.setRequestHeader,
			getResponseHeader: Xhr.getResponseHeader,
			getAllResponseHeaders: Xhr.getAllResponseHeaders
		};

		var fill = function ( xhr, values ) {
			Object.keys( values ).forEach( function ( name ) {
				Object.defineProperty( xhr, name, { configurable: true, value: values[ name ] } );
			} );
		};

		Xhr.open = function ( method, url, async ) {
			this.kcpHeld = isAllowed( method, url ) ? null : { url: String( url ), wait: false !== async };

			if ( ! this.kcpHeld ) {
				return native.open.apply( this, arguments );
			}

			fill( this, { readyState: 1 } );
		};

		Xhr.setRequestHeader = function () {
			if ( ! this.kcpHeld ) {
				native.setRequestHeader.apply( this, arguments );
			}
		};

		Xhr.send = function ( body ) {
			var xhr = this;
			var held = this.kcpHeld;

			if ( ! held ) {
				return native.send.apply( this, arguments );
			}

			var deliver = function () {
				if ( held.stopped || xhr.kcpHeld !== held ) {
					return;
				}

				var reply = answer( held.url, body );
				var response = reply.text;

				held.type = reply.type;

				if ( 'json' === xhr.responseType ) {
					response = 'application/json' === reply.type ? JSON.parse( reply.text ) : null;
				}

				var values = { readyState: 4, status: reply.status, statusText: 200 === reply.status ? 'OK' : 'Forbidden', response: response, responseURL: held.url };

				if ( ! xhr.responseType || 'text' === xhr.responseType ) {
					values.responseText = reply.text;
				}

				fill( xhr, values );
				[ 'readystatechange', 'load', 'loadend' ].forEach( function ( name ) {
					xhr.dispatchEvent( new window.Event( name ) );
				} );
			};

			if ( held.wait ) {
				window.setTimeout( deliver, 40 );
			} else {
				deliver();
			}
		};

		Xhr.abort = function () {
			if ( ! this.kcpHeld ) {
				return native.abort.apply( this, arguments );
			}

			this.kcpHeld.stopped = true;
		};

		Xhr.getResponseHeader = function ( name ) {
			if ( ! this.kcpHeld ) {
				return native.getResponseHeader.apply( this, arguments );
			}

			return 'content-type' === String( name ).toLowerCase() ? this.kcpHeld.type || null : null;
		};

		Xhr.getAllResponseHeaders = function () {
			if ( ! this.kcpHeld ) {
				return native.getAllResponseHeaders.apply( this, arguments );
			}

			return this.kcpHeld.type ? 'content-type: ' + this.kcpHeld.type + '\r\n' : '';
		};
	}

	if ( window.fetch ) {
		var nativeFetch = window.fetch;

		window.fetch = function ( input, options ) {
			var isRequest = input && 'object' === typeof input && 'url' in input;
			var url = isRequest ? input.url : String( input );
			var method = ( options && options.method ) || ( isRequest && input.method ) || 'GET';

			if ( isAllowed( method, url ) ) {
				return nativeFetch.apply( window, arguments );
			}

			var reply = answer( url, options && options.body );

			return Promise.resolve( new window.Response( reply.text, { status: reply.status, headers: { 'Content-Type': reply.type } } ) );
		};
	}

	if ( window.navigator.sendBeacon ) {
		window.navigator.sendBeacon = function () {
			return true;
		};
	}

	[ 'WebSocket', 'EventSource' ].forEach( function ( name ) {
		if ( window[ name ] ) {
			window[ name ] = function () {
				return { readyState: 3, close: function () {}, send: function () {}, addEventListener: function () {}, removeEventListener: function () {} };
			};
		}
	} );

	/* ------------------------------------------------------------------
	 * Leaving the page
	 * --------------------------------------------------------------- */

	var onLink = function ( event ) {
		var link = event.target && event.target.closest ? event.target.closest( 'a[href], area[href]' ) : null;

		if ( ! link ) {
			return;
		}

		var href = link.getAttribute( 'href' ) || '';

		// Anchors and script links stay in the page.
		if ( '#' === href.charAt( 0 ) || 0 === href.toLowerCase().indexOf( 'javascript:' ) ) {
			return;
		}

		// The page's own scripts still hear the click: some panels are opened by a link.
		event.preventDefault();
		note();
	};

	window.addEventListener( 'click', onLink, true );
	window.addEventListener( 'auxclick', onLink, true );

	window.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		event.stopImmediatePropagation();
		note();
	}, true );

	// A script can submit a form without the event above.
	window.HTMLFormElement.prototype.submit = note;

	// Inside a sandboxed frame the browser drops a submit before any event, so say it here.
	window.addEventListener( 'click', function ( event ) {
		var button = event.target && event.target.closest ? event.target.closest( 'button, input[type="submit"], input[type="image"]' ) : null;

		if ( button && button.form && -1 !== [ 'submit', 'image' ].indexOf( button.type ) ) {
			note();
		}
	}, true );

	// Scripts that change the address. The Navigation API is missing in older browsers; there
	// the settings screen notices that the preview has gone and brings it back.
	if ( window.navigation && window.navigation.addEventListener ) {
		window.navigation.addEventListener( 'navigate', function ( event ) {
			if ( ! event.hashChange && event.cancelable ) {
				event.preventDefault();
				note();
			}
		} );
	}

	// The address has to keep the signature, which is how the server knows this page.
	window.history.pushState = function () {};
	window.history.replaceState = function () {};

	window.open = function () {
		note();
		return null;
	};
	window.print = function () {};
	window.alert = function () {};
	window.confirm = function () {
		return false;
	};
	window.prompt = function () {
		return null;
	};

	/* ------------------------------------------------------------------
	 * Cookies and storage, shared with the shop manager's other tabs
	 * --------------------------------------------------------------- */

	var cookie = Object.getOwnPropertyDescriptor( window.Document.prototype, 'cookie' );

	if ( cookie && cookie.configurable ) {
		Object.defineProperty( document, 'cookie', {
			configurable: true,
			get: function () {
				return cookie.get.call( document );
			},
			set: function () {}
		} );
	}

	if ( window.CookieStore ) {
		[ 'set', 'delete' ].forEach( function ( name ) {
			window.CookieStore.prototype[ name ] = function () {
				return Promise.resolve();
			};
		} );
	}

	if ( window.Storage && window.Map ) {
		var Store = window.Storage.prototype;
		var readStore = Store.getItem;
		var changes = new window.Map();

		var changed = function ( store ) {
			if ( ! changes.has( store ) ) {
				changes.set( store, new window.Map() );
			}

			return changes.get( store );
		};

		Store.getItem = function ( key ) {
			var mine = changed( this );

			return mine.has( String( key ) ) ? mine.get( String( key ) ) : readStore.call( this, key );
		};
		Store.setItem = function ( key, value ) {
			changed( this ).set( String( key ), String( value ) );
		};
		Store.removeItem = function ( key ) {
			changed( this ).set( String( key ), null );
		};
		Store.clear = function () {
			Object.keys( this ).forEach( this.removeItem, this );
		};

		// Scripts can also write `localStorage.name = value`, which calls none of the above.
		[ 'localStorage', 'sessionStorage' ].forEach( function ( name ) {
			try {
				var shield = new window.Proxy( window[ name ], {
					get: function ( store, key ) {
						if ( 'string' !== typeof key || key in Store ) {
							return 'function' === typeof store[ key ] ? store[ key ].bind( store ) : store[ key ];
						}

						var value = store.getItem( key );

						return null === value ? undefined : value;
					},
					set: function ( store, key, value ) {
						store.setItem( key, value );
						return true;
					},
					deleteProperty: function ( store, key ) {
						store.removeItem( key );
						return true;
					}
				} );

				Object.defineProperty( window, name, { configurable: true, value: shield } );
			} catch ( error ) {
				// Storage is blocked in this browser, so there is nothing to protect.
			}
		} );
	}

	/* ------------------------------------------------------------------
	 * Focus and scrolling
	 * --------------------------------------------------------------- */

	// A page that takes the focus while it loads would pull the shop manager out of the field
	// they are typing in, and scrolling an element into view also scrolls the dashboard.
	[ 'pointerdown', 'keydown' ].forEach( function ( name ) {
		window.addEventListener( name, function () {
			touched = true;
		}, true );
	} );

	[ [ window.HTMLElement.prototype, 'focus' ], [ window.Element.prototype, 'scrollIntoView' ] ].forEach( function ( pair ) {
		var original = pair[ 0 ][ pair[ 1 ] ];

		pair[ 0 ][ pair[ 1 ] ] = function () {
			if ( touched || window.parent === window ) {
				return original.apply( this, arguments );
			}
		};
	} );
}( window, document ) );
