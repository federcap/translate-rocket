/**
 * TranslateRocket — «Translate without changing addresses» (1.8.92).
 *
 * The visitor stays on the address of the page. The script asks the site for the same address with
 * ?trr-view=xx (the page translated the usual way, on the server), and copies its texts onto the page the
 * visitor is looking at: text and a few attributes only, so the scripts of the theme keep working.
 * The choice is kept in the visitor's browser (localStorage), nothing on the server.
 */
( function () {
	'use strict';
	var C = window.TRRocketInPlace;
	if ( ! C || ! C.langs || ! window.fetch || ! window.DOMParser ) { return; }

	var KEY = 'trrInPlaceLang', root = document.documentElement, cur = '', busy = false;
	var ATTRS = [ 'title', 'alt', 'placeholder', 'aria-label', 'data-title', 'data-tooltip' ];
	var SKIP = { SCRIPT: 1, STYLE: 1, NOSCRIPT: 1, TEMPLATE: 1, IFRAME: 1, SVG: 1, svg: 1, CODE: 1, PRE: 1, TEXTAREA: 1 };

	function store( lang ) {
		try {
			if ( 'site' === C.mode ) {
				if ( lang ) { localStorage.setItem( KEY, lang ); } else { localStorage.removeItem( KEY ); }
			}
			if ( lang ) { sessionStorage.setItem( 'trrInPlace:' + location.pathname, lang ); } else { sessionStorage.removeItem( 'trrInPlace:' + location.pathname ); }
		} catch ( e ) {}
	}
	function stored() {
		var l = null;
		try { l = sessionStorage.getItem( 'trrInPlace:' + location.pathname ); } catch ( e ) {}
		if ( ! l && 'site' === C.mode ) { try { l = localStorage.getItem( KEY ); } catch ( e ) {} }
		return l && C.langs[ l ] ? l : '';
	}
	function show() {
		if ( window.trrInPlaceWait ) { clearTimeout( window.trrInPlaceWait ); }
		root.className = root.className.replace( /\s*trr-in-place-(wait|busy)/g, '' );
	}
	function viewUrl( lang, fresh ) {
		var u = new URL( location.href );
		u.hash = '';
		u.searchParams.set( C.param, lang );
		if ( fresh ) { u.searchParams.set( 'trr-nc', String( Date.now() ) ); }
		return u.toString();
	}

	/* The children that count: elements and text with something in it. */
	function kids( el ) {
		var out = [], n = el.firstChild;
		while ( n ) {
			if ( 1 === n.nodeType || ( 3 === n.nodeType && /\S/.test( n.nodeValue ) ) ) { out.push( n ); }
			n = n.nextSibling;
		}
		return out;
	}
	function sig( n ) {
		if ( 3 === n.nodeType ) { return '#t'; }
		var c = n.getAttribute( 'class' ) || '';
		// classes a script adds while the page lives (is-open, active, lazyloaded…) must not break the match
		return n.nodeName + '#' + ( n.id || '' ) + '.' + c.split( /\s+/ ).slice( 0, 2 ).join( '.' );
	}
	function attrs( a, b ) {
		var i, v;
		for ( i = 0; i < ATTRS.length; i++ ) {
			v = b.getAttribute( ATTRS[ i ] );
			if ( null !== v && a.hasAttribute( ATTRS[ i ] ) && a.getAttribute( ATTRS[ i ] ) !== v ) { a.setAttribute( ATTRS[ i ], v ); }
		}
		if ( 'INPUT' === a.nodeName && /^(submit|button|reset)$/i.test( a.type || '' ) && null !== b.getAttribute( 'value' ) && a.value !== b.getAttribute( 'value' ) ) {
			a.value = b.getAttribute( 'value' );
		}
		// «only these pages»: the rest of the site has its own addresses, the links go there
		if ( 'pages' === C.mode && 'A' === a.nodeName && b.getAttribute( 'href' ) && a.getAttribute( 'href' ) && ! a.closest( '.trrocket-switcher,.trrocket-dd,.trrocket-floating,.trrocket-menu-lang' ) ) {
			if ( a.getAttribute( 'href' ) !== b.getAttribute( 'href' ) ) { a.setAttribute( 'href', b.getAttribute( 'href' ) ); }
		}
	}
	/* Walk the two trees together. What does not match (something a script added) is left as it is. */
	function sync( a, b ) {
		var x = kids( a ), y = kids( b ), i = 0, j = 0, k, found;
		while ( i < x.length && j < y.length ) {
			if ( sig( x[ i ] ) === sig( y[ j ] ) ) {
				pair( x[ i ], y[ j ] );
				i++; j++;
				continue;
			}
			found = false;
			for ( k = 1; k <= 6 && j + k < y.length; k++ ) {
				if ( sig( x[ i ] ) === sig( y[ j + k ] ) ) { j += k; found = true; break; }
			}
			if ( found ) { continue; }
			for ( k = 1; k <= 6 && i + k < x.length; k++ ) {
				if ( sig( x[ i + k ] ) === sig( y[ j ] ) ) { i += k; found = true; break; }
			}
			if ( found ) { continue; }
			i++; j++;
		}
	}
	function pair( a, b ) {
		if ( 3 === a.nodeType ) {
			if ( a.nodeValue !== b.nodeValue ) {
				// keep the spaces around the text as the page has them
				var lead = /^\s*/.exec( a.nodeValue )[0], tail = /\s*$/.exec( a.nodeValue )[0];
				a.nodeValue = lead + b.nodeValue.replace( /^\s+|\s+$/g, '' ) + tail;
			}
			return;
		}
		// Our own switcher: taken whole from the translated page, so the language shown as current is the new one
		// and the site's own language becomes a link back (its clicks are handled on the document, nothing is lost).
		if ( a.classList && ( a.classList.contains( 'trrocket-switcher' ) || a.classList.contains( 'trrocket-dd' ) ) && a.className === b.className.replace( /\s+$/, '' ) ) {
			if ( a.innerHTML !== b.innerHTML ) { a.innerHTML = b.innerHTML; }
			return;
		}
		if ( SKIP[ a.nodeName ] || a.hasAttribute( 'data-no-translation' ) || 'trr-in-place-css' === a.id ) { return; }
		attrs( a, b );
		sync( a, b );
	}

	function apply( doc, lang ) {
		var t = doc.querySelector( 'title' );
		if ( t && t.textContent ) { document.title = t.textContent; }
		root.setAttribute( 'lang', doc.documentElement.getAttribute( 'lang' ) || lang );
		if ( C.langs[ lang ] && 'rtl' === C.langs[ lang ].dir ) { root.setAttribute( 'dir', 'rtl' ); } else if ( 'rtl' === root.getAttribute( 'dir' ) && ! C.rtl ) { root.removeAttribute( 'dir' ); }
		if ( doc.body && document.body ) { sync( document.body, doc.body ); }
		cur = lang;
		root.setAttribute( 'data-trr-in-place', lang );
		try { document.dispatchEvent( new CustomEvent( 'trrocket:in-place', { detail: { lang: lang } } ) ); } catch ( e ) {}
	}

	function load( lang, fresh ) {
		return fetch( viewUrl( lang, fresh ), { credentials: 'same-origin', headers: { 'X-Requested-With': 'TRRocketInPlace' } } )
			.then( function ( r ) { if ( ! r.ok ) { throw new Error( 'http ' + r.status ); } return r.text(); } )
			.then( function ( html ) {
				var doc = new DOMParser().parseFromString( html, 'text/html' ), m = doc.querySelector( 'meta[name="trr-view"]' );
				if ( ! m || m.getAttribute( 'content' ) !== lang ) {
					// a cache that ignores the query handed us the original page: ask once more, past it
					if ( ! fresh ) { return load( lang, true ); }
					throw new Error( 'not translated' );
				}
				return doc;
			} );
	}

	function translate( lang ) {
		if ( busy || ! C.langs[ lang ] ) { return; }
		busy = true;
		root.className += ' trr-in-place-busy';
		load( lang, false ).then( function ( doc ) {
			apply( doc, lang );
			store( lang );
		} ).catch( function () {
			// the page stays as it is, readable: better the original than nothing
			if ( ! cur ) { store( '' ); }
		} ).then( function () {
			busy = false;
			show();
		} );
	}

	function original() {
		store( '' );
		if ( cur ) {
			var u = new URL( location.href );
			u.hash = '';
			location.replace( u.toString() );
			if ( ! location.hash ) { location.reload(); }
		}
	}

	/* Which language does this link of the switcher lead to? */
	function langOf( a ) {
		var h, code, base;
		try { h = new URL( a.href, location.href ); } catch ( e ) { return null; }
		base = h.origin + h.pathname;
		for ( code in C.langs ) {
			if ( Object.prototype.hasOwnProperty.call( C.langs, code ) ) {
				if ( same( base, C.langs[ code ].url ) || same( base, C.langs[ code ].home ) ) { return code; }
			}
		}
		if ( same( base, C.self ) || same( base, C.home ) ) { return C.def; }
		return null;
	}
	function same( a, b ) {
		try { var u = new URL( b, location.href ); b = u.origin + u.pathname; } catch ( e ) { return false; }
		return a.replace( /\/+$/, '' ) === b.replace( /\/+$/, '' );
	}

	document.addEventListener( 'click', function ( e ) {
		if ( e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey ) { return; }
		var a = e.target && e.target.closest ? e.target.closest( 'a[href]' ) : null;
		if ( ! a || ! a.closest( '.trrocket-switcher,.trrocket-dd,.trrocket-dd-menu,.trrocket-floating,.trrocket-footer-row,.menu-item,.wp-block-navigation-item,[data-trr-switcher]' ) ) { return; }
		// a menu entry counts only when it is a language of the switcher
		if ( ! a.closest( '.trrocket-switcher,.trrocket-dd,.trrocket-dd-menu,.trrocket-floating,.trrocket-footer-row,[data-trr-switcher]' ) && ! a.querySelector( '.trrocket-menu-lang' ) ) { return; }
		var lang = langOf( a );
		if ( null === lang ) { return; }
		e.preventDefault();
		if ( lang === C.def ) { original(); } else if ( lang !== cur ) { translate( lang ); }
	}, true );

	// A language already chosen (here or, «only these pages», on the address that sent the visitor here).
	var m = new RegExp( '#' + C.param + '=([a-z-]{2,5})' ).exec( location.hash ), first = m && C.langs[ m[1] ] ? m[1] : stored();
	if ( m ) {
		try { history.replaceState( null, '', location.pathname + location.search ); } catch ( e ) {}
	}
	if ( first ) { translate( first ); } else { show(); }

	window.TRRocketInPlaceGo = function ( lang ) { if ( lang === C.def ) { original(); } else { translate( lang ); } };
} )();
