/* TranslateRocket — the «Find and replace» screen: asks for one step of a few seconds at a time and shows what comes back.
   The ticks live here: the rows not shown yet count as ticked, so what is sent is the list of the ones left out (or, after
   «Untick all», of the only ones wanted). A reload keeps them, for the same list, until the tab is closed. */
( function () {
	'use strict';
	var C = window.TRRocketFR, form = document.getElementById( 'trr-fr-form' );
	if ( ! C || ! form ) { return; }
	var T = C.i18n;
	function el( id ) { return document.getElementById( id ); }
	var work = el( 'trr-fr-work' ), result = el( 'trr-fr-result' ), errore = el( 'trr-fr-error' ), ops = el( 'trr-fr-ops' ), look = el( 'trr-fr-look' );
	var id = '', total = 0, only = false, ids = {}, timer = 0, failed = 0, busy = false, run = 0;

	function number( n ) {
		try { return Number( n ).toLocaleString( document.documentElement.lang || undefined ); } catch ( e ) { return String( n ); }
	}
	function post( what, extra ) {
		var d = new FormData();
		d.append( 'action', C.action );
		d.append( 'nonce', C.nonce );
		d.append( 'do', what );
		Object.keys( extra || {} ).forEach( function ( k ) { d.append( k, extra[ k ] ); } );
		return fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: d } ).then( function ( r ) {
			return r.text().then( function ( t ) {
				var j = null;
				try { j = JSON.parse( t ); } catch ( e ) { /* a page of the server, not our answer */ }
				if ( ! j || typeof j !== 'object' ) { throw { site: true, text: T.site.replace( '%s', 'HTTP ' + r.status ) }; }
				if ( ! j.success ) { throw { text: ( j.data && j.data.error ) || '?', details: j.data && j.data.details }; }
				return j.data;
			} );
		}, function ( e ) {
			throw { site: true, text: T.site.replace( '%s', ( e && e.message ) || '?' ) };
		} );
	}
	function say( e ) {
		errore.firstElementChild.textContent = e ? ( e.text || String( e.message || e ) ) + ( e.details ? ' (' + e.details + ')' : '' ) : '';
		errore.hidden = ! e;
		if ( e ) { errore.scrollIntoView( { block: 'center' } ); }
	}
	function lock( on ) {
		busy = on;
		look.disabled = on;
		document.querySelectorAll( '.trr-fr-undo, #trr-fr-apply' ).forEach( function ( b ) { b.disabled = on; } );
	}

	/* ---- the ticks */
	function remember() {
		try { sessionStorage.setItem( 'trrFR', JSON.stringify( { id: id, only: only, ids: Object.keys( ids ) } ) ); } catch ( e ) { /* private window */ }
	}
	function recall() {
		only = false; ids = {};
		try {
			var s = JSON.parse( sessionStorage.getItem( 'trrFR' ) || 'null' );
			if ( s && s.id === id ) { only = !! s.only; s.ids.forEach( function ( k ) { ids[ k ] = 1; } ); }
		} catch ( e ) { /* nothing kept */ }
	}
	function ticked( k ) { return only === !! ids[ k ]; }
	function paint() {
		document.querySelectorAll( '#trr-fr-rows input[type="checkbox"]' ).forEach( function ( c ) {
			c.checked = ticked( c.value );
			c.closest( 'li' ).classList.toggle( 'is-off', ! c.checked );
		} );
		var b = el( 'trr-fr-apply' ), n = Object.keys( ids ).length;
		n = only ? n : total - n;
		if ( b ) {
			b.textContent = n > 0 ? T.go.replace( '%s', number( n ) ) : T.none;
			b.disabled = busy || n < 1;
		}
	}

	/* ---- the steps */
	function show( d, quiet ) {
		id = d.id || '';
		failed = 0;
		if ( typeof d.ops === 'string' ) { ops.innerHTML = d.ops; }
		var going = { scanning: T.looking, applying: T.applying, undoing: T.undoing }[ d.state ];
		work.hidden = ! going;
		if ( going ) {
			result.innerHTML = '';
			work.querySelector( '.trr-fr-work-txt' ).textContent = going;
			work.querySelector( '.trr-fr-leave' ).hidden = 'scanning' === d.state;
			el( 'trr-fr-stop' ).hidden = 'undoing' === d.state;
			el( 'trr-fr-work-n' ).textContent = ( d.percent || 0 ) + '% · ' + ( d.count || '' );
			el( 'trr-fr-fill' ).style.width = Math.max( 3, d.percent || 0 ) + '%';
			lock( true );
			next( d.wait ? 1500 : 50 );
			return;
		}
		lock( false );
		if ( 'none' === d.state || ( quiet && 'done' === d.state ) ) { result.innerHTML = ''; return; }
		result.innerHTML = d.html || '';
		if ( 'ready' === d.state ) {
			total = d.total;
			recall();
			if ( quiet && d.form ) { fill( d.form ); }
			paint();
		}
		if ( ! quiet ) {
			var h = result.querySelector( 'h2' );
			if ( h ) { h.focus( { preventScroll: true } ); result.scrollIntoView( { block: 'start' } ); }
		}
	}
	function next( ms ) {
		clearTimeout( timer );
		var mine = ++run;
		timer = setTimeout( function () {
			post( 'step' ).then( function ( d ) { if ( mine === run ) { show( d ); } } ).catch( function ( e ) {
				if ( mine !== run ) { return; }
				// a server that hiccups, a phone that changes network: three more tries, then the person decides
				if ( e.site && ++failed < 4 ) { next( 2000 * failed ); return; }
				work.hidden = true; lock( false ); say( e );
			} );
		}, ms );
	}
	function ask( what, extra ) {
		if ( busy ) { return; }
		say( null );
		clearTimeout( timer ); run++;
		lock( true );
		post( what, extra ).then( function ( d ) { show( d ); } ).catch( function ( e ) { lock( false ); work.hidden = true; paint(); say( e ); } );
	}
	function fill( r ) {
		form.find.value = r.find; form.replace.value = r.replace; form.lang.value = r.lang;
		form.whole.checked = !! r.whole; form[ 'case' ].checked = !! r[ 'case' ]; form.manual.checked = !! r.manual;
	}
	function search() {
		var d = { find: form.find.value, replace: form.replace.value, lang: form.lang.value, page_hash: el( 'trr-fr-page' ).value };
		[ 'whole', 'case', 'manual' ].forEach( function ( k ) { if ( form[ k ].checked ) { d[ k ] = '1'; } } );
		result.innerHTML = '';
		ask( 'start', d );
	}

	form.addEventListener( 'submit', function ( e ) { e.preventDefault(); search(); } );
	el( 'trr-fr-stop' ).addEventListener( 'click', function () {
		var b = this;
		b.disabled = true;
		clearTimeout( timer ); run++;
		( function again( n ) {
			post( 'stop' ).then( function ( d ) {
				if ( d.wait && n < 20 ) { setTimeout( function () { again( n + 1 ); }, 700 ); return; } // the step under way ends first
				b.disabled = false; show( d );
			} ).catch( function ( e ) { b.disabled = false; lock( false ); work.hidden = true; say( e ); } );
		}( 0 ) );
	} );
	result.addEventListener( 'change', function ( e ) {
		if ( ! e.target.closest( '#trr-fr-rows' ) ) { return; }
		if ( e.target.checked === only ) { ids[ e.target.value ] = 1; } else { delete ids[ e.target.value ]; }
		remember(); paint();
	} );
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( 'button' ) : null;
		if ( ! b || ! b.closest( '.trr-fr' ) ) { return; }
		if ( 'trr-fr-none' === b.id || 'trr-fr-every' === b.id ) {
			only = 'trr-fr-none' === b.id; ids = {}; remember(); paint();
		} else if ( 'trr-fr-with-manual' === b.id ) {
			el( 'trr-fr-manual' ).checked = true; search();
		} else if ( 'trr-fr-apply' === b.id ) {
			ask( 'apply', { id: id, only: only ? '1' : '0', ids: Object.keys( ids ).join( ',' ) } );
		} else if ( b.classList.contains( 'trr-fr-undo' ) ) {
			ask( 'undo', { id: b.getAttribute( 'data-id' ) } );
		} else if ( 'trr-fr-morerows' === b.id ) {
			var list = el( 'trr-fr-rows' );
			b.disabled = true;
			post( 'rows', { id: id, from: list.children.length } ).then( function ( d ) {
				list.insertAdjacentHTML( 'beforeend', d.rows );
				b.disabled = false; b.parentNode.hidden = ! d.more; paint();
			} ).catch( function ( x ) { b.disabled = false; say( x ); } );
		}
	} );

	/* ---- one page only */
	var q = el( 'trr-fr-page-q' ), box = el( 'trr-fr-pages' ), chosen = el( 'trr-fr-chosen' ), hash = el( 'trr-fr-page' ), typing = 0, asked = 0;
	function choose( p ) {
		hash.value = p ? p.hash : '';
		chosen.firstElementChild.textContent = p ? p.name : '';
		chosen.hidden = ! p; q.hidden = !! p; box.hidden = true; q.value = '';
		( p ? el( 'trr-fr-page-off' ) : q ).focus();
	}
	q.addEventListener( 'input', function () {
		clearTimeout( typing );
		var v = q.value.trim(), mine = ++asked;
		if ( ! v ) { box.hidden = true; return; }
		typing = setTimeout( function () {
			post( 'pages', { q: v } ).then( function ( d ) {
				if ( mine !== asked ) { return; }
				box.textContent = '';
				d.pages.forEach( function ( p ) {
					var li = document.createElement( 'li' ), b = document.createElement( 'button' ), s = document.createElement( 'small' );
					b.type = 'button'; b.textContent = p.name; s.textContent = p.url; b.appendChild( s );
					b.addEventListener( 'click', function () { choose( p ); } );
					li.appendChild( b ); box.appendChild( li );
				} );
				if ( ! d.pages.length ) { box.appendChild( document.createElement( 'li' ) ).textContent = T.nopage; }
				box.hidden = false;
			} ).catch( say );
		}, 250 );
	} );
	q.addEventListener( 'keydown', function ( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); var f = box.querySelector( 'button' ); if ( f && ! box.hidden ) { f.click(); } }
		if ( 'Escape' === e.key ) { box.hidden = true; }
	} );
	el( 'trr-fr-page-off' ).addEventListener( 'click', function () { choose( null ); } );

	look.disabled = false; // off in the page until here: a form sent before this script would leave the screen
	// The page opened again in the middle of the work, or with a list already found.
	post( 'state' ).then( function ( d ) { if ( ! busy && ! form.find.value ) { show( d, true ); } else if ( ! busy && /^(applying|undoing)$/.test( d.state ) ) { show( d, true ); } } ).catch( say );
}() );
