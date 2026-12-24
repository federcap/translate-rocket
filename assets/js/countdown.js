/* TranslateRocket — the countdown. One date for everybody, written in the page as a UTC moment; the words and their
   plurals come from the browser (Intl), in the language of the page. trrocketCountdown.scan( node ) starts the ones in
   a piece of page added later (the previews use it). */
( function () {
	'use strict';
	if ( window.trrocketCountdown ) { return; }
	var UNITS = [ 'day', 'hour', 'minute', 'second' ], SIZE = { day: 86400, hour: 3600, minute: 60, second: 1 };
	var list = [], timer = 0;
	var motion = window.matchMedia ? window.matchMedia( '(prefers-reduced-motion: reduce)' ) : null;
	function still() { return !! ( motion && motion.matches ); }

	/* A language the browser does not know falls back to the page's, then to English. */
	function format( make, lang, options ) {
		var tries = [ lang, document.documentElement.lang, 'en' ];
		for ( var i = 0; i < tries.length; i++ ) {
			try { if ( tries[ i ] ) { return new Intl[ make ]( tries[ i ], options ); } } catch ( e ) {}
		}
		return null;
	}
	function unit( lang, u, width ) {
		return format( 'NumberFormat', lang, { style: 'unit', unit: u, unitDisplay: width, useGrouping: false } );
	}
	/* «days» for this number: the plural changes with it. */
	function word( f, n ) {
		var w = '', all = '';
		f.formatToParts( n ).forEach( function ( p ) {
			if ( 'unit' === p.type ) { w += p.value; }
			if ( 'integer' !== p.type ) { all += p.value; }
		} );
		return ( w || all ).trim();
	}

	function Count( el ) {
		this.el = el;
		this.at = Number( el.getAttribute( 'data-at' ) );
		this.style = el.getAttribute( 'data-style' );
		this.seconds = '1' === el.getAttribute( 'data-seconds' );
		this.box = el.querySelector( '.trrocket-cd-n' );
		this.whole = el.querySelector( '.trrocket-cd-text[data-whole]' );
		this.door = el.hasAttribute( 'data-door' );
		// A page that opens at a time is never cached: there the server's clock corrects a visitor's wrong one.
		this.skew = this.door ? Number( el.getAttribute( 'data-now' ) ) - Math.floor( Date.now() / 1000 ) : 0;
		this.born = document.documentElement.lang || '';
		this.speak();
	}
	Count.prototype = {
		/* The language it was written in — or the page's, when that is changed without changing address. */
		speak: function () {
			var c = this, page = document.documentElement.lang || '';
			c.lang = page && page !== c.born ? page : c.el.getAttribute( 'data-lang' );
			c.long = {};
			c.names = {};
			UNITS.forEach( function ( u ) { c.long[ u ] = unit( c.lang, u, 'long' ); } );
			// «δευτερόλεπτα» does not fit under two digits: then the short names, for all four.
			var wide = UNITS.some( function ( u ) { return c.long[ u ] && word( c.long[ u ], 5 ).length > 9; } );
			UNITS.forEach( function ( u ) { c.names[ u ] = wide ? unit( c.lang, u, 'short' ) : c.long[ u ]; } );
			c.digits = format( 'NumberFormat', c.lang, { minimumIntegerDigits: 2, useGrouping: false } );
			var when = format( 'DateTimeFormat', c.lang, { dateStyle: 'long', timeStyle: 'short' } );
			var text = when ? when.format( new Date( c.at * 1000 ) ) : '';
			if ( text ) {
				Array.prototype.forEach.call( c.el.querySelectorAll( '.trrocket-cd-date time' ), function ( t ) { t.textContent = text; } );
				if ( c.box && ! c.many() ) { c.box.title = text; }
			}
			c.pieces = null;
		},
		many: function () { return [ 'boxes', 'minimal', 'flip', 'rings' ].indexOf( this.style ) >= 0; },
		draw: function () {
			var c = this, left = c.at - c.skew - Math.floor( Date.now() / 1000 );
			if ( left <= 0 ) { c.over(); return false; }
			if ( ! c.box || ! c.long.day ) { return true; } // a browser too old for the words: the date stays
			var t = c.seconds ? left : Math.ceil( left / 60 ) * 60, n = {};
			UNITS.forEach( function ( u ) { n[ u ] = Math.floor( t / SIZE[ u ] ); t -= n[ u ] * SIZE[ u ]; } );
			var show = UNITS.filter( function ( u ) { return ( 'second' !== u || c.seconds ) && ( 'day' !== u || n.day > 0 ); } );
			if ( c.many() ) { c.blocks( show, n ); } else { c.line( show, n ); }
			c.el.classList.add( 'is-on' );
			return true;
		},
		blocks: function ( show, n ) {
			var c = this, key = show.join();
			if ( ! c.pieces || c.pieces.key !== key ) {
				c.box.textContent = '';
				c.pieces = { key: key };
				show.forEach( function ( u ) {
					var d = document.createElement( 'span' ), b = document.createElement( 'b' ), s = document.createElement( 'span' );
					d.className = 'trrocket-cd-u';
					d.appendChild( b );
					d.appendChild( document.createTextNode( ' ' ) );
					d.appendChild( s );
					c.box.appendChild( d );
					c.pieces[ u ] = { b: b, s: s, n: -1 };
				} );
			}
			show.forEach( function ( u ) {
				var p = c.pieces[ u ], first = p.n < 0, w;
				if ( p.n === n[ u ] ) { return; }
				p.n = n[ u ];
				p.b.textContent = c.digits.format( n[ u ] );
				w = word( c.names[ u ], n[ u ] );
				if ( p.s.textContent !== w ) { p.s.textContent = w; }
				if ( still() ) { return; }
				if ( 'rings' === c.style ) {
					p.b.style.setProperty( '--p', Math.min( 100, 100 * n[ u ] / { day: Math.max( 30, n.day ), hour: 24, minute: 60, second: 60 }[ u ] ) + '%' );
				}
				if ( 'flip' === c.style && ! first && p.b.animate ) {
					p.b.animate( [ { transform: 'perspective(12em) rotateX(80deg)' }, { transform: 'none' } ], { duration: 260, easing: 'ease-out' } );
				}
			} );
		},
		/* «3 days 14 hours 25 minutes»: from the first that is not zero, two or three of them. */
		line: function ( show, n ) {
			var c = this, i = 0, many = 'card' === c.style || 'badge' === c.style ? 2 : 3;
			while ( i < show.length - 1 && 0 === n[ show[ i ] ] ) { i++; }
			var text = show.slice( i, i + many ).map( function ( u ) { return c.long[ u ].format( n[ u ] ); } ).join( ' ' );
			if ( c.whole ) { c.sentence( text ); } else if ( c.box.textContent !== text ) { c.box.textContent = text; }
		},
		/* «The new menu opens in {count}.»: read every time, it may have been translated meanwhile. */
		sentence: function ( text ) {
			var c = this, m = c.whole.textContent.match( /^([^{\uff5b]*)[{\uff5b][^}\uff5d]*[}\uff5d]([\s\S]*)$/ ) || [ '', c.whole.textContent + ' ', '' ];
			if ( ! c.parts ) {
				c.box.textContent = '';
				c.parts = [ document.createTextNode( '' ), document.createElement( 'b' ), document.createTextNode( '' ) ].map( function ( n ) { return c.box.appendChild( n ); } );
			}
			[ m[ 1 ], text, m[ 2 ] ].forEach( function ( t, i ) { if ( c.parts[ i ].textContent !== t ) { c.parts[ i ].textContent = t; } } );
		},
		over: function () {
			var c = this, end = c.el.querySelector( '.trrocket-cd-end' );
			if ( c.door ) { c.open(); return; }
			c.el.classList.add( 'is-over' );
			Array.prototype.forEach.call( c.el.querySelectorAll( '.trrocket-cd-text,.trrocket-cd-n,.trrocket-cd-date' ), function ( x ) { x.hidden = true; } );
			if ( end ) { end.hidden = false; } else { c.el.hidden = true; }
		},
		/* The page opens: ask for it, not all in the same second. If the server still answers with this page (the text was
		   changed at the last minute and is being translated), ask again, each time after a longer while. */
		open: function () {
			var key = 'trrCd' + this.at, n = 0;
			try {
				n = Number( sessionStorage.getItem( key ) ) || 0;
				sessionStorage.setItem( key, n + 1 );
			} catch ( e ) { n = 4; }
			this.el.classList.add( 'is-opening' );
			setTimeout( function () {
				function go() { location.reload(); }
				if ( ! n || ! window.fetch ) { go(); return; }
				// Some cache in between may be keeping this page: an address it has never seen goes past it.
				var u = location.href.split( '#' )[ 0 ];
				fetch( u + ( u.indexOf( '?' ) < 0 ? '?' : '&' ) + 'trr_open=' + Date.now(), { cache: 'no-store' } ).then( go, go );
			}, 1000 * ( n ? Math.min( 300, 10 * Math.pow( 2, n - 1 ) ) * ( 0.7 + 0.6 * Math.random() ) : 0.5 + 4.5 * Math.random() ) );
		}
	};

	function tick() {
		clearTimeout( timer );
		if ( document.hidden ) { return; }
		list = list.filter( function ( c ) { return c.el.isConnected && c.draw(); } );
		if ( list.length ) { timer = setTimeout( tick, 1003 - Date.now() % 1000 ); }
	}

	/* The strip goes first in the page, where it is seen; without JavaScript it stays where it was written. */
	function toTop( el ) {
		var body = document.body;
		if ( ! el.hasAttribute( 'data-top' ) || el.ownerDocument !== document || document.querySelector( '.trr-cd-preview,.block-editor-page' ) ) { return; }
		el.removeAttribute( 'data-top' );
		body.insertBefore( el, body.firstChild );
	}

	function scan( root ) {
		Array.prototype.forEach.call( ( root || document ).querySelectorAll( '.trrocket-cd[data-at]:not(.is-over)' ), function ( el ) {
			if ( el.trrCd ) { return; }
			el.trrCd = new Count( el );
			toTop( el );
			list.push( el.trrCd );
		} );
		tick();
	}

	window.trrocketCountdown = { scan: scan };
	document.addEventListener( 'visibilitychange', tick );
	if ( window.MutationObserver ) {
		new MutationObserver( function () {
			list.forEach( function ( c ) { c.speak(); } );
			tick();
		} ).observe( document.documentElement, { attributes: true, attributeFilter: [ 'lang' ] } );
	}
	if ( 'loading' === document.readyState ) { document.addEventListener( 'DOMContentLoaded', function () { scan(); } ); } else { scan(); }
}() );
