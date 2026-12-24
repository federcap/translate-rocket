/* TranslateRocket — «TranslateRocket countdown» block: the shortcode's options in the editor's side panel. */
( function ( wp ) {
	if ( ! wp || ! wp.blocks ) {
		return;
	}
	var el = wp.element.createElement;
	var useRef = wp.element.useRef;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var Inspector = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var SelectControl = wp.components.SelectControl;
	var ToggleControl = wp.components.ToggleControl;
	var Placeholder = wp.components.Placeholder;
	var ServerSideRender = wp.serverSideRender;
	var attributes = {};
	var DEFAULTS = { date: '', text: '', end: '', style: 'boxes', size: 'm', seconds: 'yes', show_date: 'yes', theme: 'site', color: '', radius: '', textAlign: '', button: '', url: '', image: '', place: 'top' };
	Object.keys( DEFAULTS ).forEach( function ( k ) { attributes[ k ] = { type: 'string', default: DEFAULTS[ k ] }; } );

	wp.blocks.registerBlockType( 'translaterocket/countdown', {
		apiVersion: 3,
		title: __( 'TranslateRocket countdown', 'translate-rocket' ),
		description: __( 'Counts down to a date, in the language of each page.', 'translate-rocket' ),
		icon: 'clock',
		category: 'widgets',
		keywords: [ 'countdown', 'timer', 'date' ],
		supports: { align: [ 'wide', 'full' ], html: false },
		attributes: attributes,
		edit: function ( props ) {
			var a = props.attributes, box = useRef( null );
			// The preview comes from the server without its numbers: start it each time it is drawn again.
			useEffect( function () {
				var t = setInterval( function () {
					if ( box.current && window.trrocketCountdown && box.current.querySelector( '.trrocket-cd[data-at]:not(.is-on):not(.is-over)' ) ) {
						window.trrocketCountdown.scan( box.current );
					}
				}, 400 );
				return function () { clearInterval( t ); };
			}, [] );
			function set( k ) {
				return function ( v ) { var n = {}; n[ k ] = v || ''; props.setAttributes( n ); };
			}
			function text( k, label, more ) {
				return el( TextControl, Object.assign( { key: k, label: label, value: a[ k ], onChange: set( k ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true }, more || {} ) );
			}
			function pick( k, label, options ) {
				return el( SelectControl, { key: k, label: label, value: a[ k ], onChange: set( k ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, options: options.map( function ( o ) { return { value: o[ 0 ], label: o[ 1 ] }; } ) } );
			}
			function yes( k, label ) {
				return el( ToggleControl, { key: k, label: label, checked: 'no' !== a[ k ], __nextHasNoMarginBottom: true, onChange: function ( v ) { set( k )( v ? 'yes' : 'no' ); } } );
			}
			var row = 'inline' === a.style || 'badge' === a.style;
			var units = [ 'boxes', 'minimal', 'flip', 'rings' ].indexOf( a.style ) >= 0;
			return el(
				'div',
				useBlockProps(),
				el( Inspector, {},
					el( PanelBody, { title: __( 'Countdown', 'translate-rocket' ) },
						text( 'date', __( 'Date and time', 'translate-rocket' ), { type: 'datetime-local', value: a.date.replace( ' ', 'T' ), onChange: function ( v ) { set( 'date' )( ( v || '' ).replace( 'T', ' ' ) ); }, help: __( 'In the time of your site.', 'translate-rocket' ) } ),
						pick( 'style', __( 'Style', 'translate-rocket' ), [
							[ 'boxes', __( 'Boxes', 'translate-rocket' ) ], [ 'minimal', __( 'Large numbers', 'translate-rocket' ) ],
							[ 'inline', __( 'Inside a sentence', 'translate-rocket' ) ], [ 'flip', __( 'Flip cards', 'translate-rocket' ) ],
							[ 'rings', __( 'Rings', 'translate-rocket' ) ], [ 'bar', __( 'Strip at the top', 'translate-rocket' ) ],
							[ 'card', __( 'Card with picture', 'translate-rocket' ) ], [ 'badge', __( 'Small label', 'translate-rocket' ) ]
						] ),
						text( 'text', __( 'Text', 'translate-rocket' ), 'inline' === a.style ? { help: __( 'Write {count} where the time goes: «The new menu opens in {count}.»', 'translate-rocket' ) } : {} ),
						text( 'end', __( 'Message when the time is up', 'translate-rocket' ), { help: __( 'Leave it empty and the countdown disappears.', 'translate-rocket' ) } )
					),
					el( PanelBody, { title: __( 'Look', 'translate-rocket' ), initialOpen: false },
						pick( 'size', __( 'Size', 'translate-rocket' ), [ [ 's', __( 'Small', 'translate-rocket' ) ], [ 'm', __( 'Medium', 'translate-rocket' ) ], [ 'l', __( 'Large', 'translate-rocket' ) ] ] ),
						pick( 'theme', __( 'Background', 'translate-rocket' ), [ [ 'site', __( 'The colours of the site', 'translate-rocket' ) ], [ 'light', __( 'Light', 'translate-rocket' ) ], [ 'dark', __( 'Dark', 'translate-rocket' ) ] ] ),
						text( 'color', __( 'Colour', 'translate-rocket' ), { placeholder: '#4f46e5' } ),
						text( 'radius', __( 'Rounded corners (0 to 40)', 'translate-rocket' ), { type: 'number', min: 0, max: 40 } ),
						pick( 'textAlign', __( 'Alignment', 'translate-rocket' ), [ [ '', __( 'As the style', 'translate-rocket' ) ], [ 'start', __( 'Start of the line', 'translate-rocket' ) ], [ 'center', __( 'Centre', 'translate-rocket' ) ], [ 'end', __( 'End of the line', 'translate-rocket' ) ] ] ),
						yes( 'seconds', __( 'Show the seconds', 'translate-rocket' ) ),
						units && yes( 'show_date', __( 'Show the date below', 'translate-rocket' ) ),
						'bar' === a.style && pick( 'place', __( 'Where the strip goes', 'translate-rocket' ), [ [ 'top', __( 'Top of the page', 'translate-rocket' ) ], [ 'here', __( 'Where it is written', 'translate-rocket' ) ] ] )
					),
					! row && el( PanelBody, { title: __( 'Button and picture', 'translate-rocket' ), initialOpen: false },
						text( 'button', __( 'Text of the button', 'translate-rocket' ) ),
						text( 'url', __( 'Address of the button', 'translate-rocket' ), { type: 'url', placeholder: 'https://' } ),
						'card' === a.style && text( 'image', __( 'Picture: its address, or its number in the media library', 'translate-rocket' ) )
					)
				),
				a.date
					? el( 'div', { ref: box, style: { pointerEvents: 'none' } }, el( ServerSideRender, { block: 'translaterocket/countdown', attributes: a } ) )
					: el( Placeholder, { icon: 'clock', label: __( 'TranslateRocket countdown', 'translate-rocket' ), instructions: __( 'Choose the date and time in the panel on the side.', 'translate-rocket' ) } )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
