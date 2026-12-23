/**
 * Kanzoo Commerce Pages — one page, two places.
 *
 * Page builders let a shop make one section for phones and one for computers. When both hold the
 * same shortcode only the first prints the page, because its fields can be there only once. This
 * moves the page to the place that is seen on this screen.
 */
( function ( window, document ) {
	'use strict';

	/**
	 * Whether something in this element would be seen.
	 *
	 * @param {Element} element Element.
	 * @return {boolean} True when it would.
	 */
	var isShown = function ( element ) {
		return element.getClientRects().length > 0;
	};

	var settle = function () {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-kcp-place]' ), function ( place ) {
			var context = place.getAttribute( 'data-kcp-place' );
			var page = document.querySelector( '.kcp-page.kcp-' + context );

			if ( ! page || isShown( page.parentNode ) || ! isShown( place.parentNode ) ) {
				return;
			}

			var focused = page.contains( document.activeElement ) ? document.activeElement : null;
			var mark = document.createComment( '' );

			page.parentNode.replaceChild( mark, page );
			place.parentNode.replaceChild( page, place );
			mark.parentNode.replaceChild( place, mark );

			if ( focused ) {
				focused.focus( { preventScroll: true } );
			}

			// Fields in frames of a payment provider are empty after a move and have to be made again.
			if ( window.jQuery && 'checkout' === context ) {
				window.jQuery( document.body ).trigger( 'update_checkout' );
			} else if ( window.jQuery && 'cart' === context ) {
				window.jQuery( document.body ).trigger( 'updated_cart_totals' );
			}
		} );
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', settle );
	} else {
		settle();
	}

	window.addEventListener( 'load', settle );
	window.addEventListener( 'resize', settle );
}( window, document ) );
