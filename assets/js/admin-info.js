/* TranslateRocket — click-to-open info popovers. Click an "i" icon to open its
   explanation; it stays open (so you can read it without holding the mouse over),
   and closes on a second click, a click elsewhere, or Esc. */
( function () {
	'use strict';
	var open = null;

	function close() {
		if ( open ) {
			if ( open.parentNode ) {
				open.parentNode.removeChild( open );
			}
			open = null;
		}
	}

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.trr-info' ) : null;
		if ( btn ) {
			e.preventDefault();
			e.stopPropagation();
			var same = open && open._for === btn;
			close();
			if ( same ) {
				return; // second click on the same icon -> just close.
			}
			var pop = document.createElement( 'div' );
			pop.className = 'trr-info-pop';
			pop.textContent = btn.getAttribute( 'data-info' ) || '';
			// 21/10/2026: «Read more» to the page of translaterocket.com that explains the feature.
			var more = btn.getAttribute( 'data-more' );
			if ( more && /^https:\/\/translaterocket\.com\//.test( more ) ) {
				var a = document.createElement( 'a' );
				a.href = more;
				a.target = '_blank';
				a.rel = 'noopener';
				a.className = 'trr-info-more';
				a.textContent = btn.getAttribute( 'data-more-label' ) || 'Read more ↗';
				pop.appendChild( document.createElement( 'br' ) );
				pop.appendChild( a );
			}
			pop._for = btn;
			document.body.appendChild( pop );
			var r    = btn.getBoundingClientRect();
			var maxL = window.scrollX + document.documentElement.clientWidth - pop.offsetWidth - 12;
			pop.style.top  = ( r.bottom + window.scrollY + 6 ) + 'px';
			pop.style.left = Math.max( window.scrollX + 8, Math.min( r.left + window.scrollX, maxL ) ) + 'px';
			open = pop;
			return;
		}
		if ( open && ! ( e.target.closest && e.target.closest( '.trr-info-pop' ) ) ) {
			close();
		}
	}, true );

	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key ) {
			close();
		}
	} );
	window.addEventListener( 'resize', close );

	/* 17/10/2026: the Save bar of a settings form follows the scroll only when something changed and waits
	   to be saved (CSS: form.trr-dirty .submit). Saving or reloading starts clean again. */
	function segna( e ) {
		var f = e.target && e.target.form ? e.target.form : ( e.target && e.target.closest ? e.target.closest( 'form' ) : null );
		if ( f && f.closest && f.closest( '.trrocket-wrap' ) && f.querySelector( '.submit' ) ) {
			f.classList.add( 'trr-dirty' );
		}
	}
	document.addEventListener( 'input', segna, true );
	document.addEventListener( 'change', segna, true );
}() );

/* 17/12/2026 (Federico: «when there is a list of many things it lists them all: show 100 and then Load more»).
   A list (tbody or ul) marked data-trr-more="100" shows its first 100 rows and a «Load more» bar
   (p.trr-morebar[data-for=<id of the list>], drawn by Admin::more_bar()) shows the next 100.
   - Rows already in the page are only hidden: a form still sends them, and a filter still looks at all of them
     (it marks the rows it leaves out with data-trr-out and calls TRRMore.apply( list )).
   - With data-trr-more-ajax the next block comes from the server (action trrocket_more_rows, its nonce, data-list,
     data-args as JSON, data-next as offset), so a long list never weighs on PHP at once. An input.trr-more-search
     [data-for=<id>] asks the server again from the start, with what is typed as «s». */
