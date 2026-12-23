/**
 * Screenshots in a support ticket: add (button, paste, drop), look, hide private parts, remove.
 *
 * Everything happens in the browser: the picture is made smaller and redrawn here (which also drops the hidden data
 * of a photo, such as the place), and it leaves only with the message, when the person presses Send.
 */
( function () {
	'use strict';

	var SIDE = 1600, WEIGHT = 900000; // longest side in pixels; characters of the data URL (about 670 KB)

	function el( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) { e.className = cls; }
		if ( text ) { e.textContent = text; }
		return e;
	}

	function button( cls, text ) {
		var b = el( 'button', 'button ' + ( cls || '' ), text );
		b.type = 'button';
		return b;
	}

	// PNG keeps the letters of a screenshot sharp; a heavy one (a photo) becomes a JPEG, smaller until it fits.
	function encode( canvas ) {
		var out = canvas.toDataURL( 'image/png' ), q = 0.88;
		while ( out.length > WEIGHT && q > 0.3 ) {
			out = canvas.toDataURL( 'image/jpeg', q );
			q -= 0.12;
		}
		return out;
	}

	function draw( source, w, h ) {
		var k = Math.min( 1, SIDE / Math.max( w, h ) ), c = document.createElement( 'canvas' ), g;
		c.width = Math.max( 1, Math.round( w * k ) );
		c.height = Math.max( 1, Math.round( h * k ) );
		g = c.getContext( '2d' );
		g.fillStyle = '#fff';
		g.fillRect( 0, 0, c.width, c.height );
		g.drawImage( source, 0, 0, c.width, c.height );
		return c;
	}

	function init( root, opt ) {
		var T = opt.i18n, max = opt.max || 3, shots = [];
		var zone = el( 'div', 'trr-shots-zone' ), add = button( 'trr-shots-add', T.add ), file = el( 'input' );
		var hint = el( 'span', 'trr-shots-hint', T.hint ), list = el( 'div', 'trr-shots-list' ), say = el( 'p', 'trr-shots-say' );
		file.type = 'file';
		file.accept = 'image/png,image/jpeg,image/webp';
		file.multiple = true;
		file.hidden = true;
		say.setAttribute( 'role', 'status' );
		zone.appendChild( add );
		zone.appendChild( hint );
		root.appendChild( zone );
		root.appendChild( file );
		root.appendChild( list );
		root.appendChild( say );

		function paint() {
			list.textContent = '';
			shots.forEach( function ( s, i ) {
				var card = el( 'div', 'trr-shot' ), pic = el( 'img' ), row = el( 'div', 'trr-shot-row' );
				var hide = button( '', T.hide ), gone = button( 'trr-shot-x', T.remove );
				pic.src = s.toDataURL( 'image/jpeg', 0.7 );
				pic.alt = T.shot.replace( '%d', i + 1 );
				hide.addEventListener( 'click', function () { edit( i, hide ); } );
				gone.addEventListener( 'click', function () { shots.splice( i, 1 ); paint(); add.focus(); } );
				row.appendChild( hide );
				row.appendChild( gone );
				card.appendChild( pic );
				card.appendChild( row );
				list.appendChild( card );
			} );
			add.disabled = shots.length >= max;
		}

		function push( canvas ) {
			if ( shots.length >= max ) { say.textContent = T.max; return false; }
			shots.push( canvas );
			say.textContent = '';
			paint();
			return true;
		}

		function take( files ) {
			Array.prototype.slice.call( files || [] ).forEach( function ( f ) {
				if ( ! /^image\/(png|jpeg|webp)$/.test( f.type ) || f.size > 20 * 1024 * 1024 ) { say.textContent = T.bad; return; }
				var url = URL.createObjectURL( f ), pic = new Image();
				pic.onload = function () { push( draw( pic, pic.naturalWidth, pic.naturalHeight ) ); URL.revokeObjectURL( url ); };
				pic.onerror = function () { say.textContent = T.bad; URL.revokeObjectURL( url ); };
				pic.src = url;
			} );
		}

		// The picture in large: drag a finger or the mouse over what nobody should read.
		function edit( i, back ) {
			var base = shots[ i ], marks = [], now = null, tool = 'hide';
			var veil = el( 'div', 'trr-shots-veil' ), box = el( 'div', 'trr-shots-box' ), c = el( 'canvas' ), g = c.getContext( '2d' );
			var bar = el( 'div', 'trr-shots-bar' ), undo = button( '', T.undo ), stop = button( '', T.cancel ), done = button( 'button-primary', T.done );
			var tip = el( 'p', 'trr-shots-tip', T.how );
			c.width = base.width;
			c.height = base.height;
			box.setAttribute( 'role', 'dialog' );
			box.setAttribute( 'aria-modal', 'true' );
			box.setAttribute( 'aria-label', T.hide );
			undo.disabled = true;

			function show() {
				g.drawImage( base, 0, 0 );
				marks.concat( now ? [ now ] : [] ).forEach( function ( m ) {
					if ( opt.mark && opt.mark( g, m, c ) ) { return; }
					g.fillStyle = '#111';
					g.fillRect( Math.min( m.x, m.x2 ), Math.min( m.y, m.y2 ), Math.abs( m.x2 - m.x ), Math.abs( m.y2 - m.y ) );
				} );
			}
			function at( e ) {
				var r = c.getBoundingClientRect();
				return { x: ( e.clientX - r.left ) * c.width / r.width, y: ( e.clientY - r.top ) * c.height / r.height };
			}
			function close() {
				document.removeEventListener( 'keydown', keys );
				veil.parentNode.removeChild( veil );
				if ( back && document.body.contains( back ) ) { back.focus(); } else { add.focus(); }
			}
			function keys( e ) {
				if ( 'Escape' === e.key ) { e.preventDefault(); close(); return; }
				if ( 'Tab' !== e.key ) { return; }
				var all = box.querySelectorAll( 'button:not([disabled])' ), first = all[ 0 ], last = all[ all.length - 1 ];
				if ( e.shiftKey && document.activeElement === first ) { e.preventDefault(); last.focus(); }
				if ( ! e.shiftKey && document.activeElement === last ) { e.preventDefault(); first.focus(); }
			}
			c.addEventListener( 'pointerdown', function ( e ) {
				var p = at( e );
				e.preventDefault();
				c.setPointerCapture( e.pointerId );
				now = { x: p.x, y: p.y, x2: p.x, y2: p.y, tool: tool };
			} );
			c.addEventListener( 'pointermove', function ( e ) {
				if ( ! now ) { return; }
				var p = at( e );
				now.x2 = p.x;
				now.y2 = p.y;
				show();
			} );
			[ 'pointerup', 'pointercancel' ].forEach( function ( n ) {
				c.addEventListener( n, function () {
					if ( now && Math.abs( now.x2 - now.x ) > 4 && Math.abs( now.y2 - now.y ) > 4 ) { marks.push( now ); }
					now = null;
					undo.disabled = ! marks.length;
					show();
				} );
			} );
			undo.addEventListener( 'click', function () { marks.pop(); undo.disabled = ! marks.length; show(); } );
			stop.addEventListener( 'click', close );
			done.addEventListener( 'click', function () {
				show();
				shots[ i ] = c; // what was hidden is gone from the picture itself, not covered on top of it
				back = null;
				close();
				paint();
			} );
			document.addEventListener( 'keydown', keys );
			box.appendChild( tip );
			if ( opt.tools ) { box.appendChild( opt.tools( function ( t ) { tool = t; } ) ); }
			var wrap = el( 'div', 'trr-shots-canvas' );
			wrap.appendChild( c );
			box.appendChild( wrap );
			bar.appendChild( undo );
			bar.appendChild( stop );
			bar.appendChild( done );
			box.appendChild( bar );
			veil.appendChild( box );
			document.body.appendChild( veil );
			show();
			done.focus();
		}

		add.addEventListener( 'click', function () { file.click(); } );
		file.addEventListener( 'change', function () { take( file.files ); file.value = ''; } );
		document.addEventListener( 'paste', function ( e ) {
			var f = e.clipboardData && e.clipboardData.files;
			if ( f && f.length && root.offsetParent ) { e.preventDefault(); take( f ); }
		} );
		[ 'dragover', 'dragleave', 'drop' ].forEach( function ( n ) {
			zone.addEventListener( n, function ( e ) {
				e.preventDefault();
				zone.classList.toggle( 'is-over', 'dragover' === n );
				if ( 'drop' === n ) { take( e.dataTransfer.files ); }
			} );
		} );

		return {
			list: function () { return shots.map( encode ); },
			clear: function () { shots = []; paint(); },
			push: push,
			draw: draw,
			zone: zone,
			say: function ( t ) { say.textContent = t; }
		};
	}

	window.TRRocketShots = { init: init };
}() );
