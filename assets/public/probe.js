/**
 * Runs only in the hidden frame an administrator opens from the panel. Reports
 * the names of cookies and storage keys and the hosts contacted, never their
 * values, to the window that opened the frame.
 *
 * Modes:
 * scan     nothing is blocked; everything the page uses is reported
 * first    printed before the gate. The page believes that nobody has chosen
 *          yet, then that the visitor refused. The real choice and the register
 *          of the site stay as they are
 * refused  the same for the page view that follows a refusal
 */
( function ( w, d ) {
	'use strict';

	var P = w.liberondaPrivacyProbe;
	if ( w.parent === w || ! P ) {
		return;
	}
	var scan = ! P.mode || 'scan' === P.mode;
	var found = {};
	var timer = 0;
	var started = Date.now();
	var quiet = false;

	/** Longest time for one view, and the silence that ends it. */
	var LIMIT = scan ? 15000 : 9000;
	var SILENCE = 1800;

	function add( type, value, detail, aside ) {
		var key = type + '|' + value;
		if ( ! value || ( found[ key ] && ( aside || ! found[ key ].aside ) ) ) {
			return;
		}
		found[ key ] = { type: type, value: value };
		if ( ! scan ) {
			found[ key ].at = Date.now() - started;
		}
		if ( detail ) {
			found[ key ].detail = detail;
		}
		if ( aside ) {
			found[ key ].aside = true;
		} else {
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

	function entry( r ) {
		resource( { script: 'script', iframe: 'iframe', img: 'img', css: 'link', link: 'link' }[ r.initiatorType ] || 'request', r.name );
	}

	/** The script that is running, or "page" when the code is written in the page. */
	function writer() {
		var lines = String( new Error().stack ).match( /https?:\/\/[^\s)]+/g ) || [];
		for ( var i = 0; i < lines.length; i++ ) {
			var url = lines[ i ].replace( /(:\d+)+$/, '' );
			if ( url.split( '#' )[ 0 ] !== w.location.href.split( '#' )[ 0 ] ) {
				return url.split( '?' )[ 0 ];
			}
		}
		return 'page';
	}

	/* ───────── Cookies ───────── */

	var OWN = 'liberonda_privacy_consent';
	var jar = Object.getOwnPropertyDescriptor( Document.prototype, 'cookie' );
	var fake = 'refused' === P.mode && 0 === w.name.indexOf( 'liberonda-privacy:' ) ? w.name.slice( 5 ) : '';

	function names() {
		return jar.get.call( d ).split( ';' ).map( function ( c ) {
			return c.split( '=' )[ 0 ].trim();
		} );
	}

	/** Seconds a cookie lasts; 0 until the browser closes, below 0 when it is being deleted. */
	function lifetime( text ) {
		var age = /;\s*max-age\s*=\s*"?(-?\d+)/i.exec( text );
		var end = /;\s*expires\s*=\s*([^;]+)/i.exec( text );
		var left = age ? +age[ 1 ] : end ? Math.round( ( Date.parse( end[ 1 ] ) - Date.now() ) / 1000 ) : 0;
		return ( age || end ) && ! ( left > 0 ) && left === left ? -1 : left || 0;
	}

	// The administrator's browser holds cookies of the admin pages and of earlier visits.
	var before = {};
	names().forEach( function ( n ) {
		before[ n ] = true;
	} );
	Object.defineProperty( d, 'cookie', {
		configurable: true,
		get: function () {
			var all = jar.get.call( d );
			if ( scan ) {
				return all;
			}
			return all.split( /;\s*/ ).filter( function ( c ) {
				return c && c.split( '=' )[ 0 ] !== OWN;
			} ).concat( fake ? [ OWN + '=' + fake ] : [] ).join( '; ' );
		},
		set: function ( text ) {
			text = String( text );
			var name = text.split( '=' )[ 0 ].trim();
			var left = lifetime( text );
			if ( ! scan && name === OWN ) {
				fake = left < 0 ? '' : text.split( ';' )[ 0 ].slice( text.indexOf( '=' ) + 1 );
				return;
			}
			if ( left < 0 ) {
				if ( ! quiet ) {
					jar.set.call( d, text );
				}
				return;
			}
			jar.set.call( d, text );
			add( 'cookie', name, { seconds: left, by: writer() } );
		},
	} );
	if ( w.CookieStore && CookieStore.prototype.set ) {
		var put = CookieStore.prototype.set;
		CookieStore.prototype.set = function ( c ) {
			var ends = c && c.expires ? Math.round( ( +c.expires - Date.now() ) / 1000 ) : 0;
			if ( ends >= 0 ) {
				add( 'cookie', String( c && c.name ? c.name : c ), { seconds: ends, by: writer() } );
			}
			return put.apply( this, arguments );
		};
	}

	/* ───────── Storage ───────── */

	/*
	 * The administrator's browser already holds keys of the admin pages. Count
	 * the new ones and those this page reads or writes.
	 */
	var stores = [ 'localStorage', 'sessionStorage' ].map( function ( name ) {
		var held = {};
		var area = {};
		try {
			area = w[ name ];
			Object.keys( area ).forEach( function ( key ) {
				held[ key ] = true;
			} );
		} catch ( e ) {}
		return { name: name, area: area, before: held };
	} );
	[ 'getItem', 'setItem' ].forEach( function ( method ) {
		var native = Storage.prototype[ method ];
		Storage.prototype[ method ] = function ( key ) {
			var area = this;
			var result = native.apply( this, arguments );
			stores.forEach( function ( store ) {
				// On a first visit there is nothing to read yet.
				if ( store.area === area && ( 'setItem' === method || ( scan && null !== result ) ) ) {
					add( store.name, String( key ), 'setItem' === method ? { by: writer() } : null );
				}
			} );
			return result;
		};
	} );
	var drop = Storage.prototype.removeItem;
	Storage.prototype.removeItem = function () {
		return quiet ? undefined : drop.apply( this, arguments );
	};
	if ( w.IDBFactory ) {
		var open = IDBFactory.prototype.open;
		IDBFactory.prototype.open = function ( name ) {
			add( 'indexedDB', String( name ), { by: writer() } );
			return open.apply( this, arguments );
		};
	}
	if ( w.CacheStorage ) {
		var cache = CacheStorage.prototype.open;
		CacheStorage.prototype.open = function ( name ) {
			add( 'cacheStorage', String( name ), { by: writer() } );
			return cache.apply( this, arguments );
		};
	}

	/* ───────── Requests ───────── */

	try {
		performance.setResourceTimingBufferSize( 3000 );
		new PerformanceObserver( function ( list ) {
			list.getEntries().forEach( entry );
		} ).observe( { type: 'resource', buffered: true } );
	} catch ( e ) {}

	if ( ! scan ) {
		// The register of choices is for visitors.
		var ours = function ( url ) {
			var to = w.liberondaPrivacyConfig && w.liberondaPrivacyConfig.endpoint;
			try {
				url = new URL( url && url.url ? url.url : url, d.baseURI ).href;
				return /liberonda-privacy(\/|%2F)v\d/i.test( url ) || ( to && url === new URL( to, d.baseURI ).href );
			} catch ( e ) {
				return false;
			}
		};
		var ask = w.fetch;
		w.fetch = function ( url ) {
			return ours( url ) ? Promise.resolve( new Response( '{}', { headers: { 'Content-Type': 'application/json' } } ) ) : ask.apply( w, arguments );
		};
		var beacon = navigator.sendBeacon;
		navigator.sendBeacon = function ( url ) {
			return ours( url ) || beacon.apply( navigator, arguments );
		};
	}

	/* ───────── Report ───────── */

	function collect() {
		names().forEach( function ( n ) {
			if ( n !== OWN || scan ) {
				if ( ! before[ n ] ) {
					add( 'cookie', n );
				} else if ( scan ) {
					add( 'cookie', n, null, true );
				}
			}
		} );
		stores.forEach( function ( store ) {
			Object.keys( store.area ).forEach( function ( key ) {
				if ( ! store.before[ key ] ) {
					add( store.name, key );
				}
			} );
		} );
		performance.getEntriesByType( 'resource' ).forEach( entry );
		if ( scan ) {
			d.querySelectorAll( 'iframe[src],script[src]' ).forEach( function ( n ) {
				resource( n.tagName.toLowerCase(), n.src );
			} );
		}
	}

	/** Can a visitor see the notice, or does something cover or hide it? */
	function notice() {
		var c = w.liberondaPrivacyConfig;
		var host = d.querySelector( 'lbp-ui' );
		var box = host && host.shadowRoot && host.shadowRoot.querySelector( 'dialog[open]' );
		var r = box && box.getBoundingClientRect();
		var seen = !! ( r && r.width && r.height );
		if ( seen ) {
			var top = d.elementFromPoint( r.left + r.width / 2, r.top + r.height / 2 );
			seen = top === host;
		}
		return {
			expected: !! ( c && c.auto && ( c.services || [] ).some( function ( s ) {
				return 'necessary' !== s.category;
			} ) ),
			ran: !! w.liberondaPrivacy,
			shown: seen,
		};
	}

	/** Send once nothing new has appeared for a while, or when the time is up. */
	function later() {
		w.clearTimeout( timer );
		if ( 'complete' === d.readyState ) {
			timer = w.setTimeout( send, Date.now() - started > LIMIT ? 0 : SILENCE );
		}
	}

	var out = { type: scan ? 'lbp-scan' : 'lbp-first', token: P.token, url: P.url, mode: P.mode || 'scan' };

	function send() {
		var count = Object.keys( found ).length;
		collect();
		if ( Object.keys( found ).length !== count && Date.now() - started < LIMIT ) {
			return;
		}
		out.items = Object.values( found );
		if ( 'first' === P.mode && ! out.after ) {
			out.notice = notice();
			refuse();
			return;
		}
		if ( out.after ) {
			out.items = out.first;
			out.after = Object.values( found );
			delete out.first;
			out.choice = fake;
		}
		w.parent.postMessage( out, P.origin );
		send = function () {};
	}

	/** Second half of a first visit: the same page after the button to refuse. */
	function refuse() {
		out.first = out.items;
		out.after = [];
		found = {};
		performance.clearResourceTimings();
		names().forEach( function ( n ) {
			before[ n ] = true;
		} );
		stores.forEach( function ( store ) {
			Object.keys( store.area ).forEach( function ( key ) {
				store.before[ key ] = true;
			} );
		} );
		LIMIT = Date.now() - started + 6000;
		if ( w.liberondaPrivacy && w.liberondaPrivacy.set ) {
			// Refusing also deletes known cookies: those of the administrator must stay.
			quiet = true;
			try {
				w.liberondaPrivacy.set( { functional: false, analytics: false, marketing: false }, 'reject_all' );
			} catch ( e ) {}
			quiet = false;
		}
		later();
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
				w.scrollTo( 0, 0 );
			}
		}, 80 );
		// So must scripts that some plugins hold until the visitor does something.
		[ new PointerEvent( 'pointermove', { bubbles: true } ), new MouseEvent( 'mousemove', { bubbles: true } ), new MouseEvent( 'mouseover', { bubbles: true } ), new WheelEvent( 'wheel', { bubbles: true } ), new KeyboardEvent( 'keydown', { key: 'Shift', bubbles: true } ) ].forEach( function ( e ) {
			d.body.dispatchEvent( e );
		} );
		collect();
		w.setTimeout( later, 1200 );
	} );
}( window, document ) );
