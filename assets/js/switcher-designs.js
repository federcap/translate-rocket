/* TranslateRocket — ready designs of the language switcher. Everything here is a comfort: without this file the
   buttons are plain <details> and the languages plain links. Loaded only where a design opens, floats or is in a menu. */
( function () {
	'use strict';
	if ( window.trrswReady ) { return; }
	window.trrswReady = true;

	var doc = document, root = doc.documentElement, shown = null, wait = null;
	var POP = 'function' === typeof HTMLElement.prototype.showPopover;

	function all( sel, from ) { return Array.prototype.slice.call( ( from || doc ).querySelectorAll( sel ) ); }
	function panelOf( d ) { return d.querySelector( '.trrsw-panel' ); }
	function buttonOf( d ) { return d.querySelector( 'summary' ); }
	function boxOf( d ) { return d.closest( '.trrsw' ); }
	function isKind( d, k ) { var b = boxOf( d ); return !! b && b.classList.contains( 'trrsw-k-' + k ); }
	function visible( el ) { return !! el && el.getClientRects().length > 0; }

	/* The search field and the close button exist only for who has JavaScript. A menu cloned by the theme arrives again
	   without them, so this runs at every opening. */
	function prepare( box ) {
		all( '.trrsw-q[hidden],.trrsw-x[hidden]', box ).forEach( function ( el ) { el.hidden = false; } );
		if ( box.classList.contains( 'trrsw-k-dialog' ) && 'function' === typeof HTMLDialogElement && HTMLDialogElement.prototype.showModal ) {
			box.classList.add( 'trrsw-up' );
		}
	}

	/* ---- search ---- */
	function plain( s ) {
		s = String( s || '' ).toLowerCase();
		return s.normalize ? s.normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ) : s;
	}
	function filter( panel, text ) {
		var q = plain( text ).trim(), n = 0;
		all( '.trrsw-i', panel ).forEach( function ( li ) {
			var ok = ! q || -1 !== plain( li.getAttribute( 'data-q' ) ).indexOf( q );
			li.hidden = ! ok;
			if ( ok ) { n++; }
		} );
		var none = panel.querySelector( '.trrsw-none' );
		if ( none ) { none.hidden = n > 0; }
	}
	function clearSearch( panel ) {
		var q = panel.querySelector( '.trrsw-q' );
		if ( q && q.value ) { q.value = ''; }
		if ( q ) { filter( panel, '' ); }
	}

	/* ---- the open list: always whole on the screen, over everything ---- */
	function place( d ) {
		var p = panelOf( d ), b = buttonOf( d ).getBoundingClientRect(), W = root.clientWidth, H = window.innerHeight, x, y, h, w;
		var rtl = 'rtl' === window.getComputedStyle( d ).direction, edge = d.closest( '.trrsw-edge' );
		p.style.setProperty( '--trrsw-mh', ( H - 16 ) + 'px' );
		p.style.setProperty( '--trrsw-w', Math.round( Math.min( b.width, 340 ) ) + 'px' );
		w = p.offsetWidth; h = p.offsetHeight;
		if ( edge ) {
			x = b.left > W / 2 ? b.left - w - 6 : b.right + 6;
			y = b.top + b.height / 2 - h / 2;
		} else {
			x = rtl ? b.right - w : b.left;
			var below = H - b.bottom - 14, above = b.top - 14, up = h > below && above > below;
			p.style.setProperty( '--trrsw-mh', Math.max( 120, up ? above : below ) + 'px' );
			h = p.offsetHeight;
			y = up ? b.top - h - 6 : b.bottom + 6;
		}
		p.style.setProperty( '--trrsw-x', Math.round( Math.max( 8, Math.min( x, W - w - 8 ) ) ) + 'px' );
		p.style.setProperty( '--trrsw-y', Math.round( Math.max( 8, Math.min( y, H - h - 8 ) ) ) + 'px' );
	}
	function open( d ) {
		var box = boxOf( d ), p = panelOf( d );
		if ( ! box || ! p || d.open ) { return; }
		if ( shown && shown !== d ) { close( shown, false ); }
		prepare( box );
		if ( ! box.trrswKeep ) { // the menu of a block theme closes itself when the focus leaves it: moving into our list is not leaving
			box.trrswKeep = true;
			box.addEventListener( 'focusout', function ( e ) {
				if ( ! e.relatedTarget || box.contains( e.relatedTarget ) ) { e.stopPropagation(); }
			} );
		}
		if ( box.classList.contains( 'trrsw-up' ) ) {
			p.removeAttribute( 'open' );
			d.open = true;
			p.showModal();
			shown = d;
			window.setTimeout( function () { // hidden together with the menu that holds it: never leave the page locked behind it
				if ( p.open && ! visible( p ) ) { close( d, false ); }
			}, 300 );
			return;
		}
		if ( POP ) { p.setAttribute( 'popover', 'manual' ); }
		d.open = true;
		if ( POP ) {
			p.classList.add( 'trrsw-placed' );
			try { p.showPopover(); } catch ( e ) {}
			place( d );
		}
		shown = d;
	}
	function close( d, focus ) {
		var p = panelOf( d );
		if ( shown === d ) { shown = null; }
		if ( p ) {
			if ( 'DIALOG' === p.nodeName && p.open && boxOf( d ).classList.contains( 'trrsw-up' ) ) { p.close(); }
			if ( p.hasAttribute( 'popover' ) ) {
				try { p.hidePopover(); } catch ( e ) {}
				p.removeAttribute( 'popover' );
				p.classList.remove( 'trrsw-placed' );
			}
			clearSearch( p );
		}
		d.open = false;
		if ( focus ) { buttonOf( d ).focus( { preventScroll: true } ); }
	}
	function own( d ) { return isKind( d, 'popup' ) || isKind( d, 'dialog' ); }

	doc.addEventListener( 'click', function ( e ) {
		var t = e.target;
		if ( ! t || ! t.closest ) { return; }
		var b = t.closest( '.trrsw-b' ), d = b ? b.parentNode : null;
		if ( d && own( d ) ) {
			e.preventDefault();
			// a mouse already opened it by passing over: the click must not close it again
			if ( d.open && ! ( d.trrswHover && e.detail ) ) { close( d, false ); } else { open( d ); }
			d.trrswHover = false;
			return;
		}
		if ( d ) { prepare( boxOf( d ) ); return; } // the accordion opens by itself
		var x = t.closest( '.trrsw-x' );
		if ( x ) { close( x.closest( '.trrsw-p' ), true ); return; }
		if ( shown ) {
			var p = panelOf( shown );
			if ( t === p && 'DIALOG' === p.nodeName ) { // the dark part around the window
				var r = p.getBoundingClientRect();
				if ( e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom ) { close( shown, true ); }
			} else if ( ! shown.contains( t ) ) {
				close( shown, false );
			}
		}
	} );
	doc.addEventListener( 'close', function ( e ) { // Esc in a window: the browser closes it, the button gets the focus back
		if ( e.target && e.target.classList && e.target.classList.contains( 'trrsw-panel' ) ) {
			var d = e.target.closest( '.trrsw-p' );
			if ( d && d.open ) { close( d, true ); }
		}
	}, true );
	doc.addEventListener( 'input', function ( e ) {
		if ( e.target.classList && e.target.classList.contains( 'trrsw-q' ) ) { filter( e.target.closest( '.trrsw-panel' ), e.target.value ); }
	} );
	doc.addEventListener( 'keydown', function ( e ) {
		var k = e.key, d = e.target && e.target.closest ? e.target.closest( '.trrsw-p' ) : null;
		if ( 'Escape' === k && shown && isKind( shown, 'popup' ) ) {
			e.stopPropagation();
			close( shown, true );
			return;
		}
		if ( 'Escape' === k && d && d.open && isKind( d, 'accordion' ) ) { // the accordion, from the inside
			e.stopPropagation();
			close( d, true );
			return;
		}
		if ( ! d || ! own( d ) || ( 'ArrowDown' !== k && 'ArrowUp' !== k && 'Enter' !== k ) ) { return; }
		var q = e.target.classList.contains( 'trrsw-q' );
		if ( 'Enter' === k && ! q ) { return; }
		if ( ! d.open ) {
			if ( 'ArrowDown' !== k ) { return; }
			open( d );
		}
		var links = all( '.trrsw-i:not([hidden]) .trrsw-a', panelOf( d ) ), i = links.indexOf( doc.activeElement );
		e.preventDefault();
		if ( 'Enter' === k ) { // one language left in the search: Enter goes there
			if ( 1 === links.length ) { links[0].click(); }
			return;
		}
		i = 'ArrowDown' === k ? i + 1 : i - 1;
		if ( links[ i ] ) { links[ i ].focus(); }
	}, true );
	doc.addEventListener( 'focusin', function ( e ) { // Tab past the last language closes the list
		if ( shown && isKind( shown, 'popup' ) && ! shown.contains( e.target ) ) { close( shown, false ); }
	} );

	/* ---- opening on hover: a mouse only, a finger taps ---- */
	doc.addEventListener( 'pointerover', function ( e ) {
		if ( 'mouse' !== e.pointerType || ! e.target.closest ) { return; }
		var d = e.target.closest( '.trrsw-p[data-hover]' );
		if ( d ) {
			window.clearTimeout( wait );
			if ( ! d.open ) { open( d ); d.trrswHover = true; }
		} else if ( shown && shown.trrswHover ) {
			window.clearTimeout( wait );
			wait = window.setTimeout( function () {
				if ( shown && shown.trrswHover && ! panelOf( shown ).contains( doc.activeElement ) ) { close( shown, false ); }
			}, 280 );
		}
	} );
	function follow( e ) {
		if ( ! shown || ! isKind( shown, 'popup' ) || ( e && e.target && e.target.nodeType && shown.contains( e.target ) ) ) { return; }
		var r = buttonOf( shown ).getBoundingClientRect();
		if ( r.bottom < 0 || r.top > window.innerHeight || ! r.width ) { close( shown, false ); } else if ( POP ) { place( shown ); }
	}
	window.addEventListener( 'scroll', follow, { passive: true, capture: true } );
	window.addEventListener( 'resize', follow );

	/* ---- in the theme's menu ---- */

	/* OceanWP and others copy the menu in a side panel and put a prefix on every class: ours get their names back. */
	function clones() {
		all( '[class*="sidr-class-trrsw"]' ).forEach( function ( el ) {
			el.setAttribute( 'class', el.getAttribute( 'class' ).replace( /sidr-class-(?=trr|svg)/g, '' ) );
		} );
	}
	function siblings( slot ) {
		var pages = slot.parentNode.querySelector( ':scope > .wp-block-page-list' ); // «Page List»: the entries are one level down
		return Array.prototype.filter.call( pages ? pages.children : slot.parentNode.children, function ( li ) {
			return ! /trrsw-slot|trrsw-only|trrocket-lang/.test( li.className ) && visible( li );
		} );
	}
	/* Is this menu a column (the phone panel) or a row (the header)? Seen from the entries themselves, so it is true for
	   every theme and at every width. */
	function mode( slot ) {
		var list = slot.parentNode, near = siblings( slot ), col;
		if ( ! visible( list ) ) { return; }
		if ( list.closest( '.wp-block-navigation__responsive-container.is-menu-open' ) ) {
			col = true;
		} else if ( near.length > 1 ) {
			var a = near[0].getBoundingClientRect(), b = near[1].getBoundingClientRect();
			if ( ! a.height || ! b.height ) { return; }
			col = b.top >= a.bottom - 4;
		} else {
			var cs = window.getComputedStyle( list );
			col = 'column' === cs.flexDirection || ( near[0] ? near[0].getBoundingClientRect().width > window.innerWidth * .55 : 'flex' !== cs.display );
		}
		if ( list.classList.contains( col ? 'trrsw-mode-burger' : 'trrsw-mode-bar' ) ) { return; }
		list.classList.remove( 'trrsw-mode-bar', 'trrsw-mode-burger' );
		list.classList.add( col ? 'trrsw-mode-burger' : 'trrsw-mode-bar' );
	}
	/* The languages speak with the voice of the menu: colour, size and indent of the entry beside them. */
	function voice( slot ) {
		if ( ! visible( slot ) ) { return; }
		var near = siblings( slot ), link = null, i, a;
		for ( i = 0; i < near.length; i++ ) {
			a = near[ i ].querySelector( 'a' );
			if ( visible( a ) && ! near[ i ].matches( ':hover' ) ) {
				link = link || a;
				if ( ! /current|active/.test( near[ i ].className ) ) { link = a; break; }
			}
		}
		if ( ! link ) { return; }
		var item = link.closest( 'li' );
		// Entries side by side with their own height (float): the languages as tall as they are, so they stay on the same line.
		if ( slot.classList.contains( 'trrsw-only-bar' ) && 'left' === window.getComputedStyle( item ).float ) { slot.style.minHeight = item.offsetHeight + 'px'; }
		var cs = window.getComputedStyle( link ), li = item.getBoundingClientRect(), r = link.getBoundingClientRect();
		var rtl = 'rtl' === cs.direction, pad = parseFloat( rtl ? cs.paddingRight : cs.paddingLeft ) || 0;
		var out = Math.max( 0, rtl ? li.right - r.right : r.left - li.left );
		var burger = slot.parentNode.classList.contains( 'trrsw-mode-burger' ) || slot.classList.contains( 'trrsw-always' );
		var set = { auto: cs.color, afs: cs.fontSize, aff: cs.fontFamily, afw: cs.fontWeight, ind: Math.min( burger ? 64 : 32, Math.round( out + pad ) ) + 'px' };
		Object.keys( set ).forEach( function ( k ) {
			if ( slot.style.getPropertyValue( '--trrsw-' + k ) !== set[ k ] ) { slot.style.setProperty( '--trrsw-' + k, set[ k ] ); }
		} );
	}
	var watch = window.ResizeObserver ? new ResizeObserver( function () { later(); } ) : null, busy = false;
	function menus() {
		clones();
		all( '.trrsw-slot' ).forEach( function ( s ) {
			if ( watch && ! s.trrswSeen ) { s.trrswSeen = true; watch.observe( s.parentNode ); }
			mode( s );
		} );
		all( '.trrsw-slot' ).forEach( voice );
	}
	function later() {
		if ( busy ) { return; }
		busy = true;
		window.requestAnimationFrame( function () { busy = false; menus(); } );
	}

	/* ---- floating ---- */
	function floats() {
		all( '.trrsw-float' ).forEach( function ( box ) {
			if ( ! doc.elementsFromPoint || ! visible( box ) || ( shown && box.contains( shown ) ) ) { return; }
			var cs = window.getComputedStyle( box ), H = window.innerHeight, r = box.getBoundingClientRect(), top = H;
			if ( undefined === box.trrswBase ) { box.trrswBase = parseFloat( cs.bottom ); box.trrswTop = r.top; box.trrswOwn = box.style.bottom; }
			if ( ! ( box.trrswBase >= 0 ) || r.top < H / 3 && box.trrswTop < H / 3 ) { return; } // anchored at the top
			[ r.left + 4, ( r.left + r.right ) / 2, r.right - 4 ].forEach( function ( x ) {
				doc.elementsFromPoint( Math.max( 0, x ), H - 3 ).forEach( function ( el ) {
					for ( var n = el; n && n !== doc.body && n !== root; n = n.parentElement ) {
						if ( box.contains( n ) ) { return; }
						if ( /fixed|sticky/.test( window.getComputedStyle( n ).position ) ) {
							var f = n.getBoundingClientRect(); // a cookie bar along the bottom, not a full-screen overlay
							if ( f.bottom >= H - 6 && f.height > 0 && f.height < H * .6 ) { top = Math.min( top, f.top ); }
							return;
						}
					}
				} );
			} );
			var want = top < H ? Math.max( box.trrswBase, H - top + 8 ) : box.trrswBase;
			if ( want !== box.trrswNow ) {
				box.trrswNow = want;
				if ( want === box.trrswBase ) { box.style.setProperty( 'bottom', box.trrswOwn ); } else { box.style.setProperty( 'bottom', want + 'px', 'important' ); }
			}
		} );
	}
	var still = null;
	function aside() { // on a phone the floating switcher steps aside while the page scrolls
		if ( window.innerWidth > 600 || shown ) { return; }
		all( '.trrsw-float,.trrsw-edge' ).forEach( function ( b ) { b.classList.add( 'trrsw-away' ); } );
		window.clearTimeout( still );
		still = window.setTimeout( function () { all( '.trrsw-away' ).forEach( function ( b ) { b.classList.remove( 'trrsw-away' ); } ); }, 700 );
	}

	function start() {
		all( '.trrsw' ).forEach( prepare );
		menus();
		if ( doc.querySelector( '.trrsw-float,.trrsw-edge' ) ) {
			floats();
			window.setInterval( function () { if ( ! doc.hidden ) { floats(); } }, 700 );
			window.addEventListener( 'scroll', aside, { passive: true } );
		}
		if ( doc.querySelector( '.trrsw-slot,[class*="sidr-class-trrsw"]' ) ) {
			window.addEventListener( 'resize', later );
			doc.addEventListener( 'click', function () { later(); window.setTimeout( later, 80 ); window.setTimeout( later, 450 ); } );
			window.addEventListener( 'scroll', later, { passive: true } ); // a header that changes colour while scrolling
		}
	}
	if ( 'loading' !== doc.readyState ) { start(); } else { doc.addEventListener( 'DOMContentLoaded', start ); }
	window.addEventListener( 'load', menus );
	window.TRRocketSwitcherDesigns = { refresh: function () { all( '.trrsw' ).forEach( prepare ); menus(); } };
}() );
