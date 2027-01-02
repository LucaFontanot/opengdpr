/* Editor side of the liberonda-privacy/document block. The content is rendered by the server. */
( function ( wp, data ) {
	const el = wp.element.createElement;
	wp.blocks.registerBlockType( 'liberonda-privacy/document', {
		apiVersion: 3,
		title: data.title,
		category: 'widgets',
		icon: 'media-document',
		attributes: { type: { type: 'string', default: 'privacy' }, country: { type: 'string', default: '' } },
		supports: { html: false, align: [ 'wide', 'full' ] },
		edit: function ( props ) {
			return el(
				wp.element.Fragment,
				null,
				el(
					wp.blockEditor.InspectorControls,
					null,
					el(
						wp.components.PanelBody,
						{ title: data.title },
						el( wp.components.SelectControl, {
							label: data.choose,
							value: props.attributes.type,
							options: data.types,
							onChange: function ( type ) {
								props.setAttributes( { type: type } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ),
						data.countries.length > 1 && el( wp.components.SelectControl, {
							label: data.country,
							help: data.help,
							value: props.attributes.country,
							options: data.countries,
							onChange: function ( country ) {
								props.setAttributes( { country: country } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} )
					)
				),
				el(
					'div',
					wp.blockEditor.useBlockProps(),
					el( 'div', { inert: '' }, el( wp.serverSideRender, { block: 'liberonda-privacy/document', attributes: { type: props.attributes.type, country: props.attributes.country } } ) )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp, window.liberondaPrivacyDocumentBlock );
