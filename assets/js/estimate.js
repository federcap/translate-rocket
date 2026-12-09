/* TranslateRocket — how long the free engine alone takes, said where the languages are chosen (9/12/2026).
   The uninstall of 9/12: a Romanian site, 7 languages × 1,561 sentences, no key — 35 sentences in 5 days, and nobody had
   said that MyMemory's free day (about 5,000 characters for the whole site) makes that a matter of months.
   The numbers come from PHP (src/Estimate.php); the sum is done again here because only the page knows which languages
   are ticked right now, and whether this browser translates them by itself (then MyMemory is not what will work, and
   there is nothing to announce). The boxes are printed hidden: [data-trr-estimate="wizard|languages|oneclick"]. */
( function () {
	'use strict';
	var E = window.TRRocketEstimate;
	if ( ! E ) {
		return;
	}
	var T = E.i18n || {};
	var P = E.phrases || {};
	// wp_localize_script hands numbers and booleans over as strings
	E.key = !! E.key && '0' !== E.key;
	E.read = !! E.read && '0' !== E.read;
	E.mail = !! E.mail && '0' !== E.mail;
	E.sentences = parseInt( E.sentences, 10 ) || 0;
	E.avg = parseFloat( E.avg ) || 0;
	E.dailyNo = Math.max( 1, parseInt( E.dailyNo, 10 ) || 5000 );
	E.dailyMail = Math.max( 1, parseInt( E.dailyMail, 10 ) || 50000 );
	E.warnDays = parseInt( E.warnDays, 10 ) || 2;
	E.unreadLangs = parseInt( E.unreadLangs, 10 ) || 3;
	E.missing = E.missing || {};
	E.saved = E.saved || [];

	function fmt( s ) {
		var a = arguments;
		return String( s || '' ).replace( /%(\d)\$s/g, function ( m, n ) { return a[ +n ]; } ).replace( '%s', a[ 1 ] );
	}
	function num( n ) {
		try { return Number( n ).toLocaleString( E.locale || undefined ); } catch ( e ) { return String( n ); }
	}
	// The same steps as Estimate::days() and Estimate::phrase(); the words were made in PHP, plural by plural.
	function days( chars, daily ) {
		return chars > 0 ? Math.ceil( chars / Math.max( 1, daily ) ) : 0;
	}
	function phrase( d ) {
		if ( d <= 0 ) { return ''; }
		if ( d < 14 ) { return ( P.d || {} )[ d ] || ''; }
		if ( d < 60 ) { return ( P.w || {} )[ Math.round( d / 7 ) ] || ''; }
		if ( d < 360 ) { return ( P.m || {} )[ Math.floor( d / 30 ) ] || ''; }
		return P.y || '';
	}
	E.days = days;
	E.phrase = phrase;
	/* For the «Translate my site» card while it works: the time for this many sentences still to do at the free
	   engine's daily pace — '' when it is a matter of a day or two, or when the length of the sentences is not known. */
	E.pace = function ( sentences, mail ) {
		if ( ! ( E.avg > 0 ) || ! ( sentences > 0 ) ) { return ''; }
		var d = days( sentences * E.avg, mail ? E.dailyMail : E.dailyNo );
		return d > E.warnDays ? phrase( d ) : '';
	};

	/* ---- does this browser translate by itself? (as one-click.js and the wizard ask it) ---- */
	function onAPhone() {
		var u = navigator.userAgentData;
		if ( u && typeof u.mobile === 'boolean' ) { return u.mobile; }
		return /Android|iPhone|iPad|iPod|Mobile|Silk|Kindle/i.test( navigator.userAgent || '' );
	}
	var hasApi = ! onAPhone() && !! window.isSecureContext && typeof window.Translator !== 'undefined' && !! window.Translator.availability;
	// BrowserEngine::bcp47()
	function bcp( code ) {
		code = String( code || '' ).toLowerCase();
		if ( 'zh' === code || 'zh-cn' === code ) { return 'zh-Hans'; }
		if ( 'zh-tw' === code || 'zh-hk' === code ) { return 'zh-Hant'; }
		var p = code.split( '-' );
		return p[ 1 ] ? p[ 0 ] + '-' + p[ 1 ].toUpperCase() : p[ 0 ];
	}
	var known = {}; // «ro>fr» → true|false, asked once
	function byBrowser( source, codes, done ) {
		if ( ! hasApi || ! codes.length ) { done( {} ); return; }
		Promise.all( codes.map( function ( c ) {
			var k = source + '>' + c;
			if ( Object.prototype.hasOwnProperty.call( known, k ) ) { return known[ k ]; }
			return window.Translator.availability( { sourceLanguage: bcp( source ), targetLanguage: bcp( c ) } ).then( function ( st ) {
				return !! st && 'unavailable' !== st;
			} ).catch( function () { return false; } ).then( function ( ok ) { known[ k ] = ok; return ok; } );
		} ) ).then( function ( all ) {
			var can = {};
			codes.forEach( function ( c, i ) { can[ c ] = !! all[ i ]; } );
			done( can );
		} );
	}

	/* ---- what is chosen on this screen, now ---- */
	function source( where ) {
		var el = document.getElementById( 'wizard' === where ? 'trr-wiz-source' : 'trrocket-source' );
		return ( 'oneclick' !== where && el && el.value ) ? el.value : ( E.source || 'en' );
	}
	function chosen( where ) {
		if ( 'oneclick' === where ) { return E.saved.slice(); }
		var src = source( where ), out = [];
		var sel = 'wizard' === where ? '.trr-wiz-target input:checked' : '.trr-lang-grid input[name="target_languages[]"]:checked';
		Array.prototype.forEach.call( document.querySelectorAll( sel ), function ( cb ) {
			if ( cb.value && cb.value !== src && out.indexOf( cb.value ) < 0 ) { out.push( cb.value ); }
		} );
		return out;
	}
	function sameAsSaved( codes ) {
		return codes.length === E.saved.length && codes.every( function ( c ) { return E.saved.indexOf( c ) >= 0; } );
	}
	// the owner's e-mail for MyMemory: saved already, saved in this visit, or the box on the card ticked just now
	function withMail() {
		var oc = window.TRRocketOneClick, box = document.getElementById( 'trr-oneclick-mm-ok' ), p = document.getElementById( 'trr-oneclick-consent' );
		return E.mail || !! ( oc && oc.mmEmail && '0' !== oc.mmEmail ) || !! ( box && box.checked && p && ! p.hidden );
	}

	var turn = {};
	function hide( box, why ) {
		box.hidden = true;
		box.setAttribute( 'data-trr-state', why );
		box.removeAttribute( 'data-trr-days' );
	}
	function update( box ) {
		var where = box.getAttribute( 'data-trr-estimate' );
		var codes = chosen( where );
		var mine = turn[ where ] = ( turn[ where ] || 0 ) + 1;
		if ( E.key ) { hide( box, 'key' ); return; }
		if ( ! codes.length ) { hide( box, 'none' ); return; }
		// the list under the card says nothing while it shows the same languages as the card above it
		if ( 'languages' === where && sameAsSaved( codes ) && document.getElementById( 'trr-estimate-oneclick' ) ) { hide( box, 'same' ); return; }
		byBrowser( source( where ), codes, function ( can ) {
			if ( mine !== turn[ where ] ) { return; } // two ticks in a row: only the latest answer counts
			// the languages this browser does by itself never reach MyMemory: they are not part of the sum
			var left = codes.filter( function ( c ) { return ! can[ c ]; } );
			if ( ! left.length ) { hide( box, 'browser' ); return; }
			var daily = withMail() ? E.dailyMail : E.dailyNo, head, d = 0, state;
			if ( ! E.read || ! ( E.avg > 0 ) ) {
				// pages not read yet: no number is invented — only what is certain, and only when the languages are many
				if ( left.length < E.unreadLangs ) { hide( box, 'unread-few' ); return; }
				head = fmt( T.unread, num( left.length ), num( daily ) );
				state = 'unread';
			} else {
				var sentences = 0;
				left.forEach( function ( c ) {
					// a language already saved: what it still misses; a language ticked just now: the whole site
					sentences += Object.prototype.hasOwnProperty.call( E.missing, c ) ? ( parseInt( E.missing[ c ], 10 ) || 0 ) : E.sentences;
				} );
				d = days( sentences * E.avg, daily );
				if ( d <= E.warnDays ) { hide( box, 'small' ); return; }
				head = fmt( 1 === left.length ? T.slow1 : T.slow, num( left.length ), num( E.sentences ), phrase( d ) );
				state = 'slow';
			}
			var h = box.querySelector( '.trr-estimate-head' );
			if ( h ) { h.textContent = head; }
			// «open it in Chrome or Edge» only where this browser has no translator of its own
			var wb = box.querySelector( '.trr-estimate-way-browser' );
			if ( wb ) { wb.hidden = hasApi; }
			var info = box.querySelector( '.trr-info' );
			if ( info && T.detail ) { info.setAttribute( 'data-info', fmt( T.detail, num( daily ) ) + ( hasApi || ! T.wayBrowser ? '' : ' ' + T.wayBrowser ) ); }
			box.setAttribute( 'data-trr-state', state );
			if ( d ) { box.setAttribute( 'data-trr-days', String( d ) ); } else { box.removeAttribute( 'data-trr-days' ); }
			box.setAttribute( 'data-trr-langs', String( left.length ) );
			box.hidden = false;
		} );
	}
	function all() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-trr-estimate]' ), update );
	}
	E.refresh = all;

	document.addEventListener( 'change', function ( e ) {
		var t = e.target;
		if ( ! t ) { return; }
		if ( 'target_languages[]' === t.name || 'trr-wiz-source' === t.id || 'trrocket-source' === t.id || 'trr-oneclick-mm-ok' === t.id ) { all(); }
	} );
	// In the wizard the key is one step away, on the same form: leaving for another screen would lose the languages ticked.
	document.addEventListener( 'click', function ( e ) {
		var a = e.target && e.target.closest ? e.target.closest( '.trr-estimate-wizard .trr-estimate-key' ) : null;
		var more = a ? document.querySelector( '.trr-wiz-more' ) : null;
		if ( a && more ) {
			e.preventDefault();
			more.click();
		}
	} );
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', all );
	} else {
		all();
	}
}() );
