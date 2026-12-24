/* TranslateRocket — «TranslateRocket A-Z glossary» block: the explained words in the language of the page. */
( function ( wp ) {
	if ( ! wp || ! wp.blocks ) {
		return;
	}
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var Inspector = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var ToggleControl = wp.components.ToggleControl;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'translaterocket/glossary', {
		apiVersion: 3,
		title: __( 'TranslateRocket A-Z glossary', 'translate-rocket' ),
		description: __( 'Every word you explain, from A to Z, in the language of the page.', 'translate-rocket' ),
		icon: 'book-alt',
		category: 'widgets',
		keywords: [ 'glossary', 'dictionary', 'definitions' ],
		supports: { align: [ 'wide', 'full' ], html: false },
		attributes: {
			search: { type: 'boolean', default: true },
			letters: { type: 'boolean', default: true },
			images: { type: 'boolean', default: true }
		},
		edit: function ( props ) {
			function toggle( key, label ) {
				return el( ToggleControl, {
					key: key,
					label: label,
					checked: !! props.attributes[ key ],
					onChange: function ( v ) { var a = {}; a[ key ] = !! v; props.setAttributes( a ); }
				} );
			}
			return el(
				'div',
				useBlockProps(),
				el( Inspector, {}, el( PanelBody, { title: __( 'What it shows', 'translate-rocket' ) },
					toggle( 'search', __( 'Search field', 'translate-rocket' ) ),
					toggle( 'letters', __( 'Letters to jump to', 'translate-rocket' ) ),
					toggle( 'images', __( 'Pictures', 'translate-rocket' ) )
				) ),
				// The list as visitors see it; its links do nothing while the page is being written.
				el( 'div', { style: { pointerEvents: 'none' } }, el( ServerSideRender, { block: 'translaterocket/glossary', attributes: props.attributes } ) )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
