/**
 * The Quick Order Form block in the editor. It shows the server's render (the same form as the
 * shortcode), so the editor and the page match. Plain JavaScript: no build step (AGENTS.md).
 */
( function ( blocks, blockEditor, element, serverSideRender ) {
	var createElement = element.createElement;

	blocks.registerBlockType( 'performant/quick-order', {
		edit: function () {
			return createElement(
				'div',
				blockEditor.useBlockProps(),
				createElement( serverSideRender, { block: 'performant/quick-order' } )
			);
		},
		// A dynamic block: the page is rendered on the server, so nothing is saved in the content.
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.blockEditor, window.wp.element, window.wp.serverSideRender );
