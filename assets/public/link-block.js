/* Editor side of the liberonda-privacy/link block. The link is rendered by the server. */
( function ( wp, data ) {
	const el = wp.element.createElement;
	const { SelectControl, TextControl, PanelBody } = wp.components;
	const fit = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };
	wp.blocks.registerBlockType( 'liberonda-privacy/link', {
		apiVersion: 3,
		title: data.title,
		category: 'widgets',
		icon: 'shield',
		attributes: { to: { type: 'string', default: 'settings' }, type: { type: 'string', default: 'link' }, label: { type: 'string', default: '' } },
		supports: { html: false },
		edit: function ( props ) {
			const a = props.attributes;
			const set = ( key ) => ( value ) => props.setAttributes( { [ key ]: value } );
			return el(
				wp.element.Fragment,
				null,
				el( wp.blockEditor.InspectorControls, null, el(
					PanelBody,
					{ title: data.title },
					el( SelectControl, { label: data.to, value: a.to, options: data.names, onChange: set( 'to' ), ...fit } ),
					el( SelectControl, { label: data.type, value: a.type, options: [ { value: 'link', label: data.link }, { value: 'button', label: data.button } ], onChange: set( 'type' ), ...fit } ),
					el( TextControl, { label: data.label, value: a.label, onChange: set( 'label' ), ...fit } )
				) ),
				el( 'div', wp.blockEditor.useBlockProps(), el( 'div', { inert: '' }, el( wp.serverSideRender, { block: 'liberonda-privacy/link', attributes: a, EmptyResponsePlaceholder: () => el( 'p', null, data.empty ) } ) ) )
			);
		},
		save: () => null,
	} );
} )( window.wp, window.liberondaPrivacyLinkBlock );
