/**
 * TranslateRocket — word explanations: the small box of a marked word, and the search of the A-Z list.
 *
 * The page arrives complete from the server: here a box is only shown, placed and hidden. Nothing is asked of any
 * server and no text of the page is touched. The events are listened to on the document, so the copies a slider or a
 * page builder makes of a paragraph work too.
 */
( function () {
	'use strict';
	if ( window.TRRocketExplanations ) { return; }
	window.TRRocketExplanations = true;

	var WORD = '.trrocket-we', BOX = '.trrocket-we-box', GAP = 8, EDGE = 8;
	var cur = null, box = null, by = '', tOpen = 0, tClose = 0, touch = false, focusAt = 0, seen = null;
	var layer = 'function' === typeof HTMLElement.prototype.showPopover;

	function near( n, sel ) { return n && n.closest ? n.closest( sel ) : null; }
	function boxOf( w ) { return document.getElementById( w.getAttribute( 'aria-describedby' ) || '' ); }

	/* Under the line of the word, or above when there is no room; always inside the screen. */
	function place() {
		if ( ! cur || ! box ) { return; }
		var r = cur.getClientRects(), w = r.length ? r[0] : cur.getBoundingClientRect();
		var vw = document.documentElement.clientWidth, vh = window.innerHeight;
		box.style.maxHeight = '';
		var bw = box.offsetWidth, bh = box.offsetHeight;
		var last = r.length ? r[ r.length - 1 ] : w;
		var under = vh - last.bottom - GAP - EDGE, over = w.top - GAP - EDGE;
		var up = bh > under && over > under, room = Math.max( 90, up ? over : under );
		if ( bh > room ) { box.style.maxHeight = room + 'px'; bh = room; }
		var a = up ? w : last, x = a.left + a.width / 2 - bw / 2;
		x = Math.max( EDGE, Math.min( x, vw - bw - EDGE ) );
		var y = up ? a.top - GAP - bh : a.bottom + GAP;
		box.style.left = Math.round( x ) + 'px';
		box.style.top = Math.round( Math.max( EDGE, y ) ) + 'px';
		box.setAttribute( 'data-side', up ? 'top' : 'bottom' );
		// The word scrolled out of sight: its box goes with it.
		if ( w.bottom < 0 || w.top > vh ) { close(); }
	}

	function open( w, how ) {
		var b = boxOf( w );
		clearTimeout( tClose );
		clearTimeout( tOpen );
		if ( ! b ) { return; }
		if ( cur === w ) { by = 'hover' === how ? by : how; return; }
		close();
		cur = w; box = b; by = how;
		b.hidden = false;
		if ( layer ) {
			// The browser's top layer: over everything, never cut by a container that hides what goes out of it.
			try { b.setAttribute( 'popover', 'manual' ); b.showPopover(); } catch ( e ) { b.removeAttribute( 'popover' ); }
		}
		w.setAttribute( 'aria-expanded', 'true' );
		place();
		// Larger once open (its picture has arrived, the text was enlarged): it finds its place again.
		if ( window.ResizeObserver ) {
			seen = new ResizeObserver( function () { place(); } );
			seen.observe( b );
		}
		b.classList.add( 'is-open' );
		var id = b.getAttribute( 'data-we' );
		try { document.dispatchEvent( new CustomEvent( 'trrocket:explanation-open', { detail: { id: id, how: how, word: w } } ) ); } catch ( e ) {}
	}

	function close( back ) {
		clearTimeout( tOpen );
		clearTimeout( tClose );
		if ( ! cur ) { return; }
		var w = cur, b = box;
		cur = null; box = null; by = '';
		if ( seen ) { seen.disconnect(); seen = null; }
		w.setAttribute( 'aria-expanded', 'false' );
		b.classList.remove( 'is-open' );
		if ( b.hasAttribute( 'popover' ) ) { try { b.hidePopover(); } catch ( e ) {} b.removeAttribute( 'popover' ); }
		b.hidden = true;
		if ( back ) { w.focus(); clearTimeout( tOpen ); }
	}

	/* Mouse: a short wait before opening, and time to move onto the box, which stays open under the pointer. */
	document.addEventListener( 'pointerover', function ( e ) {
		touch = 'touch' === e.pointerType;
		if ( touch ) { return; }
		var w = near( e.target, WORD );
		if ( w ) {
			clearTimeout( tClose );
			if ( w !== cur ) { clearTimeout( tOpen ); tOpen = setTimeout( function () { open( w, 'hover' ); }, 120 ); }
		} else if ( near( e.target, BOX ) ) {
			clearTimeout( tClose );
		} else if ( cur && 'hover' === by ) {
			clearTimeout( tClose );
			tClose = setTimeout( close, 280 );
		} else {
			clearTimeout( tOpen );
		}
	} );
	document.addEventListener( 'pointerdown', function ( e ) { touch = 'touch' === e.pointerType; }, true );

	/* Tap or click: opens and closes; elsewhere it closes. */
	document.addEventListener( 'click', function ( e ) {
		var w = near( e.target, WORD );
		if ( w ) {
			if ( cur === w && ( 'click' === by || ( 'focus' === by && Date.now() - focusAt > 400 ) ) ) { close(); } else { open( w, 'click' ); by = 'click'; }
		} else if ( cur && ! near( e.target, BOX ) ) {
			close();
		}
	} );

	/* Keyboard. */
	document.addEventListener( 'focusin', function ( e ) {
		var w = near( e.target, WORD );
		if ( w ) {
			if ( w !== cur && skip !== w ) { focusAt = Date.now(); open( w, 'focus' ); }
			skip = null;
		} else if ( cur && ! near( e.target, BOX ) ) {
			close();
		}
	} );
	var skip = null;
	document.addEventListener( 'keydown', function ( e ) {
		var w = near( e.target, WORD ), link;
		if ( 'Escape' === e.key || 'Esc' === e.key ) {
			if ( cur ) {
				if ( near( document.activeElement, BOX ) ) { skip = cur; close( true ); } else { close(); }
				e.stopPropagation();
			}
			return;
		}
		if ( w && ( 'Enter' === e.key || ' ' === e.key ) ) {
			e.preventDefault();
			if ( cur === w ) { close(); } else { open( w, 'click' ); }
			return;
		}
		// Tab goes from the word to the link in its box and back, although the box is at the end of the page.
		if ( 'Tab' === e.key && cur ) {
			link = box.querySelector( 'a[href]' );
			if ( link && w === cur && ! e.shiftKey ) {
				e.preventDefault();
				by = 'focus';
				link.focus();
			} else if ( link && document.activeElement === link ) {
				skip = cur;
				w = cur;
				close( true );
				if ( e.shiftKey ) { e.preventDefault(); open( w, 'focus' ); }
				// going on: the browser moves from the word, focused again, to what follows it
			}
		}
	}, true );

	/* The text under a fixed box moves: follow it. */
	window.addEventListener( 'scroll', function ( e ) { if ( cur && ! ( e.target && e.target.nodeType === 1 && near( e.target, BOX ) ) ) { place(); } }, true );
	window.addEventListener( 'resize', function () { place(); } );

	/* ----- the A-Z list ----- */
	function plain( s ) {
		s = String( s || '' ).toLowerCase();
		return s.normalize ? s.normalize( 'NFKD' ).replace( /[\u0300-\u036f\u064b-\u0652\u0640]/g, '' ).normalize( 'NFC' ) : s;
	}
	function list( root ) {
		var form = root.querySelector( '.trrocket-wg-search' ), field = form && form.querySelector( 'input' );
		if ( ! field || form.getAttribute( 'data-ready' ) ) { return; }
		form.setAttribute( 'data-ready', '1' );
		form.hidden = false;
		var none = root.querySelector( '.trrocket-wg-none' ), rows = [], groups = Array.prototype.slice.call( root.querySelectorAll( '.trrocket-wg-group' ) );
		groups.forEach( function ( g ) {
			Array.prototype.forEach.call( g.querySelectorAll( '.trrocket-wg-item' ), function ( i ) {
				rows.push( { el: i, g: g, name: plain( i.getAttribute( 'data-find' ) ), all: plain( i.textContent ) } );
			} );
		} );
		function find() {
			var q = plain( field.value ).trim(), n = 0;
			groups.forEach( function ( g ) { g.trrN = 0; } );
			rows.forEach( function ( r ) {
				var ok = ! q || r.name.indexOf( q ) > -1 || r.all.indexOf( q ) > -1;
				r.el.hidden = ! ok;
				if ( ok ) { n++; r.g.trrN++; }
			} );
			groups.forEach( function ( g ) {
				g.hidden = ! g.trrN;
				var a = root.querySelector( '.trrocket-wg-letters a[href="#' + g.id + '"]' );
				if ( a ) { a.hidden = ! g.trrN; }
			} );
			none.hidden = n > 0;
		}
		field.addEventListener( 'input', find );
		form.addEventListener( 'submit', function ( e ) { e.preventDefault(); find(); } );
		if ( field.value ) { find(); }
	}
	function lists() { Array.prototype.forEach.call( document.querySelectorAll( '.trrocket-wg' ), list ); }
	if ( 'loading' === document.readyState ) { document.addEventListener( 'DOMContentLoaded', lists ); } else { lists(); }
} )();
