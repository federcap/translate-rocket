/**
 * TranslateRocket — dynamic content translator.
 *
 * Translates text that JavaScript injects into the page AFTER load — cookie/consent
 * banners, popups, AJAX-loaded results — which the server-side engine can't reach.
 * Watches the DOM with a MutationObserver, asks the server for translations of the
 * text it sees (the site's EXISTING translations only; never an AI call), and swaps
 * them in. Results are cached per tab so re-opened widgets translate instantly.
 */
( function () {
	'use strict';

	var cfg = window.trrocketDyn;
	if ( ! cfg || ! cfg.ajax || ! cfg.lang || ! window.MutationObserver ) {
		return;
	}

	var ATTRS      = [ 'alt', 'title', 'placeholder', 'aria-label' ];
	var SKIP_TAGS  = { SCRIPT: 1, STYLE: 1, NOSCRIPT: 1, TEXTAREA: 1, CODE: 1, PRE: 1 };
	var HAS_LETTER = /\p{L}/u;

	var cache        = {};   // original -> translation (string) or null (known miss).
	var pendingNodes = [];   // { node, orig } text nodes awaiting a translation.
	var pendingAttrs = [];   // { el, attr, orig } attributes awaiting a translation.
	var toFetch      = {};   // set of unique originals to request next.
	var timer        = null;
	var storeKey     = 'trrocket_dyn_' + cfg.lang;

	// Warm the cache from this tab's session (instant re-translation on revisit).
	try {
		// Not while editing: a translation saved a moment ago must show up at once.
		var saved = cfg.edit ? null : window.sessionStorage.getItem( storeKey );
		if ( saved ) {
			cache = JSON.parse( saved ) || {};
		}
	} catch ( e ) {}

	// Translations the server shipped with the page for text a script is sure to write
	// (WooCommerce's checkout labels on every change of country): a cache hit is applied
	// inside the mutation callback, before paint, so they never show in the source language.
	if ( cfg.pre && typeof cfg.pre === 'object' ) {
		Object.keys( cfg.pre ).forEach( function ( k ) {
			if ( cfg.pre[ k ] ) {
				cache[ k ] = cfg.pre[ k ];
			}
		} );
	}

	function persist() {
		try {
			window.sessionStorage.setItem( storeKey, JSON.stringify( cache ) );
		} catch ( e ) {}
	}

	// A word marked by «Word explanations», its box, or a piece of the sentence around a marked word.
	function marked( el, node ) {
		if ( ! el.classList ) {
			return false;
		}
		if ( el.classList.contains( 'trrocket-we' ) || el.classList.contains( 'trrocket-we-box' ) ) {
			return true;
		}
		if ( node.nodeType !== 3 || node.parentNode !== el ) {
			return false;
		}
		for ( var c = el.firstElementChild; c; c = c.nextElementSibling ) {
			if ( c.classList && c.classList.contains( 'trrocket-we' ) ) {
				return true;
			}
		}
		return false;
	}

	// The site's «Exclude selectors», codes and people's names (a selector the browser does not understand is left out).
	var SEL = ( cfg.sel || [] ).filter( function ( s ) {
		try { document.createDocumentFragment().querySelector( s ); return true; } catch ( e ) { return false; }
	} ).join( ',' );

	// Whether a node lives inside something we must never touch.
	function skip( node ) {
		var el = node.nodeType === 3 ? node.parentNode : node;
		while ( el && el.nodeType === 1 ) {
			if ( SKIP_TAGS[ el.tagName ] ) {
				return true;
			}
			if ( el.id === 'wpadminbar' || el.id === 'trrocket-ve-bar' ) {
				return true;
			}
			if ( SEL && el.matches && el.matches( SEL ) ) {
				return true;
			}
			// The visual editor's own popups/panels are chrome, not page content:
			// translating their source-text preview would rewrite it into the target
			// language (the exact "English → Italian" flip). They also carry
			// translate="no", but match by class/id too so a stripped attribute can
			// never reintroduce the bug.
			if ( el.classList && el.classList.contains( 'trrocket-ve-pop' ) ) {
				return true;
			}
			// Text the visual editor already handles (marked by the server, or by us
			// below): the editor rewrites it as you save, and that is not new text.
			if ( cfg.edit && el.classList && el.classList.contains( 'trrocket-ed' ) ) {
				return true;
			}
			// Badges, progress marks and every other piece of the editor's own interface.
			if ( cfg.edit && ( ( typeof el.className === 'string' && /(^|\s)trrocket-ve-/.test( el.className ) ) || ( el.id && el.id.indexOf( 'trrocket-ve-' ) === 0 ) ) ) {
				return true;
			}
			if ( el.id === 'trrocket-ve-bulkpanel' || el.id === 'trrocket-ve-vispanel' || el.id === 'trrocket-ve-seopanel' ) {
				return true;
			}
			if ( el.getAttribute && el.getAttribute( 'translate' ) === 'no' ) {
				return true;
			}
			// Cookie banners (16/10/2026): legal text the provider already has in each language, set by the server.
			if ( el.id && /^(iubenda-cs-banner|iubenda-iframe|CybotCookiebotDialog|CookieDeclaration|usercentrics-root|usercentrics-cmp-ui)/.test( el.id ) ) {
				return true;
			}
			// Word explanations: a sentence with a marked word is already in the page's language (a slider that
			// clones its slides must not have its pieces looked up one by one).
			if ( marked( el, node ) ) {
				return true;
			}
			// The «do not translate» marks of other tools (Google's class, TranslatePress, Weglot),
			// as on the server; on <html>/<body> they only silence the browser's popup.
			if ( el.tagName !== 'HTML' && el.tagName !== 'BODY' && el.getAttribute && ( ( el.classList && ( el.classList.contains( 'notranslate' ) || el.classList.contains( 'skiptranslate' ) ) ) || el.hasAttribute( 'data-no-translation' ) || el.hasAttribute( 'data-wg-notranslate' ) || el.hasAttribute( 'data-notranslate' ) ) ) {
				return true;
			}
			if ( el.isContentEditable ) {
				return true;
			}
			el = el.parentNode;
			// Out of a shadow DOM: go on from the element that hosts it (its marks count too).
			if ( el && el.nodeType === 11 && el.host ) {
				el = el.host;
			}
		}
		return false;
	}

	// Trimmed text worth translating (non-empty, contains a letter), else ''.
	function want( text ) {
		var t = ( text || '' ).trim();
		return t !== '' && HAS_LETTER.test( t ) ? t : '';
	}

	function queueText( node ) {
		if ( skip( node ) ) {
			return;
		}
		var orig = want( node.nodeValue );
		if ( ! orig ) {
			return;
		}
		if ( Object.prototype.hasOwnProperty.call( cache, orig ) ) {
			if ( cache[ orig ] ) {
				applyText( node, orig, cache[ orig ] );
			}
			mark( node, orig, !! cache[ orig ] );
			return;
		}
		pendingNodes.push( { node: node, orig: orig } );
		toFetch[ orig ] = true;
		schedule();
	}

	// How many times each element asked the server about a rewritten attribute: a player that writes «0:01 of 3:20»
	// every second must not become a request a second. Texts already known are still applied after the ceiling.
	var asked = window.WeakMap ? new window.WeakMap() : null;

	function queueAttr( el, attr, rewritten ) {
		var orig = want( el.getAttribute( attr ) );
		if ( ! orig ) {
			return;
		}
		if ( rewritten && asked ) {
			// A text not known yet weighs 25, a known one 1: 20 questions at most, and an end to it if another script
			// keeps putting its own words back.
			var n = ( asked.get( el ) || 0 ) + ( Object.prototype.hasOwnProperty.call( cache, orig ) ? 1 : 25 );
			if ( n > 500 ) {
				return;
			}
			asked.set( el, n );
		}
		if ( Object.prototype.hasOwnProperty.call( cache, orig ) ) {
			if ( cache[ orig ] ) {
				el.setAttribute( attr, cache[ orig ] );
			}
			return;
		}
		pendingAttrs.push( { el: el, attr: attr, orig: orig } );
		toFetch[ orig ] = true;
		schedule();
	}

	// Walk a newly-added subtree for translatable text and attributes.
	function collect( node ) {
		if ( node.nodeType === 3 ) {
			queueText( node );
			return;
		}
		if ( node.nodeType !== 1 && node.nodeType !== 11 ) {
			return;
		}
		if ( node.nodeType === 1 && skip( node ) ) {
			return;
		}

		var i;
		for ( i = 0; i < ATTRS.length; i++ ) {
			if ( node.hasAttribute && node.hasAttribute( ATTRS[ i ] ) ) {
				queueAttr( node, ATTRS[ i ] );
			}
		}

		var walker = document.createTreeWalker( node, NodeFilter.SHOW_TEXT, null );
		var tn;
		while ( ( tn = walker.nextNode() ) ) {
			queueText( tn );
		}

		if ( node.querySelectorAll ) {
			var els = node.querySelectorAll( '[' + ATTRS.join( '],[' ) + ']' );
			var j, k;
			for ( j = 0; j < els.length; j++ ) {
				if ( skip( els[ j ] ) ) {
					continue;
				}
				for ( k = 0; k < ATTRS.length; k++ ) {
					if ( els[ j ].hasAttribute( ATTRS[ k ] ) ) {
						queueAttr( els[ j ], ATTRS[ k ] );
					}
				}
			}
		}
		adopt( node );
	}

	// Shadow DOMs (open ones): a consent banner built as a web component keeps its text there,
	// out of sight of an observer on <body>. Each one found is read and watched like the page.
	var roots = [];
	// 23/12/2026 (Table of Contents Plus: «show» / «hide» on the arrow of the index; WordPress' own search button
	// «Expand search field»): a script that rewrites an attribute of an element already there adds no node, so its
	// words stayed in the source language. Only the attributes a person reads are watched.
	var OPTS  = { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRS };
	function adopt( node ) {
		if ( ! node || ! node.querySelectorAll ) {
			return;
		}
		var all  = node.querySelectorAll( '*' );
		var list = node.nodeType === 1 ? [ node ] : [];
		var i;
		for ( i = 0; i < all.length; i++ ) {
			list.push( all[ i ] );
		}
		for ( i = 0; i < list.length; i++ ) {
			var sr = list[ i ].shadowRoot;
			if ( sr && roots.indexOf( sr ) < 0 && ! skip( list[ i ] ) ) {
				roots.push( sr );
				observer.observe( sr, OPTS );
				collect( sr );
			}
		}
	}

	// Swap a text node's source text for its translation, only if it still shows
	// the source (so we never clobber a later re-render).
	// In the visual editor, text added by JavaScript (a consent banner, a pop-up) gets
	// the same marker the server puts on the page's own text, so it can be clicked
	// and translated like everything else.
	function mark( node, orig, translated ) {
		if ( ! cfg.edit || ! node || ! node.isConnected || ! node.parentNode ) {
			return;
		}
		var parent = node.parentNode;
		if ( parent.nodeType !== 1 || ( parent.classList && parent.classList.contains( 'trrocket-ed' ) ) ) {
			return;
		}
		var span = document.createElement( 'span' );
		span.className = 'trrocket-ed trrocket-ed-dyn' + ( translated ? '' : ' trrocket-ed-untr' );
		span.setAttribute( 'data-trr-src', encodeURIComponent( orig ) );
		parent.replaceChild( span, node );
		span.appendChild( node );
	}

	function applyText( node, orig, trans ) {
		if ( ! node || ! node.isConnected || ! trans ) {
			return;
		}
		if ( ( node.nodeValue || '' ).trim() !== orig ) {
			return;
		}
		node.nodeValue = node.nodeValue.replace( orig, trans );
	}

	function schedule() {
		if ( timer ) {
			return;
		}
		timer = window.setTimeout( flush, 200 );
	}

	function flush() {
		timer = null;
		var items = Object.keys( toFetch );
		toFetch = {};
		if ( ! items.length ) {
			applyPending();
			return;
		}

		var batch = items.slice( 0, 200 );
		var rest  = items.slice( 200 );
		var r;
		for ( r = 0; r < rest.length; r++ ) {
			toFetch[ rest[ r ] ] = true;
		}

		var body = new window.URLSearchParams();
		body.append( 'action', 'trrocket_dyn' );
		body.append( 'lang', cfg.lang );
		var i;
		for ( i = 0; i < batch.length; i++ ) {
			body.append( 'items[]', batch[ i ] );
		}

		window.fetch( cfg.ajax, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} ).then( function ( res ) {
			return res.json();
		} ).then( function ( res ) {
			var data = ( res && res.success && res.data ) ? res.data : {};
			var b;
			for ( b = 0; b < batch.length; b++ ) {
				var o = batch[ b ];
				// Remember misses as null too, so we never re-ask for them.
				cache[ o ] = Object.prototype.hasOwnProperty.call( data, o ) ? data[ o ] : null;
			}
			persist();
			applyPending();
			if ( rest.length ) {
				schedule();
			}
		} ).catch( function () {
			applyPending();
		} );
	}

	// Apply everything we now know to the queued nodes/attributes. The observer is
	// paused while we write so our own edits don't feed back into it.
	function applyPending() {
		observer.disconnect();

		var keepN = [];
		var i;
		for ( i = 0; i < pendingNodes.length; i++ ) {
			var p = pendingNodes[ i ];
			if ( ! Object.prototype.hasOwnProperty.call( cache, p.orig ) ) {
				keepN.push( p );
				continue;
			}
			applyText( p.node, p.orig, cache[ p.orig ] );
			mark( p.node, p.orig, !! cache[ p.orig ] );
		}
		pendingNodes = keepN;

		var keepA = [];
		for ( i = 0; i < pendingAttrs.length; i++ ) {
			var q = pendingAttrs[ i ];
			if ( ! Object.prototype.hasOwnProperty.call( cache, q.orig ) ) {
				keepA.push( q );
				continue;
			}
			if ( cache[ q.orig ] && q.el.isConnected &&
				( q.el.getAttribute( q.attr ) || '' ).trim() === q.orig ) {
				q.el.setAttribute( q.attr, cache[ q.orig ] );
			}
		}
		pendingAttrs = keepA;

		observe();
	}

	var observer = new window.MutationObserver( function ( records ) {
		observer.disconnect();
		var i, a;
		for ( i = 0; i < records.length; i++ ) {
			var m = records[ i ];
			if ( m.type === 'childList' ) {
				for ( a = 0; a < m.addedNodes.length; a++ ) {
					collect( m.addedNodes[ a ] );
				}
			} else if ( m.type === 'characterData' ) {
				queueText( m.target );
			} else if ( m.type === 'attributes' && ! skip( m.target ) ) {
				queueAttr( m.target, m.attributeName, true );
			}
		}
		observe();
	} );

	function observe() {
		if ( document.body ) {
			observer.observe( document.body, OPTS );
		}
		var i;
		for ( i = 0; i < roots.length; i++ ) {
			observer.observe( roots[ i ], OPTS );
		}
	}

	observe();
	// A component attaches its shadow DOM after it is in the page, which no observer sees:
	// look again a few times while the page settles.
	[ 300, 1500, 4000, 8000 ].forEach( function ( ms ) {
		window.setTimeout( function () {
			if ( document.body ) {
				adopt( document.body );
			}
		}, ms );
	} );
}() );
