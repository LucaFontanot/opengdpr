/* Sends the ticked consents with a Ninja Forms submission. */
( function () {
	if ( ! window.nfRadio ) {
		return;
	}
	var channel = window.nfRadio.channel( 'forms' );

	function inside( id, selector ) {
		return document.querySelectorAll( '#nf-form-' + id + '-cont ' + selector );
	}

	function submitField( form ) {
		return form.get( 'fields' ).find( function ( field ) {
			return field.get( 'type' ) === 'submit';
		} );
	}

	function clear( form ) {
		var field = submitField( form );
		if ( field ) {
			window.nfRadio.channel( 'fields' ).request( 'remove:error', field.get( 'id' ), 'wpog-consent' );
		}
		window.nfRadio.channel( 'form-' + form.get( 'id' ) ).request( 'remove:error', 'wpog-consent' );
	}

	channel.on( 'before:submit', function ( form ) {
		var id = form.get( 'id' );
		var ticked = { _seen: [] };
		inside( id, '.wpog-consent__input' ).forEach( function ( box ) {
			if ( box.checked ) {
				ticked[ box.closest( '[data-wpog-item]' ).getAttribute( 'data-wpog-item' ) ] = box.value;
			}
		} );
		// Which texts were on the page, also those without a tick.
		inside( id, '.wpog-consents__seen' ).forEach( function ( field ) {
			ticked._seen.push( field.value );
		} );
		// A refusal from the previous attempt would keep the form locked.
		clear( form );
		window.nfRadio.channel( 'form-' + id ).request( 'add:extra', 'wpog_consent', ticked );
	} );
}() );
