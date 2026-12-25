( function ( wp ) {
	var el = wp.element.createElement;

	wp.blocks.registerBlockType( 'performant/warranty-form', {
		edit: function () {
			return el(
				'div',
				wp.blockEditor.useBlockProps(),
				el( wp.serverSideRender, { block: 'performant/warranty-form' } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
