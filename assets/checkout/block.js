/**
 * Consent items in the checkout block.
 * Links come from the server as { text, href } segments and are rendered as
 * real elements; no HTML is parsed here.
 */
( function () {
	const { createElement: el, Fragment, useEffect, useState } = window.wp.element;
	const { useDispatch, useSelect } = window.wp.data;
	const { registerCheckoutBlock, CheckboxControl, ValidationInputError } = window.wc.blocksCheckout;
	const { CHECKOUT_STORE_KEY: checkoutStore, VALIDATION_STORE_KEY: validationStore } = window.wc.wcBlocksData;

	const NS = 'liberonda-privacy';
	const data = window.wc.wcSettings.getSetting( NS + '_data', { items: [] } );
	const errorId = ( id ) => 'lbp-consent-' + id;

	const Text = ( { segments, modal } ) =>
		segments.map( ( s, i ) =>
			s.href
				? el(
						'a',
						{
							key: i,
							href: s.href,
							target: '_blank',
							rel: 'noopener',
							'data-lbp-doc': modal && s.target ? s.target : undefined,
						},
						s.text
				  )
				: el( Fragment, { key: i }, s.text )
		);

	const Notice = ( { item } ) =>
		el(
			'div',
			{ className: 'lbp-consent lbp-consent--text' },
			el( Text, { segments: item.label, modal: item.modal } ),
			item.help.length ? ' ' : null,
			el( Text, { segments: item.help, modal: item.modal } )
		);

	const Box = ( { item, checked, onChange } ) => {
		const id = errorId( item.id );
		const { setValidationErrors, clearValidationError } = useDispatch( validationStore );
		const error = useSelect( ( select ) => select( validationStore ).getValidationError( id ), [ id ] );
		const invalid = !! error && ! error.hidden;

		useEffect( () => {
			if ( item.required && ! checked ) {
				// Hidden until the customer tries to place the order.
				setValidationErrors( { [ id ]: { message: item.error, hidden: true } } );
			} else {
				clearValidationError( id );
			}
			return () => clearValidationError( id );
		}, [ id, checked ] );

		const describedBy = [ item.help.length ? id + '-help' : '', invalid ? 'validate-error-' + id : '' ]
			.filter( Boolean )
			.join( ' ' );

		return el(
			'div',
			{ className: 'lbp-consent' },
			el(
				CheckboxControl,
				{
					id,
					checked,
					onChange,
					hasError: invalid,
					required: item.required,
					'aria-describedby': describedBy || undefined,
				},
				el(
					'span',
					{ className: 'wc-block-components-checkbox__label' },
					el( Text, { segments: item.label, modal: item.modal } ),
					item.required ? el( 'span', { 'aria-hidden': true }, ' *' ) : null
				)
			),
			item.help.length
				? el( 'div', { className: 'lbp-consent__help', id: id + '-help' }, el( Text, { segments: item.help, modal: item.modal } ) )
				: null,
			el( ValidationInputError, { propertyName: id, elementId: id } )
		);
	};

	const List = ( { items, values, onChange } ) =>
		el(
			'div',
			{ className: 'lbp-checkout-consents lbp-checkout-consents--box-' + data.box },
			items.map( ( item ) =>
				'text' === item.display
					? el( Notice, { key: item.id, item } )
					: el( Box, {
							key: item.id,
							item,
							checked: !! values[ item.id ],
							onChange: ( on ) => onChange( item.id, on ),
					  } )
			)
		);

	// What express buttons must send too, see the middleware below.
	let current = null;
	// Replaces the texts on the page after the server refused an old one.
	let update = null;

	const Consents = ( { extensions, checkoutExtensionData } ) => {
		const [ values, setValues ] = useState( {} );
		const [ texts, setTexts ] = useState( data.items );
		const { showAllValidationErrors } = useDispatch( validationStore );
		const creating = useSelect( ( select ) => select( checkoutStore ).getShouldCreateAccount(), [] );
		const shown = ( extensions && extensions[ NS ] ) || { items: [], account: [] };
		const items = texts.filter( ( item ) =>
			item.account
				? ( creating || data.account ) && shown.account.includes( item.id )
				: shown.items.includes( item.id )
		);
		const key = items.map( ( i ) => i.token + !! values[ i.id ] ).join();

		useEffect( () => {
			update = ( now ) => {
				// A tick belongs to the text it was given for.
				const same = ( id ) => now.some( ( n ) => n.id === id && texts.some( ( t ) => t.id === id && t.token === n.token ) );
				setValues( ( v ) => Object.fromEntries( Object.entries( v ).filter( ( [ id ] ) => same( id ) ) ) );
				setTexts( now );
			};
			return () => {
				update = null;
			};
		}, [ texts ] );

		// Runs after the boxes have reported what is missing in the new texts.
		useEffect( () => {
			if ( texts !== data.items ) {
				showAllValidationErrors();
			}
		}, [ texts ] );

		useEffect( () => {
			const consents = {};
			const seen = {};
			items.forEach( ( i ) => {
				seen[ i.id ] = i.token;
				if ( 'text' !== i.display ) {
					consents[ i.id ] = !! values[ i.id ];
				}
			} );
			current = { consents, seen, locale: data.locale };
			checkoutExtensionData.setExtensionData( NS, 'consents', consents );
			checkoutExtensionData.setExtensionData( NS, 'seen', seen );
			checkoutExtensionData.setExtensionData( NS, 'locale', data.locale );
		}, [ key ] );

		return items.length
			? el( List, { items, values, onChange: ( id, on ) => setValues( ( v ) => ( { ...v, [ id ]: on } ) ) } )
			: null;
	};

	/*
	 * Express payment buttons may send their own order request. Add the state of
	 * the boxes on this page, and point to the missing ones if it is refused.
	 */
	window.wp.apiFetch.use( ( options, next ) => {
		const url = options.path || options.url || '';
		if ( ! current || 'POST' !== options.method || ! /\/wc\/store\/v1\/checkout(\?|$)/.test( url ) || ! options.data ) {
			return next( options );
		}
		const sent = options.data.extensions || {};
		const request = sent[ NS ]
			? options
			: { ...options, data: { ...options.data, extensions: { ...sent, [ NS ]: current } } };
		return next( request ).catch( async ( error ) => {
			const body = error instanceof window.Response ? await error.clone().json().catch( () => ( {} ) ) : error;
			if ( body && 'liberonda_privacy_consent_required' === body.code ) {
				if ( update && body.data && body.data.texts ) {
					update( body.data.texts );
				}
				window.wp.data.dispatch( validationStore ).showAllValidationErrors();
			}
			throw error;
		} );
	} );

	registerCheckoutBlock( {
		metadata: {
			name: 'liberonda-privacy/checkout-consents',
			parent: [ 'woocommerce/checkout-fields-block' ],
			attributes: { lock: { type: 'object', default: { remove: true, move: false } } },
		},
		component: Consents,
	} );

	window.liberondaPrivacyCheckoutBlock = { List, items: data.items, native: data.native };
} )();
