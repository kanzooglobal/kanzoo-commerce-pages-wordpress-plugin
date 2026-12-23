/**
 * Kanzoo Commerce Pages — admin behaviour.
 *
 * Colour pickers, media selection, the settings form, the copy report button and the live
 * preview. Everything on the form works without this script; it folds away what does not
 * count, warns about unsaved changes and shows the result at once. The preview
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
			this.initTabs();
			this.initColorPickers();
			this.initMedia();
			this.initSettings();
			this.initPreview();
			this.initCopyReport();
			this.initConfirm();
			this.initSingleClick();
		},

		/**
		 * Ignores the second half of a double click on a button that sends a form.
		 *
		 * The server would get the same change twice, and for the second one the settings from
		 * before the first are no longer the present ones. The button works again after a moment,
		 * because a download leaves the screen in place.
		 */
		initSingleClick: function () {
			var sent = null;

			// On the window: after everything that can still stop the form.
			window.addEventListener( 'submit', function ( event ) {
				if ( event.defaultPrevented ) {
					return;
				}

				if ( sent === event.target ) {
					event.preventDefault();
					return;
				}

				sent = event.target;
				window.setTimeout( function () {
					sent = null;
				}, 2000 );
			} );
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
						self.onColorChange( input );
					}, 30 );
				},
				clear: function () {
					self.onColorChange( this );
				}
			} );

			// WordPress calls every one of these buttons "Select Color".
			Array.prototype.forEach.call( document.querySelectorAll( '.wp-picker-container' ), function ( container ) {
				var input = container.querySelector( '.kcp-color-picker' );
				var button = container.querySelector( '.wp-color-result' );

				if ( input && button && i18n.chooseColor ) {
					button.setAttribute( 'aria-label', i18n.chooseColor.replace( '%s', input.getAttribute( 'data-kcp-name' ) ) );
				}
			} );
		},

		onColorChange: function ( input ) {
			this.updateSaveBar();
			this.queuePreview( input );
		},

		initMedia: function () {
			var self = this;

			document.addEventListener( 'click', function ( event ) {
				var select = event.target.closest ? event.target.closest( '[data-kcp-media-select]' ) : null;
				var clear = event.target.closest ? event.target.closest( '[data-kcp-media-clear]' ) : null;

				if ( clear ) {
					event.preventDefault();
					self.setImage( clear.closest( '[data-kcp-media]' ), 0, '' );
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

					self.setImage( wrapper, attachment.id, attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url );
				} );

				// Opens on the picture that is chosen now.
				frame.on( 'open', function () {
					var chosen = Number( wrapper.querySelector( '[data-kcp-media-input]' ).value );

					if ( chosen ) {
						var attachment = window.wp.media.attachment( chosen );

						attachment.fetch();
						frame.state().get( 'selection' ).add( attachment );
					}
				} );

				frame.open();
			} );
		},

		/**
		 * Puts an image, or none, in an image field.
		 *
		 * @param {Element} wrapper Field.
		 * @param {number}  id      Attachment id, or 0.
		 * @param {string}  url     Address of the picture to show.
		 */
		setImage: function ( wrapper, id, url ) {
			var input = wrapper.querySelector( '[data-kcp-media-input]' );
			var clear = wrapper.querySelector( '[data-kcp-media-clear]' );
			var frame = wrapper.querySelector( '.kcp-media__frame' );

			if ( ! id && clear === document.activeElement ) {
				wrapper.querySelector( '[data-kcp-media-select]' ).focus();
			}

			frame.textContent = '';
			clear.hidden = ! id;

			if ( id ) {
				var image = document.createElement( 'img' );

				image.className = 'kcp-media__preview';
				image.alt = '';
				image.src = url;
				frame.appendChild( image );
			}

			input.value = id;
			input.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
		},

		/* ------------------------------------------------------------------
		 * Settings form
		 * --------------------------------------------------------------- */

		initSettings: function () {
			var self = this;

			this.form = document.querySelector( '[data-kcp-settings]' );

			if ( ! this.form ) {
				return;
			}

			this.settings = JSON.parse( this.form.getAttribute( 'data-kcp-settings' ) );
			this.saveStatus = this.form.querySelector( '[data-kcp-save-status]' );
			this.discard = this.form.querySelector( '[data-kcp-discard]' );
			this.memory = 'kcp-screen-' + this.settings.screen;

			var onEdit = function ( event ) {
				if ( self.form.contains( event.target ) ) {
					self.foldFields( event.target );
					self.updateSaveBar();
				}
			};

			// The preview listens to the same events, after this.
			document.addEventListener( 'input', onEdit );
			document.addEventListener( 'change', onEdit );

			this.form.addEventListener( 'click', function ( event ) {
				var button = event.target.closest( '[data-kcp-show-folded]' );

				if ( button ) {
					self.toggleFolded( button.closest( '[data-kcp-section]' ) );
				}
			} );

			this.discard.addEventListener( 'click', function () {
				if ( window.confirm( i18n.discard ) ) {
					self.leaving = true;
					self.remember( true );
					// Without the part after #, which would only scroll. Reloading keeps typed values in some browsers.
					window.location.replace( window.location.href.replace( /#.*$/, '' ).replace( /&settings-updated=[^&]*/, '' ) );
				}
			} );

			document.addEventListener( 'submit', function ( event ) {
				if ( event.target === self.form ) {
					self.leaving = true;
					self.remember( true );
				} else if ( event.target.querySelector( '[data-kcp-confirm]' ) ) {
					// A reset has asked already, unless the answer was no.
					window.setTimeout( function () {
						self.leaving = self.leaving || ! event.defaultPrevented;
					}, 0 );
				}
			} );

			this.initWayBack();

			window.addEventListener( 'beforeunload', function ( event ) {
				if ( ! self.leaving && self.isEdited() ) {
					event.preventDefault();
					event.returnValue = '';
				}
			} );

			window.addEventListener( 'pagehide', function () {
				if ( ! self.leaving ) {
					self.remember( false );
				}
			} );

			// The browser can bring the screen back from memory, after a save as well.
			window.addEventListener( 'pageshow', function () {
				self.leaving = false;
				self.foldFields();
				self.updateSaveBar();

				// By now the browser has put back what was typed; the preview started before that.
				if ( self.panel && self.isEdited() && ! self.hasDraft ) {
					self.renewPreview( false );
				}
			} );

			window.addEventListener( 'hashchange', function () {
				self.openTarget();
			} );

			this.wasSaved = this.settings.saved;
			this.foldFields();
			this.updateSaveBar();
			this.recall();
		},

		/**
		 * Brings the owner back from the preview to the setting they came from.
		 *
		 * On a narrow screen the preview is below the form. Without script the link goes to the
		 * top of the form.
		 */
		initWayBack: function () {
			var there = this.form.querySelector( '.kcp-savebar__preview' );
			var back = document.querySelector( '.kcp-preview__back' );
			var place = -1;

			if ( ! there || ! back ) {
				return;
			}

			there.addEventListener( 'click', function () {
				place = window.scrollY;
			} );

			back.addEventListener( 'click', function ( event ) {
				if ( place >= 0 ) {
					event.preventDefault();
					window.scrollTo( { top: place, behavior: 'instant' } );
					there.focus( { preventScroll: true } );
				}
			} );
		},

		/**
		 * Returns what a setting is on the form now, the way the server stores it.
		 *
		 * @param {string} path Setting as group.key.
		 * @return {string} Value.
		 */
		valueOf: function ( path ) {
			var parts = path.split( '.' );
			var fields = this.form.elements[ this.settings.option + '[' + parts[ 0 ] + '][' + parts[ 1 ] + ']' ];

			// What the shortcode on the page says wins over the form.
			if ( this.settings.fixed[ path ] ) {
				return this.settings.fixed[ path ];
			}

			if ( ! fields ) {
				return String( this.settings.others[ path ] );
			}

			// A checkbox comes with a hidden 0 in front of it; radio buttons are a list too.
			if ( fields.length && ! fields.options ) {
				var ticked = Array.prototype.filter.call( fields, function ( field ) {
					return field.checked;
				} );

				return ticked.length ? ticked[ 0 ].value : '0';
			}

			return fields.value;
		},

		/**
		 * Whether a setting counts with what is on the form now. The server has the same rule.
		 *
		 * @param {string} path Setting as group.key.
		 * @return {boolean} True when it does.
		 */
		isUsed: function ( path ) {
			var self = this;

			return this.settings.needs[ path ].when.some( function ( rules ) {
				return Object.keys( rules ).every( function ( other ) {
					var value = self.valueOf( other );

					return [].concat( rules[ other ] ).some( function ( wanted ) {
						return '!' === wanted.charAt( 0 ) ? value !== wanted.slice( 1 ) : value === wanted;
					} );
				} );
			} );
		},

		/**
		 * Folds away the fields that do not count, and shows those that do.
		 *
		 * They stay in the form and enabled: a field that is left out, or disabled, would be
		 * saved as something else.
		 *
		 * @param {Element=} edited Field that was changed, if any.
		 */
		foldFields: function ( edited ) {
			var self = this;
			var fold = this.settings.fold;

			Array.prototype.forEach.call( this.form.querySelectorAll( '[data-kcp-section]' ), function ( section ) {
				var folded = { modern: 0, classic: 0, other: 0 };
				var used = 0;

				Array.prototype.forEach.call( section.querySelectorAll( '[data-kcp-row]' ), function ( row ) {
					var path = row.getAttribute( 'data-kcp-row' );
					var need = self.settings.needs[ path ];
					var isUsed = ! need || self.isUsed( path );

					self.describe( row, isUsed );
					row.classList.toggle( 'is-unused', ! isUsed );
					row.classList.toggle( 'is-folded', fold && ! isUsed );

					if ( isUsed ) {
						used++;
					} else {
						folded[ need.only && self.valueOf( 'checkout.layout_mode' ) !== need.only ? need.only : 'other' ]++;
					}
				} );

				self.updateFolded( section, fold ? folded : null );
				self.updateCount( section, used );
			} );

			this.announced = edited && 'radio' === edited.type ? i18n.designOn[ edited.value ] : '';
		},

		/**
		 * Ties the remark "Not used now" to a field only while it is true. Screen readers read it
		 * with the field, also when it is not in view.
		 *
		 * @param {Element} row    Row of a setting.
		 * @param {boolean} isUsed Whether the setting counts.
		 */
		describe: function ( row, isUsed ) {
			Array.prototype.forEach.call( row.querySelectorAll( '[data-kcp-why]' ), function ( field ) {
				var why = field.getAttribute( 'data-kcp-why' );
				var about = ( field.getAttribute( 'aria-describedby' ) || '' ).split( ' ' ).filter( function ( id ) {
					return id && id !== why;
				} );

				if ( ! isUsed ) {
					about.push( why );
				}

				if ( about.length ) {
					field.setAttribute( 'aria-describedby', about.join( ' ' ) );
				} else {
					field.removeAttribute( 'aria-describedby' );
				}
			} );
		},

		/**
		 * Says how many fields of a section are folded away and why, with a button to show them.
		 *
		 * @param {Element} section Section.
		 * @param {Object}  folded  Numbers by reason, or null when nothing is folded.
		 */
		updateFolded: function ( section, folded ) {
			var line = section.querySelector( '[data-kcp-folded]' );
			var texts = Object.keys( folded || {} ).filter( function ( reason ) {
				return folded[ reason ] > 0;
			} ).map( function ( reason ) {
				return i18n.folded[ reason ].replace( '%d', folded[ reason ] );
			} );

			line.hidden = ! texts.length;

			if ( line.hidden ) {
				section.classList.remove( 'shows-folded' );
				return;
			}

			if ( ! line.firstChild ) {
				line.appendChild( document.createElement( 'span' ) );
				line.appendChild( document.createTextNode( ' ' ) );

				var button = document.createElement( 'button' );

				button.type = 'button';
				button.className = 'button-link';
				button.setAttribute( 'data-kcp-show-folded', '' );
				button.setAttribute( 'aria-expanded', 'false' );
				line.appendChild( button );
			}

			line.firstChild.textContent = texts.join( ' ' );
			this.labelFolded( section );
		},

		labelFolded: function ( section ) {
			var open = section.classList.contains( 'shows-folded' );
			var button = section.querySelector( '[data-kcp-show-folded]' );

			button.textContent = open ? i18n.folded.hide : i18n.folded.show;
			button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		},

		toggleFolded: function ( section ) {
			section.classList.toggle( 'shows-folded' );
			this.labelFolded( section );
		},

		updateCount: function ( section, used ) {
			var text = section.querySelector( '.kcp-section__open' );

			if ( text ) {
				text.textContent = ( 1 === used ? i18n.showOne : i18n.showMany ).replace( '%d', used );
			}
		},

		updateSaveBar: function () {
			if ( ! this.form || ! this.saveStatus ) {
				return;
			}

			var edited = this.isEdited();

			this.form.classList.toggle( 'is-edited', edited );
			this.discard.hidden = ! edited;

			this.wasSaved = this.wasSaved && ! edited;

			var saved = this.settings.corrected ? i18n.corrected : i18n.saved;
			var text = edited ? i18n.unsaved : ( this.wasSaved ? saved : '' );

			// Whoever chose the other checkout design is told what happened to the screen as well.
			if ( this.announced ) {
				text = ( text ? text + '. ' : '' ) + this.announced;
			}

			if ( this.saveStatus.textContent !== text ) {
				this.saveStatus.textContent = text;
			}
		},

		/**
		 * Opens the section around the setting in the address, and marks the setting.
		 */
		openTarget: function () {
			var id = window.location.hash.slice( 1 );
			var target = id && 0 === id.indexOf( 'kcp-' ) ? document.getElementById( id ) : null;

			if ( ! target || ! this.form.contains( target ) ) {
				return;
			}

			var details = target.closest( 'details' );
			var section = target.closest( '[data-kcp-section]' );
			var row = target.closest( '[data-kcp-row]' );

			if ( details ) {
				details.open = true;
			}

			if ( row && row.classList.contains( 'is-folded' ) && ! section.classList.contains( 'shows-folded' ) ) {
				this.toggleFolded( section );
			}

			if ( row ) {
				row.classList.add( 'is-target' );
			}

			target.scrollIntoView( { block: row ? 'center' : 'start' } );
		},

		/**
		 * Keeps, for this browser tab, which sections are open and what the preview shows.
		 *
		 * @param {boolean} back Whether the owner comes straight back here, so the place counts too.
		 */
		remember: function ( back ) {
			var state = {
				open: Array.prototype.map.call( this.form.querySelectorAll( 'details[open]' ), function ( details ) {
					return details.closest( '[data-kcp-section]' ).id;
				} ),
				view: this.view || '',
				width: this.width || 0,
				top: back ? window.scrollY : -1
			};

			try {
				window.sessionStorage.setItem( this.memory, JSON.stringify( state ) );
			} catch ( error ) {
				// The browser does not allow storage. The screen then opens as on a first visit.
			}
		},

		recall: function () {
			var self = this;
			var state = null;

			try {
				state = JSON.parse( window.sessionStorage.getItem( this.memory ) );
			} catch ( error ) {
				state = null;
			}

			this.recalled = state || {};

			( this.recalled.open || [] ).forEach( function ( id ) {
				var section = document.getElementById( id );
				var details = section ? section.querySelector( 'details' ) : null;

				if ( details ) {
					details.open = true;
				}
			} );

			if ( window.location.hash ) {
				this.openTarget();
			} else if ( this.recalled.top > 0 && ! this.settings.corrected ) {
				window.requestAnimationFrame( function () {
					window.scrollTo( { top: self.recalled.top, behavior: 'instant' } );
				} );
			}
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
			this.view = Object.keys( this.preview.views )[ 0 ];
			this.width = 1280;
			this.failed = {};
			this.token = this.newToken();

			this.recallPreview();

			var onEdit = function ( event ) {
				if ( self.form && self.form.contains( event.target ) ) {
					self.followSection( event.target );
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
		 * Shows the same page at the same width as before the screen was saved.
		 */
		recallPreview: function () {
			var state = this.recalled || {};
			var select = this.panel.querySelector( '[data-kcp-preview-view]' );
			var width = state.width || ( this.stage.clientWidth < 600 ? 390 : 0 );
			var button = width ? this.panel.querySelector( '[data-kcp-preview-width="' + width + '"]' ) : null;

			if ( select && state.view && this.preview.views[ state.view ] ) {
				this.view = state.view;
				select.value = state.view;
			}

			if ( button ) {
				this.setWidth( button );
			}
		},

		/**
		 * Lets the preview show the page and the part that the edited section is about.
		 *
		 * @param {Element} field Edited field.
		 */
		followSection: function ( field ) {
			var section = field.closest( '[data-kcp-section]' );
			var view = section ? section.getAttribute( 'data-kcp-view' ) : '';
			var select = this.panel.querySelector( '[data-kcp-preview-view]' );

			this.part = section ? section.getAttribute( 'data-kcp-show' ) : '';

			if ( view && view !== this.view && this.preview.views[ view ] && select ) {
				this.view = view;
				select.value = view;
			}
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
				if ( field.hasAttribute( 'data-kcp-saved' ) ) {
					return field.value !== field.getAttribute( 'data-kcp-saved' );
				}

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

			this.pending = { frame: frame, view: this.view, reason: reason || '', keepPlace: keepPlace, focus: document.activeElement };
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

			// Another page has other things at the same height.
			if ( pending.keepPlace && old && this.shownView === pending.view ) {
				try {
					pending.frame.contentWindow.scrollTo( { top: old.contentWindow.scrollY, behavior: 'instant' } );
					this.showPart( pending.frame, this.part );
				} catch ( error ) {
					// The old page was one the browser would not let us read.
				}
			} else {
				this.showPart( pending.frame, this.part || this.preview.show );
			}

			pending.frame.removeAttribute( 'inert' );
			this.current = pending.frame;
			this.shownView = pending.view;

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
		 * Scrolls to the part of the page that is being edited, unless it is in view already.
		 *
		 * @param {HTMLIFrameElement} frame    Frame.
		 * @param {string}            selector Selector of the part, or an empty string.
		 */
		showPart: function ( frame, selector ) {
			var part = null;

			try {
				part = selector ? Array.prototype.filter.call( frame.contentDocument.querySelectorAll( selector ), function ( found ) {
					return found.getClientRects().length > 0;
				} )[ 0 ] : null;
			} catch ( error ) {
				return;
			}

			var box = part ? part.getBoundingClientRect() : null;

			if ( box && ( box.top < 0 || box.top > frame.contentWindow.innerHeight - 80 ) ) {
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
			var map = this.preview.cssVars;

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

		/**
		 * On a narrow screen the row of tabs scrolls sideways: brings the current one into view.
		 */
		initTabs: function () {
			var tabs = document.querySelector( '.kcp-admin__tabs' );
			var current = tabs && tabs.querySelector( '.nav-tab-active' );

			if ( current ) {
				tabs.scrollLeft += current.getBoundingClientRect().left - tabs.getBoundingClientRect().left - ( tabs.clientWidth - current.offsetWidth ) / 2;
			}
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
