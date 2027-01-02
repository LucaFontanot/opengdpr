/**
 * Brings consent boxes of an old page up to date: one that comes from a page
 * cache or was left open. The server refuses a tick on a text it no longer
 * knows, so the person has to see the current one.
 */
( function () {
	'use strict';

	const DAY = 86400;
	const D = document;

	const refresh = async ( group ) => {
		const seen = group.querySelector( '.lbp-consents__seen' );
		const tokens = new Map( seen ? seen.value.split( ' ' ).map( ( p ) => p.split( '=' ) ) : [] );
		if ( ! tokens.size ) {
			return;
		}
		const locale = ( [ ...tokens.values() ][ 0 ] || '' ).split( '.' )[ 1 ];
		const url = new URL( window.liberondaPrivacyBoxes, location.href );
		url.searchParams.set( 'items', [ ...tokens.keys() ].join() );
		url.searchParams.set( 'locale', locale );
		const r = await fetch( url.href, { cache: 'no-store', credentials: 'same-origin' } );
		if ( ! r.ok ) {
			return;
		}
		Object.entries( await r.json() ).forEach( ( [ id, now ] ) => {
			if ( tokens.get( id ) === now.token ) {
				return;
			}
			const fresh = new DOMParser().parseFromString( now.html, 'text/html' ).body.firstElementChild;
			const row = group.querySelector( `[data-lbp-item="${ id }"],[data-lbp-notice="${ id }"]` );
			if ( ! row || ! fresh || row.dataset.lbpNotice !== fresh.dataset.lbpNotice ) {
				return;
			}
			if ( row.dataset.lbpNotice ) {
				row.replaceChildren( ...fresh.childNodes );
			} else {
				// Whether a box is mandatory can depend on the form, so that part stays.
				const star = '.lbp-consent__required';
				const mark = row.querySelector( star );
				fresh.querySelectorAll( star ).forEach( ( el ) => el.remove() );
				if ( mark ) {
					fresh.querySelector( '.lbp-consent__label' ).append( mark );
				}
				[ '__label', '__help', '__error' ].forEach( ( part ) => {
					const to = row.querySelector( '.lbp-consent' + part );
					const from = fresh.querySelector( '.lbp-consent' + part );
					if ( to ) {
						to.replaceChildren( ...( from ? from.childNodes : [] ) );
					} else if ( from ) {
						row.querySelector( '.lbp-consent__label' ).after( from );
					}
				} );
				const input = row.querySelector( '.lbp-consent__input' );
				input.value = now.token;
				input.checked = false;
			}
			tokens.set( id, now.token );
		} );
		seen.value = [ ...tokens ].map( ( p ) => p.join( '=' ) ).join( ' ' );
		group.dataset.lbpTime = Math.round( Date.now() / 1000 );
	};

	const check = ( always ) => D.querySelectorAll( '.lbp-consents[data-lbp-time]' ).forEach( ( group ) => {
		if ( always || Date.now() / 1000 - group.dataset.lbpTime > DAY ) {
			// Without an answer the page stays as it is; the server has the last word.
			refresh( group ).catch( () => {} );
		}
	} );

	const nav = performance.getEntriesByType( 'navigation' )[ 0 ];
	// A person who was told to reload may still get the page from a cache.
	check( !! nav && 'reload' === nav.type );
	D.addEventListener( 'visibilitychange', () => D.hidden || check( false ) );
}() );
