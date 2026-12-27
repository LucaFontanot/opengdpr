/* Requests, withdrawal and account area. Every form also works without this file. */
( function () {
	'use strict';

	function each( selector, fn ) {
		Array.prototype.forEach.call( document.querySelectorAll( selector ), fn );
	}

	function start() {
		// After a submission, take keyboard and screen-reader users to the result.
		var target = document.querySelector( '.wpog-rq [data-wpog-focus]' );
		if ( target ) {
			target.focus();
		}

		each( '[data-wpog-print]', function ( button ) {
			button.hidden = false;
			button.addEventListener( 'click', function () {
				window.print();
			} );
		} );

		each( '[data-wpog-cookies]', function ( button ) {
			if ( window.WPOG && window.WPOG.open ) {
				button.hidden = false;
				button.addEventListener( 'click', function () {
					window.WPOG.open();
				} );
			} else {
				button.closest( '.wpog-rq__section' ).hidden = true;
			}
		} );

		each( '.wpog-rq form[method="post"]', function ( form ) {
			form.addEventListener( 'submit', function () {
				var button = form.querySelector( 'button[type="submit"]' );
				if ( button ) {
					button.setAttribute( 'aria-busy', 'true' );
				}
			} );
		} );
		// Pages restored by the Back button keep the state they had when they were left.
		window.addEventListener( 'pageshow', function () {
			each( '.wpog-rq [aria-busy]', function ( button ) {
				button.removeAttribute( 'aria-busy' );
			} );
		} );

		each( '.wpog-rq__list input[type="number"]', function ( number ) {
			var box = number.closest( 'li' ).querySelector( 'input[type="checkbox"]' );
			var sync = function () {
				number.disabled = ! box.checked;
			};
			box.addEventListener( 'change', sync );
			sync();
		} );

		each( 'form[data-wpog-consents]', consents );
	}

	/** Save each switch as soon as it changes; the button is only for pages without scripts. */
	function consents( form ) {
		var live = form.querySelector( '.wpog-rq__live' );
		form.querySelector( 'button[type="submit"]' ).hidden = true;

		function say( text, wrong ) {
			live.textContent = text;
			live.classList.toggle( 'is-error', !! wrong );
		}

		form.addEventListener( 'change', function ( event ) {
			var box = event.target;
			var id = box.getAttribute( 'data-wpog-consent' );
			if ( ! id ) {
				return;
			}
			var given = box.checked;
			box.disabled = true;
			fetch( form.getAttribute( 'data-wpog-consents' ), {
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
				box.closest( 'li' ).querySelector( '[data-wpog-state]' ).textContent = data.state;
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
