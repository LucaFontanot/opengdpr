/**
 * Consent boxes in forms: messages beside the box, and documents in a window.
 * The server stays the authority; nothing here stops a form from being sent.
 */
( function () {
	'use strict';

	const D = document;
	const BOX = 'input.wpog-consent__input';
	const DOCS = window.WPOG_DOCS || { urls: {} };

	/* ---------- Messages ---------- */

	const mark = ( input, bad ) => {
		const row = input.closest( '.wpog-consent' );
		const error = row && row.querySelector( '.wpog-consent__error' );
		if ( error ) {
			error.hidden = ! bad;
			input.setAttribute( 'aria-invalid', String( bad ) );
		}
	};

	// Forms checked by the browser. The message beside the box replaces its bubble.
	D.addEventListener( 'invalid', ( e ) => {
		const input = e.target;
		if ( ! input.matches( BOX ) ) {
			return;
		}
		e.preventDefault();
		mark( input, true );
		if ( input.form && input.form.querySelector( ':invalid:not(fieldset)' ) === input ) {
			input.focus();
		}
	}, true );

	// Forms that are checked by their own scripts.
	D.addEventListener( 'submit', ( e ) => {
		e.target.querySelectorAll( BOX + '[required]' ).forEach( ( input ) => mark( input, ! input.checked ) );
	}, true );

	D.addEventListener( 'change', ( e ) => {
		if ( e.target.matches( BOX ) && e.target.checked ) {
			mark( e.target, false );
		}
	} );

	/* ---------- Documents ---------- */

	const TAGS = new Set( 'H1 H2 H3 H4 H5 H6 P UL OL LI DL DT DD A STRONG B EM I U S BR HR SMALL SUB SUP CODE PRE BLOCKQUOTE TABLE CAPTION THEAD TBODY TFOOT TR TH TD DIV SECTION ARTICLE SPAN TIME ADDRESS'.split( ' ' ) );
	const SKIP = new Set( 'SCRIPT STYLE TEMPLATE NOSCRIPT IFRAME OBJECT EMBED FORM INPUT BUTTON SELECT TEXTAREA SVG MATH LINK META BASE FRAME FRAMESET AUDIO VIDEO CANVAS IMG PICTURE DIALOG NAV'.split( ' ' ) );

	/**
	 * Rebuild a node from a list of harmless elements and attributes, instead
	 * of removing the harmful ones from it.
	 */
	const copy = ( node, base ) => {
		if ( 3 === node.nodeType ) {
			return D.createTextNode( node.data );
		}
		const tag = node.nodeType === 1 ? node.tagName.toUpperCase() : '';
		if ( ! tag || SKIP.has( tag ) ) {
			return null;
		}
		const out = TAGS.has( tag ) ? D.createElement( tag ) : D.createDocumentFragment();
		if ( TAGS.has( tag ) ) {
			[ 'colspan', 'rowspan', 'scope', 'start', 'lang', 'dir' ].forEach( ( a ) => {
				if ( node.hasAttribute( a ) ) {
					out.setAttribute( a, node.getAttribute( a ) );
				}
			} );
			if ( node.id ) {
				out.id = 'wpog-doc-' + node.id;
			}
		}
		if ( 'A' === tag && node.hasAttribute( 'href' ) ) {
			const href = node.getAttribute( 'href' ).trim();
			let url = null;
			try {
				url = new URL( href, base );
			} catch ( e ) {}
			if ( '#' === href[ 0 ] && href.length > 1 && '#wpog-settings' !== href ) {
				out.href = '#wpog-doc-' + href.slice( 1 );
			} else if ( url && [ 'http:', 'https:', 'mailto:', 'tel:' ].includes( url.protocol ) ) {
				out.href = url.href;
				out.target = '_blank';
				out.rel = 'noopener';
			}
		}
		node.childNodes.forEach( ( c ) => {
			const k = copy( c, base );
			if ( k ) {
				out.append( k );
			}
		} );
		return out;
	};

	/** Address of a document from the server's list, only if it is on this site. */
	const address = ( key ) => {
		if ( ! Object.prototype.hasOwnProperty.call( DOCS.urls, key ) ) {
			return null;
		}
		const url = new URL( DOCS.urls[ key ], location.href );
		return url.origin === location.origin && /^https?:$/.test( url.protocol ) ? url : null;
	};

	const load = async ( url ) => {
		const r = await fetch( url.href, { credentials: 'same-origin' } );
		if ( ! r.ok || new URL( r.url ).origin !== location.origin || ! /^text\/html/.test( r.headers.get( 'content-type' ) || '' ) ) {
			throw new Error( 'document' );
		}
		const page = new DOMParser().parseFromString( await r.text(), 'text/html' );
		const found = [ '.wpog-document', '.wp-block-post-content', '.entry-content', 'article', 'main' ]
			.map( ( s ) => page.querySelector( s ) ).find( ( e ) => e && e.textContent.trim() );
		if ( ! found ) {
			throw new Error( 'document' );
		}
		const h1 = page.querySelector( 'h1' );
		return { title: h1 ? h1.textContent.trim() : '', body: copy( found, r.url ) };
	};

	const el = ( tag, cls, text ) => {
		const e = D.createElement( tag );
		e.className = 'wpog-doc' + cls;
		e.textContent = text || '';
		return e;
	};

	const show = ( url, name ) => {
		const box = el( 'dialog', '' );
		const bar = el( 'div', '__bar' );
		const title = el( 'h2', '__title', name );
		const close = el( 'button', '__close', DOCS.close );
		const body = el( 'div', '__body', DOCS.loading );
		const foot = el( 'div', '__foot' );
		const open = el( 'a', '__open', DOCS.open );
		title.id = 'wpog-doc-title';
		box.setAttribute( 'aria-labelledby', title.id );
		close.type = 'button';
		body.tabIndex = 0;
		body.setAttribute( 'aria-live', 'polite' );
		open.href = url.href;
		open.target = '_blank';
		open.rel = 'noopener';
		bar.append( title, close );
		foot.append( open );
		box.append( bar, body, foot );
		D.body.append( box );
		close.addEventListener( 'click', () => box.close() );
		box.addEventListener( 'close', () => box.remove() );
		box.addEventListener( 'click', ( e ) => {
			const link = e.target.closest( 'a[href^="#wpog-doc-"]' );
			if ( link ) {
				// Keep the page's address and scroll inside the window.
				e.preventDefault();
				const to = D.getElementById( decodeURIComponent( link.hash.slice( 1 ) ) );
				if ( to && box.contains( to ) ) {
					to.scrollIntoView();
				}
			} else if ( e.target === box ) {
				box.close();
			}
		} );
		box.showModal();
		load( url ).then( ( doc ) => {
			title.textContent = doc.title || name;
			body.replaceChildren( doc.body );
			body.scrollTop = 0;
		} ).catch( () => {
			// The link to the page stays as the way to read it.
			body.remove();
			open.focus();
		} );
	};

	D.addEventListener( 'click', ( e ) => {
		const a = e.target.closest && e.target.closest( '.wpog-consent a[data-wpog-doc]' );
		if ( ! a || e.ctrlKey || e.metaKey || e.shiftKey || ! window.HTMLDialogElement ) {
			return;
		}
		const url = address( a.getAttribute( 'data-wpog-doc' ) );
		if ( url ) {
			e.preventDefault();
			show( url, a.textContent );
		}
	} );
}() );
