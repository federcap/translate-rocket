/* TranslateRocket: the QR code screen and the QR code in the box of the page editor. No library. */
( function () {
	'use strict';
	var C = window.TRRocketQr;
	if ( ! C ) { return; }

	function ask( data ) {
		var f = new URLSearchParams();
		f.set( 'action', C.action );
		f.set( '_ajax_nonce', C.nonce );
		Object.keys( data ).forEach( function ( k ) { f.set( k, data[ k ] ); } );
		return fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: f } );
	}
	function json( r ) {
		return r.json().then( function ( j ) {
			if ( ! j || ! j.success ) { throw new Error( j && j.data && j.data.error ? j.data.error : C.t.error ); }
			return j.data;
		} );
	}

	/* ---- the picture as the browser draws it ---- */
	function picture( svg, w, h ) {
		return new Promise( function ( ok, no ) {
			var img = new Image(), url;
			svg = svg.replace( '<svg ', '<svg width="' + w + '" height="' + h + '" ' );
			url = URL.createObjectURL( new Blob( [ svg ], { type: 'image/svg+xml' } ) );
			img.onload = function () {
				var c = document.createElement( 'canvas' ), x;
				c.width = w;
				c.height = h;
				x = c.getContext( '2d', { willReadFrequently: true } );
				x.drawImage( img, 0, 0, w, h );
				URL.revokeObjectURL( url );
				ok( c );
			};
			img.onerror = function () { URL.revokeObjectURL( url ); no( new Error( C.t.error ) ); };
			img.src = url;
		} );
	}
	function light( r, g, b ) {
		return [ r, g, b ].reduce( function ( s, c, i ) {
			c /= 255;
			return s + [ 0.2126, 0.7152, 0.0722 ][ i ] * ( c <= 0.04045 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 ) );
		}, 0 );
	}
	function lightOf( hex ) {
		return light( parseInt( hex.slice( 1, 3 ), 16 ), parseInt( hex.slice( 3, 5 ), 16 ), parseInt( hex.slice( 5, 7 ), 16 ) );
	}
	/* Look at the middle of every square: is it what the code says? The squares under the logo are left out. */
	function looksRight( canvas, d ) {
		var one = canvas.width / d.w, p = d.plan, n = p.rows.length, from = ( n - p.hole ) / 2, to = from + p.hole,
			px = canvas.getContext( '2d' ).getImageData( 0, 0, canvas.width, canvas.height ).data,
			ink = [ lightOf( d.ink[0] ), lightOf( d.ink[1] ) ], bg = lightOf( d.ink[2] ), x, y, i, l, dark;
		for ( y = 0; y < n; y++ ) {
			for ( x = 0; x < n; x++ ) {
				if ( x >= from && x < to && y >= from && y < to ) { continue; }
				i = 4 * ( Math.floor( ( p.y + y + 0.5 ) * one ) * canvas.width + Math.floor( ( p.x + x + 0.5 ) * one ) );
				l = light( px[ i ], px[ i + 1 ], px[ i + 2 ] );
				dark = Math.abs( l - bg ) > Math.min( Math.abs( l - ink[0] ), Math.abs( l - ink[1] ) );
				if ( dark !== ( '1' === p.rows[ y ].charAt( x ) ) ) { return false; }
			}
		}
		return true;
	}

	/* ---- PNG: how many dots to the inch, so that it opens at its printed size ---- */
	function crc( bytes ) {
		var c = -1, i, k;
		for ( i = 0; i < bytes.length; i++ ) {
			c ^= bytes[ i ];
			for ( k = 0; k < 8; k++ ) { c = c & 1 ? ( c >>> 1 ) ^ 0xEDB88320 : c >>> 1; }
		}
		return ( c ^ -1 ) >>> 0;
	}
	function withSize( blob ) {
		return blob.arrayBuffer().then( function ( buf ) {
			var a = new Uint8Array( buf ), chunk = new Uint8Array( 21 ), v = new DataView( chunk.buffer ), m = Math.round( C.dpi / 0.0254 );
			v.setUint32( 0, 9 );
			chunk.set( [ 112, 72, 89, 115 ], 4 ); // pHYs
			v.setUint32( 8, m );
			v.setUint32( 12, m );
			chunk[16] = 1;
			v.setUint32( 17, crc( chunk.subarray( 4, 17 ) ) );
			return new Blob( [ a.subarray( 0, 33 ), chunk, a.subarray( 33 ) ], { type: 'image/png' } ); // after the header (8 + 25 bytes)
		} );
	}
	function save( blob, name ) {
		var a = document.createElement( 'a' );
		a.href = URL.createObjectURL( blob );
		a.download = name;
		document.body.appendChild( a );
		a.click();
		a.remove();
		setTimeout( function () { URL.revokeObjectURL( a.href ); }, 60000 );
	}

	function start( app ) {
		var post = app.getAttribute( 'data-post' ), turn = 0, now = null, timer = 0, gallery = '1' === app.getAttribute( 'data-gallery' ), own = {},
			view = app.querySelector( '.trr-qr-view' ), said = app.querySelector( '.trr-qr-said' ), buttons = app.querySelectorAll( '[data-trrqr-get]' ),
			colors = [ 'color', 'accent', 'background' ], reset = app.querySelector( '[data-trrqr-reset]' ), noLogo = app.querySelector( '[data-trrqr-nologo]' );

		function field( k ) { return app.querySelector( '[data-trrqr="' + k + '"]' ); }
		function values() {
			var o = { post_id: post };
			app.querySelectorAll( '[data-trrqr]' ).forEach( function ( e ) {
				var k = e.getAttribute( 'data-trrqr' );
				if ( 'radio' === e.type && ! e.checked ) { return; }
				if ( 'color' === e.type && ! own[ k ] ) { return; } // not touched: the style decides
				if ( e.closest( '[data-only][hidden]' ) ) { return; }
				o[ k ] = e.value;
			} );
			return o;
		}
		function line( kind, text ) {
			var p = document.createElement( 'p' ), i = document.createElement( 'span' );
			p.className = 'trr-qr-' + kind;
			if ( 'plain' !== kind ) {
				i.className = 'dashicons dashicons-' + ( 'ok' === kind ? 'yes-alt' : 'warning' );
				i.setAttribute( 'aria-hidden', 'true' );
				p.appendChild( i );
			}
			p.appendChild( document.createTextNode( text ) );
			said.appendChild( p );
		}
		function can( yes ) { buttons.forEach( function ( b ) { b.disabled = ! yes; } ); }

		function refresh() {
			var mine = ++turn, data = values();
			data.do = 'preview';
			if ( gallery ) { data.gallery = '1'; }
			app.classList.add( 'is-busy' );
			ask( data ).then( json ).then( function ( d ) {
				if ( mine !== turn ) { return null; }
				return picture( d.svg, Math.round( d.w * 8 ), Math.round( d.h * 8 ) ).then( function ( c ) {
					if ( mine !== turn ) { return; }
					show( d, d.readable && looksRight( c, d ) );
				} );
			} ).catch( function ( e ) {
				if ( mine !== turn ) { return; }
				said.textContent = '';
				line( 'bad', e.message || C.t.error );
				can( false );
			} ).then( function () { if ( mine === turn ) { app.classList.remove( 'is-busy' ); } } );
		}
		function show( d, right ) {
			now = d;
			view.innerHTML = d.svg; // made by the server, every text in it escaped
			said.textContent = '';
			if ( right ) { line( 'ok', C.t.checked ); } else if ( d.readable ) { line( 'bad', C.t.wrong ); }
			d.doubts.forEach( function ( x ) { line( x[0], x[1] ); } );
			line( 'plain', d.opens );
			line( 'plain', d.facts );
			can( right );
			colors.forEach( function ( k, i ) { if ( field( k ) && ! own[ k ] ) { field( k ).value = d.ink[ i ]; } } );
			[ 'caption', 'title', 'text' ].forEach( function ( k, i ) { if ( field( k ) && ! field( k ).value ) { field( k ).placeholder = d.words[ i ]; } } );
			app.querySelectorAll( '[data-only]' ).forEach( function ( e ) { e.hidden = values().style !== e.getAttribute( 'data-only' ); } );
			if ( app.querySelector( '.trr-qr-short' ) ) {
				app.querySelector( '.trr-qr-short' ).textContent = d.short;
				app.querySelector( '.trr-qr-link' ).textContent = d.link;
			}
			if ( d.gallery ) {
				Object.keys( d.gallery ).forEach( function ( k ) { app.querySelector( '[data-style="' + k + '"]' ).innerHTML = d.gallery[ k ]; } );
				gallery = false; // again only when the page, the language or the logo changes
			}
		}
		function later( ms ) {
			clearTimeout( timer );
			can( false );
			timer = setTimeout( refresh, ms );
		}

		app.addEventListener( 'input', function ( e ) {
			var k = e.target.getAttribute( 'data-trrqr' );
			if ( ! k ) { return; }
			if ( 'color' === e.target.type ) { own[ k ] = true; reset.hidden = false; }
			if ( 'style' === k ) {
				own = {}; // a style is chosen whole
				if ( reset ) { reset.hidden = true; }
				[ 'module', 'eye' ].forEach( function ( x ) { if ( field( x ) ) { field( x ).value = ''; } } );
				app.querySelectorAll( '[data-only]' ).forEach( function ( x ) { x.hidden = e.target.value !== x.getAttribute( 'data-only' ); } );
			}
			if ( 'lang' === k || 'words' === k ) { gallery = '1' === app.getAttribute( 'data-gallery' ); }
			later( 'radio' === e.target.type || 'SELECT' === e.target.tagName ? 0 : 350 );
		} );
		if ( reset ) {
			reset.addEventListener( 'click', function () { own = {}; reset.hidden = true; later( 0 ); } );
		}

		buttons.forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var kind = b.getAttribute( 'data-trrqr-get' ), d = now, label = b.textContent, data, px, py, job;
				if ( ! d ) { return; }
				b.disabled = true;
				b.textContent = C.t.wait;
				if ( 'png' === kind && ! d.server ) {
					px = d.px;
					while ( px * px * d.h / d.w > 16e6 ) { px -= d.w; } // the most a phone can paint
					py = Math.round( px * d.h / d.w );
					job = picture( d.svg, px, py ).then( function ( c ) {
						if ( ! looksRight( c, d ) ) { throw new Error( C.t.wrong ); }
						return new Promise( function ( ok, no ) { c.toBlob( function ( x ) { if ( x ) { ok( x ); } else { no( new Error( C.t.error ) ); } }, 'image/png' ); } );
					} ).then( withSize );
				} else {
					data = values();
					data.do = kind;
					job = ask( data ).then( function ( r ) { return r.ok ? r.blob() : json( r ); } );
				}
				job.then( function ( blob ) { save( blob, d.name + '.' + kind ); } ).catch( function ( e ) {
					line( 'bad', e.message || C.t.error );
				} ).then( function () { b.disabled = false; b.textContent = label; } );
			} );
		} );

		app.querySelectorAll( '[data-trrqr-copy]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var code = app.querySelector( b.getAttribute( 'data-trrqr-copy' ) ), label = b.textContent, r, done;
				function ok() { b.textContent = C.t.copied; setTimeout( function () { b.textContent = label; }, 1600 ); }
				function select() {
					r = document.createRange();
					r.selectNodeContents( code );
					window.getSelection().removeAllRanges();
					window.getSelection().addRange( r );
					done = document.execCommand( 'copy' );
					if ( done ) { ok(); }
				}
				if ( navigator.clipboard ) { navigator.clipboard.writeText( code.textContent ).then( ok, select ); } else { select(); }
			} );
		} );

		var choose = app.querySelector( '[data-trrqr-logo]' ), frame;
		if ( choose ) {
			choose.addEventListener( 'click', function () {
				if ( ! window.wp || ! wp.media ) { return; }
				if ( ! frame ) {
					frame = wp.media( { title: C.t.choose, library: { type: 'image' }, button: { text: C.t.use }, multiple: false } );
					frame.on( 'select', function () {
						field( 'logo' ).value = frame.state().get( 'selection' ).first().id;
						noLogo.hidden = false;
						gallery = true;
						later( 0 );
					} );
				}
				frame.open();
			} );
			noLogo.addEventListener( 'click', function () { field( 'logo' ).value = ''; noLogo.hidden = true; gallery = true; later( 0 ); } );
		}

		pages( app, function ( id ) { post = id; gallery = true; later( 0 ); } );
		app.querySelectorAll( '[data-only]' ).forEach( function ( e ) { e.hidden = values().style !== e.getAttribute( 'data-only' ); } );
		refresh();
	}

	/* ---- the list of pages under the field ---- */
	function pages( app, chosen ) {
		var input = app.querySelector( '[role="combobox"]' ), list = app.querySelector( '[role="listbox"]' ), timer, turn = 0, at = -1, name;
		if ( ! input ) { return; }
		name = input.value;
		function close() { list.hidden = true; at = -1; input.setAttribute( 'aria-expanded', 'false' ); input.removeAttribute( 'aria-activedescendant' ); }
		function options() { return list.querySelectorAll( '[role="option"]' ); }
		function mark( i ) {
			var o = options();
			if ( ! o.length ) { return; }
			at = ( i + o.length ) % o.length;
			o.forEach( function ( e, k ) { e.setAttribute( 'aria-selected', k === at ? 'true' : 'false' ); } );
			input.setAttribute( 'aria-activedescendant', o[ at ].id );
			o[ at ].scrollIntoView( { block: 'nearest' } );
		}
		function take( e ) {
			name = e.getAttribute( 'data-title' );
			input.value = name;
			close();
			chosen( e.getAttribute( 'data-id' ) );
		}
		function look( q ) {
			var mine = ++turn;
			ask( { do: 'search', q: q } ).then( json ).then( function ( found ) {
				if ( mine !== turn ) { return; }
				list.textContent = '';
				found.forEach( function ( p, i ) {
					var li = document.createElement( 'li' ), t = document.createElement( 'span' ), k = document.createElement( 'small' );
					li.id = 'trr-qr-o' + i;
					li.setAttribute( 'role', 'option' );
					li.setAttribute( 'aria-selected', 'false' );
					li.setAttribute( 'data-id', p.id );
					li.setAttribute( 'data-title', p.title );
					t.textContent = p.title;
					k.textContent = p.type;
					li.appendChild( t );
					li.appendChild( k );
					list.appendChild( li );
				} );
				if ( ! found.length ) {
					var no = document.createElement( 'li' );
					no.className = 'trr-qr-none';
					no.textContent = C.t.none;
					list.appendChild( no );
				}
				list.hidden = false;
				at = -1;
				input.setAttribute( 'aria-expanded', 'true' );
			} ).catch( close );
		}
		input.addEventListener( 'focus', function () { input.select(); look( '' ); } );
		input.addEventListener( 'input', function ( e ) { e.stopPropagation(); clearTimeout( timer ); timer = setTimeout( function () { look( input.value.trim() ); }, 250 ); } );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				e.preventDefault();
				if ( list.hidden ) { look( '' ); } else { mark( 'ArrowDown' === e.key ? at + 1 : ( at < 0 ? -1 : at - 1 ) ); }
			} else if ( 'Enter' === e.key ) {
				e.preventDefault();
				if ( ! list.hidden && options().length ) { take( options()[ Math.max( 0, at ) ] ); }
			} else if ( 'Escape' === e.key ) {
				input.value = name;
				close();
			}
		} );
		list.addEventListener( 'mousedown', function ( e ) { e.preventDefault(); } );
		list.addEventListener( 'click', function ( e ) { var o = e.target.closest( '[role="option"]' ); if ( o ) { take( o ); } } );
		input.addEventListener( 'blur', function () { turn++; clearTimeout( timer ); input.value = name; close(); } );
	}

	function boot() {
		document.querySelectorAll( '.trr-qr-app' ).forEach( function ( app ) {
			var box = app.closest( 'details' );
			if ( app.getAttribute( 'data-later' ) && box && ! box.open ) {
				box.addEventListener( 'toggle', function go() { box.removeEventListener( 'toggle', go ); start( app ); } );
			} else {
				start( app );
			}
		} );
	}
	if ( 'loading' === document.readyState ) { document.addEventListener( 'DOMContentLoaded', boot ); } else { boot(); }
}() );
