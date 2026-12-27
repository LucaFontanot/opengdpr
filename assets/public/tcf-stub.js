/**
 * Stub of the interface of IAB Europe, printed in the page after the gate: it
 * keeps the questions of adverts until tcf.js answers them.
 */
( function ( w, d ) {
	'use strict';

	var LOCATOR = '__tcfapiLocator';
	var queue = [];
	var frame = w;
	for ( ;; ) {
		try {
			if ( frame.frames[ LOCATOR ] ) {
				return;
			}
		} catch ( e ) {
			// A frame of another site.
		}
		if ( frame === w.top ) {
			break;
		}
		frame = frame.parent;
	}
	( function locate() {
		if ( w.frames[ LOCATOR ] ) {
			return;
		}
		if ( ! d.body ) {
			setTimeout( locate, 5 );
			return;
		}
		var f = d.createElement( 'iframe' );
		f.style.cssText = 'display:none';
		f.name = LOCATOR;
		f.title = '';
		d.body.appendChild( f );
	}() );
	w.__tcfapi = function ( command, version, callback, parameter ) {
		if ( ! arguments.length ) {
			return queue;
		}
		if ( 'ping' !== command ) {
			queue.push( [ command, version, callback, parameter ] );
		} else if ( 'function' === typeof callback ) {
			callback( { gdprApplies: true, cmpLoaded: false, cmpStatus: 'stub', apiVersion: '2.4' }, true );
		}
	};
	w.addEventListener( 'message', function ( e ) {
		var plain = 'string' === typeof e.data;
		var call;
		try {
			call = ( plain ? JSON.parse( e.data ) : e.data ).__tcfapiCall;
		} catch ( x ) {
			return;
		}
		if ( ! call || ! e.source ) {
			return;
		}
		w.__tcfapi( call.command, call.version, function ( value, success ) {
			var back = { __tcfapiReturn: { returnValue: value, success: success, callId: call.callId } };
			e.source.postMessage( plain ? JSON.stringify( back ) : back, '*' );
		}, call.parameter );
	} );
}( window, document ) );
