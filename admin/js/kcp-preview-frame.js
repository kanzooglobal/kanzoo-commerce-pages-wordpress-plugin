/**
 * Kanzoo Commerce Pages — preview frame bridge.
 *
 * Runs in both the real page preview and the sample frame. It tells the settings screen
 * that the page is there, and applies design tokens while they are being typed. Messages
 * are only accepted from the same origin, and only two well known shapes are handled: CSS
 * custom properties and the custom CSS textarea. Nothing here can place an order or mutate
 * any data.
 */
( function ( window, document ) {
	'use strict';

	var VARIABLE_PATTERN = /^--kcp-[a-z0-9-]+$/;
	var VALUE_PATTERN = /^[#a-zA-Z0-9 ,.()%_-]+$/;
	var config = window.KanzooPreview || {};

	var send = function ( message ) {
		if ( window.parent !== window ) {
			window.parent.postMessage( message, window.location.origin );
		}
	};

	var ready = function () {
		send( {
			type: 'kcp-preview-ready',
			found: !! document.querySelector( config.selector || '.kcp-page' ),
			error: !! document.querySelector( '.wp-die-message' )
		} );
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', ready );
	} else {
		ready();
	}

	// A way back to the settings that does not lead through the whole page.
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && ! event.defaultPrevented ) {
			send( { type: 'kcp-preview-leave' } );
		}
	} );

	window.addEventListener( 'message', function ( event ) {
		if ( event.origin !== window.location.origin ) {
			return;
		}

		var payload = event.data;

		if ( ! payload || 'kcp-preview-update' !== payload.type ) {
			return;
		}

		var pages = document.querySelectorAll( '.kcp-page' );
		var roots = pages.length ? pages : [ document.documentElement ];

		if ( payload.variables && 'object' === typeof payload.variables ) {
			Object.keys( payload.variables ).forEach( function ( name ) {
				var value = String( payload.variables[ name ] );

				if ( ! VARIABLE_PATTERN.test( name ) || ! VALUE_PATTERN.test( value ) ) {
					return;
				}

				Array.prototype.forEach.call( roots, function ( root ) {
					root.style.setProperty( name, value );
				} );
			} );
		}

		if ( 'string' === typeof payload.customCss ) {
			var style = document.getElementById( 'kcp-preview-live' );

			if ( style ) {
				// textContent never parses markup, so nothing can escape the style element.
				style.textContent = payload.customCss.replace( /<\/?\s*style/gi, '' );
			}
		}
	} );
}( window, document ) );
