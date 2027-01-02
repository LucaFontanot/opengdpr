/* Requests, withdrawal and account area. Every form also works without this file. */
( function () {
	'use strict';

	function each( selector, fn ) {
		Array.prototype.forEach.call( document.querySelectorAll( selector ), fn );
	}

	function start() {
		// After a submission, take keyboard and screen-reader users to the result.
		var target = document.querySelector( '.lbp-rq [data-lbp-focus]' );
		if ( target ) {
			target.focus();
		}

		each( '[data-lbp-print]', function ( button ) {
			button.hidden = false;
			button.addEventListener( 'click', function () {
				window.print();
			} );
		} );

		each( '[data-lbp-cookies]', function ( button ) {
			if ( window.liberondaPrivacy && window.liberondaPrivacy.open ) {
				button.hidden = false;
				button.addEventListener( 'click', function () {
					window.liberondaPrivacy.open();
				} );
			} else {
				button.closest( '.lbp-rq__section' ).hidden = true;
			}
		} );

		each( '.lbp-rq form[method="post"]', function ( form ) {
			form.addEventListener( 'submit', function () {
				var button = form.querySelector( 'button[type="submit"]' );
				if ( button ) {
					button.setAttribute( 'aria-busy', 'true' );
				}
			} );
		} );
		// Pages restored by the Back button keep the state they had when they were left.
		window.addEventListener( 'pageshow', function () {
			each( '.lbp-rq [aria-busy]', function ( button ) {
				button.removeAttribute( 'aria-busy' );
			} );
		} );

		each( '.lbp-rq__list input[type="number"]', function ( number ) {
			var box = number.closest( 'li' ).querySelector( 'input[type="checkbox"]' );
			var sync = function () {
				number.disabled = ! box.checked;
			};
			box.addEventListener( 'change', sync );
			sync();
		} );

		each( 'form[data-lbp-consents]', consents );
	}

	/** Save each switch as soon as it changes; the button is only for pages without scripts. */
	function consents( form ) {
		var live = form.querySelector( '.lbp-rq__live' );
		form.querySelector( 'button[type="submit"]' ).hidden = true;

		function say( text, wrong ) {
			live.textContent = text;
			live.classList.toggle( 'is-error', !! wrong );
		}

		form.addEventListener( 'change', function ( event ) {
			var box = event.target;
			var id = box.getAttribute( 'data-lbp-consent' );
			if ( ! id ) {
				return;
			}
			var given = box.checked;
			box.disabled = true;
			fetch( form.getAttribute( 'data-lbp-consents' ), {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': form.getAttribute( 'data-nonce' ) },
				body: JSON.stringify( { item: id, given: given } )
			} ).then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( response.status );
				}
				return response.json();
			} ).then( function ( data ) {
				box.closest( 'li' ).querySelector( '[data-lbp-state]' ).textContent = data.state;
				say( data.message );
			} ).catch( function () {
				box.checked = ! given;
				say( form.getAttribute( 'data-error' ), true );
			} ).then( function () {
				box.disabled = false;
				box.focus();
			} );
		} );
	}

	// The cookie script loads on its own schedule, so wait for the whole page.
	if ( 'complete' === document.readyState ) {
		start();
	} else {
		window.addEventListener( 'load', start );
	}
}() );
