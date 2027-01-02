/* Editor side of the liberonda-privacy/optout block. The link is rendered by the server. */
( function ( wp, data ) {
	const el = wp.element.createElement;
	wp.blocks.registerBlockType( 'liberonda-privacy/optout', {
		apiVersion: 3,
		title: data.title,
		category: 'widgets',
		icon: 'shield',
		supports: { html: false },
		edit: () => el( 'div', wp.blockEditor.useBlockProps(), el( 'div', { inert: '' }, el( wp.serverSideRender, { block: 'liberonda-privacy/optout' } ) ) ),
		save: () => null,
	} );
} )( window.wp, window.liberondaPrivacyOptoutBlock );
