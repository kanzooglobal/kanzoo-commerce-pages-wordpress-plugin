/**
 * Kanzoo Commerce Pages — preview frame bridge.
 *
 * Applies design tokens pushed from the admin screen. Messages are only accepted from the
 * same origin, and only two well known shapes are handled: CSS custom properties and the
 * custom CSS textarea. Nothing here can place an order or mutate any data.
 */
( function ( window, document ) {
	'use strict';

	var VARIABLE_PATTERN = /^--kcp-[a-z0-9-]+$/;
	var VALUE_PATTERN = /^[#a-zA-Z0-9 ,.()%_-]+$/;

	window.addEventListener( 'message', function ( event ) {
		if ( event.origin !== window.location.origin ) {
			return;
		}

		var payload = event.data;

		if ( ! payload || 'kcp-preview-update' !== payload.type ) {
			return;
		}

		var root = document.querySelector( '.kcp-page' ) || document.documentElement;

		if ( payload.variables && 'object' === typeof payload.variables ) {
			Object.keys( payload.variables ).forEach( function ( name ) {
				var value = String( payload.variables[ name ] );

				if ( ! VARIABLE_PATTERN.test( name ) || ! VALUE_PATTERN.test( value ) ) {
					return;
				}

				root.style.setProperty( name, value );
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
