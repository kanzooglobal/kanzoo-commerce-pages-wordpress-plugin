/**
 * Kanzoo Commerce Pages — a button to look at the password that was typed.
 *
 * WooCommerce has the same, but its script looks for a wrapper these pages do not have.
 */
( function ( window, document ) {
	'use strict';

	var i18n = ( window.KanzooCommercePages || {} ).i18n || {};
	var eye = '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.8"/>';
	var line = '<path d="M4 20 20 4"/>';

	var draw = function ( button, visible ) {
		button.innerHTML = '<svg class="kcp-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + eye + ( visible ? line : '' ) + '</svg>';
		button.setAttribute( 'aria-label', ( visible ? i18n.hidePassword : i18n.showPassword ) || '' );
	};

	var add = function ( field ) {
		// WooCommerce's own button, when a theme does have that wrapper.
		if ( field.parentNode.querySelector( '.show-password-input, .kcp-password__toggle' ) || field.closest( '.payment_box, #payment' ) ) {
			return;
		}

		var wrapper = document.createElement( 'span' );
		var button = document.createElement( 'button' );

		wrapper.className = 'kcp-password';
		button.type = 'button';
		button.className = 'kcp-password__toggle';

		if ( field.id ) {
			button.setAttribute( 'aria-controls', field.id );
		}

		draw( button, false );

		field.parentNode.insertBefore( wrapper, field );
		wrapper.appendChild( field );
		wrapper.appendChild( button );

		button.addEventListener( 'click', function () {
			var visible = 'password' === field.type;

			field.type = visible ? 'text' : 'password';
			draw( button, visible );
		} );

		// Browsers offer to save a password only from a password field.
		if ( field.form ) {
			field.form.addEventListener( 'submit', function () {
				field.type = 'password';
				draw( button, false );
			} );
		}
	};

	var start = function () {
		Array.prototype.forEach.call( document.querySelectorAll( '.kcp-page input[type="password"]' ), add );
	};

	if ( window.jQuery ) {
		// After WooCommerce's script, which starts in the same way.
		window.jQuery( function () {
			window.setTimeout( start, 0 );
		} );
	} else if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}( window, document ) );
