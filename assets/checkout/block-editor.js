/**
 * Editor side of the consents block: a faithful, inactive preview. The items
 * themselves are edited on the plugin's Consent boxes page.
 */
( function () {
	const { createElement: el, useEffect } = window.wp.element;
	const { registerBlockType } = window.wp.blocks;
	const { useBlockProps, store: editorStore } = window.wp.blockEditor;
	const { Disabled, Placeholder } = window.wp.components;
	const { useDispatch, useSelect } = window.wp.data;
	const { __ } = window.wp.i18n;
	const { List, items, native } = window.liberondaPrivacyCheckoutBlock;

	registerBlockType( 'liberonda-privacy/checkout-consents', {
		apiVersion: 3,
		title: __( 'Consents and notices', 'liberonda-privacy' ),
		category: 'woocommerce',
		icon: 'privacy',
		parent: [ 'woocommerce/checkout-fields-block' ],
		supports: { html: false, multiple: false, reusable: false, inserter: false, align: false },
		attributes: { lock: { type: 'object', default: { remove: true, move: false } } },

		edit( { clientId } ) {
			const place = useSelect(
				( select ) => {
					const { getBlockRootClientId, getBlockOrder, getBlockName } = select( editorStore );
					const root = getBlockRootClientId( clientId );
					const order = getBlockOrder( root );
					const actions = order.findIndex( ( id ) => 'woocommerce/checkout-actions-block' === getBlockName( id ) );
					return { root, actions, late: actions > -1 && order.indexOf( clientId ) > actions };
				},
				[ clientId ]
			);
			const { moveBlockToPosition, __unstableMarkNextChangeAsNotPersistent: silently } = useDispatch( editorStore );

			// The customer must see the items before the order button.
			useEffect( () => {
				if ( place.late ) {
					silently();
					moveBlockToPosition( clientId, place.root, place.root, place.actions );
				}
			}, [ place.late ] );

			const shown = items.filter( ( item ) => ! item.account );
			return el(
				'div',
				useBlockProps(),
				// The shop hides its own terms line then; the editor only knows the block's setting.
				native ? null : el( 'style', null, '.wc-block-checkout__terms { display: none; }' ),
				shown.length
					? el( Disabled, null, el( List, { items: shown, values: {}, onChange: () => {} } ) )
					: el( Placeholder, {
							icon: 'privacy',
							label: __( 'Consents and notices', 'liberonda-privacy' ),
							instructions: __( 'Nothing is placed at checkout yet. Add items on the Consent boxes page of Liberonda Privacy.', 'liberonda-privacy' ),
					  } )
			);
		},

		save: () => el( 'div', useBlockProps.save() ),
	} );
} )();
