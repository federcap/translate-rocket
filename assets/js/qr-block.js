/* TranslateRocket — «TranslateRocket QR code» block: the page in the language of the phone that scans it. */
( function ( wp ) {
	if ( ! wp || ! wp.blocks ) {
		return;
	}
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var Inspector = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var K = wp.components;
	var ServerSideRender = wp.serverSideRender;
	var D = window.TRRocketQrBlock || { styles: [ [ 'classic', 'Classic' ] ], langs: [] };
	var names = [ 'id', 'lang', 'style', 'size', 'caption', 'title', 'text', 'color', 'accent', 'background', 'module', 'eye', 'logo', 'margin', 'level' ];
	var attributes = {};
	names.forEach( function ( k ) {
		attributes[ k ] = { type: 'string', default: 'lang' === k ? 'auto' : ( 'style' === k ? 'classic' : '' ) };
	} );

	wp.blocks.registerBlockType( 'translaterocket/qr', {
		apiVersion: 3,
		title: __( 'TranslateRocket QR code', 'translate-rocket' ),
		description: __( 'A QR code of the page: whoever scans it reads the page in their own language.', 'translate-rocket' ),
		icon: 'smartphone',
		category: 'widgets',
		keywords: [ 'qr', 'qr code', 'print' ],
		supports: { align: [ 'left', 'center', 'right' ], html: false },
		attributes: attributes,
		edit: function ( props ) {
			var a = props.attributes;
			var post = wp.data.useSelect( function ( select ) {
				var e = select( 'core/editor' );
				var id = e && e.getCurrentPostId ? e.getCurrentPostId() : 0;
				return /^\d+$/.test( String( id ) ) ? Number( id ) : 0;
			}, [] );
			function set( k ) {
				return function ( v ) { var o = {}; o[ k ] = undefined === v || null === v ? '' : String( v ); props.setAttributes( o ); };
			}
			function select( k, label, options, help ) {
				return el( K.SelectControl, { key: k, label: label, help: help, value: a[ k ], options: options.map( function ( o ) { return { value: o[0], label: o[1] }; } ), onChange: set( k ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } );
			}
			function text( k, label, help, type ) {
				return el( K.TextControl, { key: k, label: label, help: help, type: type || 'text', value: a[ k ], onChange: set( k ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } );
			}
			var auto = __( 'As in the style', 'translate-rocket' );
			var stack = { display: 'grid', gap: '16px' };
			return el(
				'div',
				useBlockProps(),
				el( Inspector, {},
					el( K.PanelBody, { title: __( 'QR code', 'translate-rocket' ) }, el( 'div', { style: stack },
						select( 'style', __( 'Style', 'translate-rocket' ), D.styles ),
						select( 'lang', __( 'The language it opens', 'translate-rocket' ), [ [ 'auto', __( 'The phone\'s language', 'translate-rocket' ) ], [ 'page', __( 'The language of the page it is on', 'translate-rocket' ) ] ].concat( D.langs ) ),
						text( 'size', __( 'Width in pixels', 'translate-rocket' ), '', 'number' ),
						text( 'caption', __( 'Words under the code', 'translate-rocket' ), __( 'A dash (-) means no words.', 'translate-rocket' ) )
					) ),
					el( K.PanelBody, { title: __( 'Advanced', 'translate-rocket' ), initialOpen: false }, el( 'div', { style: stack },
						text( 'id', __( 'Number of another page (ID)', 'translate-rocket' ), __( 'Empty: the page this block is on.', 'translate-rocket' ), 'number' ),
						'card' === a.style ? text( 'title', __( 'Title on the card', 'translate-rocket' ) ) : null,
						'card' === a.style ? text( 'text', __( 'Text on the card', 'translate-rocket' ) ) : null,
						text( 'color', __( 'Colour of the code', 'translate-rocket' ), '#111111' ),
						text( 'accent', __( 'Corners and frame', 'translate-rocket' ), '#1d4ed8' ),
						text( 'background', __( 'Background', 'translate-rocket' ), '#ffffff' ),
						select( 'module', __( 'Squares', 'translate-rocket' ), [ [ '', auto ], [ 'square', __( 'Square', 'translate-rocket' ) ], [ 'rounded', __( 'Rounded', 'translate-rocket' ) ], [ 'dots', __( 'Dots', 'translate-rocket' ) ] ] ),
						select( 'eye', __( 'Corners', 'translate-rocket' ), [ [ '', auto ], [ 'square', __( 'Square', 'translate-rocket' ) ], [ 'rounded', __( 'Rounded', 'translate-rocket' ) ], [ 'circle', __( 'Round centre', 'translate-rocket' ) ] ] ),
						select( 'level', __( 'Error correction', 'translate-rocket' ), [ [ '', __( 'Automatic', 'translate-rocket' ) ], [ 'L', 'L · 7%' ], [ 'M', 'M · 15%' ], [ 'Q', 'Q · 25%' ], [ 'H', 'H · 30%' ] ] ),
						text( 'margin', __( 'Empty margin (squares)', 'translate-rocket' ), '4', 'number' )
					) )
				),
				el( 'div', { style: { pointerEvents: 'none' } }, el( ServerSideRender, { block: 'translaterocket/qr', attributes: a, urlQueryArgs: post ? { post_id: post } : {} } ) )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
