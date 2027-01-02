/**
 * Two parts, each only where the page asks for it: the window to opt out of the
 * sale and sharing of personal information, and the purchase told to the
 * services the visitor allows.
 */
( function ( W, D ) {
	'use strict';

	const A = W.liberondaPrivacyAdvertising;
	const GATE = W.liberondaPrivacyGate;
	if ( ! A || ! GATE ) {
		return;
	}

	/* ---------- Opt-out ---------- */

	const optOut = ( C ) => {
		const O = W.liberondaPrivacyOptout;
		const LINKS = 'a[href$="#lbp-optout"],.lbp-optout';
		const T = C.texts;
		let box;

		const make = ( tag, attrs, ...kids ) => {
			const e = D.createElement( tag );
			Object.keys( attrs ).forEach( ( k ) => ( 'function' === typeof attrs[ k ] ? e.addEventListener( k, attrs[ k ] ) : e.setAttribute( k, attrs[ k ] ) ) );
			e.append( ...kids );
			return e;
		};
		/**
		 * The page writes the cookie, the server writes it again: some browsers keep those of scripts for a week.
		 * Only an opt-out is sent. A slow answer to anything else could undo the opt-out that came after it.
		 */
		const tell = () => ( '1' !== O.state() ? Promise.resolve() : fetch( C.endpoint, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'text/plain' }, body: JSON.stringify( { state: '1' } ) } ).catch( () => {} ).then( () => {
			// The person has changed idea while the answer was on its way.
			if ( '1' !== O.state() ) {
				O.mark( O.state() );
			}
		} ) );
		const mark = ( state ) => {
			O.mark( state );
			return tell();
		};
		/** The providers read the limit when their code starts. */
		const again = ( sent ) => Promise.race( [ sent, new Promise( ( r ) => setTimeout( r, 1500 ) ) ] ).then( () => location.reload() );
		const limited = () => C.limited.some( ( s ) => GATE.allowed( s ) );
		/** Advertising services of this page that an opt-out stops. */
		const others = () => ( W.liberondaPrivacyConfig ? W.liberondaPrivacyConfig.services : [] ).filter( ( s ) => 'marketing' === s.category && ! C.limited.includes( s.slug ) );

		/** For the site: O.set( true ) opts out at once, O.set( false ) asks the person to confirm. */
		O.set = ( out ) => {
			if ( ! out ) {
				if ( O.opted() ) {
					O.open( true );
				}
				return;
			}
			if ( O.opted() ) {
				return;
			}
			const no = {};
			const run = others().some( ( s ) => W.liberondaPrivacy.allowed( s.slug ) );
			others().forEach( ( s ) => ( no[ s.slug ] = false ) );
			const sent = mark( '1' );
			if ( W.liberondaPrivacy && W.liberondaPrivacy.get() ) {
				if ( W.liberondaPrivacyLayer ) {
					W.liberondaPrivacyLayer.refuse();
				} else {
					// Refusing something that runs loads the page again by itself.
					W.liberondaPrivacy.set( C.limited.length ? {} : { marketing: false }, 'custom', no );
				}
			}
			if ( ! run && limited() ) {
				again( sent );
			}
			say();
		};
		/** Second step of a yes after an opt-out. Only now what was asked for is allowed. */
		const allow = () => {
			const yes = {};
			const run = limited();
			O.wanted.splice( 0 ).forEach( ( s ) => ( yes[ s ] = true ) );
			const sent = mark( O.gpc ? '0' : '' );
			if ( Object.keys( yes ).length ) {
				W.liberondaPrivacy.set( {}, 'custom', yes );
			}
			say();
			if ( run ) {
				again( sent );
			}
		};

		const words = () => ( O.opted() ? ( O.gpc ? T.gpc : T.is_out ) : T.is_in );
		/** Beside every link the state is always visible, also when there is nothing to ask. */
		const say = () => D.querySelectorAll( LINKS ).forEach( ( a ) => {
			let note = a.nextElementSibling;
			note = note && note.matches( '.lbp-optout-state' ) ? note : null;
			if ( ! O.opted() ) {
				if ( note ) {
					note.remove();
				}
				return;
			}
			if ( ! note ) {
				note = make( 'span', { class: 'lbp-optout-state', style: 'display:block;font-size:.9em' } );
				a.after( note );
			}
			note.textContent = words();
		} );

		const button = ( text, main, click ) => make( 'button', { type: 'button', class: 'lbp-btn lbp-btn--' + ( main ? 'main' : 'alt' ), click }, text );
		const fill = ( title, body, foot ) => box.replaceChildren(
			make( 'header', {}, make( 'h2', { id: 'o-title', class: 'lbp-title' }, title ) ),
			make( 'div', { class: 'lbp-prefs__body' }, ...body ),
			make( 'footer', {}, ...foot )
		);
		const draw = () => {
			const input = make( 'input', { type: 'checkbox', role: 'switch', id: 'o-switch', 'aria-describedby': 'o-state', change: () => {
				if ( input.checked ) {
					O.set( true );
					draw();
					box.querySelector( 'input' ).focus();
				} else {
					confirm();
				}
			} } );
			input.checked = O.opted();
			fill( T.title, [
				make( 'p', { class: 'lbp-text' }, T.text ),
				make( 'div', { class: 'lbp-row o-row' }, make( 'label', { for: 'o-switch' }, T.switch ), make( 'span', { class: 'lbp-toggle lbp-toggle--switch' }, input, make( 'i', { 'aria-hidden': 'true' } ) ) ),
				make( 'p', { id: 'o-state', class: 'lbp-note', role: 'status' }, words() ),
			], [ button( T.close, false, () => box.close() ) ] );
		};
		const confirm = () => {
			fill( T.sure, [ make( 'p', { class: 'lbp-text' }, T.sure_text ) ], [
				button( T.keep, true, () => box.close() ),
				button( T.confirm, true, () => {
					allow();
					draw();
				} ),
			] );
			box.focus();
		};
		O.open = ( sure ) => {
			if ( box ) {
				return;
			}
			const from = D.activeElement;
			const host = D.createElement( 'lbp-optout' );
			const root = host.attachShadow( { mode: 'open' } );
			box = make( 'dialog', { class: 'lbp-prefs lbp-surface is-modal', tabindex: '-1', 'aria-labelledby': 'o-title', close: () => {
				// Closing is not a yes.
				O.wanted.length = 0;
				box = null;
				host.remove();
				if ( from && from.isConnected ) {
					from.focus( { preventScroll: true } );
				}
			}, click: ( e ) => e.target === box && box.close() } );
			const own = make( 'style', {}, ( W.liberondaPrivacyConfig.customCss || '' ) + '.o-row{margin:18px 0 12px;font-weight:600}.lbp-prefs>footer{grid-template-columns:repeat(auto-fit,minmax(150px,1fr))}' );
			own.nonce = GATE.nonce;
			root.append( make( 'link', { rel: 'stylesheet', href: W.liberondaPrivacyConfig.css } ), own, box );
			D.body.append( host );
			if ( sure ) {
				confirm();
			} else {
				draw();
			}
			box.showModal();
			box.focus();
		};

		D.addEventListener( 'click', ( e ) => {
			const a = e.target.closest && e.target.closest( LINKS );
			if ( a ) {
				e.preventDefault();
				O.open();
			}
		} );
		// Somebody who opted out has just accepted these services in the cookie window: that was the first step.
		D.addEventListener( 'liberonda_privacy:consent', () => O.wanted.length && setTimeout( () => O.open( true ) ) );
		tell();
		const start = () => {
			say();
			if ( '#lbp-optout' === location.hash ) {
				O.open();
			}
		};
		if ( 'loading' === D.readyState ) {
			D.addEventListener( 'DOMContentLoaded', start );
		} else {
			start();
		}
	};

	/* ---------- Purchase ---------- */

	const purchase = ( P ) => {
		const o = P.order;
		const KEY = 'liberonda_privacy_sent';
		const items = ( id, more ) => o.items.map( ( i ) => Object.assign( { [ id ]: i.id, quantity: i.quantity, price: i.price }, more && i.name ? { [ more ]: i.name } : {} ) );
		const pieces = o.items.reduce( ( n, i ) => n + i.quantity, 0 );
		const limited = () => ( W.liberondaPrivacyOptout && W.liberondaPrivacyOptout.opted() ? { restricted_data_processing: true } : {} );
		const matomo = ( f ) => {
			o.items.forEach( ( i ) => f.push( [ 'addEcommerceItem', i.id, i.name || i.id, '', i.price, i.quantity ] ) );
			f.push( [ 'trackEcommerceOrder', o.number, o.total, o.value, o.tax, o.shipping, false ] );
		};
		/** The function of each provider and the call it documents for a purchase. */
		const CALLS = {
			'google-analytics': [ 'gtag', ( f, s ) => f( 'event', 'purchase', { send_to: s.id, transaction_id: o.number, value: o.value, tax: o.tax, shipping: o.shipping, currency: o.currency, items: items( 'item_id', 'item_name' ) } ) ],
			'google-ads': [ 'gtag', ( f, s ) => f( 'event', 'conversion', Object.assign( { send_to: s.id + '/' + s.name, value: o.value, currency: o.currency, transaction_id: o.number }, limited() ) ) ],
			'meta-pixel': [ 'fbq', ( f ) => f( 'track', 'Purchase', { value: o.value, currency: o.currency, content_ids: o.items.map( ( i ) => i.id ), content_type: 'product', num_items: pieces }, { eventID: o.event } ) ],
			'microsoft-ads': [ 'uetq', ( f ) => f.push( 'event', 'purchase', { transaction_id: o.number, revenue_value: o.value, currency: o.currency } ) ],
			'tiktok-pixel': [ 'ttq', ( f ) => f.track( 'Purchase', { contents: items( 'content_id', 'content_name' ), content_type: 'product', value: o.value, currency: o.currency }, { event_id: o.event } ) ],
			'pinterest-tag': [ 'pintrk', ( f ) => f( 'track', 'checkout', { value: o.value, order_quantity: pieces, currency: o.currency, event_id: o.event, line_items: o.items.map( ( i ) => Object.assign( { product_id: i.id, product_quantity: i.quantity, product_price: i.price }, i.name ? { product_name: i.name } : {} ) ) } ) ],
			'linkedin-insight': [ 'lintrk', ( f, s ) => f( 'track', { conversion_id: Number( s.name ), event_id: o.event } ) ],
			'snap-pixel': [ 'snaptr', ( f ) => f( 'track', 'PURCHASE', { price: String( o.value ), currency: o.currency, transaction_id: o.number, client_dedup_id: o.event } ) ],
			'x-ads': [ 'twq', ( f, s ) => f( 'event', s.name, { value: o.value, currency: o.currency, conversion_id: o.event } ) ],
			taboola: [ '_tfa', ( f, s ) => f.push( { notify: 'event', name: s.name, id: Number( s.id ), revenue: String( o.value ), currency: o.currency, orderid: o.number } ) ],
			outbrain: [ 'obApi', ( f, s ) => f( 'track', s.name, { orderValue: String( o.value ), currency: o.currency, orderId: o.number } ) ],
			matomo: [ '_paq', matomo ],
			'matomo-cloud': [ '_paq', matomo ],
		};
		const sent = () => {
			try {
				return JSON.parse( localStorage.getItem( KEY ) ) || [];
			} catch ( e ) {
				return [];
			}
		};
		const done = {};
		const tell = ( slug ) => {
			const id = o.event.slice( 0, 12 ) + ':' + slug;
			const call = CALLS[ slug ];
			const before = sent();
			if ( done[ slug ] || ! call || before.includes( id ) ) {
				return true;
			}
			if ( ! GATE.allowed( slug ) || ! W[ call[ 0 ] ] ) {
				return false;
			}
			done[ slug ] = true;
			try {
				localStorage.setItem( KEY, JSON.stringify( before.concat( id ).slice( -60 ) ) );
			} catch ( e ) {
				// Without storage the number of the order still tells the provider that it is the same purchase.
			}
			call[ 1 ]( W[ call[ 0 ] ], P.to[ slug ] );
			return true;
		};
		let turn = 0;
		GATE.on( () => {
			const mine = ++turn;
			const waits = [ 0, 300, 1000, 3000, 8000 ];
			let left = Object.keys( P.to );
			const again = () => {
				if ( waits.length && left.length ) {
					setTimeout( () => {
						if ( mine === turn ) {
							left = left.filter( ( s ) => ! tell( s ) );
							again();
						}
					}, waits.shift() );
				}
			};
			again();
		} );
	};

	if ( A.optout ) {
		optOut( A.optout );
	}
	if ( A.purchase ) {
		purchase( A.purchase );
	}
}( window, document ) );
