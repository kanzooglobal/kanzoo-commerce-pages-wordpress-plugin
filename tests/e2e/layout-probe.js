/**
 * Runs in the browser and returns what is wrong with the layout of every Kanzoo page on
 * screen, as a list of sentences. An empty list means: nothing sticks out of the space the
 * theme gives, nothing covers a control, no text overlaps, no word is broken in the middle.
 *
 * It measures what a customer sees, so it needs no list of expected sizes and works in any
 * theme. Used by the "layout" tests in run.mjs.
 */
( () => {
	const problems = new Set();

	const name = ( element ) => {
		const classes = ( element.getAttribute( 'class' ) || '' ).split( /\s+/ ).filter( Boolean ).slice( 0, 3 ).join( '.' );
		return element.tagName.toLowerCase() + ( element.id ? `#${ element.id }` : '' ) + ( classes ? `.${ classes }` : '' );
	};
	const label = ( element ) => ( element.innerText || element.value || element.placeholder || element.getAttribute( 'aria-label' ) || '' ).trim().replace( /\s+/g, ' ' ).slice( 0, 40 );
	const report = ( type, element, detail = '' ) => problems.add( `${ type }: ${ name( element ) } ${ detail }`.trim() );

	const forScreenReaders = ( element ) => {
		for ( let node = element; node && node !== document.body; node = node.parentElement ) {
			const style = getComputedStyle( node );

			if ( 'rect(0px, 0px, 0px, 0px)' === style.clip || /inset\(50%/.test( style.clipPath ) || ( 'absolute' === style.position && node.offsetWidth <= 1 && node.offsetHeight <= 1 ) ) {
				return true;
			}
		}
		return false;
	};
	const visible = ( element ) => {
		const box = element.getBoundingClientRect();
		return box.width > 1 && box.height > 1 && element.checkVisibility( { checkOpacity: true, checkVisibilityCSS: true } ) && ! forScreenReaders( element );
	};

	/** The nearest parent that hides (or scrolls) what does not fit. */
	const hiddenBy = ( element, root, pattern ) => {
		for ( let node = element.parentElement; node && node !== root.parentElement; node = node.parentElement ) {
			if ( pattern.test( getComputedStyle( node ).overflowX ) ) {
				return node;
			}
		}
		return null;
	};

	for ( const root of document.querySelectorAll( '.kcp-page' ) ) {
		const space = root.getBoundingClientRect();

		if ( space.width < 50 ) {
			report( 'collapsed', root, `${ Math.round( space.width ) }px wide` );
			continue;
		}

		const elements = [ ...root.querySelectorAll( '*' ) ].filter( ( element ) => ! element.closest( 'svg' ) || 'svg' === element.tagName ).filter( visible );
		const outside = new Set();

		// 1. Anything sticking out of the space the theme gives.
		for ( const element of elements ) {
			const box = element.getBoundingClientRect();
			const by = Math.round( Math.max( box.right - space.right, space.left - box.left ) );

			if ( by > 1 ) {
				if ( ! outside.has( element.parentElement ) && ! hiddenBy( element, root, /auto|scroll/ ) ) {
					report( 'sticks out', element, `by ${ by }px "${ label( element ) }"` );
				}
				outside.add( element );
			}
		}

		// A theme that shades table rows with a filter dims our colours, and no size gives it away.
		for ( const element of elements.filter( ( node ) => 'none' !== getComputedStyle( node ).filter ) ) {
			report( 'filtered by the theme', element, getComputedStyle( element ).filter );
		}

		// 2. Controls that are covered, cut off, stretched or too thin to use.
		for ( const element of elements.filter( ( node ) => node.matches( 'a[href], button, input:not([type=hidden]), select, textarea, .select2-selection' ) && ! node.matches( '.select2-hidden-accessible' ) ) ) {
			const box = element.getBoundingClientRect();
			const parts = 'A' === element.tagName && 'inline' === getComputedStyle( element ).display ? [ ...element.getClientRects() ] : [ box ];

			for ( const part of parts.filter( ( rect ) => rect.width >= 2 ) ) {
				for ( const [ x, y ] of [ [ 0.5, 0.5 ], [ 0.12, 0.5 ], [ 0.88, 0.5 ], [ 0.5, 0.2 ], [ 0.5, 0.8 ] ] ) {
					const hit = document.elementFromPoint( part.left + part.width * x, part.top + part.height * y );
					// The button that shows a password stands in the field, where the text leaves room for it.
					const eye = hit?.closest( '.kcp-password > button' );

					if ( eye && eye.parentElement === element.parentElement && parseFloat( getComputedStyle( element ).paddingInlineEnd ) >= eye.offsetWidth ) {
						continue;
					}

					const own = ! hit || element.contains( hit ) || hit.contains( element ) || hit.closest( 'label' )?.control === element || element.closest( 'label' )?.contains( hit ) || hit.closest( '.blockUI, #wpadminbar, .select2-container' );

					if ( ! own ) {
						report( 'covered', element, `"${ label( element ) }" by ${ name( hit ) }` );
						break;
					}
				}
			}

			const cutter = hiddenBy( element, root, /hidden|clip/ );
			const edge = cutter?.getBoundingClientRect();

			if ( edge && ( box.right > edge.right + 1 || box.left < edge.left - 1 ) && ! hiddenBy( element, root, /auto|scroll/ ) ) {
				report( 'cut off', element, `"${ label( element ) }" by ${ name( cutter ) }` );
			}

			if ( element.matches( 'button, .button, .kcp-button' ) ) {
				if ( box.height > 90 ) {
					report( 'stretched', element, `"${ label( element ) }" is ${ Math.round( box.height ) }px high` );
				}
				if ( 'inline' !== getComputedStyle( element ).display && element.scrollWidth > element.clientWidth + 1 ) {
					report( 'text cut off', element, `"${ label( element ) }"` );
				}
			}

			if ( element.matches( '.qty' ) ? box.width < 34 : element.matches( 'input:not([type=checkbox]):not([type=radio]):not([type=submit]), select, .select2-selection' ) && box.width < 110 ) {
				report( 'too thin', element, `${ Math.round( box.width ) }px` );
			}
		}

		// 3. Text on top of other text, and words broken in the middle.
		const lines = [];
		const walker = document.createTreeWalker( root, NodeFilter.SHOW_TEXT );

		while ( walker.nextNode() ) {
			const text = walker.currentNode;
			const element = text.parentElement;

			if ( ! text.data.trim() || element.closest( 'script, style, option, svg, noscript, textarea' ) || ! visible( element ) ) {
				continue;
			}

			const range = document.createRange();
			range.selectNodeContents( text );
			lines.push( ...[ ...range.getClientRects() ].filter( ( rect ) => rect.width > 2 && rect.height > 2 ).map( ( rect ) => ( { element, rect } ) ) );

			for ( const word of text.data.matchAll( /[\p{L}\p{N}]{4,16}/gu ) ) {
				// Parts of an email or web address may break anywhere.
				if ( /[@/]/.test( text.data.slice( Math.max( 0, word.index - 1 ), word.index + word[ 0 ].length + 1 ) ) || /^\S{19,}$/.test( text.data.trim() ) ) {
					continue;
				}

				range.setStart( text, word.index );
				range.setEnd( text, word.index + word[ 0 ].length );

				if ( new Set( [ ...range.getClientRects() ].filter( ( rect ) => rect.width > 0.5 ).map( ( rect ) => Math.round( rect.top / 4 ) ) ).size > 1 ) {
					report( 'broken word', element, `"${ word[ 0 ] }"` );
					break;
				}
			}
		}

		lines.forEach( ( one, index ) => {
			for ( const other of lines.slice( index + 1 ) ) {
				if ( one.element === other.element || one.element.contains( other.element ) || other.element.contains( one.element ) ) {
					continue;
				}

				const wide = Math.min( one.rect.right, other.rect.right ) - Math.max( one.rect.left, other.rect.left );
				const high = Math.min( one.rect.bottom, other.rect.bottom ) - Math.max( one.rect.top, other.rect.top );

				if ( wide > 3 && high > 5 ) {
					report( 'text on text', one.element, `"${ label( one.element ) }" and "${ label( other.element ) }"` );
				}
			}
		} );
	}

	if ( ! document.querySelector( '.kcp-page' ) ) {
		problems.add( 'there is no Kanzoo page here' );
	}

	if ( document.documentElement.scrollWidth > window.innerWidth + 1 ) {
		problems.add( `the page scrolls sideways: ${ document.documentElement.scrollWidth }px in ${ window.innerWidth }px` );
	}

	return [ ...problems ];
} )();
