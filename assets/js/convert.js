/* TranslateRocket — «Convert to another language» box on a page's screen (vanilla JS, AJAX). */
( function () {
	'use strict';

	var root = document.getElementById( 'trr-convert' );
	if ( ! root || typeof window.TRRocketConvert === 'undefined' ) {
		return;
	}
	var CFG  = window.TRRocketConvert;
	var post = root.getAttribute( 'data-post' );
	var sel  = document.getElementById( 'trr-convert-lang' );
	var bPre = document.getElementById( 'trr-convert-preview' );
	var bGo  = document.getElementById( 'trr-convert-go' );
	var bUn  = document.getElementById( 'trr-convert-undo' );
	var out  = document.getElementById( 'trr-convert-out' );
	var busy = false;

	function t( key ) {
		return ( CFG.i18n && CFG.i18n[ key ] ) || key;
	}
	// The sentences with a number come from the server, in the plural form of the admin's language.
	function n( key, d ) {
		return ( d && d.words && d.words[ key ] ) || '';
	}
	function el( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( text ) {
			e.textContent = text;
		}
		return e;
	}
	function clear() {
		while ( out.firstChild ) {
			out.removeChild( out.firstChild );
		}
		out.removeAttribute( 'data-trr-outcome' );
	}
	function say( text, kind ) {
		var p = el( 'p', 'trr-convert-msg', text );
		p.style.margin = '6px 0';
		if ( 'bad' === kind ) {
			p.style.color = '#b32d2e';
		} else if ( 'good' === kind ) {
			p.style.color = '#1a7f37';
		}
		out.appendChild( p );
		return p;
	}

	// The block editor keeps its own copy of the page: with unsaved changes its next «Update»
	// would write the old text over the converted one.
	function dirty() {
		try {
			if ( window.wp && wp.data && wp.data.select ) {
				var ed = wp.data.select( 'core/editor' );
				return !! ( ed && ed.isEditedPostDirty && ed.isEditedPostDirty() );
			}
		} catch ( e ) {}
		return false;
	}

	function call( what, done ) {
		if ( busy ) {
			return;
		}
		busy = true;
		clear();
		say( t( 'working' ) );
		var body = new FormData();
		body.append( 'action', 'trrocket_convert' );
		body.append( '_ajax_nonce', CFG.nonce );
		body.append( 'post', post );
		body.append( 'do', what );
		body.append( 'lang', sel ? sel.value : '' );
		var xhr = new XMLHttpRequest();
		xhr.open( 'POST', CFG.ajaxurl, true );
		xhr.onreadystatechange = function () {
			if ( 4 !== xhr.readyState ) {
				return;
			}
			busy = false;
			clear();
			var res = null;
			try {
				res = JSON.parse( xhr.responseText );
			} catch ( e ) {}
			if ( ! res || ! res.success ) {
				out.setAttribute( 'data-trr-outcome', 'error' );
				say( ( res && res.data && res.data.error ) || t( 'error' ), 'bad' );
				return;
			}
			done( res.data );
		};
		xhr.send( body );
	}

	// Asked twice, in the page itself (no browser dialog): the second button is the real one.
	function ask( question, yes, go ) {
		clear();
		say( question );
		var row = el( 'p', 'trr-convert-ask' );
		row.style.cssText = 'display:flex;flex-wrap:wrap;gap:6px;margin:6px 0';
		var y = el( 'button', 'button button-primary', yes );
		y.type = 'button';
		y.id   = 'trr-convert-yes';
		var c = el( 'button', 'button', t( 'no' ) );
		c.type = 'button';
		c.id   = 'trr-convert-no';
		y.addEventListener( 'click', go );
		c.addEventListener( 'click', clear );
		row.appendChild( y );
		row.appendChild( c );
		out.appendChild( row );
		y.focus();
	}

	function reload() {
		window.setTimeout( function () {
			window.location.reload();
		}, 1200 );
	}

	if ( sel ) {
		sel.addEventListener( 'change', function () {
			bGo.disabled = true;
			clear();
		} );
	}

	bPre.addEventListener( 'click', function () {
		call( 'preview', function ( d ) {
			out.setAttribute( 'data-trr-outcome', d.changed > 0 ? 'ready' : 'nothing' );
			if ( d.changed > 0 ) {
				say( n( 'will', d ), 'good' );
			} else {
				say( t( 'nothing' ) );
			}
			if ( d.kept && d.kept.length ) {
				say( t( 'kept' ), 'bad' );
			}
			if ( d.missing && d.missing.length ) {
				say( n( 'missing', d ) );
				var ul = el( 'ul', 'trr-convert-missing' );
				ul.style.cssText = 'margin:4px 0 6px 16px;list-style:disc;max-height:160px;overflow:auto';
				d.missing.forEach( function ( m ) {
					ul.appendChild( el( 'li', '', m.length > 90 ? m.slice( 0, 90 ) + '…' : m ) );
				} );
				if ( d.more ) {
					ul.appendChild( el( 'li', '', '… +' + d.more ) );
				}
				out.appendChild( ul );
				if ( d.changed > 0 ) {
					say( t( 'first' ) );
				}
			}
			bGo.disabled = ! ( d.changed > 0 );
		} );
	} );

	bGo.addEventListener( 'click', function () {
		if ( dirty() ) {
			clear();
			out.setAttribute( 'data-trr-outcome', 'dirty' );
			say( t( 'dirty' ), 'bad' );
			return;
		}
		ask( t( 'sure' ), t( 'yes' ), function () {
			call( 'convert', function ( d ) {
				out.setAttribute( 'data-trr-outcome', 'done' );
				say( n( 'done', d ), 'good' );
				bGo.disabled = true;
				reload();
			} );
		} );
	} );

	if ( bUn ) {
		bUn.addEventListener( 'click', function () {
			if ( dirty() ) {
				clear();
				out.setAttribute( 'data-trr-outcome', 'dirty' );
				say( t( 'dirty' ), 'bad' );
				return;
			}
			ask( t( 'undo_sure' ), t( 'undo_yes' ), function () {
				call( 'undo', function () {
					out.setAttribute( 'data-trr-outcome', 'undone' );
					say( t( 'undone' ), 'good' );
					reload();
				} );
			} );
		} );
	}
}() );
