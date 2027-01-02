/**
 * Choices about purposes and vendors of IAB Europe (TCF 2.4).
 *
 * consent.js finds window.liberondaPrivacyLayer and leaves both its windows to it; the
 * cookie, the register and the blocking stay with consent.js. The services
 * that are also vendors of the list run only if the vendor and all the purposes
 * it asks consent for are allowed.
 */
( function ( W, D ) {
	'use strict';

	const T = W.liberondaPrivacyTcf;
	if ( ! T || ! W.__tcfapi || W.liberondaPrivacyLayer ) {
		return;
	}
	const KEY = 'liberonda_privacy_tcf';
	const PURPOSES = 11;
	const SPECIAL = 2;

	/* ---------- The string ---------- */

	const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
	const sorted = ( list ) => [ ...new Set( list ) ].sort( ( a, b ) => a - b );
	// Dates have 36 bits, more than the operators on bits can handle.
	const bits = ( value, width ) => value.toString( 2 ).padStart( width, '0' );
	const field = ( list, width ) => Array.from( { length: width }, ( x, i ) => ( list.includes( i + 1 ) ? 1 : 0 ) ).join( '' );
	const letters = ( word ) => [ ...word.toUpperCase() ].map( ( c ) => bits( c.charCodeAt( 0 ) - 65, 6 ) ).join( '' );
	const pack = ( text ) => {
		while ( text.length % 8 || text.length % 6 ) {
			text += '0';
		}
		return text.replace( /.{6}/g, ( six ) => ALPHABET[ parseInt( six, 2 ) ] );
	};
	/** Vendors as one bit each or as ranges, whichever is shorter. */
	const vendorBits = ( ids ) => {
		const list = sorted( ids );
		const runs = [];
		list.forEach( ( i ) => {
			const last = runs[ runs.length - 1 ];
			if ( last && last[ 1 ] === i - 1 ) {
				last[ 1 ] = i;
			} else {
				runs.push( [ i, i ] );
			}
		} );
		const max = list.length ? list[ list.length - 1 ] : 0;
		const each = '0' + field( list, max );
		const ranges = '1' + bits( runs.length, 12 ) + runs.map( ( [ a, b ] ) => ( a === b ? '0' + bits( a, 16 ) : '1' + bits( a, 16 ) + bits( b, 16 ) ) ).join( '' );
		return bits( max, 16 ) + ( ranges.length < each.length ? ranges : each );
	};
	/** Core part and disclosed vendors. Created and updated are the same day, in tenths of a second. */
	const encode = ( m ) => {
		const day = bits( Math.floor( m.date / 864e5 ) * 864e3, 36 );
		return pack( bits( 2, 6 ) + day + day + bits( T.cmp, 12 ) + bits( T.release, 12 ) + bits( m.screen, 6 ) + letters( m.lang ) + bits( m.version, 12 ) + bits( m.policy, 6 ) +
			'10' + field( m.special, 12 ) + field( m.purposes, 24 ) + field( m.purposeInterests, 24 ) + '0' + letters( T.country ) +
			vendorBits( m.vendors ) + vendorBits( m.vendorInterests ) + bits( 0, 12 ) ) + '.' + pack( bits( 1, 3 ) + vendorBits( m.disclosed ) );
	};

	/* ---------- __tcfapi ---------- */

	let model = null; // Last choice of this visitor.
	let shown = null; // What the string says while a window is open.
	let ready = false; // There is a string to give.
	const listeners = new Map();
	const waiting = [];
	let last = 0;

	const map = ( list, count ) => Object.fromEntries( Array.from( { length: count }, ( x, i ) => [ i + 1, list.includes( i + 1 ) ] ) );
	const only = ( list ) => Object.fromEntries( list.map( ( i ) => [ i, true ] ) );
	const data = ( status, id ) => {
		const m = shown || model;
		const out = {
			tcString: encode( m ), tcfPolicyVersion: m.policy, cmpId: T.cmp, cmpVersion: T.release, gdprApplies: true,
			eventStatus: status, cmpStatus: 'loaded', isServiceSpecific: true, useNonStandardTexts: false, publisherCC: T.country, purposeOneTreatment: false,
			purpose: { consents: map( m.purposes, PURPOSES ), legitimateInterests: map( m.purposeInterests, PURPOSES ) },
			vendor: { consents: only( m.vendors ), legitimateInterests: only( m.vendorInterests ), disclosedVendors: only( m.disclosed ) },
			specialFeatureOptins: map( m.special, SPECIAL ),
			publisher: { consents: {}, legitimateInterests: {}, customPurpose: { consents: {}, legitimateInterests: {} }, restrictions: {} },
		};
		if ( id ) {
			out.listenerId = id;
		}
		return out;
	};
	let status = '';
	const commands = {
		ping: ( done ) => {
			const m = shown || model;
			const out = { gdprApplies: true, cmpLoaded: true, cmpStatus: 'loaded', displayStatus: shown ? 'visible' : 'hidden', apiVersion: '2.4', cmpVersion: T.release, cmpId: T.cmp };
			done( m ? Object.assign( out, { gvlVersion: m.version, tcfPolicyVersion: m.policy } ) : out, true );
		},
		addEventListener: ( done ) => {
			listeners.set( ++last, done );
			if ( ready ) {
				done( data( status, last ), true );
			}
		},
		removeEventListener: ( done, id ) => done( listeners.delete( id ) ),
		getTCData: ( done ) => ( ready ? done( data( status ), true ) : waiting.push( done ) ),
	};
	const api = ( command, version, done, parameter ) => {
		if ( 'function' !== typeof done ) {
			return;
		}
		if ( ( version && 2 !== version ) || ! Object.prototype.hasOwnProperty.call( commands, command ) ) {
			done( null, false );
			return;
		}
		commands[ command ]( done, parameter );
	};
	/** The script of one advert that fails must not stop the others. */
	const safely = ( run ) => {
		try {
			run();
		} catch ( e ) {
			setTimeout( () => {
				throw e;
			} );
		}
	};
	const emit = ( event ) => {
		status = event;
		ready = true;
		waiting.splice( 0 ).forEach( ( done ) => safely( () => done( data( status ), true ) ) );
		[ ...listeners ].forEach( ( [ id, done ] ) => safely( () => done( data( status, id ), true ) ) );
	};
	const early = W.__tcfapi() || [];
	W.__tcfapi = api;
	early.forEach( ( call ) => safely( () => api( ...call ) ) );

	/* ---------- Choices ---------- */

	const read = () => {
		try {
			const m = JSON.parse( localStorage.getItem( KEY ) );
			return m && [ 'purposes', 'purposeInterests', 'special', 'vendors', 'vendorInterests', 'disclosed', 'run' ].every( ( k ) => Array.isArray( m[ k ] ) ) && m.date && m.version && m.policy && /^[a-z]{2}$/i.test( m.lang ) ? m : null;
		} catch ( e ) {
			return null;
		}
	};

	let UI; // Tools of consent.js.
	const h = ( tag, attrs, ...kids ) => UI.h( tag, attrs, ...kids.flat( Infinity ) );
	let list; // Vendors and purposes, downloaded when a window opens.
	let used; // What those vendors ask for.
	let win, first, back;

	const load = () => list ? Promise.resolve() : fetch( T.list ).then( ( r ) => ( r.ok ? r.json() : Promise.reject() ) ).then( ( l ) => {
		if ( ! l.vendors.length ) {
			throw new Error();
		}
		list = l;
		const all = ( key ) => sorted( l.vendors.flatMap( ( v ) => v[ key ] ) );
		used = { purposes: all( 'purposes' ), interests: all( 'interests' ), specialPurposes: all( 'specialPurposes' ), features: all( 'features' ), special: all( 'specialFeatures' ) };
	} );

	/** A choice for everything: true allows, false refuses and objects. */
	const all = ( yes, interests = yes ) => ( {
		purposes: yes ? used.purposes : [],
		purposeInterests: interests ? used.interests : [],
		special: yes ? used.special : [],
		vendors: yes ? list.vendors.filter( ( v ) => v.purposes.length || v.specialFeatures.length ).map( ( v ) => v.id ) : [],
		vendorInterests: interests ? list.vendors.filter( ( v ) => v.interests.length ).map( ( v ) => v.id ) : [],
	} );
	const complete = ( choice, screen ) => Object.assign( {
		date: Date.now(), screen, set: list.set, version: list.version, policy: list.policy, lang: list.lang,
		disclosed: list.vendors.map( ( v ) => v.id ),
		// Vendors whose code may run here.
		run: list.vendors.filter( ( v ) => choice.vendors.includes( v.id ) && v.purposes.every( ( p ) => choice.purposes.includes( p ) ) ).map( ( v ) => v.id ),
	}, choice );

	const decide = ( choice, action, others, screen, method ) => {
		model = complete( choice, screen );
		try {
			localStorage.setItem( KEY, JSON.stringify( model ) );
		} catch ( e ) {
			// The choice holds for this page, and the next one asks again.
		}
		shut();
		shown = null;
		// First the answer to the vendors: saving can load the page again.
		emit( 'useractioncomplete' );
		const services = Object.assign( {}, others );
		Object.keys( T.links ).forEach( ( slug ) => ( services[ slug ] = model.run.includes( T.links[ slug ] ) ) );
		UI.decide( action, {}, services, method );
	};
	const refuse = ( screen, method ) => decide( all( false ), 'reject_all', {}, screen, method );
	const accept = ( screen ) => decide( all( true ), 'accept_all', {}, screen, 'accept' );

	/* ---------- Windows ---------- */

	const t = ( key, vars = {} ) => T.texts[ key ].replace( /\{\w+\}/g, ( m ) => ( m in vars ? vars[ m ] : m ) );
	/** A text in which one placeholder is an element. */
	const around = ( key, name, node, vars ) => {
		const [ before, after ] = t( key, vars ).split( name );
		return undefined === after ? [ before, ' ', node ] : [ before, node, after ];
	};
	const named = ( group, id ) => list[ group ].find( ( i ) => i.id === id ) || { id, name: String( id ), text: '', examples: [] };

	const shut = () => {
		if ( win ) {
			win.close();
			win.remove();
			win = null;
		}
	};
	const open = ( box ) => {
		shut();
		win = box;
		UI.root().append( UI.still( box ) );
		box.showModal();
		box.focus();
	};
	const button = ( key, main, run ) => h( 'button.lbp-btn.lbp-btn--' + ( main ? 'main' : 'alt' ), { type: 'button', onclick: run, 'data-act': key }, UI.t( key ) );
	const textLink = ( text, run ) => h( 'button.lbp-inline', { type: 'button', onclick: run }, text );

	const drawFirst = ( note ) => {
		first = true;
		const legal = [ 'privacy', 'cookie' ].filter( ( k ) => UI.C.urls[ k ] ).map( ( k ) => UI.link( UI.C.urls[ k ], UI.t( 'link_' + k ) ) );
		return h( 'dialog.lbp-prefs.lbp-surface.lbp-tcf.is-modal', {
			tabindex: '-1', 'aria-labelledby': 't-title', 'aria-describedby': 't-text',
			oncancel: ( e ) => {
				e.preventDefault();
				refuse( 1, 'close' );
			},
		},
		h( 'header', {}, h( 'h2.lbp-title', { id: 't-title' }, t( 'tcf_title' ) ), h( 'button.lbp-x', { type: 'button', 'aria-label': UI.t( 'banner_close' ), title: UI.t( 'banner_close' ), 'data-act': 'close', onclick: () => refuse( 1, 'close' ) }, UI.svg( 'close' ) ) ),
		h( 'div.lbp-prefs__body', {},
			note && h( 'p.lbp-note', {}, UI.t( 'banner_changed' ) ),
			h( 'p.lbp-text', { id: 't-text' }, around( 'tcf_intro', '{vendors}', textLink( t( 'tcf_vendor_link', { '{n}': list.vendors.length } ), () => second( 't-vendors' ) ) ) ),
			h( 'ul.lbp-tcf__list', {}, used.purposes.concat( used.interests.filter( ( p ) => ! used.purposes.includes( p ) ) ).sort( ( a, b ) => a - b ).map( ( p ) => h( 'li', {}, named( 'purposes', p ).name ) ),
				used.special.map( ( p ) => h( 'li', {}, named( 'specialFeatures', p ).name ) ) ),
			used.interests.length > 0 && h( 'p.lbp-text', {}, t( 'tcf_interest_note' ), ' ', textLink( t( 'tcf_object_link' ), () => second( 't-purposes' ) ), '.' ),
			h( 'p.lbp-text', {}, t( 'tcf_scope', { '{link}': UI.t( 'launcher_label' ) } ) ),
			h( 'p.lbp-links', {}, textLink( UI.t( 'banner_customize' ), () => second() ), legal ) ),
		h( 'footer.lbp-tcf__two', {}, button( 'banner_reject', true, () => refuse( 1, 'refuse' ) ), button( 'banner_accept', true, () => accept( 1 ) ) ) );
	};

	const drawSecond = ( now ) => {
		const { C } = UI;
		const inputs = { purposes: {}, purposeInterests: {}, special: {}, vendors: {}, vendorInterests: {} };
		const others = {};
		const control = ( group, id, name, label, on ) => {
			const box = UI.toggle( 't-' + group + id, 'tl-' + group + id + ' ' + name, on );
			inputs[ group ][ id ] = box.firstChild;
			return h( 'div.lbp-row.lbp-tcf__choice', {}, h( 'span', { id: 'tl-' + group + id }, label ), box );
		};
		const more = ( title, body, note ) => h( 'details', {}, h( 'summary', {}, UI.svg( 'chevron' ), title, note && h( 'span.lbp-small', {}, ' ' + note ) ), h( 'div.lbp-tcf__in', {}, body ) );
		const count = ( key, id ) => t( 'tcf_used_by', { '{n}': list.vendors.filter( ( v ) => v[ key ].includes( id ) || ( 'purposes' === key && v.interests.includes( id ) ) ).length } );
		const about = ( i ) => [
			h( 'p.lbp-small', {}, i.text ),
			i.examples.length > 0 && [ h( 'p.lbp-small', {}, h( 'strong', {}, t( 'tcf_examples' ) ) ), h( 'ul.lbp-tcf__list.lbp-small', {}, i.examples.map( ( e ) => h( 'li', {}, e ) ) ) ],
		];
		const part = ( id, title, ...body ) => h( 'section.lbp-cat', { id }, h( 'h3', { tabindex: '-1' }, title ), body );
		const plain = ( group, key, ids ) => ids.map( ( id ) => {
			const i = named( group, id );
			return more( i.name, about( i ), count( key, id ) );
		} );

		const purposes = sorted( used.purposes.concat( used.interests ) ).map( ( id ) => {
			const i = named( 'purposes', id );
			const name = 'tn-p' + id;
			return h( 'div.lbp-service', {},
				h( 'strong', { id: name }, i.name ), h( 'span.lbp-small', {}, ' ' + count( 'purposes', id ) ),
				used.purposes.includes( id ) && control( 'purposes', id, name, t( 'tcf_consent' ), now.purposes.includes( id ) ),
				used.interests.includes( id ) && control( 'purposeInterests', id, name, t( 'tcf_interest' ), now.purposeInterests.includes( id ) ),
				more( t( 'tcf_more' ), about( i ) ) );
		} );
		const special = used.special.map( ( id ) => {
			const i = named( 'specialFeatures', id );
			const name = 'tn-s' + id;
			return h( 'div.lbp-service', {}, h( 'strong', { id: name }, i.name ), h( 'span.lbp-small', {}, ' ' + count( 'specialFeatures', id ) ), control( 'special', id, name, t( 'tcf_consent' ), now.special.includes( id ) ), about( i ) );
		} );
		const days = ( v, group, id ) => {
			const n = group && id in v.kept[ group ] ? v.kept[ group ][ id ] : v.kept.days;
			return null === n ? '' : ' (' + t( 'tcf_days', { '{days}': n } ) + ')';
		};
		const vendor = ( v ) => {
			const name = 'tn-v' + v.id;
			const names = ( title, group, ids, kept ) => ids.length > 0 && [ h( 'dt', {}, title ), h( 'dd', {}, ids.map( ( id ) => named( group, id ).name + ( kept ? days( v, kept, id ) : '' ) ).join( '; ' ) ) ];
			const links = [ [ v.privacy, UI.t( 'link_privacy' ) ], [ v.claim, t( 'tcf_claim' ) ], [ v.details, t( 'tcf_storage_link' ) ] ].filter( ( l ) => /^https?:/i.test( l[ 0 ] ) );
			return h( 'div.lbp-service', {},
				h( 'strong', { id: name }, v.name ),
				v.purposes.length + v.specialFeatures.length > 0 && control( 'vendors', v.id, name, t( 'tcf_consent' ), now.vendors.includes( v.id ) ),
				v.interests.length > 0 && control( 'vendorInterests', v.id, name, t( 'tcf_interest' ), now.vendorInterests.includes( v.id ) ),
				h( 'p.lbp-links.lbp-small', {}, links.map( ( l ) => UI.link( l[ 0 ], l[ 1 ] ) ) ),
				more( t( 'tcf_more' ), h( 'dl.lbp-tcf__facts.lbp-small', {},
					names( t( 'tcf_purposes' ) + ', ' + t( 'tcf_consent' ).toLowerCase(), 'purposes', v.purposes, 'purposes' ),
					names( t( 'tcf_purposes' ) + ', ' + t( 'tcf_interest' ).toLowerCase(), 'purposes', v.interests, 'purposes' ),
					names( t( 'tcf_special_purposes' ), 'specialPurposes', v.specialPurposes, 'specialPurposes' ),
					names( t( 'tcf_features' ), 'features', v.features ),
					names( t( 'tcf_special_features' ), 'specialFeatures', v.specialFeatures ),
					names( t( 'tcf_data' ), 'dataCategories', v.data ),
					null !== v.kept.days && [ h( 'dt', {}, t( 'tcf_retention' ) ), h( 'dd', {}, t( 'tcf_days', { '{days}': v.kept.days } ) ) ],
					( v.cookies || v.storage ) && [ h( 'dt', {}, 'Cookie' ), h( 'dd', {}, [
						v.cookies && t( 'tcf_cookies', { '{days}': Math.max( 0, Math.ceil( v.seconds / 86400 ) ) } ),
						v.cookies && v.renews && t( 'tcf_renews' ),
						v.storage && t( 'tcf_storage' ),
					].filter( Boolean ).join( ' ' ) ) ] ) ) );
		};
		const rest = C.services.filter( ( s ) => 'necessary' !== s.category && ! ( s.slug in T.links ) );
		const save = () => {
			const on = ( group ) => Object.keys( inputs[ group ] ).filter( ( id ) => inputs[ group ][ id ].checked ).map( Number );
			const more_ = {};
			rest.forEach( ( s ) => ( more_[ s.slug ] = others[ s.slug ].checked ) );
			decide( { purposes: on( 'purposes' ), purposeInterests: on( 'purposeInterests' ), special: on( 'special' ), vendors: on( 'vendors' ), vendorInterests: on( 'vendorInterests' ) }, 'custom', more_, 2, 'preferences' );
		};
		return h( 'dialog.lbp-prefs.lbp-surface.lbp-tcf.is-modal', {
			tabindex: '-1', 'aria-labelledby': 't-title',
			oncancel: ( e ) => {
				e.preventDefault();
				leave();
			},
		},
		h( 'header', {}, h( 'h2.lbp-title', { id: 't-title' }, t( 'tcf_details' ) ),
			first ? h( 'button.lbp-textlink', { type: 'button', 'data-act': 'back', onclick: leave }, t( 'tcf_back' ) ) : h( 'button.lbp-x', { type: 'button', 'aria-label': UI.t( 'prefs_close' ), title: UI.t( 'prefs_close' ), 'data-act': 'close', onclick: leave }, UI.svg( 'close' ) ) ),
		h( 'div.lbp-prefs__body', {},
			part( 't-purposes', t( 'tcf_purposes' ), purposes ),
			special.length > 0 && part( 't-special', t( 'tcf_special_features' ), special ),
			used.specialPurposes.length > 0 && part( 't-fixed', t( 'tcf_special_purposes' ), plain( 'specialPurposes', 'specialPurposes', used.specialPurposes ) ),
			used.features.length > 0 && part( 't-features', t( 'tcf_features' ), h( 'p.lbp-small', {}, list.about_features ), plain( 'features', 'features', used.features ) ),
			part( 't-vendors', t( 'tcf_vendors' ) + ' (' + list.vendors.length + ')', list.vendors.map( vendor ) ),
			rest.length > 0 && part( 't-others', t( 'tcf_others' ), h( 'p.lbp-small', {}, t( 'tcf_others_note' ) ), rest.map( ( s ) => {
				const box = UI.toggle( 't-o-' + s.slug, 'tn-o-' + s.slug, UI.allowed( s.slug ) );
				others[ s.slug ] = box.firstChild;
				return h( 'div.lbp-service', {},
					h( 'div.lbp-row', {}, h( 'strong', { id: 'tn-o-' + s.slug }, s.name ), box ),
					s.purpose && h( 'p.lbp-small', {}, s.purpose ), s.url && h( 'p.lbp-small', {}, UI.link( s.url, UI.t( 'link_privacy' ) ) ) );
			} ) ),
			h( 'p.lbp-small.lbp-last', {}, t( 'tcf_kept', { '{days}': C.days } ) ) ),
		h( 'footer', {}, button( 'banner_reject', false, () => refuse( 2, 'refuse' ) ), button( 'banner_accept', false, () => accept( 2 ) ), button( 'prefs_save', true, save ) ) );
	};

	const second = ( at ) => {
		open( drawSecond( model || all( false, true ) ) );
		const part = at && win.querySelector( '#' + at );
		if ( part ) {
			part.scrollIntoView();
			part.firstChild.focus( { preventScroll: true } );
		}
	};
	/** Closing the second window without saving changes nothing. */
	const leave = () => {
		if ( first ) {
			open( drawFirst( UI.changed() ) );
			return;
		}
		shut();
		shown = null;
		if ( model ) {
			emit( 'useractioncomplete' );
		}
		if ( back && back.isConnected ) {
			back.focus( { preventScroll: true } );
		}
	};

	const layer = W.liberondaPrivacyLayer = {
		/** consent.js has read its cookie. The answer says whether to ask again. */
		start: ( tools, stored ) => {
			UI = tools;
			UI.root().append( h( 'link', { rel: 'stylesheet', href: T.css } ) );
			model = stored ? read() : null;
			// Accept and refuse of an older question say nothing about the new one.
			return !! stored && ( ! model || model.set !== T.set || ! ( Date.now() - model.date < UI.C.days * 864e5 ) );
		},
		/** No window is going to open: the string of last time is good. */
		settled: () => {
			if ( model && ! win ) {
				emit( 'tcloaded' );
			}
		},
		open: ( details, from, otherwise ) => {
			if ( win ) {
				return;
			}
			back = from || D.activeElement;
			load().then( () => {
				if ( win ) {
					return;
				}
				// While somebody is choosing: legitimate interest shown, consent only if given before.
				shown = complete( model || all( false, true ), details ? 2 : 1 );
				first = ! details;
				if ( details ) {
					second();
				} else {
					open( drawFirst( UI.changed() ) );
				}
				emit( 'cmpuishown' );
			}, () => {
				// Without the list nobody can be asked about vendors: they stay refused.
				layer.failed = true;
				otherwise();
			} );
		},
		denies: ( slug ) => slug in T.links && ! ( model && model.run.includes( T.links[ slug ] ) ),
		refuse: () => load().then( () => refuse( 2, 'api' ) ),
		encode,
	};
}( window, document ) );
