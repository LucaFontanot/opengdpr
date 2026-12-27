/**
 * Runs only in the hidden frame an administrator opens from the scan page.
 * Reports the names of cookies and storage keys and the hosts contacted, never
 * their values, to the window that opened the frame.
 */
( function ( w, d ) {
	'use strict';

	if ( w.parent === w || ! w.WPOG_PROBE ) {
		return;
	}
	var found = {};
	var timer = 0;
	var started = Date.now();

	function add( type, value ) {
		if ( value && ! found[ type + '|' + value ] ) {
			found[ type + '|' + value ] = { type: type, value: value };
			later();
		}
	}

	function resource( type, url ) {
		try {
			var u = new URL( url, d.baseURI );
			if ( /^https?:$/.test( u.protocol ) && u.hostname !== w.location.hostname ) {
				// Identifiers in the query are not needed, except to tell Google's tags apart.
				add( type, u.origin + u.pathname + ( /gtag\/js$/.test( u.pathname ) ? '?id=' + String( u.searchParams.get( 'id' ) ).slice( 0, 3 ) : '' ) );
			} else if ( 'script' === type && u.hostname === w.location.hostname ) {
				add( 'local', u.pathname );
			}
		} catch ( e ) {}
	}

	function collect() {
		d.cookie.split( ';' ).forEach( function ( c ) {
			add( 'cookie', c.split( '=' )[ 0 ].trim() );
		} );
		stores.forEach( function ( store ) {
			Object.keys( store.area ).forEach( function ( key ) {
				if ( ! store.before[ key ] ) {
					add( store.name, key );
				}
			} );
		} );
		performance.getEntriesByType( 'resource' ).forEach( function ( r ) {
			var type = { script: 'script', iframe: 'iframe', img: 'img', css: 'link', link: 'link' }[ r.initiatorType ] || 'request';
			resource( type, r.name );
		} );
		d.querySelectorAll( 'iframe[src],script[src]' ).forEach( function ( n ) {
			resource( n.tagName.toLowerCase(), n.src );
		} );
	}

	/*
	 * The administrator's browser already holds keys of the admin pages. Count
	 * the new ones and those this page reads or writes.
	 */
	var stores = [ 'localStorage', 'sessionStorage' ].map( function ( name ) {
		var before = {};
		var area = {};
		try {
			area = w[ name ];
			Object.keys( area ).forEach( function ( key ) {
				before[ key ] = true;
			} );
		} catch ( e ) {}
		return { name: name, area: area, before: before };
	} );
	[ 'getItem', 'setItem' ].forEach( function ( method ) {
		var native = Storage.prototype[ method ];
		Storage.prototype[ method ] = function ( key ) {
			var area = this;
			var result = native.apply( this, arguments );
			stores.forEach( function ( store ) {
				if ( store.area === area && ( 'setItem' === method || null !== result ) ) {
					add( store.name, String( key ) );
				}
			} );
			return result;
		};
	} );

	/** Send once nothing new has appeared for a while, or after 12 seconds. */
	function later() {
		w.clearTimeout( timer );
		if ( 'complete' === d.readyState ) {
			timer = w.setTimeout( send, Date.now() - started > 12000 ? 0 : 1800 );
		}
	}

	function send() {
		var before = Object.keys( found ).length;
		collect();
		if ( Object.keys( found ).length !== before && Date.now() - started < 12000 ) {
			return;
		}
		w.parent.postMessage( { type: 'wpog-scan', token: w.WPOG_PROBE.token, url: w.WPOG_PROBE.url, items: Object.values( found ) }, w.WPOG_PROBE.origin );
	}

	w.addEventListener( 'load', function () {
		// Content that waits for scrolling must load too.
		d.querySelectorAll( '[loading="lazy"]' ).forEach( function ( n ) {
			n.loading = 'eager';
		} );
		var y = 0;
		var step = w.setInterval( function () {
			y += 800;
			w.scrollTo( 0, y );
			if ( y > d.documentElement.scrollHeight || y > 16000 ) {
				w.clearInterval( step );
			}
		}, 80 );
		collect();
		later();
	} );
}( window, document ) );
