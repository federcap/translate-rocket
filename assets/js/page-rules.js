/* TranslateRocket — «Find and replace», Advanced: the form of a rule and the list. The server cleans, checks and draws. */
( function () {
	'use strict';
	var C = window.TRRocketRules, F = window.TRRocketFR, form = document.getElementById( 'trr-pr-form' );
	if ( ! C || ! form ) { return; }
	var T = C.i18n, pages = [], busy = false;
	function el( id ) { return document.getElementById( id ); }
	var text = el( 'trr-pr-html' ), errore = el( 'trr-pr-error' ), result = el( 'trr-pr-result' ), list = el( 'trr-pr-list' );
	var q = el( 'trr-pr-page-q' ), box = el( 'trr-pr-pages' ), chosen = el( 'trr-pr-chosen' );

	function post( what, extra, conf ) {
		var c = conf || C, d = new FormData();
		d.append( 'action', c.action );
		d.append( 'nonce', c.nonce );
		d.append( 'do', what );
		Object.keys( extra || {} ).forEach( function ( k ) { d.append( k, extra[ k ] ); } );
		return fetch( c.ajax, { method: 'POST', credentials: 'same-origin', body: d } ).then( function ( r ) {
			return r.text().then( function ( t ) {
				var j = null;
				try { j = JSON.parse( t ); } catch ( e ) { /* a page of the server, not our answer */ }
				if ( ! j || typeof j !== 'object' ) { throw { text: T.site.replace( '%s', 'HTTP ' + r.status ) }; }
				if ( ! j.success ) { throw { text: ( j.data && j.data.error ) || '?' }; }
				return j.data;
			} );
		}, function ( e ) { throw { text: T.site.replace( '%s', ( e && e.message ) || '?' ) }; } );
	}
	function say( e ) {
		errore.firstElementChild.textContent = e ? ( e.text || String( e.message || e ) ) : '';
		errore.hidden = ! e;
		if ( e ) { errore.scrollIntoView( { block: 'center' } ); }
	}
	function lock( on ) {
		busy = on;
		[ 'trr-pr-try', 'trr-pr-on', 'trr-pr-off' ].forEach( function ( i ) { el( i ).disabled = on; } );
	}
	function ask( what, extra, then ) {
		if ( busy ) { return; }
		say( null ); lock( true );
		post( what, extra ).then( function ( d ) {
			lock( false );
			result.innerHTML = d.html || '';
			if ( typeof d.list === 'string' ) { list.innerHTML = d.list; }
			if ( then ) { then( d ); }
		} ).catch( function ( e ) { lock( false ); say( e ); } );
	}

	/* ---- the text: a button works on what is selected, or on the words found */
	function wrap( before, after ) {
		var a = text.selectionStart, b = text.selectionEnd, v = text.value, mid = v.slice( a, b );
		if ( ! mid && ! v.trim() ) { a = 0; b = v.length; mid = '{word}'; }
		if ( ! mid ) { a = 0; b = v.length; mid = v; } // nothing selected: the whole text
		text.value = v.slice( 0, a ) + before + mid + after + v.slice( b );
		text.focus();
		text.setSelectionRange( a + before.length, a + before.length + mid.length );
	}
	function open( id, on ) {
		form.querySelectorAll( '[data-open]' ).forEach( function ( b ) {
			var show = on && b.getAttribute( 'data-open' ) === id;
			b.setAttribute( 'aria-expanded', show ? 'true' : 'false' );
			el( b.getAttribute( 'data-open' ) ).hidden = ! show;
		} );
		if ( on ) { el( id ).querySelector( 'input' ).focus(); }
	}
	function escape( s ) { return s.replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ); }
	function link() {
		var u = el( 'trr-pr-url' ).value.trim();
		if ( ! u ) { el( 'trr-pr-url' ).focus(); return; }
		if ( /^[\w-]+(\.[\w-]+)+(\/|$)/.test( u ) ) { u = 'https://' + u; }
		wrap( '<a href="' + escape( u ) + '">', '</a>' );
		el( 'trr-pr-url' ).value = '';
		open( 'trr-pr-link', false );
	}
	form.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( 'button' );
		if ( ! b ) { return; }
		if ( b.dataset.tag ) { wrap( '<' + b.dataset.tag + '>', '</' + b.dataset.tag + '>' ); }
		if ( b.dataset.open ) { open( b.dataset.open, 'true' !== b.getAttribute( 'aria-expanded' ) ); }
		if ( b.dataset.put ) { text.setRangeText( b.dataset.put, text.selectionStart, text.selectionEnd, 'end' ); text.focus(); }
		if ( 'link' === b.dataset[ 'do' ] ) { link(); }
		if ( 'colour' === b.dataset[ 'do' ] ) { wrap( '<span style="color:' + el( 'trr-pr-tint' ).value + '">', '</span>' ); open( 'trr-pr-colour', false ); }
	} );
	el( 'trr-pr-url' ).addEventListener( 'keydown', function ( e ) { if ( 'Enter' === e.key ) { e.preventDefault(); link(); } } );

	/* ---- the form */
	function read() {
		var d = { find: form.find.value, html: text.value, pages: pages.join( '\n' ) };
		d.langs = Array.prototype.filter.call( form.querySelectorAll( '[name="langs"]' ), function ( c ) { return c.checked; } ).map( function ( c ) { return c.value; } ).join( ',' );
		if ( '1' === form.querySelector( '[name="first"]:checked' ).value ) { d.first = '1'; }
		if ( form[ 'case' ].checked ) { d[ 'case' ] = '1'; }
		return d;
	}
	function fill( r ) {
		form.querySelector( '[name="id"]' ).value = r ? r.id : '';
		form.find.value = r ? r.find : '';
		text.value = r ? r.html : '';
		form.querySelector( '[name="first"][value="' + ( r && r.first ? 1 : 0 ) + '"]' ).checked = true;
		form[ 'case' ].checked = !! ( r && r[ 'case' ] );
		form.querySelectorAll( '[name="langs"]' ).forEach( function ( c ) { c.checked = !! r && r.langs.indexOf( c.value ) > -1; } );
		pages = r ? r.pages.slice() : [];
		chips();
		el( 'trr-pr-more' ).open = !! r && !! ( r.pages.length || r.langs.length || r[ 'case' ] );
		el( 'trr-pr-title' ).textContent = r ? T.edit : T.new;
		el( 'trr-pr-cancel' ).hidden = ! r;
		open( 'trr-pr-link', false );
	}
	function save( on ) {
		var d = read();
		d.id = form.querySelector( '[name="id"]' ).value;
		if ( on ) { d.on = '1'; }
		ask( 'save', d, function () { fill( null ); result.scrollIntoView( { block: 'start' } ); } );
	}
	form.addEventListener( 'submit', function ( e ) { e.preventDefault(); save( true ); } );
	el( 'trr-pr-off' ).addEventListener( 'click', function () { save( false ); } );
	el( 'trr-pr-try' ).addEventListener( 'click', function () {
		ask( 'try', read(), function () {
			var h = result.querySelector( 'h2' );
			if ( h ) { h.focus( { preventScroll: true } ); result.scrollIntoView( { block: 'start' } ); }
		} );
	} );
	el( 'trr-pr-cancel' ).addEventListener( 'click', function () { fill( null ); result.innerHTML = ''; say( null ); } );

	/* ---- the list */
	list.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-act]' ), li = b && b.closest( '[data-id]' );
		if ( ! li || busy ) { return; }
		var act = b.getAttribute( 'data-act' ), id = li.getAttribute( 'data-id' );
		if ( 'edit' === act ) {
			say( null ); result.innerHTML = '';
			fill( JSON.parse( li.getAttribute( 'data-rule' ) ) );
			el( 'trr-pr-title' ).focus( { preventScroll: true } );
			form.scrollIntoView( { block: 'start' } );
			return;
		}
		if ( 'delete' === act && ! window.confirm( T[ 'delete' ] ) ) { return; }
		ask( act, { id: id }, function () {
			if ( 'delete' === act && form.querySelector( '[name="id"]' ).value === id ) { fill( null ); }
			var again = list.querySelector( '[data-id="' + id + '"] [data-act="' + ( { on: 'off', off: 'on' }[ act ] || act ) + '"]:not([disabled])' ) || list.querySelector( 'h2' );
			if ( again ) { again.focus( { preventScroll: true } ); }
		} );
	} );

	/* ---- the pages */
	function chips() {
		chosen.textContent = '';
		pages.forEach( function ( p ) {
			var li = document.createElement( 'li' ), s = document.createElement( 'span' ), b = document.createElement( 'button' );
			s.textContent = p; b.type = 'button'; b.className = 'button'; b.textContent = T.remove;
			b.setAttribute( 'aria-label', T.remove + ' ' + p );
			b.addEventListener( 'click', function () { pages.splice( pages.indexOf( p ), 1 ); chips(); q.focus(); } );
			li.appendChild( s ); li.appendChild( b ); chosen.appendChild( li );
		} );
	}
	function add( p ) {
		if ( pages.indexOf( p ) < 0 ) { pages.push( p ); }
		q.value = ''; box.hidden = true; chips(); q.focus();
	}
	var typing = 0, asked = 0;
	q.addEventListener( 'input', function () {
		clearTimeout( typing );
		var v = q.value.trim(), mine = ++asked;
		if ( ! v || v.indexOf( '*' ) > -1 ) { box.hidden = true; return; }
		typing = setTimeout( function () {
			post( 'pages', { q: v }, F ).then( function ( d ) {
				if ( mine !== asked ) { return; }
				box.textContent = '';
				d.pages.forEach( function ( p ) {
					var li = document.createElement( 'li' ), b = document.createElement( 'button' ), s = document.createElement( 'small' );
					b.type = 'button'; b.textContent = p.name; s.textContent = p.url; b.appendChild( s );
					b.addEventListener( 'click', function () { add( p.url ); } );
					li.appendChild( b ); box.appendChild( li );
				} );
				if ( ! d.pages.length ) { box.appendChild( document.createElement( 'li' ) ).textContent = T.nopage; }
				box.hidden = false;
			} ).catch( say );
		}, 250 );
	} );
	q.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key ) { box.hidden = true; }
		if ( 'Enter' !== e.key ) { return; }
		e.preventDefault();
		var v = q.value.trim(), f = box.querySelector( 'button' );
		clearTimeout( typing ); asked++;
		if ( /^(https?:\/\/|\/)/.test( v ) ) { add( v ); } else if ( f && ! box.hidden ) { f.click(); }
	} );

	lock( false ); // off in the page until here: a form sent before this script would leave the screen
}() );
