/**
 * Kanzoo Commerce Pages — My Account behaviour.
 *
 * Vanilla JavaScript: the mobile navigation disclosure and the login/register tabs.
 * Everything else is handled by WooCommerce.
 */
( function ( window, document ) {
	'use strict';

	var KanzooAccount = {

		init: function () {
			this.bindNavToggle();
			this.bindAuthTabs();
		},

		bindNavToggle: function () {
			var toggle = document.querySelector( '[data-kcp-account-nav-toggle]' );
			var list = document.getElementById( 'kcp-account-nav-list' );

			if ( ! toggle || ! list ) {
				return;
			}

			var isCollapsed = function () {
				return window.getComputedStyle( toggle ).display !== 'none';
			};

			var sync = function () {
				if ( isCollapsed() ) {
					list.hidden = 'true' !== toggle.getAttribute( 'aria-expanded' );
				} else {
					list.hidden = false;
				}
			};

			sync();

			toggle.addEventListener( 'click', function () {
				var expanded = 'true' === toggle.getAttribute( 'aria-expanded' );
				toggle.setAttribute( 'aria-expanded', expanded ? 'false' : 'true' );
				sync();
			} );

			this.watchWidth( toggle, sync );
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

		bindAuthTabs: function () {
			var tabs = document.querySelectorAll( '[data-kcp-auth-tab]' );

			if ( ! tabs.length ) {
				return;
			}

			var activate = function ( name ) {
				Array.prototype.forEach.call( tabs, function ( tab ) {
					var selected = tab.getAttribute( 'data-kcp-auth-tab' ) === name;
					var panel = document.getElementById( tab.getAttribute( 'aria-controls' ) );

					tab.classList.toggle( 'is-active', selected );
					tab.setAttribute( 'aria-selected', selected ? 'true' : 'false' );
					tab.setAttribute( 'tabindex', selected ? '0' : '-1' );

					if ( panel ) {
						panel.hidden = ! selected;
					}
				} );
			};

			Array.prototype.forEach.call( tabs, function ( tab, index ) {
				tab.addEventListener( 'click', function () {
					activate( tab.getAttribute( 'data-kcp-auth-tab' ) );
				} );

				tab.addEventListener( 'keydown', function ( event ) {
					var next = null;

					if ( 'ArrowRight' === event.key ) {
						next = tabs[ ( index + 1 ) % tabs.length ];
					} else if ( 'ArrowLeft' === event.key ) {
						next = tabs[ ( index - 1 + tabs.length ) % tabs.length ];
					}

					if ( next ) {
						event.preventDefault();
						activate( next.getAttribute( 'data-kcp-auth-tab' ) );
						next.focus();
					}
				} );
			} );
		}
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			KanzooAccount.init();
		} );
	} else {
		KanzooAccount.init();
	}

	window.KanzooCommercePages = window.KanzooCommercePages || {};
	window.KanzooCommercePages.accountApi = KanzooAccount;
}( window, document ) );
