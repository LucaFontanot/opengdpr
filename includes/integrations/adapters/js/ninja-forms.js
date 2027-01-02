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
			window.nfRadio.channel( 'fields' ).request( 'remove:error', field.get( 'id' ), 'liberonda_privacy_consent' );
		}
		window.nfRadio.channel( 'form-' + form.get( 'id' ) ).request( 'remove:error', 'liberonda_privacy_consent' );
	}

	channel.on( 'before:submit', function ( form ) {
		var id = form.get( 'id' );
		var ticked = { _seen: [] };
		inside( id, '.lbp-consent__input' ).forEach( function ( box ) {
			if ( box.checked ) {
				ticked[ box.closest( '[data-lbp-item]' ).getAttribute( 'data-lbp-item' ) ] = box.value;
			}
		} );
		// Which texts were on the page, also those without a tick.
		inside( id, '.lbp-consents__seen' ).forEach( function ( field ) {
			ticked._seen.push( field.value );
		} );
		// A refusal from the previous attempt would keep the form locked.
		clear( form );
		window.nfRadio.channel( 'form-' + id ).request( 'add:extra', 'liberonda_privacy_consent', ticked );
	} );
}() );
