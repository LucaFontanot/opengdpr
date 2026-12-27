/**
 * Classic checkout: keeps ticks and messages when WooCommerce redraws the
 * payment area, and shows its error messages beside the boxes. WooCommerce
 * announces all of this through jQuery events.
 */
jQuery( function ( $ ) {
	const ticked = {};
	let errors = {};
	const get = ( id ) => document.getElementById( id );

	const showErrors = () => {
		Object.entries( errors ).forEach( ( [ id, message ] ) => {
			const input = get( id );
			if ( ! input || input.checked ) {
				return;
			}
			const error = get( id + '-e' );
			error.textContent = message;
			error.hidden = false;
			input.setAttribute( 'aria-invalid', 'true' );
			// WooCommerce points this at a message it only adds to its own fields.
			if ( get( id + '-h' ) ) {
				input.setAttribute( 'aria-describedby', id + '-h' );
			} else {
				input.removeAttribute( 'aria-describedby' );
			}
		} );
	};

	$( document.body )
		.on( 'change', '.wpog-consent__input', function () {
			// The value names the text, so a tick is not carried over to another one.
			ticked[ this.id ] = this.checked ? this.value : '';
			delete errors[ this.id ];
		} )
		.on( 'updated_checkout', function () {
			Object.keys( ticked ).forEach( ( id ) => {
				if ( get( id ) ) {
					get( id ).checked = ticked[ id ] === get( id ).value;
				}
			} );
			toggle();
			showErrors();
		} )
		.on( 'checkout_error', function () {
			errors = {};
			document.querySelectorAll( '.woocommerce-NoticeGroup-checkout [data-id^="wpog-consent-"]' ).forEach( ( notice ) => {
				errors[ notice.dataset.id ] = notice.textContent.trim();
			} );
			showErrors();
		} );

	const toggle = () => {
		const create = get( 'createaccount' );
		const account = document.querySelector( '.wpog-create-account' );
		if ( account && create ) {
			account.hidden = ! create.checked;
		}
	};
	$( document.body ).on( 'change', '#createaccount', toggle );
	toggle();
} );
