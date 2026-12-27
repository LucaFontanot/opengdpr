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
		const seen = group.querySelector( '.wpog-consents__seen' );
		const tokens = new Map( seen ? seen.value.split( ' ' ).map( ( p ) => p.split( '=' ) ) : [] );
		if ( ! tokens.size ) {
			return;
		}
		const locale = ( [ ...tokens.values() ][ 0 ] || '' ).split( '.' )[ 1 ];
		const url = new URL( window.WPOG_BOXES, location.href );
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
			const row = group.querySelector( `[data-wpog-item="${ id }"],[data-wpog-notice="${ id }"]` );
			if ( ! row || ! fresh || row.dataset.wpogNotice !== fresh.dataset.wpogNotice ) {
				return;
			}
			if ( row.dataset.wpogNotice ) {
				row.replaceChildren( ...fresh.childNodes );
			} else {
				// Whether a box is mandatory can depend on the form, so that part stays.
				const star = '.wpog-consent__required';
				const mark = row.querySelector( star );
				fresh.querySelectorAll( star ).forEach( ( el ) => el.remove() );
				if ( mark ) {
					fresh.querySelector( '.wpog-consent__label' ).append( mark );
				}
				[ '__label', '__help', '__error' ].forEach( ( part ) => {
					const to = row.querySelector( '.wpog-consent' + part );
					const from = fresh.querySelector( '.wpog-consent' + part );
					if ( to ) {
						to.replaceChildren( ...( from ? from.childNodes : [] ) );
					} else if ( from ) {
						row.querySelector( '.wpog-consent__label' ).after( from );
					}
				} );
				const input = row.querySelector( '.wpog-consent__input' );
				input.value = now.token;
				input.checked = false;
			}
			tokens.set( id, now.token );
		} );
		seen.value = [ ...tokens ].map( ( p ) => p.join( '=' ) ).join( ' ' );
		group.dataset.wpogTime = Math.round( Date.now() / 1000 );
	};

	const check = ( always ) => D.querySelectorAll( '.wpog-consents[data-wpog-time]' ).forEach( ( group ) => {
		if ( always || Date.now() / 1000 - group.dataset.wpogTime > DAY ) {
			// Without an answer the page stays as it is; the server has the last word.
			refresh( group ).catch( () => {} );
		}
	} );

	const nav = performance.getEntriesByType( 'navigation' )[ 0 ];
	// A person who was told to reload may still get the page from a cache.
	check( !! nav && 'reload' === nav.type );
	D.addEventListener( 'visibilitychange', () => D.hidden || check( false ) );
}() );
