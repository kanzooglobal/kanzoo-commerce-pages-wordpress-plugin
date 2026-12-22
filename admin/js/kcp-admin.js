/**
 * Kanzoo Commerce Pages — admin behaviour.
 *
 * Colour pickers, media selection, the copy report button and the live preview. The preview
 * is the shop's real page in a frame, laid out at the width of a device and scaled to fit.
 * Colours and sizes are sent to it with postMessage; everything else on the form is sent to
 * the server, kept there for a few minutes and shown by loading the page again.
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
			var self = this;

			document.addEventListener( 'click', function ( event ) {
				var select = event.target.closest ? event.target.closest( '[data-kcp-media-select]' ) : null;
				var clear = event.target.closest ? event.target.closest( '[data-kcp-media-clear]' ) : null;

				if ( clear ) {
					event.preventDefault();
					var clearWrap = clear.closest( '[data-kcp-media]' );
					clearWrap.querySelector( '[data-kcp-media-input]' ).value = '0';
					clearWrap.querySelector( '.kcp-media__frame' ).innerHTML = '';
					self.queuePreview( clearWrap );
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
					self.queuePreview( wrapper );
				} );

				frame.open();
			} );
		},

		/* ------------------------------------------------------------------
		 * Live preview
		 * --------------------------------------------------------------- */

		initPreview: function () {
			var self = this;

			this.panel = document.querySelector( '[data-kcp-preview]' );

			if ( ! this.panel ) {
				return;
			}

			this.preview = JSON.parse( this.panel.getAttribute( 'data-kcp-preview' ) );
			this.stage = this.panel.querySelector( '[data-kcp-preview-stage]' );
			this.form = document.querySelector( '.kcp-settings__form form' );
			this.view = Object.keys( this.preview.views )[ 0 ];
			this.width = 1280;
			this.failed = {};
			this.token = this.newToken();

			var onEdit = function ( event ) {
				if ( self.form && self.form.contains( event.target ) ) {
					self.queuePreview( event.target );
				}
			};

			document.addEventListener( 'input', onEdit );
			document.addEventListener( 'change', onEdit );

			this.panel.addEventListener( 'click', function ( event ) {
				var width = event.target.closest( '[data-kcp-preview-width]' );

				if ( width ) {
					self.setWidth( width );
				} else if ( event.target.closest( '[data-kcp-preview-refresh]' ) ) {
					// Asks for the real page again, also when it could not be shown before.
					self.failed = {};
					self.renewPreview( false );
				} else if ( event.target.closest( '.kcp-preview__skip' ) ) {
					// Following the link would scroll the form: the panel stays in view as it scrolls.
					event.preventDefault();
					document.getElementById( 'kcp-preview-end' ).focus( { preventScroll: true } );
				}
			} );

			this.panel.addEventListener( 'change', function ( event ) {
				if ( event.target.matches( '[data-kcp-preview-view]' ) ) {
					self.view = event.target.value;
					self.renewPreview( false );
				}
			} );

			window.addEventListener( 'message', function ( event ) {
				self.onPreviewMessage( event );
			} );

			if ( window.ResizeObserver ) {
				new window.ResizeObserver( function () {
					self.fitPreview();
				} ).observe( this.stage );
			} else {
				window.addEventListener( 'resize', function () {
					self.fitPreview();
				} );
			}

			// Browsers can put unsaved values back into the form after a reload.
			this.renewPreview( false );
		},

		/**
		 * Loads the preview with what is on the form now.
		 *
		 * The server forgets unsaved settings after a while, so they are sent again rather than
		 * relied on.
		 *
		 * @param {boolean} keepPlace Whether to keep the scroll position.
		 */
		renewPreview: function ( keepPlace ) {
			window.clearTimeout( this.draftTimer );

			if ( this.isEdited() ) {
				this.sendDraft( keepPlace );
			} else {
				this.loadPreview( keepPlace );
			}
		},

		/**
		 * Makes the token that keeps the unsaved settings of this screen apart from those of
		 * another tab.
		 *
		 * @return {string} Token.
		 */
		newToken: function () {
			return Array.prototype.map.call( window.crypto.getRandomValues( new Uint8Array( 12 ) ), function ( number ) {
				return ( number % 36 ).toString( 36 );
			} ).join( '' );
		},

		/**
		 * Whether the form differs from what the server printed.
		 *
		 * @return {boolean} True when it does.
		 */
		isEdited: function () {
			return !! this.form && Array.prototype.some.call( this.form.elements, function ( field ) {
				if ( 'checkbox' === field.type || 'radio' === field.type ) {
					return field.checked !== field.defaultChecked;
				}

				if ( field.options ) {
					var chosen = field.querySelector( 'option[selected]' ) || field.options[ 0 ];
					return !! chosen && ! chosen.selected;
				}

				return field.name && 'defaultValue' in field && field.value !== field.defaultValue;
			} );
		},

		setWidth: function ( pressed ) {
			this.width = parseInt( pressed.getAttribute( 'data-kcp-preview-width' ), 10 );

			Array.prototype.forEach.call( this.panel.querySelectorAll( '[data-kcp-preview-width]' ), function ( button ) {
				button.classList.toggle( 'is-active', button === pressed );
				button.setAttribute( 'aria-pressed', button === pressed ? 'true' : 'false' );
			} );

			this.fitPreview();
		},

		/**
		 * Lays the frame out at the width of the device and scales it to fit the panel.
		 *
		 * The page inside sees the full width, so it picks the layout of that device. The
		 * height is divided by the scale, so the frame still fills the panel.
		 */
		fitPreview: function () {
			var room = this.stage.clientWidth;
			var height = this.stage.clientHeight;
			var device = this.panel.querySelector( '[data-kcp-preview-width].is-active' ).textContent;
			var label = this.preview.views[ this.view ].label;

			if ( ! room ) {
				return;
			}

			// A desktop is at least as wide as the panel; phones and tablets keep their size.
			var width = this.width >= 1280 ? Math.max( this.width, room ) : this.width;
			var scale = Math.min( 1, room / width );
			var title = this.preview.i18n.title.replace( '%1$s', label ).replace( '%2$s', device ).replace( '%3$s', width );

			Array.prototype.forEach.call( this.stage.querySelectorAll( 'iframe' ), function ( frame ) {
				frame.style.width = width + 'px';
				frame.style.height = Math.ceil( height / scale ) + 'px';
				frame.style.left = Math.max( 0, ( room - width * scale ) / 2 ) + 'px';
				frame.style.transform = 1 === scale ? 'none' : 'scale(' + scale + ')';
				frame.title = title;
			} );
		},

		/**
		 * Adds the unsaved settings, once they have been sent, to a preview address.
		 *
		 * @param {string} url Address.
		 * @return {string} Address.
		 */
		withDraft: function ( url ) {
			return this.hasDraft ? url + ( -1 === url.indexOf( '?' ) ? '?' : '&' ) + 'kcp_draft=' + this.token : url;
		},

		/**
		 * Loads the current view next to the one on screen, and swaps them when it is ready.
		 *
		 * @param {boolean} keepPlace Whether to keep the scroll position.
		 */
		loadPreview: function ( keepPlace ) {
			var self = this;
			var view = this.preview.views[ this.view ];
			var reason = view.url ? this.failed[ this.view ] : view.reason;
			var url = this.withDraft( reason ? view.sample : view.url );
			var frame = document.createElement( 'iframe' );

			this.dropPending();

			// Without allow-forms, allow-popups, allow-modals and allow-top-navigation the browser
			// itself keeps the page from submitting, opening windows or replacing the dashboard.
			frame.setAttribute( 'sandbox', 'allow-scripts allow-same-origin' );
			frame.setAttribute( 'inert', '' );
			frame.src = url;

			this.pending = { frame: frame, reason: reason || '', keepPlace: keepPlace, focus: document.activeElement };
			this.pending.timer = window.setTimeout( function () {
				self.failPending( 'timeout' );
			}, 15000 );

			frame.addEventListener( 'load', function () {
				self.onPreviewLoad( frame );
			} );

			this.setPreviewState( 'loading', this.current ? this.preview.i18n.updating : this.preview.i18n.loading );
			this.panel.querySelector( '[data-kcp-preview-open]' ).href = url;
			this.stage.appendChild( frame );
			this.fitPreview();
		},

		dropPending: function () {
			if ( ! this.pending ) {
				return;
			}

			window.clearTimeout( this.pending.timer );
			window.clearTimeout( this.pending.grace );

			if ( this.pending.frame.parentNode ) {
				this.pending.frame.parentNode.removeChild( this.pending.frame );
			}

			this.pending = null;
		},

		/**
		 * Shows the sample instead of a real page that could not be shown.
		 *
		 * @param {string} reason Key of the reason.
		 */
		failPending: function ( reason ) {
			var wasSample = this.pending && this.pending.reason;

			this.dropPending();

			if ( wasSample ) {
				// Even the sample did not load, so the session has most likely ended.
				this.setPreviewState( 'sample', this.preview.i18n.reasons.ignored );
				return;
			}

			this.failed[ this.view ] = reason;
			this.loadPreview( false );
		},

		onPreviewMessage: function ( event ) {
			if ( event.origin !== window.location.origin || ! event.data || ! event.source ) {
				return;
			}

			var pending = this.pending;

			if ( pending && event.source === pending.frame.contentWindow && 'kcp-preview-ready' === event.data.type ) {
				if ( ! event.data.found ) {
					this.failPending( event.data.error ? 'error' : 'missing' );
					return;
				}

				// The page is there. Pictures may still be loading; do not wait for them forever.
				pending.ready = true;
				window.clearTimeout( pending.timer );
				pending.timer = window.setTimeout( this.showPending.bind( this ), pending.loaded ? 0 : 1200 );
				return;
			}

			if ( ! this.current || event.source !== this.current.contentWindow ) {
				return;
			}

			if ( 'kcp-preview-inert' === event.data.type ) {
				this.say( this.preview.i18n.inert );
			} else if ( 'kcp-preview-leave' === event.data.type ) {
				this.panel.querySelector( '[data-kcp-preview-width].is-active' ).focus();
			}
		},

		onPreviewLoad: function ( frame ) {
			var self = this;

			if ( this.current === frame ) {
				// The page went somewhere else by itself. Bring the preview back, but not for ever.
				this.returns = ( this.returns || 0 ) + 1;

				if ( this.returns > 3 ) {
					this.failed[ this.view ] = 'ignored';
				}

				this.loadPreview( false );
				return;
			}

			if ( ! this.pending || this.pending.frame !== frame ) {
				return;
			}

			this.pending.loaded = true;

			if ( this.pending.ready ) {
				this.showPending();
				return;
			}

			// The page announces itself before this event, but the message can arrive after it.
			this.pending.grace = window.setTimeout( function () {
				if ( self.pending && self.pending.frame === frame && ! self.pending.ready ) {
					self.failPending( self.diagnose( frame ) );
				}
			}, 700 );
		},

		/**
		 * Works out why a page loaded without announcing itself.
		 *
		 * @param {HTMLIFrameElement} frame Frame.
		 * @return {string} Key of the reason.
		 */
		diagnose: function ( frame ) {
			var page = null;

			try {
				page = frame.contentDocument;
			} catch ( error ) {
				return 'refused';
			}

			// The browser puts its own error page, which cannot be read, in place of a page that
			// must not be framed.
			if ( ! page || ! page.body || 'about:blank' === page.URL ) {
				return 'refused';
			}

			return page.querySelector( '.wp-die-message' ) || '' === page.body.textContent.trim() ? 'error' : 'ignored';
		},

		/**
		 * Puts the loaded frame in the place of the one on screen.
		 */
		showPending: function () {
			var pending = this.pending;

			if ( ! pending ) {
				return;
			}

			var old = this.current;
			var hadFocus = document.activeElement;

			this.pending = null;
			window.clearTimeout( pending.timer );
			window.clearTimeout( pending.grace );

			if ( pending.keepPlace && old ) {
				try {
					pending.frame.contentWindow.scrollTo( { top: old.contentWindow.scrollY, behavior: 'instant' } );
				} catch ( error ) {
					// The old page was one the browser would not let us read.
				}
			} else {
				this.showPart( pending.frame );
			}

			pending.frame.removeAttribute( 'inert' );
			this.current = pending.frame;

			if ( old && old.parentNode ) {
				old.parentNode.removeChild( old );
			}

			// A page can grab the focus while it loads. Give it back to where the user is typing.
			if ( hadFocus === pending.frame && pending.focus && pending.focus.isConnected ) {
				pending.focus.focus( { preventScroll: true } );
			}

			if ( pending.reason ) {
				this.setPreviewState( 'sample', this.preview.i18n.sample.replace( '%s', this.preview.i18n.reasons[ pending.reason ] ) );
			} else {
				this.setPreviewState( 'ready', this.unsent ? this.preview.i18n.unsent : this.preview.i18n.ready );
			}
		},

		/**
		 * Scrolls to the part of the page that this settings screen is about.
		 *
		 * @param {HTMLIFrameElement} frame Frame.
		 */
		showPart: function ( frame ) {
			var part = null;

			try {
				part = this.preview.show ? frame.contentDocument.querySelector( this.preview.show ) : null;
			} catch ( error ) {
				return;
			}

			if ( part ) {
				frame.contentWindow.scrollTo( { top: part.getBoundingClientRect().top + frame.contentWindow.scrollY - frame.contentWindow.innerHeight / 2, behavior: 'instant' } );
			}
		},

		setPreviewState: function ( state, message ) {
			this.panel.setAttribute( 'data-state', state );
			this.stage.setAttribute( 'aria-busy', 'loading' === state ? 'true' : 'false' );
			this.settled = 'loading' === state ? this.settled : message;
			this.say( message );
		},

		/**
		 * Shows a message, and goes back to the lasting one when it was only a remark.
		 *
		 * @param {string} message Message.
		 */
		say: function ( message ) {
			var self = this;
			var status = this.panel.querySelector( '[data-kcp-preview-status]' );

			window.clearTimeout( this.sayTimer );
			status.textContent = message;

			if ( message === this.preview.i18n.inert && this.settled ) {
				this.sayTimer = window.setTimeout( function () {
					status.textContent = self.settled;
				}, 6000 );
			}
		},

		/**
		 * Sends the form, as it is now, to be shown in the preview. Nothing is saved.
		 *
		 * @param {boolean} keepPlace Whether to keep the scroll position.
		 */
		sendDraft: function ( keepPlace ) {
			var self = this;
			var body = new window.FormData();
			var prefix = this.preview.option + '[';
			var round = ( this.round || 0 ) + 1;

			this.round = round;

			new window.FormData( this.form ).forEach( function ( value, name ) {
				if ( 0 === name.indexOf( prefix ) ) {
					body.append( name, value );
				}
			} );

			body.append( 'action', 'kcp_preview_draft' );
			body.append( 'nonce', this.preview.nonce );
			body.append( 'group', this.preview.group );
			body.append( 'kcp_draft', this.token );

			window.fetch( this.preview.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( reply ) {
					return !! reply && true === reply.success;
				} )
				.catch( function () {
					return false;
				} )
				.then( function ( sent ) {
					// Only the newest answer counts when typing went on in the meantime.
					if ( round !== self.round ) {
						return;
					}

					self.unsent = ! sent;
					self.hasDraft = self.hasDraft || sent;
					self.loadPreview( keepPlace );
				} );
		},

		/**
		 * Debounces preview updates so typing does not flood the iframe.
		 *
		 * Colours and sizes are shown almost at once. The page itself is built again, with
		 * everything that is on the form, after a short pause.
		 *
		 * @param {Element} field Changed field.
		 */
		queuePreview: function ( field ) {
			var self = this;

			if ( ! this.panel || ! field ) {
				return;
			}

			window.clearTimeout( this.previewTimer );
			window.clearTimeout( this.draftTimer );
			this.previewTimer = window.setTimeout( function () {
				self.pushPreview();
			}, 220 );
			this.draftTimer = window.setTimeout( function () {
				self.sendDraft( true );
			}, 900 );
		},

		/**
		 * Collects the live-updatable values and sends them to the preview frame.
		 */
		pushPreview: function () {
			if ( ! this.current || ! this.current.contentWindow ) {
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

			this.current.contentWindow.postMessage(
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
