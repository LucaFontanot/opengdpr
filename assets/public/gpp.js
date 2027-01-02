/**
 * Global Privacy Platform, for visitors from the United States: tells the
 * adverts of the page whether this person opted out of sale and sharing.
 *
 * Printed in the page after the gate, only when the owner switched it on. The
 * state comes from an answer that is never cached; until it arrives the signal
 * is "not ready". Without a known state no section applies.
 *
 * Format: IAB Tech Lab, GPP 1.0 and API 1.1. No CMP is registered for these
 * sections, so the number of the CMP is 1. Maryland, Indiana, Kentucky and
 * Rhode Island have a newer layout and are left out for now.
 */
( function ( w, d ) {
	'use strict';

	if ( w.__gpp ) {
		return;
	}
	var C = w.liberondaPrivacyGppConfig;
	var OPT = w.liberondaPrivacyOptout;
	var SHARING = 'SharingNotice';
	var PROCESSING = 'ProcessingNotice';
	// Section, first notice, notice on sensitive data, kinds of sensitive data, kinds of consent for children, "additional processing", part for Global Privacy Control.
	var STATES = {
		CA: [ 8 ],
		VA: [ 9, SHARING, '', 8, 1, 0, 0 ],
		CO: [ 10, SHARING, '', 7, 1, 0, 1 ],
		UT: [ 11, SHARING, 'SensitiveDataProcessingOptOutNotice', 8, 1, 0, 0 ],
		CT: [ 12, SHARING, '', 8, 3, 0, 1 ],
		FL: [ 13, PROCESSING, '', 8, 3, 1, 0 ],
		MT: [ 14, SHARING, '', 8, 3, 1, 1 ],
		OR: [ 15, PROCESSING, '', 11, 3, 1, 1 ],
		TX: [ 16, PROCESSING, '', 8, 1, 1, 1 ],
		DE: [ 17, PROCESSING, '', 9, 5, 1, 1 ],
		IA: [ 18, PROCESSING, 'SensitiveDataOptOutNotice', 8, 1, 0, 1 ],
		NE: [ 19, PROCESSING, '', 8, 1, 1, 1 ],
		NH: [ 20, PROCESSING, '', 8, 3, 1, 1 ],
		NJ: [ 21, PROCESSING, '', 10, 5, 1, 1 ],
		TN: [ 22, PROCESSING, '', 8, 1, 1, 1 ],
		MN: [ 23, PROCESSING, '', 8, 1, 1, 1 ],
	};
	var APIS = Object.keys( STATES ).map( function ( s ) {
		return STATES[ s ][ 0 ] + ':us' + s.toLowerCase();
	} );
	var ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';

	/* The string */

	function bits( value, width ) {
		return value.toString( 2 ).padStart( width, '0' );
	}
	function pack( text, unit ) {
		[ unit, 6 ].forEach( function ( size ) {
			while ( text.length % size ) {
				text += '0';
			}
		} );
		return text.replace( /.{6}/g, function ( six ) {
			return ALPHABET[ parseInt( six, 2 ) ];
		} );
	}
	/** Fibonacci code of a number: the sum of non-consecutive Fibonacci numbers, smallest first, then a 1. */
	function fibonacci( value ) {
		var list = [ 1, 2 ];
		var out = '1';
		while ( list[ list.length - 1 ] <= value ) {
			list.push( list[ list.length - 1 ] + list[ list.length - 2 ] );
		}
		list.pop();
		for ( var i = list.length - 1; i >= 0; i-- ) {
			var in_it = list[ i ] <= value;
			value -= in_it ? list[ i ] : 0;
			out = ( in_it ? '1' : '0' ) + out;
		}
		return out;
	}
	function zeros( count ) {
		return count > 1 ? Array( count ).fill( 0 ) : 0;
	}

	/** The parts of the section of a state, as objects with the names of the specification. */
	function section( state, out, gpc ) {
		var s = STATES[ state ];
		var v = out ? 1 : 2;
		var core = { Version: 1 };
		var many = 8 === s[ 0 ];
		if ( many ) {
			core.SaleOptOutNotice = 1;
			core.SharingOptOutNotice = 1;
			core.SensitiveDataLimitUseNotice = 0;
			core.SaleOptOut = v;
			core.SharingOptOut = v;
			core.SensitiveDataProcessing = zeros( 9 );
			core.KnownChildSensitiveDataConsents = zeros( 2 );
			core.PersonalDataConsents = 0;
		} else {
			core[ s[ 1 ] ] = 1;
			core.SaleOptOutNotice = 1;
			core.TargetedAdvertisingOptOutNotice = 1;
			if ( s[ 2 ] ) {
				core[ s[ 2 ] ] = 0;
			}
			core.SaleOptOut = v;
			core.TargetedAdvertisingOptOut = v;
			core.SensitiveDataProcessing = zeros( s[ 3 ] );
			core.KnownChildSensitiveDataConsents = zeros( s[ 4 ] );
			if ( s[ 5 ] ) {
				core.AdditionalDataProcessingConsent = 0;
			}
		}
		// Fixed values since the fifth version of the agreement between advertisers.
		core.MspaCoveredTransaction = 2;
		core.MspaOptOutOptionMode = 0;
		core.MspaServiceProviderMode = 0;
		return many || s[ 6 ] ? [ core, { SubsectionType: 1, Gpc: gpc } ] : [ core ];
	}
	function write( parts ) {
		var core = Object.keys( parts[ 0 ] ).map( function ( k ) {
			return 'Version' === k ? bits( 1, 6 ) : [].concat( parts[ 0 ][ k ] ).map( function ( n ) {
				return bits( n, 2 );
			} ).join( '' );
		} ).join( '' );
		return pack( core, 8 ) + ( parts[ 1 ] ? '.' + pack( '01' + ( parts[ 1 ].Gpc ? 1 : 0 ), 8 ) : '' );
	}

	/* What is true now */

	var state = '';
	var ready = false;
	var parsed = {};
	var text = '';
	var listeners = {};
	var last = 0;

	function encode() {
		var id = state ? STATES[ state ][ 0 ] : 0;
		var head = bits( 3, 6 ) + bits( 1, 6 );
		parsed = {};
		if ( ! id ) {
			text = pack( head + bits( 0, 12 ), 6 );
			return;
		}
		var name = 'us' + state.toLowerCase();
		parsed[ name ] = section( state, OPT.opted(), true === navigator.globalPrivacyControl );
		text = pack( head + bits( 1, 12 ) + '0' + fibonacci( id ), 6 ) + '~' + write( parsed[ name ] );
	}
	function ping() {
		return {
			gppVersion: '1.1',
			cmpStatus: 'loaded',
			cmpDisplayStatus: 'hidden',
			signalStatus: ready ? 'ready' : 'not ready',
			supportedAPIs: APIS,
			cmpId: 1,
			sectionList: state ? [ STATES[ state ][ 0 ] ] : [],
			applicableSections: state ? [ STATES[ state ][ 0 ] ] : ready ? [ -1 ] : [],
			gppString: text,
			parsedSections: JSON.parse( JSON.stringify( parsed ) ),
		};
	}
	function event( name, data, id ) {
		return { eventName: name, listenerId: id, data: data, pingData: ping() };
	}
	function tell( name, data ) {
		Object.keys( listeners ).forEach( function ( id ) {
			try {
				listeners[ id ]( event( name, data, Number( id ) ), true );
			} catch ( e ) {
				setTimeout( function () {
					throw e;
				} );
			}
		} );
	}

	w.__gpp = function ( command, callback, parameter ) {
		if ( 'function' !== typeof callback ) {
			return;
		}
		if ( 'ping' === command ) {
			callback( ping(), true );
		} else if ( 'addEventListener' === command ) {
			listeners[ ++last ] = callback;
			callback( event( 'listenerRegistered', true, last ), true );
		} else if ( 'removeEventListener' === command ) {
			var known = Object.prototype.hasOwnProperty.call( listeners, parameter );
			delete listeners[ parameter ];
			callback( known, true );
		} else if ( 'hasSection' === command ) {
			callback( Object.prototype.hasOwnProperty.call( parsed, parameter ), true );
		} else if ( 'getSection' === command ) {
			callback( Object.prototype.hasOwnProperty.call( parsed, parameter ) ? ping().parsedSections[ parameter ] : null, true );
		} else if ( 'getField' === command ) {
			var path = String( parameter ).split( '.' );
			var part = ( Object.prototype.hasOwnProperty.call( parsed, path[ 0 ] ) ? parsed[ path[ 0 ] ] : [] ).find( function ( p ) {
				return Object.prototype.hasOwnProperty.call( p, path[ 1 ] );
			} );
			callback( part ? part[ path[ 1 ] ] : null, true );
		} else {
			callback( null, false );
		}
	};

	/** Adverts in a frame ask through this frame and a message. */
	function locate() {
		if ( w.frames.__gppLocator ) {
			return;
		}
		if ( ! d.body ) {
			setTimeout( locate, 10 );
			return;
		}
		var frame = d.createElement( 'iframe' );
		frame.style.cssText = 'display:none';
		frame.name = '__gppLocator';
		frame.title = '';
		d.body.appendChild( frame );
	}
	locate();
	w.addEventListener( 'message', function ( e ) {
		var plain = 'string' === typeof e.data;
		var call;
		try {
			call = ( plain ? JSON.parse( e.data ) : e.data ).__gppCall;
		} catch ( x ) {
			return;
		}
		if ( ! call || ! e.source ) {
			return;
		}
		w.__gpp( call.command, function ( value, success ) {
			var back = { __gppReturn: { returnValue: value, success: success, callId: call.callId } };
			e.source.postMessage( plain ? JSON.stringify( back ) : back, '*' );
		}, call.parameter, call.version );
	} );

	/* Where the visitor is */

	function finish( region ) {
		var code = 0 === String( region ).indexOf( 'US-' ) ? region.slice( 3 ) : '';
		state = Object.prototype.hasOwnProperty.call( STATES, code ) ? code : '';
		encode();
		ready = true;
		if ( state ) {
			tell( 'sectionChange', 'us' + state.toLowerCase() );
		}
		tell( 'signalStatus', 'ready' );
	}
	encode();
	C.where( finish );
	OPT.on( function () {
		if ( ready ) {
			ready = false;
			tell( 'signalStatus', 'not ready' );
			finish( state ? 'US-' + state : '' );
		}
	} );
}( window, document ) );