( function () {
	'use strict';
	function righe( box ) {
		return Array.prototype.filter.call( box.children, function ( r ) {
			return ( 'TR' === r.tagName || 'LI' === r.tagName ) && ! r.hasAttribute( 'data-trr-more-skip' );
		} );
	}
	function numero( n ) {
		try { return Number( n ).toLocaleString( document.documentElement.lang || undefined ); } catch ( e ) { return String( n ); }
	}
	function barra( box ) {
		return box.id ? document.querySelector( '.trr-morebar[data-for="' + box.id + '"]' ) : null;
	}
	function apply( box ) {
		if ( ! box ) { return; }
		var passo  = parseInt( box.getAttribute( 'data-trr-more' ), 10 ) || 100;
		var ajax   = box.hasAttribute( 'data-trr-more-ajax' );
		var limite = box._trrLimite || passo;
		var viste  = 0, trovate = 0;
		righe( box ).forEach( function ( r ) {
			if ( r.hasAttribute( 'data-trr-out' ) ) { r.style.display = 'none'; return; }
			trovate++;
			var vedi = ajax || trovate <= limite;
			r.style.display = vedi ? '' : 'none';
			if ( vedi ) { viste++; }
		} );
		var tot = ajax ? parseInt( box.getAttribute( 'data-total' ), 10 ) : trovate;
		var altre = ajax ? ( '1' === box.getAttribute( 'data-has-more' ) || ( tot >= 0 && viste < tot ) ) : viste < trovate;
		var b = barra( box );
		if ( ! b ) { return; }
		var c = b.querySelector( '.trr-more-count' );
		if ( c ) {
			c.hidden = ! ( tot >= 0 ) || tot <= passo;
			c.textContent = c.hidden ? '' : String( c.getAttribute( 'data-label' ) || '' ).replace( '%1$s', numero( viste ) ).replace( '%2$s', numero( tot ) );
		}
		var btn = b.querySelector( '.trr-more-btn' );
		if ( btn ) { btn.hidden = ! altre; }
		b.hidden = ! altre && ( ! c || c.hidden );
	}
	function chiedi( box, daCapo ) {
		var b    = barra( box );
		var spin = b ? b.querySelector( '.spinner' ) : null;
		var btn  = b ? b.querySelector( '.trr-more-btn' ) : null;
		var mio  = box._trrSeq = ( box._trrSeq || 0 ) + 1;
		var body = new URLSearchParams();
		body.append( 'action', 'trrocket_more_rows' );
		body.append( '_ajax_nonce', box.getAttribute( 'data-nonce' ) || '' );
		body.append( 'list', box.getAttribute( 'data-list' ) || '' );
		body.append( 'offset', daCapo ? '0' : ( box.getAttribute( 'data-next' ) || '0' ) );
		var args = {};
		try { args = JSON.parse( box.getAttribute( 'data-args' ) || '{}' ) || {}; } catch ( e ) { args = {}; }
		Object.keys( args ).forEach( function ( k ) { body.append( k, args[ k ] ); } );
		if ( spin ) { spin.classList.add( 'is-active' ); }
		if ( btn ) { btn.disabled = true; }
		fetch( window.ajaxurl || box.getAttribute( 'data-ajax' ), { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) {
				if ( mio !== box._trrSeq || ! j || ! j.success || ! j.data ) { return; }
				if ( daCapo ) { righe( box ).forEach( function ( r ) { r.parentNode.removeChild( r ); } ); }
				box.insertAdjacentHTML( 'beforeend', String( j.data.html || '' ) );
				box.setAttribute( 'data-next', String( j.data.next || 0 ) );
				box.setAttribute( 'data-total', String( null == j.data.total ? -1 : j.data.total ) );
				box.setAttribute( 'data-has-more', j.data.more ? '1' : '0' );
				apply( box );
			} )
			.catch( function () {} )
			.then( function () {
				if ( mio !== box._trrSeq ) { return; }
				if ( spin ) { spin.classList.remove( 'is-active' ); }
				if ( btn ) { btn.disabled = false; }
			} );
	}
	function piu( box ) {
		if ( box.hasAttribute( 'data-trr-more-ajax' ) ) { chiedi( box, false ); return; }
		box._trrLimite = ( box._trrLimite || ( parseInt( box.getAttribute( 'data-trr-more' ), 10 ) || 100 ) ) + ( parseInt( box.getAttribute( 'data-trr-more' ), 10 ) || 100 );
		apply( box );
	}
	window.TRRMore = { apply: apply, reload: function ( box ) { chiedi( box, true ); } };
	function avvia() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-trr-more]' ), apply );
	}
	if ( 'loading' === document.readyState ) { document.addEventListener( 'DOMContentLoaded', avvia ); } else { avvia(); }
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.trr-morebar .trr-more-btn' ) : null;
		if ( ! btn ) { return; }
		e.preventDefault();
		var box = document.getElementById( btn.closest( '.trr-morebar' ).getAttribute( 'data-for' ) || '' );
		if ( box ) { piu( box ); }
	} );
	var attesa;
	function cerca( inp ) {
		var box = document.getElementById( inp.getAttribute( 'data-for' ) || '' );
		if ( ! box ) { return; }
		var args = {};
		try { args = JSON.parse( box.getAttribute( 'data-args' ) || '{}' ) || {}; } catch ( e ) { args = {}; }
		args.s = inp.value.trim();
		box.setAttribute( 'data-args', JSON.stringify( args ) );
		chiedi( box, true );
	}
	document.addEventListener( 'input', function ( e ) {
		var inp = e.target;
		if ( ! inp || ! inp.classList || ! inp.classList.contains( 'trr-more-search' ) ) { return; }
		clearTimeout( attesa );
		attesa = setTimeout( function () { cerca( inp ); }, 300 );
	} );
	document.addEventListener( 'keydown', function ( e ) {
		var inp = e.target;
		if ( 'Enter' !== e.key || ! inp || ! inp.classList || ! inp.classList.contains( 'trr-more-search' ) ) { return; }
		e.preventDefault(); // inside a form: Enter searches, it does not submit the bulk action
		clearTimeout( attesa );
		cerca( inp );
	} );
}() );
