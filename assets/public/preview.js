/**
 * Live preview for the design editor. Receives unsaved settings from the admin
 * page and lets consent.js draw them; nothing is stored or sent.
 *
 * In:  { type: 'liberonda_privacy:design', design?, texts?, view? }
 *      view: banner | preferences | launcher | embed | checkbox
 * Out: { type: 'liberonda_privacy:ready' }
 */
( function () {
	'use strict';

	const D = document;
	const P = window.liberondaPrivacyPreview;
	const C = window.liberondaPrivacyConfig;
	if ( ! P || ! C || ! window.liberondaPrivacy || ! window.liberondaPrivacy.draw ) {
		return;
	}

	const isMap = ( v ) => v && 'object' === typeof v && ! Array.isArray( v );
	const merge = ( base, over ) => {
		const out = Object.assign( {}, base );
		Object.keys( over || {} ).forEach( ( k ) => ( out[ k ] = isMap( out[ k ] ) && isMap( over[ k ] ) ? merge( out[ k ], over[ k ] ) : over[ k ] ) );
		return out;
	};

	/** Same result as Liberonda_Privacy_Design::css(), from the same table. */
	const css = ( d ) => {
		const palette = ( colors, scheme ) => '--lbp-scheme:' + scheme + ';' + Object.keys( P.defaults.colors )
			.map( ( k ) => '--lbp-' + k.replace( /_/g, '-' ) + ':' + colors[ k ] + ';' ).join( '' );
		let rest = '';
		Object.keys( P.tokens ).forEach( ( name ) => {
			const [ path, rule ] = P.tokens[ name ];
			const [ group, key ] = path.split( '.' );
			let v = d[ group ][ key ];
			if ( isMap( rule ) ) {
				v = rule[ v ] || '';
				v = '@type.custom' === v ? String( d.type.custom ).replace( /[^\p{L}\p{N} ,"'\-_]/gu, '' ).trim() : v;
			} else if ( 'px?' === rule ) {
				v = Number( v ) ? v + 'px' : '';
			} else {
				v += rule;
			}
			if ( v ) {
				rest += '--lbp-' + name + ':' + v + ';';
			}
		} );
		const dark = palette( d.colors_dark, 'dark' );
		return ':root{' + ( 'dark' === d.scheme ? dark : palette( d.colors, 'light' ) ) + rest + '}' +
			( 'auto' === d.scheme ? '@media (prefers-color-scheme:dark){:root{' + dark + '}}' : '' );
	};

	const tokens = D.createElement( 'style' );
	const custom = D.createElement( 'style' );
	const stage = D.createElement( 'div' );
	stage.style.cssText = 'position:fixed;inset:0;z-index:99999;display:none;place-items:center;overflow:auto;padding:24px;box-sizing:border-box';

	const scene = ( view, design ) => {
		const inner = D.createElement( 'div' );
		inner.style.cssText = 'width:min(560px,100%)';
		if ( 'embed' === view ) {
			const s = C.services.find( ( i ) => 'functional' === i.category ) || C.services.find( ( i ) => 'necessary' !== i.category );
			const box = D.createElement( 'div' );
			box.className = 'lbp-embed';
			box.setAttribute( 'data-lbp-category', s ? s.category : 'marketing' );
			if ( s ) {
				box.setAttribute( 'data-lbp-service', s.slug );
			}
			const size = D.createElement( 'div' );
			size.style.aspectRatio = '16/9';
			box.append( size );
			inner.append( box );
		} else {
			// Markup rendered by the server for this page.
			inner.innerHTML = P.form;
			const c = design.checkbox;
			inner.querySelectorAll( '.lbp-consents' ).forEach( ( e ) => ( e.className = 'lbp-consents lbp-consents--' + c.style + ' lbp-consents--box-' + c.box ) );
		}
		stage.replaceChildren( inner );
	};

	const state = { design: P.saved, texts: C.texts, view: 'banner' };
	const render = ( msg ) => {
		if ( msg.design ) {
			state.design = merge( P.defaults, msg.design );
		}
		if ( msg.texts ) {
			state.texts = Object.assign( {}, state.texts, msg.texts );
		}
		state.view = msg.view || state.view;
		const d = state.design;
		tokens.textContent = css( d );
		custom.textContent = String( d.custom_css || '' );
		const staged = [ 'embed', 'checkbox' ].includes( state.view );
		stage.style.display = staged ? 'grid' : 'none';
		stage.style.background = getComputedStyle( D.body ).backgroundColor.replace( /^rgba\(0, 0, 0, 0\)$/, '#fff' );
		if ( staged ) {
			scene( state.view, d );
		} else {
			stage.replaceChildren();
		}
		window.liberondaPrivacy.draw( { texts: state.texts, design: d, customCss: custom.textContent }, state.view );
	};

	const start = () => {
		D.head.append( tokens, custom );
		D.body.append( stage );
		render( {} );
		if ( window.parent !== window ) {
			window.parent.postMessage( { type: 'liberonda_privacy:ready' }, location.origin );
		}
	};

	window.addEventListener( 'message', ( e ) => {
		if ( e.origin === location.origin && e.data && 'liberonda_privacy:design' === e.data.type ) {
			render( e.data );
		}
	} );
	// The preview shows one page; following a link would leave it.
	[ 'click', 'submit' ].forEach( ( n ) => D.addEventListener( n, ( e ) => {
		const el = e.composedPath()[ 0 ];
		if ( 'submit' === n || ( el.closest && el.closest( 'a' ) ) ) {
			e.preventDefault();
		}
	}, true ) );

	if ( D.body ) {
		start();
	} else {
		D.addEventListener( 'DOMContentLoaded', start );
	}
}() );
