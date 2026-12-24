/* TranslateRocket — Switcher screen: gallery, groups with «Reset», order of the languages, check of the phone menu. */
( function () {
	'use strict';
	var C = window.TRRocketSwScreen, P = window.TRRocketSwPreview || {};
	var form = document.querySelector( '.trr-sw-form' );
	if ( ! C || ! form ) { return; }
	function el( id ) { return document.getElementById( id ); }
	function all( sel, from ) { return Array.prototype.slice.call( ( from || document ).querySelectorAll( sel ) ); }
	function tell( node ) { ( node || form ).dispatchEvent( new Event( 'change', { bubbles: true } ) ); }
	function design() { var r = form.querySelector( '[name="sw_design"]:checked' ); return r ? r.value : ''; }
	function place() { var p = el( 'sw_placement' ); return p ? p.value : 'manual'; }

	/* ---- gallery ---- */
	[ 'sw_width', 'sw_mobile', 'sw_flag_tl', 'sw_dd_cols' ].forEach( function ( id ) { // options of the classic layouts only
		var tr = el( id ) && el( id ).closest( 'tr' );
		if ( tr ) { tr.classList.add( 'trr-row-classic' ); }
	} );
	var eng = form.querySelector( '[name="sw_english"]' ), before = design();
	if ( eng && eng.closest( 'tr' ) ) { eng.closest( 'tr' ).classList.add( 'trr-row-classic' ); }
	[ 'sw_dd_trigger', 'sw_dd_caret', 'sw_animation' ].forEach( function ( id ) { // «Only for the Dropdown layout»: not true for the designs
		var tr = ( el( id ) || form.querySelector( '[name="' + id + '"]' ) || form ).closest( 'tr' );
		if ( tr ) { all( '.description', tr ).forEach( function ( p ) { p.classList.add( 'trr-only-classic' ); } ); }
	} );
	var saved = { r: el( 'sw_radius' ) ? el( 'sw_radius' ).value : '', s: el( 'sw_shadow' ) ? el( 'sw_shadow' ).value : 'none', d: before };

	function note() {
		var k = design(), d = C.designs[ k ], box = el( 'trr-dg-note' ), p = place(), text = '', warn = false;
		if ( ! box ) { return; }
		if ( d ) {
			var tight = 'menu' === p || -1 === [ 'manual', 'footer', 'spot' ].indexOf( p ), floats = tight && 'menu' !== p;
			text = 'inline' === d.kind ? C.t.inline : C.t.opens;
			if ( 'toggle' === k && 2 !== C.count ) { text = C.t.toggle; warn = true; d = C.designs.segmented; }
			if ( 'edge' === k && ! floats ) { text = C.t.edge; warn = true; } else if ( tight && ( 'accordion' === d.kind || ( 'inline' === d.kind && C.count > d.max ) ) ) { text = C.t.many; warn = true; }
		}
		box.textContent = text;
		box.hidden = ! text;
		box.classList.toggle( 'is-warn', warn );
		form.classList.toggle( 'is-design', !! k );
		form.classList.toggle( 'is-classic', ! k );
		var dv = el( 'sw_divider' ) && el( 'sw_divider' ).closest( 'tr' ); // for the designs a separator exists only between codes
		if ( dv ) { dv.classList.toggle( 'trr-row-classic', 'codes' !== k ); }
	}
	all( '[name="sw_design"]' ).forEach( function ( r ) {
		r.addEventListener( 'change', function () {
			var k = design(), d = C.designs[ k ], rad = el( 'sw_radius' ), sh = el( 'sw_shadow' );
			// corners and shadow of the chosen design; coming back to the saved one, the saved values
			if ( rad ) { rad.value = k === saved.d ? saved.r : ( d ? d.radius : C.defaults.sw_radius ); }
			if ( sh ) { sh.value = k === saved.d ? saved.s : ( d ? d.shadow : C.defaults.sw_shadow ); }
			if ( 'edge' === k && el( 'sw_placement' ) && -1 !== [ 'manual' ].indexOf( place() ) && el( 'sw_placement' ).querySelector( '[value="bottom-right"]' ) ) {
				el( 'sw_placement' ).value = 'bottom-right';
				tell( el( 'sw_placement' ) );
			}
			note();
			tell( el( 'sw_type' ) ); // the rows of the opening wake up (switcher-admin.js)
		} );
	} );
	form.addEventListener( 'change', note );
	note();
	if ( el( 'sw_type' ) && design() ) { el( 'sw_type' ).dispatchEvent( new Event( 'change' ) ); }

	/* ---- «The word» and «After an item» only where they serve ---- */
	function small() {
		var b = el( 'sw_btn' ), w = document.querySelector( '.trr-sw-word' ), p = el( 'sw_burger_pos' ), a = el( 'sw_burger_after' );
		if ( b && w ) { w.hidden = -1 === b.value.indexOf( 'word' ); w.style.display = w.hidden ? 'none' : ''; }
		if ( p && a ) { a.style.display = 'after' === p.value ? '' : 'none'; }
	}
	form.addEventListener( 'change', small );
	small();

	/* ---- «Reset this group» ---- */
	function reset( group ) {
		all( 'input,select', group ).forEach( function ( f ) {
			var def = f.hasAttribute( 'data-def' ) ? f.getAttribute( 'data-def' ) : C.defaults[ f.id || f.name ];
			if ( undefined === def || 'hidden' === f.type ) { return; }
			var d = C.designs[ design() ];
			if ( d && 'sw_radius' === f.id ) { def = d.radius; }
			if ( d && 'sw_shadow' === f.id ) { def = d.shadow; }
			if ( 'checkbox' === f.type ) { f.checked = !! def; } else { f.value = def; }
			if ( 'sw_bg_opacity' === f.id && el( 'sw_bg_opacity_val' ) ) { el( 'sw_bg_opacity_val' ).textContent = def + '%'; }
		} );
		all( '.trr-color-pick', group ).forEach( function ( c ) { c.value = '#ffffff'; } );
		var ul = group.querySelector( '.trr-sw-order' );
		if ( ul ) {
			ul.getAttribute( 'data-first' ).split( ',' ).forEach( function ( code ) {
				var li = ul.querySelector( '[data-code="' + code + '"]' );
				if ( li ) { ul.appendChild( li ); li.querySelector( '[type="checkbox"]' ).checked = true; }
			} );
		}
		tell( group.querySelector( 'select,input' ) );
	}
	// The two cards that were already there get their own «Reset» too.
	all( '.trr-sw-more > .trrocket-card' ).forEach( function ( card ) {
		card.setAttribute( 'data-trr-group', '' );
		var p = document.createElement( 'p' ), b = document.createElement( 'button' );
		p.className = 'trr-sw-reset-p trr-adv';
		b.type = 'button';
		b.className = 'button-link trr-sw-reset';
		b.innerHTML = '<span class="dashicons dashicons-undo" aria-hidden="true"></span> ';
		b.appendChild( document.createTextNode( C.t.reset ) );
		p.appendChild( b );
		card.appendChild( p );
	} );
	form.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '.trr-sw-reset' );
		if ( b ) { reset( b.closest( '[data-trr-group]' ) ); }
	} );

	/* ---- order of the languages: arrows, or drag ---- */
	var list = document.querySelector( '.trr-sw-order' ), held = null;
	if ( list ) {
		list.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '.trr-sw-up,.trr-sw-down' ), li = b && b.closest( 'li' );
			if ( ! li ) { return; }
			if ( b.classList.contains( 'trr-sw-up' ) ) {
				if ( li.previousElementSibling ) { list.insertBefore( li, li.previousElementSibling ); }
			} else if ( li.nextElementSibling ) {
				list.insertBefore( li.nextElementSibling, li );
			}
			b.focus();
			tell( li );
		} );
		list.addEventListener( 'dragstart', function ( e ) { held = e.target.closest( 'li' ); if ( held ) { held.classList.add( 'is-drag' ); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData( 'text/plain', '' ); } } );
		list.addEventListener( 'dragover', function ( e ) {
			var li = e.target.closest( 'li' );
			if ( ! held || ! li ) { return; }
			e.preventDefault();
			if ( li === held ) { return; }
			var items = all( 'li', list );
			list.insertBefore( held, items.indexOf( held ) < items.indexOf( li ) ? li.nextElementSibling : li );
		} );
		list.addEventListener( 'dragend', function () { if ( held ) { held.classList.remove( 'is-drag' ); tell( held ); held = null; } } );
	}

	/* ---- the live preview grows with an open list or window ---- */
	var frame = el( 'trr-sw-frame' );
	function wire() {
		var d = frame && frame.contentDocument;
		if ( ! d || ! d.body || d.body.getAttribute( 'data-trr-dg' ) ) { return; }
		d.body.setAttribute( 'data-trr-dg', '1' );
		function grow() {
			var open = d.querySelector( '.trrsw-p[open]' );
			if ( open && ! open.closest( '.trrsw-k-accordion' ) ) {
				frame.style.height = '500px';
				d.defaultView.dispatchEvent( new Event( 'resize' ) );
			}
		}
		[ 'click', 'mouseover', 'keyup' ].forEach( function ( n ) { d.addEventListener( n, function () { window.setTimeout( grow, 0 ); window.setTimeout( grow, 300 ); } ); } );
	}
	if ( frame ) { frame.addEventListener( 'load', wire ); wire(); }

	/* ---- the check of the phone menu ---- */
	var button = el( 'trr-sw-check' ), out = el( 'trr-sw-check-out' );
	var OURS = '.trrsw-a,.trrsw-b,.trrocket-lang-item > a,.trrocket-lang-item > button,.trrocket-lang-item .wp-block-navigation-item__content,.trrocket-switcher a,.trrocket-dd-toggle';
	function seen( node, w ) {
		var r = node.getBoundingClientRect(), n;
		if ( r.width < 4 || r.height < 4 || r.right < 6 || r.left > 384 || 'hidden' === w.getComputedStyle( node ).visibility ) { return false; }
		for ( n = node; n && 1 === n.nodeType; n = n.parentElement ) {
			var c = w.getComputedStyle( n );
			if ( parseFloat( c.opacity ) < .1 || ( n !== node && 'hidden' === c.overflowY && n.getBoundingClientRect().height < 4 ) ) { return false; }
		}
		return true;
	}
	function ours( d ) { return all( OURS, d ).filter( function ( n ) { return ! n.closest( '.trrsw-float,.trrsw-edge,.trrocket-floating,.trrsw-foot,.trrocket-footer-row,footer' ) && seen( n, d.defaultView ); } ); }
	function links( d ) { return all( 'nav a, .menu a, ul[class*="menu"] a, .wp-block-navigation a', d ).filter( function ( n ) { return ! n.closest( 'footer' ) && seen( n, d.defaultView ); } ).length; }
	function burgers( d ) {
		var good = [];
		all( 'button,a,label,div[role="button"],div[class*="toggle"],span[class*="toggle"]', d ).forEach( function ( n ) {
			var s = ( n.className && n.className.baseVal === undefined ? n.className : '' ) + ' ' + n.id + ' ' + ( n.getAttribute( 'aria-label' ) || '' ) + ' ' + ( n.getAttribute( 'aria-controls' ) || '' ), r = n.getBoundingClientRect();
			if ( ! /menu|burger|toggle|nav|drawer|off-?canvas/i.test( s ) || /search|cart|login|account|dropdown-toggle|submenu|sub-menu|theme-toggle|skip/i.test( s ) || r.top > 420 || ! seen( n, d.defaultView ) ) { return; }
			if ( 'A' === n.nodeName && n.getAttribute( 'href' ) && ! /^(#|javascript)/.test( n.getAttribute( 'href' ) ) ) { return; }
			if ( n.closest( '.trrsw,.trrocket-switcher,.trrocket-dd,li' ) && ! n.closest( '.oceanwp-mobile-menu-icon' ) ) { return; }
			var score = ( n.hasAttribute( 'aria-expanded' ) || n.hasAttribute( 'aria-controls' ) ? 4 : 0 ) + ( /BUTTON|A/.test( n.nodeName ) ? 2 : 0 ) + ( /mobile|burger|hamburger|menu-toggle|container-open|trigger/i.test( s ) ? 3 : 0 );
			good.push( { n: n, s: score } );
		} );
		return good.sort( function ( a, b ) { return b.s - a.s; } ).slice( 0, 4 ).map( function ( x ) { return x.n; } );
	}
	function say( kind, text, ways ) {
		out.hidden = false;
		out.className = kind ? 'is-' + kind : '';
		out.setAttribute( 'data-result', kind );
		out.textContent = '';
		var p = document.createElement( 'p' ), ul, b;
		p.textContent = text;
		out.appendChild( p );
		if ( ! ways ) { return; }
		p = document.createElement( 'p' );
		p.textContent = C.t.ways;
		out.appendChild( p );
		ul = document.createElement( 'ul' );
		( C.block ? [ 'way_nav', 'way_float' ] : [ 'way_also', 'way_item', 'way_float' ] ).forEach( function ( k ) {
			var li = document.createElement( 'li' );
			li.textContent = C.t[ k ];
			ul.appendChild( li );
		} );
		out.appendChild( ul );
		b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'button';
		b.textContent = C.t.float;
		b.addEventListener( 'click', function () {
			var f = el( 'sw_phone_float' );
			if ( f ) { f.checked = true; tell( f ); }
			b.disabled = true;
			b.textContent = C.t.floating;
		} );
		out.appendChild( b );
	}
	function look( eye, done ) {
		var d;
		try { d = eye.contentDocument; } catch ( e ) { d = null; }
		if ( ! d || ! d.body || ! d.body.children.length ) { done( 'error' ); return; }
		if ( ours( d ).length ) { done( 'outside' ); return; }
		var tries = burgers( d ), base = links( d ), opened = false;
		( function next() {
			var b = tries.shift();
			if ( ! b ) { done( opened ? 'absent' : 'noburger' ); return; }
			b.click();
			window.setTimeout( function () {
				if ( ours( d ).length ) { done( 'seen' ); return; }
				if ( links( d ) > base ) { opened = true; done( 'absent' ); return; }
				next();
			}, 900 );
		}() );
	}
	if ( button && out && P.ajaxurl ) {
		button.addEventListener( 'click', function () {
			button.disabled = true;
			say( '', C.t.checking );
			var fd = new FormData( form ), eye = document.createElement( 'iframe' ), over = false, timer;
			fd.delete( 'trrocket_switcher_nonce' );
			fd.delete( '_wp_http_referer' );
			fd.append( 'action', 'trrocket_sw_try' );
			fd.append( '_ajax_nonce', P.nonce );
			eye.className = 'trr-sw-phone-eye';
			eye.setAttribute( 'aria-hidden', 'true' );
			eye.tabIndex = -1;
			function done( r ) {
				if ( over ) { return; }
				over = true;
				window.clearTimeout( timer );
				button.disabled = false;
				if ( eye.parentNode ) { eye.parentNode.removeChild( eye ); }
				say( 'seen' === r || 'outside' === r ? 'ok' : 'no', C.t[ r ], 'seen' !== r && 'outside' !== r );
				out.setAttribute( 'data-found', r );
			}
			timer = window.setTimeout( function () { done( 'error' ); }, 45000 );
			fetch( P.ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd } ).then( function ( r ) { return r.json(); } ).then( function ( r ) {
				if ( ! r || ! r.success ) { done( 'error' ); return; }
				eye.addEventListener( 'load', function () { window.setTimeout( function () { look( eye, done ); }, 700 ); } );
				eye.src = r.data.url;
				document.body.appendChild( eye );
			} ).catch( function () { done( 'error' ); } );
		} );
	}
}() );
