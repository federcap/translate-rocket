/**
 * TranslateRocket — «Suggest a better translation»: the visitor's side.
 *
 * The page has only an empty box with a few settings, the same for everyone. This script puts the button there; at the
 * first press it asks this very page which of the sentences it shows can be improved, and lets the visitor choose one with
 * the mouse, a finger or the keyboard. Whatever comes from the server is written as text, never as HTML.
 */
( function () {
	'use strict';
	var box = document.getElementById( 'trrocket-suggest' ), root = document.documentElement, C;
	if ( ! box || ! window.fetch || ! window.URLSearchParams || ! window.TextEncoder ) { return; }
	try { C = JSON.parse( box.getAttribute( 'data-cfg' ) ); } catch ( e ) { return; }

	var BLANKS = /[\s\u00a0\u1680\u2000-\u200b\u2028\u2029\u202f\u205f\u3000\ufeff]+/g;
	var SKIP = 'script,style,noscript,template,textarea,select,iframe,svg,code,pre,#wpadminbar,#trrocket-suggest,[data-no-translation],[translate="no"],.notranslate,.skiptranslate,.trrocket-switcher,.trrocket-dd';
	var W = {}, lang = '', open = false, picking = false, hits = [], at = -1, panel, button, pick = null, busy = false;

	/* ---- small tools ---- */
	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) { n.className = cls; }
		if ( undefined !== text ) { n.textContent = text; }
		if ( 'button' === tag ) { n.type = 'button'; }
		return n;
	}
	function add( parent ) {
		for ( var i = 1; i < arguments.length; i++ ) { if ( arguments[ i ] ) { parent.appendChild( arguments[ i ] ); } }
		return parent;
	}
	function empty( n ) { while ( n.firstChild ) { n.removeChild( n.firstChild ); } }
	var table = null;
	function number( s ) {
		var b = new TextEncoder().encode( s ), c = -1, i, k;
		if ( ! table ) {
			table = [];
			for ( i = 0; i < 256; i++ ) { c = i; for ( k = 0; k < 8; k++ ) { c = c & 1 ? 3988292384 ^ ( c >>> 1 ) : c >>> 1; } table[ i ] = c; }
			c = -1;
		}
		for ( i = 0; i < b.length; i++ ) { c = table[ ( c ^ b[ i ] ) & 255 ] ^ ( c >>> 8 ); }
		return ( '0000000' + ( ( c ^ -1 ) >>> 0 ).toString( 16 ) ).slice( -8 );
	}
	function ask( what, data ) {
		var u = new URL( location.href ), p = new URLSearchParams();
		u.hash = '';
		if ( ! C.lang ) { u.searchParams.set( C.view, lang ); } // the language is changed on the page: the address does not say it
		p.set( 'trr_suggest', what );
		Object.keys( data ).forEach( function ( k ) { p.set( 'trr_' + k, data[ k ] ); } );
		return fetch( u.toString(), { method: 'POST', body: p, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } } ).then( function ( r ) { return r.json(); } ).catch( function () { return { error: 'e_error' }; } );
	}

	/* ---- the sentences of the page ---- */
	function words( n ) { // the text of an element as a reader sees it, without scripts
		var t = '', c = n.firstChild;
		while ( c ) {
			if ( 3 === c.nodeType ) { t += c.nodeValue; } else if ( 1 === c.nodeType && ! /^(SCRIPT|STYLE|NOSCRIPT|TEMPLATE|TEXTAREA)$/.test( c.nodeName ) ) { t += words( c ); }
			c = c.nextSibling;
		}
		return t;
	}
	function scan() {
		var out = [], all = document.body.querySelectorAll( '*' ), i, n, t, c, own;
		function put( node, text, whole ) {
			var k = text.replace( BLANKS, '' );
			if ( k && k.length <= C.text && /\p{L}/u.test( k ) ) { out.push( { el: node, n: number( k ), text: text, whole: whole } ); }
		}
		for ( i = 0; i < all.length; i++ ) {
			n = all[ i ];
			if ( ! n.firstChild || ! n.getClientRects().length || n.closest( SKIP ) ) { continue; }
			if ( n.textContent.length > C.text * 3 ) { t = null; } else { t = words( n ); }
			own = [];
			for ( c = n.firstChild; c; c = c.nextSibling ) { if ( 3 === c.nodeType && /\S/.test( c.nodeValue ) ) { own.push( c.nodeValue ); } }
			if ( null !== t && ( own.length || 1 < n.childNodes.length ) ) { put( n, t, true ); }
			if ( own.length && ( 1 < own.length || own[0] !== t ) ) { own.forEach( function ( x ) { put( n, x, false ); } ); }
		}
		return out;
	}
	/* Only what the server knows; a whole sentence wins over the pieces inside it, the inner of two equal boxes over the outer. */
	function keep( list, ok ) {
		var yes = {}, seen = [];
		ok.forEach( function ( n ) { yes[ n ] = 1; } );
		list = list.filter( function ( h ) { return yes[ h.n ]; } );
		list.forEach( function ( h, i ) {
			var j, o;
			for ( j = 0; j < list.length; j++ ) {
				o = list[ j ];
				if ( i === j || o.el === h.el && ( ! o.whole || h.whole ) ) { continue; }
				if ( o.whole && o.el.contains( h.el ) && o.n !== h.n ) { return; }
				if ( o.n === h.n && o.el !== h.el && h.el.contains( o.el ) ) { return; }
			}
			seen.push( h );
		} );
		return seen;
	}
	function mark( on ) {
		hits.forEach( function ( h ) { h.el.classList.toggle( 'trrsg-can', on ); if ( ! on ) { h.el.classList.remove( 'trrsg-on' ); } } );
		root.classList.toggle( 'trrsg-picking', on );
		picking = on;
	}
	function go( i, scroll ) {
		if ( ! hits.length ) { return; }
		if ( hits[ at ] ) { hits[ at ].el.classList.remove( 'trrsg-on' ); }
		at = ( i + hits.length ) % hits.length;
		hits[ at ].el.classList.add( 'trrsg-on' );
		if ( scroll ) { hits[ at ].el.scrollIntoView( { block: 'center', behavior: matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } ); }
		var q = panel.querySelector( '.trrsg-quote' ), b = panel.querySelector( '.trrsg-choose' );
		q.textContent = hits[ at ].text.replace( /\s+/g, ' ' ).trim();
		q.hidden = false;
		b.disabled = false;
	}
	function hitOf( node, x, y ) {
		var i, h, best = -1, r, k;
		for ( i = 0; i < hits.length; i++ ) {
			h = hits[ i ];
			if ( h.el !== node && ! h.el.contains( node ) ) { continue; }
			if ( ! h.whole ) { // one of the texts written straight in this element: the one under the finger
				if ( h.el !== node ) { continue; }
				r = null;
				for ( k = h.el.firstChild; k; k = k.nextSibling ) { if ( 3 === k.nodeType && k.nodeValue === h.text ) { r = document.createRange(); r.selectNodeContents( k ); break; } }
				if ( r && ! Array.prototype.some.call( r.getClientRects(), function ( q ) { return x >= q.left - 4 && x <= q.right + 4 && y >= q.top - 4 && y <= q.bottom + 4; } ) ) { continue; }
			}
			if ( best < 0 || hits[ best ].el.contains( h.el ) ) { best = i; }
		}
		return best;
	}

	/* ---- the panel ---- */
	function frame() {
		var L = C.langs[ lang ], head = el( 'div', 'trrsg-head' ), x = el( 'button', 'trrsg-x' );
		panel = el( 'div', 'trrsg-panel' );
		panel.id = 'trrsg-panel';
		panel.setAttribute( 'role', 'dialog' );
		panel.setAttribute( 'aria-labelledby', 'trrsg-t' );
		panel.setAttribute( 'lang', lang );
		panel.setAttribute( 'dir', L.dir );
		x.setAttribute( 'aria-label', W.close || 'Close' );
		x.appendChild( el( 'span', '', '\u00d7' ) );
		x.addEventListener( 'click', close );
		var t = el( 'h2', 'trrsg-t', W.title || L.btn );
		t.id = 'trrsg-t';
		t.tabIndex = -1;
		add( head, t, x );
		add( panel, head, el( 'div', 'trrsg-body' ), status() );
		box.appendChild( panel );
	}
	function status() {
		var s = el( 'p', 'trrsg-say' );
		s.setAttribute( 'role', 'status' );
		s.setAttribute( 'aria-live', 'polite' );
		return s;
	}
	function say( text, bad ) {
		var s = panel.querySelector( '.trrsg-say' );
		s.textContent = text || '';
		s.classList.toggle( 'is-bad', !! bad );
	}
	function body() { var b = panel.querySelector( '.trrsg-body' ); empty( b ); say( '' ); return b; }

	function stepPick() {
		var b = body(), row = el( 'div', 'trrsg-row' ), prev = el( 'button', 'trrsg-b', '' ), next = el( 'button', 'trrsg-b', '' ), ok = el( 'button', 'trrsg-b trrsg-main trrsg-choose', W.choose ), q = el( 'p', 'trrsg-quote' );
		pick = null;
		panel.classList.add( 'is-pick' );
		if ( ! hits.length ) { say( W.none ); return; }
		add( prev, el( 'span', 'trrsg-ar', '\u2191' ) );
		add( next, el( 'span', 'trrsg-ar', '\u2193' ) );
		prev.setAttribute( 'aria-label', W.prev );
		next.setAttribute( 'aria-label', W.next );
		prev.title = W.prev;
		next.title = W.next;
		q.hidden = true;
		q.setAttribute( 'aria-live', 'polite' );
		ok.disabled = true;
		prev.addEventListener( 'click', function () { go( at < 0 ? hits.length - 1 : at - 1, true ); } );
		next.addEventListener( 'click', function () { go( at + 1, true ); } );
		ok.addEventListener( 'click', function () { choose( at ); } );
		add( b, el( 'p', 'trrsg-p', W.pick ), q, add( row, prev, next, ok ) );
		mark( true );
		if ( at >= 0 && hits[ at ] ) { go( at, false ); }
	}
	function choose( i ) {
		if ( busy || ! hits[ i ] ) { return; }
		busy = true;
		go( i, false );
		panel.classList.add( 'is-busy' );
		ask( 'find', { text: hits[ i ].text } ).then( function ( r ) {
			busy = false;
			if ( ! open ) { return; }
			panel.classList.remove( 'is-busy' );
			if ( ! r || ! r.sign ) { say( W[ r && r.error ] || W.e_error, true ); return; }
			pick = r;
			mark( false );
			hits[ i ].el.classList.add( 'trrsg-on' );
			stepWrite();
		} );
	}
	function text( label, value, l, dir ) {
		var d = el( 'div', 'trrsg-f' ), p = el( 'p', 'trrsg-text', value );
		if ( l ) { p.setAttribute( 'lang', l ); p.setAttribute( 'dir', dir ); }
		return add( d, el( 'p', 'trrsg-l', label ), p );
	}
	function field( id, label, input ) {
		var d = el( 'div', 'trrsg-f' ), l = el( 'label', 'trrsg-l', label );
		l.htmlFor = id;
		input.id = id;
		return add( d, l, input );
	}
	function stepWrite() {
		var b = body(), f = el( 'form', 'trrsg-form' ), a = el( 'textarea', 'trrsg-in' ), n = el( 'input', 'trrsg-in' ), w = el( 'input' ), trap = el( 'div', 'trrsg-web' ), send = el( 'button', 'trrsg-b trrsg-main', W.send ), back = el( 'button', 'trrsg-b', W.back ), hint = null;
		panel.classList.remove( 'is-pick' );
		f.noValidate = true;
		a.rows = 3;
		a.value = pick.now;
		a.maxLength = C.text;
		n.type = 'text';
		n.maxLength = C.note;
		n.autocomplete = 'off';
		w.type = 'text';
		w.name = 'website';
		w.tabIndex = -1;
		w.autocomplete = 'off';
		trap.setAttribute( 'aria-hidden', 'true' );
		add( trap, w );
		send.type = 'submit';
		if ( pick.marks ) {
			hint = el( 'p', 'trrsg-hint', W.marks );
			hint.id = 'trrsg-hint';
			a.setAttribute( 'aria-describedby', 'trrsg-hint' );
		}
		add( f, text( W.original, pick.original, pick.from[0], pick.from[1] ), text( W.now, pick.now || W.missing ), field( 'trrsg-a', W.mine, a ), hint, field( 'trrsg-n', W.note, n ), trap,
			el( 'p', 'trrsg-hint', W.privacy ), add( el( 'div', 'trrsg-row' ), send, back ) );
		back.addEventListener( 'click', function () { hits.forEach( function ( h ) { h.el.classList.remove( 'trrsg-on' ); } ); stepPick(); panel.querySelector( '.trrsg-t' ).focus(); } );
		f.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( busy ) { return; }
			busy = true;
			panel.classList.add( 'is-busy' );
			a.removeAttribute( 'aria-invalid' );
			n.removeAttribute( 'aria-invalid' );
			ask( 'send', { id: pick.id, time: pick.time, sign: pick.sign, text: a.value, note: n.value, website: w.value } ).then( function ( r ) {
				busy = false;
				if ( ! open ) { return; }
				panel.classList.remove( 'is-busy' );
				if ( r && r.thanks ) { stepThanks(); return; }
				say( W[ r && r.error ] || W.e_error, true );
				if ( r && r.field ) { ( 'note' === r.field ? n : a ).setAttribute( 'aria-invalid', 'true' ); ( 'note' === r.field ? n : a ).focus(); }
				panel.querySelector( '.trrsg-say' ).scrollIntoView( { block: 'nearest' } );
			} );
		} );
		// An error is about what was sent: it goes away as soon as the text is corrected.
		f.addEventListener( 'input', function ( e ) { if ( e.target.hasAttribute( 'aria-invalid' ) ) { e.target.removeAttribute( 'aria-invalid' ); say( '' ); } } );
		b.appendChild( f );
		a.focus( { preventScroll: true } );
		b.scrollTop = 0;
	}
	function stepThanks() {
		var b = body(), more = el( 'button', 'trrsg-b', W.back ), end = el( 'button', 'trrsg-b trrsg-main', W.close );
		hits.forEach( function ( h ) { h.el.classList.remove( 'trrsg-on' ); } );
		at = -1;
		more.addEventListener( 'click', function () { stepPick(); panel.querySelector( '.trrsg-t' ).focus(); } );
		end.addEventListener( 'click', close );
		add( b, add( el( 'div', 'trrsg-row' ), end, more ) );
		say( W.thanks );
		b.parentNode.insertBefore( panel.querySelector( '.trrsg-say' ), b );
		end.focus();
	}

	/* ---- open and close ---- */
	function start() {
		if ( open ) { close(); return; }
		open = true;
		at = -1;
		button.setAttribute( 'aria-expanded', 'true' );
		if ( ! document.getElementById( 'trrsg-css' ) ) {
			var css = el( 'link' );
			css.id = 'trrsg-css';
			css.rel = 'stylesheet';
			css.href = C.css;
			css.onload = css.onerror = load;
			document.head.appendChild( css );
		} else { load(); }
	}
	function load() {
		var found = scan(), all = {}, l = lang;
		found.forEach( function ( h ) { all[ h.n ] = 1; } );
		ask( 'open', { numbers: Object.keys( all ).slice( 0, C.max ).join( ',' ) } ).then( function ( r ) {
			if ( ! open || l !== lang ) { return; }
			r = r || {};
			W = r.words || W;
			hits = keep( found, r.ok || [] );
			frame();
			box.classList.add( 'is-open' );
			if ( r.ok ) { stepPick(); } else { say( W[ r.error ] || W.e_error || '\u2026', true ); }
			panel.querySelector( '.trrsg-t' ).focus( { preventScroll: true } );
		} );
	}
	function close() {
		if ( ! open ) { return; }
		mark( false );
		open = false;
		busy = false;
		hits = [];
		if ( panel ) { box.removeChild( panel ); panel = null; }
		box.classList.remove( 'is-open' );
		button.setAttribute( 'aria-expanded', 'false' );
		button.focus( { preventScroll: true } );
	}

	document.addEventListener( 'click', function ( e ) {
		if ( ! picking || box.contains( e.target ) ) { return; }
		// While choosing, a link of the page does not leave it.
		e.preventDefault();
		e.stopPropagation();
		var i = hitOf( e.target, e.clientX, e.clientY );
		if ( i < 0 ) { say( W.not ); return; }
		say( '' );
		choose( i );
	}, true );
	document.addEventListener( 'keydown', function ( e ) {
		if ( open && ( 'Escape' === e.key || 'Esc' === e.key ) ) { e.stopPropagation(); close(); }
	} );

	/* ---- the button ---- */
	function lift() { // not on top of the language switcher or the chat in the same corner
		box.style.bottom = '';
		var a = button.getBoundingClientRect(), up = 0;
		Array.prototype.forEach.call( document.querySelectorAll( '.trrocket-floating,.trrc:not(.trrc-inline),[data-trrocket="offline-bar"]' ), function ( n ) {
			var b = n.getBoundingClientRect();
			if ( b.width && b.left < a.right + 8 && b.right > a.left - 8 && b.top < a.bottom + 8 && b.bottom > a.top - 8 ) { up = Math.max( up, window.innerHeight - b.top + 8 ); }
		} );
		if ( up && up < window.innerHeight / 2 ) { box.style.bottom = up + 'px'; }
	}
	function show( l ) {
		lang = l;
		if ( open ) { close(); }
		empty( box );
		if ( ! C.langs[ l ] ) { box.hidden = true; return; }
		var i = el( 'span' );
		button = el( 'button', 'trrsg-open' );
		button.setAttribute( 'aria-expanded', 'false' );
		button.setAttribute( 'aria-label', C.langs[ l ].btn );
		button.title = C.langs[ l ].btn;
		button.setAttribute( 'lang', l );
		button.setAttribute( 'dir', C.langs[ l ].dir );
		i.setAttribute( 'aria-hidden', 'true' );
		i.className = 'trrsg-ico';
		i.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M4 5h16v11H11l-4.5 3.5V16H4z"/><path d="M9 12.6l.4-2 4.3-4.1 1.6 1.6-4.3 4.1z" stroke-width="1.5"/></svg>';
		add( button, i, el( 'span', 'trrsg-name', C.langs[ l ].btn ) );
		button.addEventListener( 'click', start );
		box.appendChild( button );
		box.className = box.className.replace( /\s*trrsg-(start|end)/g, '' ) + ' trrsg-' + C.side;
		// The page may be read from right to left while the box is one of ours: the corner follows the page's language.
		box.setAttribute( 'dir', C.langs[ l ].dir );
		box.hidden = false;
		lift();
	}
	var st = el( 'style' );
	st.id = 'trrsg-base';
	st.textContent = '.trrocket-suggest[hidden]{display:none!important}.trrocket-suggest{position:fixed;bottom:16px;z-index:99980;margin:0;padding:0;max-width:calc(100vw - 32px)}.trrocket-suggest.trrsg-start{inset-inline-start:16px}.trrocket-suggest.trrsg-end{inset-inline-end:16px}'
		+ '.trrocket-suggest .trrsg-open{all:unset;box-sizing:border-box;display:inline-flex;align-items:center;gap:7px;min-height:44px;min-width:44px;padding:6px 13px;border:1px solid #c9ccd3;border-radius:22px;background:#fff;color:#2c3038;font:500 13px/1.3 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;cursor:pointer;box-shadow:0 1px 5px rgba(0,0,0,.14)}'
		+ '.trrocket-suggest .trrsg-open:hover{border-color:#4f46e5;color:#3a33b5}.trrocket-suggest .trrsg-open:focus-visible{outline:3px solid #4f46e5;outline-offset:2px}.trrocket-suggest .trrsg-ico{display:flex}.trrocket-suggest.is-open .trrsg-open{display:none}'
		+ '@media(max-width:600px){.trrocket-suggest .trrsg-name{display:none}.trrocket-suggest .trrsg-open{padding:0;justify-content:center;border-radius:50%}}@media print{.trrocket-suggest{display:none!important}}';
	document.head.appendChild( st );
	if ( C.lang ) { show( C.lang ); } else {
		document.addEventListener( 'trrocket:in-place', function ( e ) { show( e.detail && e.detail.lang || '' ); } );
		if ( root.getAttribute( 'data-trr-in-place' ) ) { show( root.getAttribute( 'data-trr-in-place' ) ); }
	}
	window.addEventListener( 'load', function () { if ( button && ! open ) { lift(); } } );
	window.addEventListener( 'resize', function () { if ( button && ! open ) { lift(); } } );
} )();
