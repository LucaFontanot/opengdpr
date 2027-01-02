/**
 * Leads people to the version of a document written for their country. The page
 * is the same for everybody: only here, in the browser, somebody asks where the
 * visitor is. The answer is not stored.
 */
( function ( W, D ) {
	'use strict';

	var FOUND = '#lbp-found';

	/* The version for the country of the visitor */

	function box( root ) {
		// Authors can write this attribute, so it is only the name of data printed by the server.
		var all = W.liberondaPrivacyEditions || {};
		var key = root.getAttribute( 'data-lbp-editions' );
		if ( ! Object.prototype.hasOwnProperty.call( all, key ) ) {
			return;
		}
		var set = all[ key ];
		var asked = new URLSearchParams( location.search ).has( 'liberonda_privacy_country' );
		if ( asked && FOUND === location.hash ) {
			// This script came here by itself a moment ago: say so.
			history.replaceState( history.state, '', location.pathname + location.search );
			var note = D.createElement( 'span' );
			note.textContent = ' ' + set.found;
			root.querySelector( 'p' ).appendChild( note );
			return;
		}
		// Who chose a version keeps it. Search engines read the general one.
		if ( asked || 'off' === set.mode || ! W.fetch || /bot|crawl|spider|slurp|lighthouse/i.test( navigator.userAgent ) ) {
			return;
		}
		var word = Math.random().toString( 36 ).slice( 2 ) + Date.now().toString( 36 );
		fetch( set.where, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( { n: word } ) } ).then( function ( r ) {
			return r.ok ? r.json() : {};
		} ).then( function ( here ) {
			// An answer kept by a cache for somebody else has another word.
			var code = here.n === word ? [ here.region, here.country ].find( function ( c ) {
				return c && set.list[ c ];
			} ) : '';
			if ( ! code || code === set.now ) {
				return;
			}
			var url = address( set, code );
			if ( 'show' === set.mode && W.scrollY < 200 && ! location.hash ) {
				location.replace( url + FOUND );
				return;
			}
			var p = D.createElement( 'p' );
			var a = D.createElement( 'a' );
			p.className = 'lbp-doc__offer';
			p.textContent = set.list[ code ].offer + ' ';
			a.href = url;
			a.textContent = set.read;
			p.appendChild( a );
			root.appendChild( p );
		} ).catch( function () {} );
	}

	/** The language of the page, unless the browser prefers one that was added for this country. */
	function address( set, code ) {
		var urls = set.list[ code ].urls;
		var added = Object.keys( urls ).filter( function ( l ) {
			return set.own.indexOf( l ) < 0;
		} );
		var wanted = ( navigator.languages || [ navigator.language || '' ] ).map( function ( l ) {
			return l.slice( 0, 2 );
		} );
		if ( wanted[ 0 ] !== set.lang.slice( 0, 2 ) ) {
			for ( var i = 0; i < wanted.length; i++ ) {
				for ( var k = 0; k < added.length; k++ ) {
					if ( added[ k ].slice( 0, 2 ) === wanted[ i ] ) {
						return urls[ added[ k ] ];
					}
				}
			}
		}
		return urls[ set.lang ] || urls[ Object.keys( urls )[ 0 ] ];
	}

	/* In the checkout the country of the order decides */

	function ordered() {
		var country = '';
		var state = '';
		try {
			var billing = W.wp.data.select( 'wc/store/cart' ).getCustomerData().billingAddress;
			country = billing.country;
			state = billing.state;
		} catch ( e ) {
			country = ( D.getElementById( 'billing_country' ) || {} ).value || '';
			state = ( D.getElementById( 'billing_state' ) || {} ).value || '';
		}
		return [ country + '-' + state, country ];
	}

	function follow( e ) {
		var a = e.target.closest && e.target.closest( 'a[href]' );
		var links = W.liberondaPrivacyEditionLinks;
		if ( ! a || ! links ) {
			return;
		}
		Object.keys( links ).forEach( function ( url ) {
			var page = new URL( url, location.href );
			var to = new URL( a.href, location.href );
			if ( page.origin !== to.origin || page.pathname !== to.pathname || page.searchParams.get( 'page_id' ) !== to.searchParams.get( 'page_id' ) ) {
				return;
			}
			var places = ordered();
			var code = places.find( function ( c ) {
				return links[ url ].indexOf( c ) >= 0;
			} );
			// Without a country yet, the page itself finds the version.
			if ( places[ 1 ] ) {
				to.searchParams.set( 'liberonda_privacy_country', code ? code.toLowerCase() : 'any' );
				a.href = to.href;
			}
		} );
	}

	D.querySelectorAll( '[data-lbp-editions]' ).forEach( box );
	if ( W.liberondaPrivacyEditionLinks ) {
		[ 'pointerdown', 'focusin', 'click' ].forEach( function ( type ) {
			D.addEventListener( type, follow, true );
		} );
	}
}( window, document ) );
