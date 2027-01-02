/*
 * Check against robots. Nothing is requested from the service until the person
 * starts to use the form and, where it is needed, has allowed the service.
 */
( function () {
	'use strict';

	if ( window.liberondaPrivacyCaptcha ) {
		return;
	}
	const D = document;
	const loading = {};

	/** Load the script of a service once; a failed attempt can be repeated. */
	function load( c ) {
		const score = 'recaptcha' === c.provider && 'score' === c.mode;
		const src = 'turnstile' === c.provider
			? 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
			// This address does not send the cookies that people have for google.com.
			: 'https://www.recaptcha.net/recaptcha/api.js?render=' + ( score ? encodeURIComponent( c.key ) : 'explicit' ) + '&hl=' + encodeURIComponent( c.lang );
		const api = () => ( 'turnstile' === c.provider ? window.turnstile : window.grecaptcha );
		if ( ! loading[ src ] ) {
			loading[ src ] = new Promise( ( done, fail ) => {
				const s = D.createElement( 'script' );
				const late = setTimeout( () => s.onerror(), 15000 );
				s.src = src;
				s.async = true;
				if ( window.liberondaPrivacyGate && window.liberondaPrivacyGate.nonce ) {
					s.nonce = window.liberondaPrivacyGate.nonce;
				}
				s.onload = () => {
					clearTimeout( late );
					if ( ! api() ) {
						s.onerror();
					} else if ( 'recaptcha' === c.provider ) {
						window.grecaptcha.ready( done );
					} else {
						done();
					}
				};
				s.onerror = () => {
					clearTimeout( late );
					delete loading[ src ];
					s.remove();
					fail( new Error( 'load' ) );
				};
				D.head.append( s );
			} );
		}
		return loading[ src ].then( api );
	}

	/**
	 * Draw the widget. on: { token( text ), fail( code ), wait() }; token( '' ) means
	 * that the earlier answer is no longer valid, wait() that the person has to act.
	 * Returns a promise of { reset(), fetch() }; fetch() exists when there is no box to tick.
	 */
	function draw( box, c, on ) {
		return load( c ).then( ( api ) => {
			if ( 'recaptcha' === c.provider && 'score' === c.mode ) {
				return { reset() {}, fetch: () => api.execute( c.key, { action: c.action } ) };
			}
			const inner = box.appendChild( D.createElement( 'div' ) );
			const theme = 'dark' === c.theme || ( 'auto' === c.theme && window.matchMedia( '(prefers-color-scheme: dark)' ).matches ) ? 'dark' : 'light';
			const options = {
				sitekey: c.key,
				theme,
				callback: on.token,
				'expired-callback': () => on.token( '' ),
				'error-callback': ( code ) => {
					on.token( '' );
					on.fail( code );
				},
			};
			if ( 'turnstile' === c.provider ) {
				Object.assign( options, { 'before-interactive-callback': on.wait, action: c.action, language: c.lang.toLowerCase(), size: 'flexible', 'response-field': false } );
			} else {
				options.size = box.clientWidth && box.clientWidth < 304 ? 'compact' : 'normal';
			}
			const id = api.render( inner, options );
			return {
				reset() {
					on.token( '' );
					api.reset( id );
				},
			};
		} );
	}

	function setUp( root ) {
		const form = root.closest( 'form' );
		if ( ! form || root.liberondaPrivacyReady ) {
			return;
		}
		root.liberondaPrivacyReady = true;
		const c = JSON.parse( root.getAttribute( 'data-lbp-captcha' ) );
		const input = root.querySelector( 'input' );
		const box = root.querySelector( '.lbp-captcha__box' );
		const ask = root.querySelector( '.lbp-captcha__ask' );
		const line = root.querySelector( '.lbp-captcha__say' );
		const score = 'recaptcha' === c.provider && 'score' === c.mode;
		let widget = null; // Promise of the drawn widget.
		let broken = false; // Let the server find out whether the service works.
		let sender = null; // Button pressed before the answer arrived.
		let agreed = false;

		const say = ( text, error ) => {
			if ( line.textContent !== text ) {
				line.textContent = text;
			}
			line.classList.toggle( 'is-error', !! error );
		};
		const allowed = () => ! c.consent || agreed || ( !! window.liberondaPrivacy && window.liberondaPrivacy.allowed( c.provider ) );
		const send = () => {
			const by = sender;
			sender = null;
			// Browsers ignore a submission while the event of the previous one is still running.
			setTimeout( () => {
				if ( by.button && by.button.isConnected ) {
					form.requestSubmit( by.button );
				} else {
					form.requestSubmit();
				}
			} );
		};
		const failed = () => {
			broken = true;
			sender = null;
			say( c.texts.load, true );
		};
		const token = ( text ) => {
			input.value = text;
			if ( text ) {
				broken = false;
				say( '' );
				if ( sender ) {
					send();
				}
			}
		};
		const start = () => {
			if ( ! widget && allowed() ) {
				widget = draw( box, c, { token, fail: failed, wait: () => sender && say( c.texts.missing, true ) } );
				widget.catch( () => {
					widget = null;
					failed();
				} );
			}
			return widget;
		};
		const refresh = () => {
			if ( ask ) {
				ask.hidden = allowed();
			}
		};

		if ( ask ) {
			ask.querySelector( 'button' ).addEventListener( 'click', () => {
				agreed = true;
				if ( window.liberondaPrivacy ) {
					window.liberondaPrivacy.set( {}, 'custom', { [ c.provider ]: true } );
				}
				refresh();
				say( '' );
				start();
				root.tabIndex = -1;
				root.focus( { preventScroll: true } );
			} );
			D.addEventListener( 'liberonda_privacy:consent', () => {
				agreed = false;
				refresh();
			} );
			refresh();
		}
		[ 'focusin', 'pointerdown', 'input' ].forEach( ( type ) => form.addEventListener( type, ( e ) => {
			if ( ! root.contains( e.target ) ) {
				refresh();
				start();
			}
		} ) );

		// The page came back with an error, so the person is in the middle of it.
		if ( line.textContent ) {
			start();
		}

		form.addEventListener( 'submit', ( e ) => {
			if ( input.value || broken ) {
				return;
			}
			e.preventDefault();
			e.stopImmediatePropagation();
			if ( ! allowed() ) {
				say( c.texts.missing, true );
				ask.querySelector( 'button' ).focus();
				return;
			}
			const waiting = start();
			sender = { button: e.submitter };
			// Most checks finish by themselves, and then the form leaves.
			const tick = 'recaptcha' === c.provider && ! score;
			say( tick ? c.texts.missing : c.texts.wait, tick );
			if ( tick ) {
				root.scrollIntoView( { block: 'center' } );
			}
			if ( score ) {
				waiting.then( ( w ) => w.fetch() ).then( token ).catch( failed );
			}
		}, true );

		// Back from the next page: the answer has been used.
		window.addEventListener( 'pageshow', ( e ) => {
			if ( e.persisted ) {
				input.value = '';
				broken = false;
				say( '' );
				if ( widget ) {
					widget.then( ( w ) => w.reset() );
				}
			}
		} );
	}

	window.liberondaPrivacyCaptcha = { draw };

	const run = () => D.querySelectorAll( '[data-lbp-captcha]' ).forEach( setUp );
	if ( 'loading' === D.readyState ) {
		D.addEventListener( 'DOMContentLoaded', run );
	} else {
		run();
	}
}() );
