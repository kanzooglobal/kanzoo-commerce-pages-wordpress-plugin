/**
 * Kanzoo Commerce Pages — order tracking behaviour.
 *
 * The lookup itself is a normal form post handled by WooCommerce. This script only adds a
 * busy state and moves focus to the result or the error so the outcome is announced.
 */
( function ( window, document ) {
	'use strict';

	var KanzooTracking = {

		init: function () {
			this.bindSubmit();
			this.focusOutcome();
		},

		bindSubmit: function () {
			var form = document.querySelector( '.kcp-tracking__form' );

			if ( ! form ) {
				return;
			}

			form.addEventListener( 'submit', function () {
				var button = form.querySelector( 'button[type="submit"]' );

				if ( button ) {
					button.classList.add( 'is-loading' );
					button.setAttribute( 'aria-busy', 'true' );
				}
			} );
		},

		focusOutcome: function () {
			var result = document.querySelector( '.kcp-tracking__result' );
			var error = document.querySelector( '.kcp-tracking .woocommerce-error' );
			var target = error || result;

			if ( ! target ) {
				return;
			}

			target.setAttribute( 'tabindex', '-1' );

			if ( error ) {
				target.setAttribute( 'role', 'alert' );
			}

			target.focus( { preventScroll: true } );
		}
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			KanzooTracking.init();
		} );
	} else {
		KanzooTracking.init();
	}

	window.KanzooCommercePages = window.KanzooCommercePages || {};
	window.KanzooCommercePages.trackingApi = KanzooTracking;
}( window, document ) );
