/**
 * Cookie notice, preferences panel and launcher.
 *
 * Draws everything from window.WPOG_CONFIG inside a shadow root, so theme
 * styles cannot reach it. No text is ever parsed as HTML.
 */
( function () {
	'use strict';

	const W = window;
	const D = document;
	let C = W.WPOG_CONFIG;
	if ( ! C || W.WPOG ) {
		return;
	}

	/* ---------- Small helpers ---------- */

	const ICONS = {
		close: 'M6 6l12 12M18 6L6 18',
		check: 'M5 12.5l4.5 4.5L19 7.5',
		chevron: 'M6 9.5l6 6 6-6',
		cookie: 'M20.8 13.2A9 9 0 1 1 11 3.1a3.4 3.4 0 0 0 3.2 4.3 3.2 3.2 0 0 0 3.6 3.6 3.3 3.3 0 0 0 3 2.2zM8.6 9.6h.01M8 14.8h.01M13 13h.01M14.6 17.2h.01',
		shield: 'M12 3l7.5 2.7v5.6c0 4.6-3 7.9-7.5 9.7-4.5-1.8-7.5-5.1-7.5-9.7V5.7zM8.7 11.9l2.3 2.3 4.3-4.6',
		sliders: 'M3.5 7.5h8.7M17 7.5h3.5M3.5 16.5H7M11.8 16.5h8.7M14.6 5.1a2.4 2.4 0 1 0 0 4.8 2.4 2.4 0 0 0 0-4.8zM9.4 14.1a2.4 2.4 0 1 0 0 4.8 2.4 2.4 0 0 0 0-4.8z',
		lock: 'M6.5 10.5h11a1.5 1.5 0 0 1 1.5 1.5v7a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 5 19v-7a1.5 1.5 0 0 1 1.5-1.5zM8 10.5V7.7a4 4 0 0 1 8 0v2.8M12 14.5v2',
		fingerprint: 'M5.2 7.8a8.5 8.5 0 0 1 14 1.1M3.8 12.3c0-.8.1-1.5.3-2.2M20.4 12.6c0 2.1-.2 3.7-.7 5.4M6.8 18.4c.5-1.7.7-3.7.7-6a4.5 4.5 0 0 1 9 0c0 3-.3 5.3-1.1 7.7M10 20.6c1.3-2.5 2-5 2-8.2',
	};

	const svg = ( name ) => {
		const ns = 'http://www.w3.org/2000/svg';
		const s = D.createElementNS( ns, 'svg' );
		const p = D.createElementNS( ns, 'path' );
		s.setAttribute( 'viewBox', '0 0 24 24' );
		s.setAttribute( 'aria-hidden', 'true' );
		s.setAttribute( 'class', 'wpog-icon' );
		p.setAttribute( 'd', ICONS[ name ] || ICONS.cookie );
		s.append( p );
		return s;
	};

	/** Element builder: h( 'p.class', { attr, onclick }, ...children ). */
	const h = ( tag, attrs, ...kids ) => {
		const [ name, ...cls ] = tag.split( '.' );
		const e = D.createElement( name );
		if ( cls.length ) {
			e.className = cls.join( ' ' );
		}
		for ( const k in attrs || {} ) {
			const v = attrs[ k ];
			if ( 'function' === typeof v ) {
				e.addEventListener( k.slice( 2 ), v );
			} else if ( null != v && false !== v ) {
				e.setAttribute( k, true === v ? '' : v );
			}
		}
		e.append( ...kids.flat().filter( Boolean ) );
		return e;
	};

	const purposes = () => {
		const list = optional().map( ( c ) => C.texts[ 'purpose_' + c ] ).filter( Boolean );
		// Intl.ListFormat takes tens of milliseconds the first time.
		const last = list.pop();
		return list.length ? list.join( ', ' ) + C.and + last : last || '';
	};

	const t = ( key, vars ) => {
		const all = Object.assign( {}, C.vars, vars );
		return String( C.texts[ key ] || '' ).replace( /\{\w+\}/g, ( m ) =>
			'{purposes}' === m ? purposes() : m in all ? all[ m ] : m );
	};

	const link = ( href, text ) => h( 'a', { href, target: C.preview ? null : '_blank', rel: 'noopener' }, text );

	/** Text with [text](target) links as a list of nodes. */
	const rich = ( key ) => t( key ).split( /(\[[^\][]+\]\([^()\s]+\))/ ).map( ( part ) => {
		const m = part.match( /^\[([^\][]+)\]\(([^()\s]+)\)$/ );
		if ( ! m ) {
			return part;
		}
		const href = C.urls[ m[ 2 ] ] || ( /^(https?:|mailto:)/i.test( m[ 2 ] ) ? m[ 2 ] : '' );
		return href ? link( href, m[ 1 ] ) : m[ 1 ];
	} );

	/* ---------- State ---------- */

	const GATE = W.WPOG_GATE;
	// tcf.js asks about vendors and purposes in windows of its own; everything else stays here.
	const LAYER = C.preview ? null : W.WPOG_LAYER;
	// Whoever opted out of the sale of their data is asked again only if they start it, and then confirms.
	const OPT = C.preview ? null : W.WPOG_OPTOUT;
	// Services met on this page for the first time are blocked already, but not described yet.
	( C.preview || ! GATE ? [] : GATE.config.services ).forEach( ( g ) => {
		if ( ! C.services.some( ( s ) => s.slug === g.slug ) ) {
			const name = g.slug.replace( /-/g, ' ' ).replace( /\b\w/g, ( l ) => l.toUpperCase() );
			C.services.push( { slug: g.slug, name, provider: '', category: g.category, purpose: '', url: '', cookies: [] } );
		}
	} );

	const optional = () => C.categories.filter( ( c ) => 'necessary' !== c );
	/** Offer a category that only this page or an earlier choice made known. */
	const use = ( cat ) => {
		if ( ! C.categories.includes( cat ) && [ 'functional', 'analytics', 'marketing' ].includes( cat ) ) {
			C.categories.push( cat );
		}
		return C.categories.includes( cat );
	};
	C.services.forEach( ( s ) => use( s.category ) );
	const inCat = ( cat ) => C.services.filter( ( s ) => s.category === cat );
	const asked = () => C.services.filter( ( s ) => 'necessary' !== s.category );

	let stored = null; // Valid choice of this visitor.
	let pending = null; // Answers of the server still to come.
	let changed = false; // There is a choice, but the services or the policy changed.

	/** The list of services in a cookie, whichever way it was written. */
	const unpack = ( services ) => {
		if ( ! services || 'string' !== typeof services[ '*' ] ) {
			return services || {};
		}
		const out = {};
		services[ '*' ].split( '.' ).forEach( ( k ) => ( out[ k.replace( '~', '' ) ] = '~' !== k[ 0 ] ) );
		return out;
	};

	const read = () => {
		stored = null;
		changed = false;
		if ( C.preview ) {
			return;
		}
		const find = ( name ) => D.cookie.match( new RegExp( '(?:^|;\\s*)' + name + '=([^;]+)' ) );
		const own = find( C.cookie );
		let v;
		try {
			v = JSON.parse( decodeURIComponent( ( own || ( C.old && find( C.old[ 0 ] ) ) )[ 1 ] ) );
		} catch ( e ) {
			return;
		}
		// The common cookie of before counts only until this site got its own.
		if ( ! own && ! ( Date.parse( v && v.date ) < C.old[ 1 ] ) ) {
			return;
		}
		if ( ! v || ! v.categories || ! ( Date.now() - Date.parse( v.date ) < C.days * 864e5 ) ) {
			return;
		}
		if ( v.version !== C.version ) {
			changed = true;
			return;
		}
		v.services = unpack( v.services );
		stored = v;
		if ( ! own ) {
			keep();
		}
		// Something allowed on another page must be possible to withdraw here too.
		Object.keys( v.categories ).forEach( ( c ) => true === v.categories[ c ] && use( c ) );
		// A service or category that was never shown needs a new answer; a removed
		// one does not. One found on a page by itself does not interrupt everybody.
		const told = asked().filter( ( s ) => ! s.found );
		changed = told.some( ( s ) => ! ( s.slug in v.services ) || ! ( s.category in v.categories ) );
	};

	const allowed = ( key ) => {
		if ( 'necessary' === key ) {
			return true;
		}
		const s = C.services.find( ( x ) => x.slug === key );
		if ( s && 'necessary' === s.category ) {
			return true;
		}
		if ( ! stored ) {
			return false;
		}
		return true === ( s ? stored.services[ key ] : stored.categories[ key ] );
	};

	const uuid = () => {
		const b = crypto.getRandomValues( new Uint8Array( 16 ) );
		b[ 6 ] = ( b[ 6 ] & 15 ) | 64;
		b[ 8 ] = ( b[ 8 ] & 63 ) | 128;
		return Array.from( b, ( x, i ) => ( [ 4, 6, 8, 10 ].includes( i ) ? '-' : '' ) + x.toString( 16 ).padStart( 2, '0' ) ).join( '' );
	};

	const writeCookie = ( name, value, days, domain, path ) => {
		D.cookie = name + '=' + value + ';path=' + ( path || '/' ) + ';max-age=' + Math.round( days * 86400 ) + ( domain ? ';domain=' + domain : '' ) +
			';SameSite=Lax' + ( 'https:' === location.protocol ? ';Secure' : '' );
	};

	/**
	 * Browsers drop a cookie over 4 KB. A long list of services becomes one
	 * text, { '*': 'allowed.~refused' }, which holds about 300 of them.
	 */
	const keep = () => {
		let v = encodeURIComponent( JSON.stringify( stored ) );
		if ( v.length > 3000 ) {
			const list = Object.keys( stored.services ).map( ( k ) => ( stored.services[ k ] ? '' : '~' ) + k ).join( '.' );
			v = encodeURIComponent( JSON.stringify( Object.assign( {}, stored, { services: { '*': list } } ) ) );
		}
		// As long as the choice itself lasts, also when it is only written again.
		writeCookie( C.cookie, v, C.days - ( Date.now() - Date.parse( stored.date ) ) / 864e5 );
	};

	/** Delete the known first-party cookies and storage of services that are not allowed. */
	const cleanUp = () => {
		const re = ( n ) => new RegExp( '^' + n.replace( /[.+?^${}()|[\]\\]/g, '\\$&' ).replace( /\*/g, '.*' ) + '$' );
		const names = ( on, type ) => C.services.filter( ( s ) => allowed( s.slug ) === on )
			.flatMap( ( s ) => s.cookies.filter( ( c ) => ( c.type || 'http' ) === type ).map( ( c ) => re( c.name ) ) );
		const revoked = ( list, type ) => {
			const keep = names( true, type );
			const drop = names( false, type );
			return list.filter( ( n ) => n && ! n.startsWith( 'wpog_consent' ) && drop.some( ( r ) => r.test( n ) ) && ! keep.some( ( r ) => r.test( n ) ) );
		};
		const host = location.hostname.split( '.' );
		const hosts = [ '', ...host.map( ( x, i ) => host.slice( i ).join( '.' ) ) ];
		// A cookie can belong to this folder or to one above it, with and without the slash.
		const paths = [ '/' ];
		location.pathname.split( '/' ).filter( Boolean ).slice( 0, 6 ).reduce( ( path, part ) => {
			paths.push( path + part, path + part + '/' );
			return path + part + '/';
		}, '/' );
		revoked( D.cookie.split( /;\s*/ ).map( ( c ) => c.split( '=' )[ 0 ] ), 'http' ).forEach( ( n ) => {
			hosts.forEach( ( domain ) => paths.forEach( ( path ) => writeCookie( n, '', 0, domain, path ) ) );
		} );
		[ 'local', 'session' ].forEach( ( type ) => {
			try {
				const store = W[ type + 'Storage' ];
				revoked( Object.keys( store ), type ).forEach( ( n ) => store.removeItem( n ) );
			} catch ( e ) {
				// Storage can be switched off in the browser.
			}
		} );
	};

	/**
	 * Store a choice and apply it. Categories and services that are not named
	 * keep their current value; a category without a value for its services
	 * decides for all of them.
	 */
	const save = ( cats, action, services, method ) => {
		const was = {};
		C.categories.concat( C.services.map( ( s ) => s.slug ) ).forEach( ( k ) => ( was[ k ] = allowed( k ) ) );

		const next = {
			id: ( stored && stored.id ) || uuid(),
			date: new Date().toISOString(),
			version: C.version,
			categories: { necessary: true },
			services: {},
			action: [ 'accept_all', 'reject_all' ].includes( action ) ? action : 'custom',
		};
		optional().forEach( ( c ) => {
			const list = inCat( c );
			list.forEach( ( s ) => {
				const now = services && s.slug in services ? !! services[ s.slug ] : c in cats ? !! cats[ c ] : null;
				next.services[ s.slug ] = ( null === now ? was[ s.slug ] : now ) && ! ( LAYER && LAYER.denies( s.slug ) ) && ! ( OPT && OPT.denies( s.slug, c, now ) );
			} );
			// A category counts as allowed only when nothing in it was refused.
			next.categories[ c ] = ( list.length ? list.every( ( s ) => next.services[ s.slug ] ) : c in cats ? !! cats[ c ] : was[ c ] ) && ! ( OPT && OPT.denies( '', c ) );
		} );

		if ( C.preview ) {
			return;
		}
		stored = next;
		changed = false;
		keep();
		if ( GATE ) {
			GATE.restore( next.categories, next.services );
		}
		cleanUp();
		D.dispatchEvent( new CustomEvent( 'wpog:consent', { detail: next } ) );
		embeds();

		const keys = Object.keys( was );
		const revoked = keys.some( ( k ) => was[ k ] && ! allowed( k ) );
		const reload = revoked || ( C.reload && keys.some( ( k ) => was[ k ] !== allowed( k ) ) );
		// What goes only into the register. The cookie holds the choice and nothing else.
		const proof = Object.assign( { method, page: location.pathname, gpc: true === navigator.globalPrivacyControl, notice: C.notice || '' }, next );
		const sent = ( GATE ? GATE.send( proof ) : fetch( C.endpoint, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'text/plain' }, body: JSON.stringify( proof ) } ) ).catch( () => {} ).then( () => {
			// The answer sets the cookie again. If a newer choice was made meanwhile, that one stays.
			if ( next !== stored ) {
				keep();
			}
		} );
		pending = Promise.all( [ pending, sent ] );
		if ( reload ) {
			// Code that already ran can only be stopped by loading the page again.
			Promise.race( [ pending, new Promise( ( r ) => setTimeout( r, 1500 ) ) ] ).then( () => location.reload() );
		}
	};

	/* ---------- Drawing ---------- */

	let host;
	let root;
	const makeHost = ( name ) => {
		host = D.createElement( name );
		// Our texts are already in the language of the page: a translator must not change them.
		if ( C.keep ) {
			host.translate = false;
			host.className = 'notranslate';
			[ 'data-no-translation', 'data-no-dynamic-translation', 'data-wg-notranslate' ].forEach( ( a ) => host.setAttribute( a, 'true' ) );
		}
		root = host.attachShadow( { mode: 'open' } );
	};
	makeHost( 'wpog-ui' );
	/** Our style, from the other address when a content blocker refuses the normal one. */
	const style = ( done ) => {
		const css = h( 'link', { rel: 'stylesheet', href: C.css } );
		const other = GATE && GATE.config.ui && GATE.config.ui + '&as=css';
		css.onload = done;
		css.onerror = () => {
			if ( other && css.getAttribute( 'href' ) !== other ) {
				C.css = other;
				css.href = other;
			} else if ( done ) {
				done();
			}
		};
		return css;
	};
	const custom = h( 'style', { id: 'custom', nonce: GATE && GATE.nonce } );
	let banner, prefs, launcher, live;

	const btn = ( act, key, main, run ) => h( 'button.wpog-btn.wpog-btn--' + ( main ? 'main' : 'alt' ), { type: 'button', 'data-act': act, onclick: run }, t( key ) );
	const x = ( key, run ) => h( 'button.wpog-x', { type: 'button', 'aria-label': t( key ), title: t( key ), 'data-act': 'close', onclick: run }, svg( 'close' ) );

	/** A switch or tick box; the word beside it is its name. */
	const toggle = ( id, labelId, on, change ) => {
		const box = 'checkbox' === C.design.preferences.toggle;
		const input = h( 'input', { type: 'checkbox', role: box ? null : 'switch', id, 'aria-labelledby': labelId, onchange: change } );
		input.checked = on;
		return h( 'span.wpog-toggle.wpog-toggle--' + ( box ? 'box' : 'switch' ), {}, input, h( 'i', { 'aria-hidden': 'true' }, svg( 'check' ) ) );
	};

	/** The page behind a window must not scroll under the pointer. */
	const still = ( dialog ) => {
		[ 'wheel', 'touchmove' ].forEach( ( n ) => dialog.addEventListener( n, ( e ) => {
			if ( e.target === dialog ) {
				e.preventDefault();
			}
		}, { passive: false } ) );
		return dialog;
	};

	const drawBanner = () => {
		const b = C.design.banner;
		let { layout, position } = b;
		if ( C.legal && 'bar' !== layout ) {
			layout = 'box';
			position = 'center' === position ? 'bottom-left' : position;
		}
		if ( 'bar' === layout && ! [ 'top', 'bottom' ].includes( position ) ) {
			position = position.startsWith( 'top' ) ? 'top' : 'bottom';
		}
		const modal = ! C.legal && ( 'modal' === layout || !! b.overlay );
		// Closing gives no consent, but it is not a refusal in words either: the register tells them apart.
		const close = () => decide( 'reject_all', null, null, 'close' );
		const picks = {};

		const buttons = {
			accept: btn( 'accept', 'banner_accept', true, () => decide( 'accept_all' ) ),
			reject: btn( 'reject', 'banner_reject', true, () => decide( 'reject_all' ) ),
			customize: btn( 'customize', 'banner_customize', false, ( e ) => {
				if ( Object.values( picks ).some( Boolean ) ) {
					decide( 'custom', picks );
				} else {
					openPrefs( e.currentTarget );
				}
			} ),
		};
		if ( 'link' === b.customize_as ) {
			buttons.customize.className = 'wpog-textlink';
		}
		const middle = 'customize' === b.button_order[ 1 ];

		const chips = b.show_categories && h( 'div.wpog-chips', { role: 'group', 'aria-label': t( 'prefs_title' ) }, optional().map( ( c ) =>
			h( 'label.wpog-chip', {},
				toggle( 'b-' + c, 'bl-' + c, false, ( e ) => {
					picks[ c ] = e.target.checked;
					buttons.customize.textContent = t( Object.values( picks ).some( Boolean ) ? 'prefs_save' : 'banner_customize' );
				} ),
				h( 'span', { id: 'bl-' + c }, t( 'cat_' + c ) ) ) ) );

		const links = b.links.filter( ( k ) => C.urls[ k ] || C.preview ).map( ( k ) => link( C.urls[ k ] || '#', t( 'link_' + k ) ) );

		banner = h( 'dialog.wpog-banner', {
			class: [ 'wpog-banner', 'wpog-surface', 'is-' + layout, 'at-' + position, 'in-' + b.animation, 'align-' + b.align, modal ? 'is-dim' : '', b.blur ? 'is-blur' : '', b.show_close ? 'has-x' : '' ].join( ' ' ),
			tabindex: '-1',
			'aria-label': b.show_title ? null : t( 'banner_title' ),
			'aria-labelledby': b.show_title ? 'b-title' : null,
			'aria-describedby': 'b-text',
			oncancel: ( e ) => {
				e.preventDefault();
				close();
			},
			onkeydown: ( e ) => {
				if ( ! modal && 'Escape' === e.key ) {
					close();
				}
			},
		},
		b.show_close && x( 'banner_close', close ),
		h( 'div.wpog-banner__in', {},
			h( 'div.wpog-banner__text', {},
				b.logo && /^https?:/i.test( b.logo ) && h( 'img.wpog-logo', { src: b.logo, alt: '' } ),
				b.show_title && h( 'h2.wpog-title', { id: 'b-title' }, t( 'banner_title' ) ),
				changed && h( 'p.wpog-note', {}, t( 'banner_changed' ) ),
				h( 'p.wpog-text', { id: 'b-text' }, rich( 'banner_message' ) ),
				chips,
				links.length > 0 && h( 'p.wpog-links', {}, links ) ),
			h( 'div.wpog-buttons.as-' + b.buttons, { class: 'wpog-buttons as-' + b.buttons + ( middle ? ' is-split' : '' ) + ( 'link' === b.customize_as ? ' has-link' : '' ) },
				b.button_order.map( ( k ) => buttons[ k ] ) ) ) );
		banner.modal = modal;
		return still( banner );
	};

	const service = ( s, many, sync ) => h( 'li.wpog-service', {},
		h( 'div.wpog-row', {},
			h( 'div', {},
				h( 'strong', { id: 'sl-' + s.slug }, s.name ),
				s.provider && s.provider !== s.name && h( 'span.wpog-small', {}, ' ' + s.provider ) ),
			many && toggle( 's-' + s.slug, 'sl-' + s.slug, allowed( s.slug ), sync ) ),
		s.purpose && h( 'p.wpog-small', {}, s.purpose ),
		s.url && h( 'p.wpog-small', {}, link( s.url, t( 'link_privacy' ) ) ),
		C.design.preferences.show_cookies && s.cookies.length > 0 && h( 'dl.wpog-cookies', {}, s.cookies.map( ( c ) => h( 'div', {},
			h( 'dt', {}, c.name ),
			c.duration && h( 'dd.wpog-when', {}, c.duration ),
			c.purpose && c.purpose !== s.purpose && h( 'dd', {}, c.purpose ) ) ) ) );

	const category = ( cat ) => {
		const list = inCat( cat );
		const fixed = 'necessary' === cat;
		const p = C.design.preferences;
		const many = ! fixed && p.show_services && list.length > 1;
		const boxes = [];
		const count = h( 'span', {} );
		let main;
		// Category and services always agree: all on, all off, or in between.
		const sync = () => {
			const on = boxes.filter( ( i ) => i.checked ).length;
			if ( boxes.length ) {
				main.checked = on === boxes.length;
				main.indeterminate = on > 0 && on < boxes.length;
			}
			count.textContent = '(' + ( main && main.indeterminate ? on + '/' : '' ) + list.length + ')';
		};
		const items = list.map( ( s ) => service( s, many, sync ) );
		const control = fixed
			? h( 'span.wpog-always', {}, svg( 'check' ), t( 'prefs_always_on' ) )
			: toggle( 'c-' + cat, 'cl-' + cat, list.length ? list.every( ( s ) => allowed( s.slug ) ) : allowed( cat ), () => {
				boxes.forEach( ( i ) => ( i.checked = main.checked ) );
				sync();
			} );
		main = fixed ? null : control.firstChild;
		if ( many ) {
			boxes.push( ...items.map( ( i ) => i.querySelector( 'input' ) ) );
		}
		sync();
		return h( 'section.wpog-cat', { 'data-cat': cat },
			h( 'div.wpog-row', {}, h( 'h3', { id: 'cl-' + cat }, t( 'cat_' + cat ) ), control ),
			h( 'p.wpog-text', {}, t( 'cat_' + cat + '_desc' ) ),
			p.show_services && list.length > 0 && h( 'details', {},
				h( 'summary', {}, svg( 'chevron' ), t( 'prefs_services' ), ' ', count ),
				h( 'ul', {}, items ) ) );
	};

	const drawPrefs = () => {
		const p = C.design.preferences;
		const cats = p.order.filter( ( c ) => C.categories.includes( c ) );
		const last = stored && t( 'prefs_your_choice', {
			'{date}': new Date( stored.date ).toLocaleString( C.lang, { dateStyle: 'long', timeStyle: 'short' } ),
			'{id}': stored.id,
		} );
		prefs = h( 'dialog.wpog-prefs.wpog-surface.is-' + p.layout, {
			tabindex: '-1', 'aria-labelledby': 'p-title',
			oncancel: ( e ) => {
				e.preventDefault();
				closePrefs();
			},
			onclick: ( e ) => {
				const r = prefs.getBoundingClientRect();
				if ( e.target === prefs && ( e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom ) ) {
					closePrefs();
				}
			},
		},
		h( 'header', {}, h( 'h2.wpog-title', { id: 'p-title' }, t( 'prefs_title' ) ), x( 'prefs_close', () => closePrefs() ) ),
		h( 'div.wpog-prefs__body', {},
			h( 'p.wpog-text', {}, rich( 'prefs_intro' ) ),
			C.gpc && true === navigator.globalPrivacyControl && h( 'p.wpog-note', {}, t( 'prefs_gpc' ) ),
			cats.map( category ),
			last && h( 'p.wpog-small.wpog-last', {}, last ) ),
		h( 'footer', {},
			optional().length ? [
				btn( 'reject', 'banner_reject', false, () => decide( 'reject_all' ) ),
				btn( 'accept', 'banner_accept', false, () => decide( 'accept_all' ) ),
				btn( 'save', 'prefs_save', true, () => {
					const c = {};
					const s = {};
					cats.forEach( ( k ) => {
						const i = prefs.querySelector( '#c-' + k );
						if ( i ) {
							c[ k ] = i.checked;
						}
					} );
					C.services.forEach( ( k ) => {
						const i = root.getElementById( 's-' + k.slug );
						if ( i ) {
							s[ k.slug ] = i.checked;
						}
					} );
					decide( 'custom', c, s );
				} ),
			] : btn( 'close', 'prefs_close', false, () => closePrefs() ) ) );
		return still( prefs );
	};

	const drawLauncher = () => {
		const l = C.design.launcher;
		let style = l.style;
		if ( 'hidden' === style ) {
			// Withdrawing must stay possible: without any link in the page the button is needed.
			if ( C.preview || D.querySelector( 'a[href$="#wpog-settings"],.wpog-open' ) ) {
				style = '';
			} else {
				style = 'icon';
			}
		}
		launcher = h( 'button.wpog-launcher', {
			type: 'button',
			class: 'wpog-launcher as-' + style + ' at-' + l.position,
			'aria-label': 'icon' === style ? t( 'launcher_label' ) : null,
			title: 'icon' === style ? t( 'launcher_label' ) : null,
			hidden: true,
			onclick: () => openPrefs( launcher ),
		}, 'text' !== style && h( 'span.wpog-launcher__icon', {}, svg( l.icon ), svg( 'check' ) ), 'icon' !== style && h( 'span', {}, t( 'launcher_label' ) ) );
		launcher.off = ! style;
		return launcher;
	};

	/* ---------- Opening and closing ---------- */

	let back = null;

	let freeRoom = () => {};

	/**
	 * Room below the page for a notice at the bottom, so that everything can be
	 * scrolled clear of it. The space is laid over the end of the page, outside
	 * the body: nothing on the page moves.
	 */
	const makeRoom = () => {
		freeRoom();
		if ( C.preview || banner.modal || ! banner.matches( '.at-bottom,.at-bottom-left,.at-bottom-right' ) ) {
			return;
		}
		const html = D.documentElement;
		const css = html.style;
		const was = css.scrollPaddingBottom;
		const space = D.createElement( 'div' );
		space.setAttribute( 'aria-hidden', 'true' );
		space.style.cssText = 'position:absolute;left:0;width:1px;visibility:hidden;pointer-events:none';
		html.append( space );
		const fit = () => {
			const y = W.scrollY;
			space.style.display = 'none';
			const need = Math.ceil( banner.offsetHeight + parseFloat( getComputedStyle( banner ).bottom ) ) + 16;
			const end = html.scrollHeight;
			// A short page that ends above the notice needs nothing.
			if ( end > html.clientHeight || D.body.getBoundingClientRect().bottom > innerHeight - need ) {
				space.style.display = 'block';
				space.style.top = '0';
				space.style.height = need + 'px';
				space.style.top = end - space.getBoundingClientRect().top - W.scrollY + 'px';
			}
			// Some of the view must stay free on small screens.
			css.scrollPaddingBottom = Math.max( 0, Math.min( need, innerHeight - 120 ) ) + 'px';
			if ( W.scrollY !== y ) {
				W.scrollTo( { top: y, behavior: 'instant' } );
			}
		};
		// Not every browser counts the padding when the focus moves.
		const clear = ( e ) => {
			const el = e.composedPath()[ 0 ];
			// Scrolling while a button is being pressed would lose the click.
			if ( ! el.matches( ':focus-visible' ) ) {
				return;
			}
			const r = el.getBoundingClientRect();
			const n = banner && banner.getBoundingClientRect();
			if ( n && ! host.contains( e.target ) && r.bottom > n.top && r.top < n.bottom && r.right > n.left && r.left < n.right ) {
				W.scrollBy( { top: Math.min( r.bottom - n.top + 16, Math.max( 0, r.top - 16 ) ), behavior: 'instant' } );
			}
		};
		// It also runs once by itself, before the notice is painted.
		const watch = new ResizeObserver( fit );
		watch.observe( banner );
		watch.observe( D.body );
		W.addEventListener( 'resize', fit );
		D.addEventListener( 'focusin', clear );
		freeRoom = () => {
			watch.disconnect();
			W.removeEventListener( 'resize', fit );
			D.removeEventListener( 'focusin', clear );
			space.remove();
			css.scrollPaddingBottom = was;
			freeRoom = () => {};
		};
	};

	const showBanner = () => {
		if ( LAYER && ! LAYER.failed ) {
			LAYER.open( false, null, showBanner );
			return;
		}
		launcher.hidden = true;
		if ( ! banner ) {
			root.append( drawBanner() );
		}
		if ( banner.modal ) {
			banner.showModal();
			banner.focus();
		} else {
			// Not a window: it must not take the focus from the page.
			banner.setAttribute( 'open', '' );
		}
		makeRoom();
	};

	/** The room stays while the preferences are open over a waiting notice. */
	const hideBanner = ( waiting ) => {
		if ( ! waiting ) {
			freeRoom();
		}
		if ( banner ) {
			banner.close();
			banner.remove();
			banner = null;
		}
	};

	const showLauncher = ( saved ) => {
		launcher.hidden = launcher.off;
		launcher.classList.toggle( 'is-saved', !! saved );
	};

	function openPrefs( from ) {
		if ( prefs ) {
			return;
		}
		if ( LAYER && ! LAYER.failed ) {
			LAYER.open( true, from, () => openPrefs( from ) );
			return;
		}
		back = from || D.activeElement;
		const waiting = !! banner;
		hideBanner( waiting );
		root.append( drawPrefs() );
		prefs.waiting = waiting;
		prefs.showModal();
		// The window itself, so that no choice looks suggested.
		prefs.focus();
	}

	function closePrefs( decided ) {
		if ( ! prefs ) {
			return;
		}
		const waiting = prefs.waiting && ! decided;
		prefs.close();
		prefs.remove();
		prefs = null;
		if ( waiting ) {
			showBanner();
			back = banner.querySelector( '[data-act=customize]' );
		}
		if ( back && back.isConnected && back.focus ) {
			back.focus( { preventScroll: true } );
		}
	}

	function decide( action, cats, services, method ) {
		const all = {};
		optional().forEach( ( c ) => ( all[ c ] = 'accept_all' === action ) );
		const inside = root.activeElement;
		save( 'custom' === action ? Object.assign( all, cats ) : all, action, services, method || { accept_all: 'accept', reject_all: 'refuse' }[ action ] || 'preferences' );
		hideBanner();
		showLauncher( true );
		back = back && back.isConnected ? back : inside && ! launcher.hidden ? launcher : null;
		const target = back;
		closePrefs( true );
		if ( target ) {
			target.focus( { preventScroll: true } );
		}
		live.textContent = t( 'launcher_saved' );
	}

	/* ---------- Blocked embeds ---------- */

	/**
	 * Draws the notice over a blocked embed. The attributes only select a
	 * service by its slug; which address is loaded is up to WPOG_GATE.
	 */
	const embed = ( box ) => {
		const slug = box.getAttribute( 'data-wpog-service' );
		const s = C.services.find( ( i ) => i.slug === slug );
		const cat = s ? s.category : box.getAttribute( 'data-wpog-category' );
		if ( 'necessary' === cat || ! use( cat ) ) {
			return;
		}
		const shadow = box.shadowRoot || box.attachShadow( { mode: 'open' } );
		const hidden = box.wpogHides;
		if ( allowed( s ? s.slug : cat ) ) {
			if ( hidden ) {
				// The script of the map has given up already: only a new page starts it again.
				Promise.race( [ pending, new Promise( ( r ) => setTimeout( r, 1500 ) ) ] ).then( () => location.reload() );
			}
			shadow.replaceChildren( h( 'slot' ) );
			return;
		}
		if ( shadow.querySelector( '.wpog-embed' ) ) {
			return;
		}
		const names = { '{service}': s ? s.name : t( 'cat_' + cat ), '{category}': t( 'cat_' + cat ) };
		const act = ( key, run ) => h( 'button.wpog-btn.wpog-btn--main', { type: 'button', onclick: run }, t( key, names ) );
		shadow.replaceChildren(
			style(),
			h( 'style', { nonce: GATE && GATE.nonce }, C.customCss || '' ),
			// Keeps the size of the blocked element, so nothing moves when it loads.
			h( 'div.wpog-under', {}, h( 'slot' ) ),
			h( 'div.wpog-embed.wpog-surface', { role: 'group', 'aria-label': t( 'embed_title', names ) },
				h( 'div.wpog-embed__in', {},
					h( 'p.wpog-title', {}, t( 'embed_title', names ) ),
					h( 'p.wpog-text', {}, t( 'embed_text', names ), ' ', s && s.url ? link( s.url, t( 'link_privacy' ) ) : '' ),
					h( 'div.wpog-buttons.as-inline', {},
						GATE && ! hidden && act( 'embed_once', () => {
							GATE.once( box );
						} ),
						act( 'embed_always', () => {
							save( { [ cat ]: true }, 'custom', null, 'embed' );
							hideBanner();
							showLauncher( true );
						} ) ) ) ) );
	};
	const EMBED = '.wpog-embed[data-wpog-category],.wpog-embed[data-wpog-service]';
	const embeds = ( from = D ) => from.querySelectorAll( EMBED ).forEach( embed );

	/** Maps and feeds that a script draws in an empty element: without its service there would be a hole. */
	const holes = ( from = D ) => ( C.containers || [] ).forEach( ( [ slug, selector ] ) => {
		if ( allowed( slug ) ) {
			return;
		}
		[ ...( from.matches && from.matches( selector ) ? [ from ] : [] ), ...from.querySelectorAll( selector ) ].forEach( ( node ) => {
			if ( node.wpogHidden ) {
				return;
			}
			node.wpogHidden = true;
			const box = h( 'div.wpog-embed', { 'data-wpog-service': slug } );
			box.wpogHides = node;
			box.style.minHeight = node.offsetHeight + 'px';
			node.style.display = 'none';
			node.after( box );
			embed( box );
		} );
	} );

	/* ---------- Public API ---------- */

	W.WPOG = {
		open: () => openPrefs(),
		close: () => closePrefs(),
		get: () => ( stored ? JSON.parse( JSON.stringify( stored ) ) : null ),
		set: ( cats, action, services ) => {
			save( cats || {}, action, services, 'api' );
			hideBanner();
			closePrefs( true );
			showLauncher( true );
		},
		allowed,
		reset: () => {
			writeCookie( C.cookie, '', 0 );
			if ( C.old ) {
				writeCookie( C.old[ 0 ], '', 0 );
			}
			location.reload();
		},
	};

	/* ---------- Staying visible ---------- */

	/** Is the notice on the page and hidden all the same? */
	const isHidden = ( node ) => {
		const css = getComputedStyle( node );
		return 'none' === css.display || 'visible' !== css.visibility || css.opacity < 0.1;
	};

	/**
	 * Lists of content blockers hide notices by name, and then nobody can answer.
	 * The style of a page cannot do that, see :host, but that of an extension can:
	 * the notice moves into an element with another name. The owner can switch this off.
	 */
	const stay = () => {
		if ( ! banner || ! banner.open ) {
			return;
		}
		if ( ! host.isConnected ) {
			D.body.prepend( host );
			if ( banner.modal ) {
				banner.close();
				banner.showModal();
			}
		}
		if ( ! isHidden( host ) && banner.offsetHeight ) {
			return;
		}
		const old = host;
		const kids = [ ...root.childNodes ];
		makeHost( 'x-' + uuid().slice( 0, 8 ) + '-n' );
		root.append( ...kids );
		old.replaceWith( host );
		if ( banner.modal ) {
			banner.close();
			banner.showModal();
		}
	};

	/* ---------- Start ---------- */

	const start = () => {
		custom.textContent = C.customCss || '';
		live = h( 'div.wpog-live', { role: 'status' } );
		const ready = new Promise( ( r ) => {
			root.append( style( r ) );
			// A file that never ends must not hold back the question.
			setTimeout( r, 3000 );
		} );
		root.append( custom, live, drawLauncher() );
		// First in the page, so that the notice is also first for the keyboard.
		D.body.prepend( host );
		if ( LAYER ) {
			changed = LAYER.start( { C, h, svg, t, link, toggle, still, allowed, decide, root: () => root, changed: () => changed }, stored ) || changed;
		}

		D.addEventListener( 'click', ( e ) => {
			const a = e.target.closest && e.target.closest( 'a[href$="#wpog-settings"],.wpog-open' );
			if ( a ) {
				e.preventDefault();
				openPrefs( a );
			}
		} );
		embeds();
		holes();
		// Only what was added: pages with chats and sliders change all the time.
		new MutationObserver( ( list ) => list.forEach( ( m ) => m.addedNodes.forEach( ( n ) => {
			if ( 1 === n.nodeType && n.isConnected ) {
				if ( n.matches( EMBED ) ) {
					embed( n );
				}
				embeds( n );
				holes( n );
			}
		} ) ) ).observe( D.body, { childList: true, subtree: true } );

		const late = stored && OPT ? C.services.filter( ( s ) => stored.services[ s.slug ] && OPT.denies( s.slug, s.category ) ) : [];
		if ( late.length ) {
			// The signal of the browser came after an acceptance: the choice changes for good, and the register knows.
			late.forEach( ( s ) => ( stored.services[ s.slug ] = stored.categories[ s.category ] = false ) );
			save( {}, 'custom', null, 'api' );
		}
		if ( stored ) {
			// Code of the server, or of a service already gone, can write a refused cookie again.
			cleanUp();
			[ 2000, 10000 ].forEach( ( ms ) => setTimeout( cleanUp, ms ) );
		}

		return ready.then( () => {
			if ( C.preview ) {
				return;
			}
			if ( '#wpog-settings' === location.hash ) {
				openPrefs();
			}
			const bot = C.bots && GATE && GATE.bot;
			if ( C.auto && ( optional().length || LAYER ) && ! bot && ( ! stored || changed ) && ! ( OPT && OPT.opted() ) ) {
				if ( prefs ) {
					prefs.waiting = true;
				} else {
					showBanner();
				}
				// Only a number per day: 'visit' for the first page, 'page' for the next ones. Not in the frames of the scan.
				if ( C.count && ! ( GATE && GATE.config.open ) && navigator.sendBeacon ) {
					navigator.sendBeacon( C.count, D.referrer.startsWith( location.origin + '/' ) ? 'page' : 'visit' );
				}
				if ( C.persist ) {
					[ 1500, 4000, 8000 ].forEach( ( ms ) => setTimeout( stay, ms ) );
				}
			} else if ( ! bot ) {
				showLauncher();
				if ( LAYER ) {
					LAYER.settled();
				}
			}
		} );
	};

	if ( GATE && GATE.full ) {
		GATE.full();
	}
	read();
	let begun;
	if ( D.body ) {
		begun = start();
	} else {
		begun = new Promise( ( r ) => D.addEventListener( 'DOMContentLoaded', () => r( start() ) ) );
	}

	if ( C.preview ) {
		/** Used by the editor preview only: draw one view with other settings. */
		W.WPOG.draw = ( config, view ) => begun.then( () => {
			C = Object.assign( {}, C, config );
			custom.textContent = C.customCss || '';
			hideBanner();
			back = null;
			closePrefs( true );
			launcher.remove();
			root.append( drawLauncher() );
			if ( 'preferences' === view ) {
				openPrefs();
			} else if ( 'banner' === view ) {
				showBanner();
			} else if ( 'launcher' === view ) {
				showLauncher();
			}
			D.querySelectorAll( '.wpog-embed' ).forEach( ( box ) => box.shadowRoot && box.shadowRoot.replaceChildren() );
			embeds();
		} );
	}
}() );
