/**
 * Kanzoo Commerce Pages — admin behaviour.
 *
 * Colour pickers, media selection, the copy report button and the debounced live preview
 * bridge. Preview updates are sent to the iframe with postMessage; the frame only accepts
 * messages from its own origin.
 */
( function ( window, document, $ ) {
	'use strict';

	var data = window.KanzooCommercePagesAdmin || {};
	var i18n = data.i18n || {};

	var KanzooAdmin = {

		init: function () {
			this.initColorPickers();
			this.initMedia();
			this.initPreview();
			this.initCopyReport();
			this.initConfirm();
		},

		initColorPickers: function () {
			if ( ! $ || ! $.fn || ! $.fn.wpColorPicker ) {
				return;
			}

			var self = this;

			$( '.kcp-color-picker' ).wpColorPicker( {
				change: function () {
					var input = this;
					window.setTimeout( function () {
						self.queuePreview( input );
					}, 30 );
				},
				clear: function () {
					self.queuePreview( this );
				}
			} );
		},

		initMedia: function () {
			document.addEventListener( 'click', function ( event ) {
				var select = event.target.closest ? event.target.closest( '[data-kcp-media-select]' ) : null;
				var clear = event.target.closest ? event.target.closest( '[data-kcp-media-clear]' ) : null;

				if ( clear ) {
					event.preventDefault();
					var clearWrap = clear.closest( '[data-kcp-media]' );
					clearWrap.querySelector( '[data-kcp-media-input]' ).value = '0';
					clearWrap.querySelector( '.kcp-media__frame' ).innerHTML = '';
					return;
				}

				if ( ! select || ! window.wp || ! window.wp.media ) {
					return;
				}

				event.preventDefault();

				var wrapper = select.closest( '[data-kcp-media]' );
				var frame = window.wp.media( {
					title: i18n.chooseImage || 'Choose an image',
					button: { text: i18n.useImage || 'Use this image' },
					library: { type: 'image' },
					multiple: false
				} );

				frame.on( 'select', function () {
					var attachment = frame.state().get( 'selection' ).first().toJSON();
					var preview = wrapper.querySelector( '.kcp-media__frame' );
					var url = attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url;

					wrapper.querySelector( '[data-kcp-media-input]' ).value = attachment.id;
					preview.innerHTML = '<img class="kcp-media__preview" alt="" src="' + url + '" />';
				} );

				frame.open();
			} );
		},

		/* ------------------------------------------------------------------
		 * Live preview
		 * --------------------------------------------------------------- */

		initPreview: function () {
			var self = this;

			this.frame = document.querySelector( '[data-kcp-preview-frame]' );

			if ( ! this.frame ) {
				return;
			}

			document.addEventListener( 'input', function ( event ) {
				if ( event.target.closest && event.target.closest( '.kcp-settings__form' ) ) {
					self.queuePreview( event.target );
				}
			} );

			document.addEventListener( 'change', function ( event ) {
				if ( event.target.closest && event.target.closest( '.kcp-settings__form' ) ) {
					self.queuePreview( event.target );
				}
			} );

			document.addEventListener( 'click', function ( event ) {
				var width = event.target.closest ? event.target.closest( '[data-kcp-preview-width]' ) : null;
				var refresh = event.target.closest ? event.target.closest( '[data-kcp-preview-refresh]' ) : null;

				if ( width ) {
					event.preventDefault();
					self.frame.style.width = width.getAttribute( 'data-kcp-preview-width' );

					Array.prototype.forEach.call(
						document.querySelectorAll( '[data-kcp-preview-width]' ),
						function ( button ) {
							button.classList.toggle( 'is-active', button === width );
						}
					);
				}

				if ( refresh ) {
					event.preventDefault();
					self.frame.contentWindow.location.reload();
				}
			} );
		},

		/**
		 * Debounces preview updates so typing does not flood the iframe.
		 *
		 * @param {Element} field Changed field.
		 */
		queuePreview: function ( field ) {
			var self = this;

			if ( ! this.frame || ! field ) {
				return;
			}

			window.clearTimeout( this.previewTimer );
			this.previewTimer = window.setTimeout( function () {
				self.pushPreview();
			}, 220 );
		},

		/**
		 * Collects the live-updatable values and sends them to the preview frame.
		 */
		pushPreview: function () {
			if ( ! this.frame || ! this.frame.contentWindow ) {
				return;
			}

			var variables = {};
			var map = this.cssVariableMap();

			Object.keys( map ).forEach( function ( id ) {
				var field = document.getElementById( id );

				if ( ! field || '' === field.value ) {
					return;
				}

				variables[ map[ id ].name ] = field.value + ( map[ id ].unit || '' );
			} );

			var custom = document.getElementById( 'kcp-design-custom_css' );

			this.frame.contentWindow.postMessage(
				{
					type: 'kcp-preview-update',
					variables: variables,
					customCss: custom ? custom.value : ''
				},
				window.location.origin
			);
		},

		/**
		 * Maps field ids to the CSS custom properties they drive.
		 *
		 * Kept in step with the css_var declarations in the PHP settings schema.
		 *
		 * @return {Object} Map.
		 */
		cssVariableMap: function () {
			return {
				'kcp-design-color_primary': { name: '--kcp-color-primary' },
				'kcp-design-color_secondary': { name: '--kcp-color-secondary' },
				'kcp-design-color_accent': { name: '--kcp-color-accent' },
				'kcp-design-color_text': { name: '--kcp-color-text' },
				'kcp-design-color_text_muted': { name: '--kcp-color-muted' },
				'kcp-design-color_heading': { name: '--kcp-color-heading' },
				'kcp-design-color_page_bg': { name: '--kcp-color-page-bg' },
				'kcp-design-color_content_bg': { name: '--kcp-color-content-bg' },
				'kcp-design-color_summary_bg': { name: '--kcp-color-summary-bg' },
				'kcp-design-color_border': { name: '--kcp-color-border' },
				'kcp-design-color_error': { name: '--kcp-color-error' },
				'kcp-design-color_success': { name: '--kcp-color-success' },
				'kcp-design-color_warning': { name: '--kcp-color-warning' },
				'kcp-design-color_input_bg': { name: '--kcp-color-input-bg' },
				'kcp-design-color_button_bg': { name: '--kcp-color-button-bg' },
				'kcp-design-color_button_text': { name: '--kcp-color-button-text' },
				'kcp-design-color_button_hover': { name: '--kcp-color-button-hover' },
				'kcp-design-font_size_base': { name: '--kcp-font-size', unit: 'px' },
				'kcp-design-font_size_heading': { name: '--kcp-font-size-heading', unit: 'px' },
				'kcp-design-font_weight_base': { name: '--kcp-font-weight' },
				'kcp-design-font_weight_heading': { name: '--kcp-font-weight-heading' },
				'kcp-design-line_height': { name: '--kcp-line-height' },
				'kcp-design-radius': { name: '--kcp-radius', unit: 'px' },
				'kcp-design-radius_input': { name: '--kcp-radius-input', unit: 'px' },
				'kcp-design-radius_button': { name: '--kcp-radius-button', unit: 'px' },
				'kcp-design-container_width': { name: '--kcp-container', unit: 'px' },
				'kcp-design-column_gap': { name: '--kcp-column-gap', unit: 'px' },
				'kcp-design-section_spacing': { name: '--kcp-section-gap', unit: 'px' },
				'kcp-design-field_spacing': { name: '--kcp-field-gap', unit: 'px' },
				'kcp-design-input_height': { name: '--kcp-input-height', unit: 'px' },
				'kcp-design-button_height': { name: '--kcp-button-height', unit: 'px' },
				'kcp-checkout-col_left_width': { name: '--kcp-col-left', unit: '%' },
				'kcp-checkout-col_right_width': { name: '--kcp-col-right', unit: '%' },
				'kcp-cart-image_size': { name: '--kcp-cart-thumb', unit: 'px' }
			};
		},

		/* ------------------------------------------------------------------
		 * Misc
		 * --------------------------------------------------------------- */

		initCopyReport: function () {
			document.addEventListener( 'click', function ( event ) {
				var button = event.target.closest ? event.target.closest( '[data-kcp-copy-report]' ) : null;
				var field = document.getElementById( 'kcp-report-text' );

				if ( ! button || ! field ) {
					return;
				}

				event.preventDefault();

				var done = function ( ok ) {
					button.textContent = ok ? ( i18n.copied || 'Copied' ) : ( i18n.copyFailed || 'Copy failed' );
					window.setTimeout( function () {
						button.textContent = button.getAttribute( 'data-original' ) || button.textContent;
					}, 2600 );
				};

				button.setAttribute( 'data-original', button.textContent );

				if ( window.navigator.clipboard && window.navigator.clipboard.writeText ) {
					window.navigator.clipboard.writeText( field.value ).then(
						function () {
							done( true );
						},
						function () {
							done( false );
						}
					);
					return;
				}

				field.classList.remove( 'screen-reader-text' );
				field.select();
				done( document.execCommand( 'copy' ) );
				field.classList.add( 'screen-reader-text' );
			} );
		},

		initConfirm: function () {
			document.addEventListener( 'click', function ( event ) {
				var button = event.target.closest ? event.target.closest( '[data-kcp-confirm]' ) : null;

				if ( ! button ) {
					return;
				}

				if ( ! window.confirm( i18n.confirmReset || 'Are you sure?' ) ) {
					event.preventDefault();
				}
			} );
		}
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			KanzooAdmin.init();
		} );
	} else {
		KanzooAdmin.init();
	}
}( window, document, window.jQuery ) );
