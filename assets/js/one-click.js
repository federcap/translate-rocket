/* TranslateRocket — «Translate my site»: one button, the plugin chooses the rest (5/11/2026).
   1. the browser's translator is made ready at once, inside the click (Chrome downloads its model only after a real click);
   2. every page of the site is read (string collection, as «Scan site for text»);
   3. each language is translated: the owner's key if there is one, else the browser's translator for the languages it has,
      else MyMemory (official, free) on the server;
   4. the languages go online and the links to the translated site are shown. */
( function () {
	'use strict';
	var C = window.TRRocketOneClick;
	var go = document.getElementById( 'trr-oneclick-go' );
	if ( ! C || ! go || ! window.fetch || ! window.FormData ) {
		return;
	}
	var run = document.getElementById( 'trr-oneclick-run' );
	var fill = document.getElementById( 'trr-oneclick-fill' );
	var step = document.getElementById( 'trr-oneclick-step' );
	var eng = document.getElementById( 'trr-oneclick-engine' );
	var end = document.getElementById( 'trr-oneclick-end' );
	var T = C.i18n || {};
	var busy = false;
	// 7/11/2026 (Federico: «fai anche pausa/stop»): every step waits at gate() while paused and stops there on Stop.
	var paused = false, stopped = false, resumeNow = null;
	var pauseBtn = document.getElementById( 'trr-oneclick-pause' );
	var stopBtn = document.getElementById( 'trr-oneclick-stop' );
	var STOP = 'trr-stop';
	function gate() {
		if ( stopped ) { return Promise.reject( new Error( STOP ) ); }
		if ( ! paused ) { return Promise.resolve(); }
		return new Promise( function ( ok ) { resumeNow = ok; } ).then( gate );
	}
	var lastSaid = '', saidPaused = false; // on Resume, the progress line comes back at once
	function setPaused( p ) {
		paused = p;
		if ( pauseBtn ) { pauseBtn.textContent = p ? ( '▶ ' + ( T.resume || 'Resume' ) ) : ( '⏸ ' + ( T.pause || 'Pause' ) ); }
		if ( run ) { run.classList.toggle( 'is-paused', p ); }
		go.classList.toggle( 'is-paused', p ); // 10/11/2026: the rocket stops with the bar
		if ( p ) { if ( ! saidPaused ) { lastSaid = step.textContent; } saidPaused = true; say( T.paused || '' ); }
		else if ( saidPaused ) { saidPaused = false; if ( busy && ! stopped && lastSaid ) { say( lastSaid ); } }
		if ( ! p && resumeNow ) { var r = resumeNow; resumeNow = null; r(); }
	}
	if ( pauseBtn ) {
		pauseBtn.addEventListener( 'click', function () { if ( busy && ! stopped ) { setPaused( ! paused ); } } );
	}
	if ( stopBtn ) {
		stopBtn.addEventListener( 'click', function () {
			if ( ! busy || stopped ) { return; }
			stopped = true;
			stopBtn.disabled = true;
			if ( pauseBtn ) { pauseBtn.disabled = true; }
			say( T.stopping || '' );
			if ( paused ) { setPaused( false ); }
		} );
	}

	function fmt( s ) {
		var a = arguments;
		return String( s || '' ).replace( /%(\d)\$s/g, function ( m, n ) { return a[ +n ]; } ).replace( '%s', a[ 1 ] );
	}
	function say( t ) { step.textContent = t; }
	// 7/11/2026 (Federico): show the page being read, or the sentence being translated, under the progress line.
	var nowBox = document.getElementById( 'trr-oneclick-now' );
	var nowLab = document.getElementById( 'trr-oneclick-now-lab' );
	var nowWhat = document.getElementById( 'trr-oneclick-now-what' );
	function now( label, what ) {
		if ( ! nowBox ) { return; }
		if ( ! what ) { nowBox.hidden = true; return; }
		nowLab.textContent = label || '';
		nowWhat.textContent = what;
		nowBox.hidden = false;
	}
	function pagePath( u ) {
		try {
			var x = new URL( u, location.href ), p = decodeURIComponent( x.pathname + x.search );
			return '/' === p ? '🏠 ' + x.host + '/' : p;
		} catch ( e ) { return String( u ); }
	}
	function shortText( t ) {
		t = String( t ).replace( /<\/?\d{1,3}\/?>/g, '' ).replace( /\s+/g, ' ' ).trim();
		return '«' + ( t.length > 90 ? t.slice( 0, 88 ) + '…' : t ) + '»';
	}
	function bar( p ) { fill.style.width = Math.max( 2, Math.min( 100, Math.round( p ) ) ) + '%'; }
	// 7/11/2026: the same tab id as the Translations screen (sessionStorage «trrTab»): the server refuses a second run
	// from another tab and ends this one when «Stop» is pressed next to an hourglass, in any tab.
	function tabId() {
		try {
			var v = window.sessionStorage.getItem( 'trrTab' );
			if ( ! v ) { v = Math.random().toString( 36 ).slice( 2, 14 ); window.sessionStorage.setItem( 'trrTab', v ); }
			return v;
		} catch ( e ) { return window.trrTabId || ( window.trrTabId = Math.random().toString( 36 ).slice( 2, 14 ) ); }
	}
	// 17/12/2026 (uhpedrive.com: two days, «HTTP 403 (translate_step)»): WordPress keeps a page's security codes 12 to
	// 24 hours; a run that outlives them is refused at every step. New codes are asked once and the step is sent again.
	function fresh() {
		var b = new FormData();
		b.append( 'action', 'trrocket_fresh_nonces' );
		return fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: b } ).then( function ( r ) { return r.ok ? r.json() : null; } ).then( function ( j ) {
			if ( ! j || ! j.success || ! j.data ) { return null; }
			var map = {};
			[ 'nonce', 'stepNonce', 'brNonce' ].forEach( function ( k ) { if ( j.data[ k ] ) { map[ C[ k ] ] = j.data[ k ]; C[ k ] = j.data[ k ]; } } );
			return map;
		}, function () { return null; } );
	}
	function post( data, again ) {
		var b = new FormData();
		Object.keys( data ).forEach( function ( k ) { b.append( k, data[ k ] ); } );
		if ( /^trrocket_(translate_step|browser_pending|browser_store|browser_beat)$/.test( data.action || '' ) ) { b.append( 'tab', tabId() ); }
		return fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: b } ).then( function ( r ) {
			if ( 403 === r.status && ! again ) {
				return fresh().then( function ( map ) {
					if ( ! map ) { throw new Error( 'HTTP 403 (' + String( data.action || '' ).replace( /^trrocket_/, '' ) + ')' ); }
					var d = {};
					Object.keys( data ).forEach( function ( k ) { d[ k ] = Object.prototype.hasOwnProperty.call( map, data[ k ] ) ? map[ data[ k ] ] : data[ k ]; } );
					return post( d, true );
				} );
			}
			if ( ! r.ok ) { throw new Error( 'HTTP ' + r.status + ' (' + String( data.action || '' ).replace( /^trrocket_/, '' ) + ')' ); } // 1.8.85: which step, in «Send the error»
			return r.json().catch( function ( e ) {
				// 29/12/2026 (error report 1460, «Unexpected token '<'… is not valid JSON»): a page instead of the answer; say which step
				if ( e && 'SyntaxError' === e.name ) { throw new Error( e.message + ' (' + String( data.action || '' ).replace( /^trrocket_/, '' ) + ')' ); }
				throw e;
			} );
		} );
	}
	// «already running in another tab» / «Stop» pressed next to an hourglass (maybe in another tab): end the run here.
	var ALREADY = 'trr-already:';
	function guard( x ) {
		if ( x && x.already ) { throw new Error( ALREADY + x.already ); }
		if ( x && x.stopped ) { stopped = true; throw new Error( STOP ); }
	}
	function wait( s ) { return new Promise( function ( ok ) { setTimeout( ok, s * 1000 ); } ); }
	// 22/12/2026 (error report 1323: «Failed to fetch» after days of «Translate my site», Cloudflare key, 12 languages):
	// the browser lost the connection to its own site for a few minutes (Wi-Fi, sleep, a host restart) and a run of
	// 108,000 translations ended on «Something went wrong». A network error (not an answer of the server) is waited out.
	function isNet( e ) { return !! e && 'TypeError' === e.name; }
	// 1.8.63 (28/11/2026, the 88,695-sentence shop: 10 hours and no word on how long it would take): the time left at the
	// pace of this run, once it is known (after a minute and a few steps). Days are said as hours with the tab open.
	function eta( left, done, since, reading ) {
		var secs = ( Date.now() - since ) / 1000;
		if ( done < 10 || secs < 60 || left <= 0 ) { return ''; }
		var rest = left * secs / done;
		if ( rest < 90 ) { return ''; }
		if ( rest < 5400 ) { return ' · ' + fmt( reading ? T.readMin : T.etaMin, String( Math.round( rest / 60 ) ) ); }
		return ' · ' + fmt( reading ? T.readHours : T.etaHours, String( Math.round( rest / 3600 ) ) );
	}
	// 9/12/2026 (uninstall: 7 languages × 1,561 sentences, no key, 35 sentences in 5 days): with MyMemory the speed of
	// this run says nothing — its free day ends after about 5,000 characters. The time for what is left at that daily
	// pace (estimate.js does the sum, the same as before the click); '' when it is a day or two: then eta() speaks.
	var EST = window.TRRocketEstimate;
	function pace( sentences ) {
		var t = EST && EST.pace && T.paceFree ? EST.pace( sentences, !! C.mmEmail ) : '';
		return t ? ' · ' + fmt( T.paceFree, t ) : '';
	}

	/* ---- the browser's own translator ---- */
	function onAPhone() {
		var u = navigator.userAgentData;
		if ( u && typeof u.mobile === 'boolean' ) { return u.mobile; }
		return /Android|iPhone|iPad|iPod|Mobile|Silk|Kindle/i.test( navigator.userAgent || '' );
	}
	var browserOk = ! C.hasKey && ! onAPhone() && window.isSecureContext && typeof window.Translator !== 'undefined' && !! window.Translator.create;
	var translators = {}; // language code → Promise of a translator (null when this language cannot be done here)
	// 1.8.87 (12/12/2026, deactivation «Other»: Chrome, 37 of 50 sentences in 11 minutes, not reproduced): how the run
	// went, in a few words and no site text — per language the engine and the state of the browser's translator, and
	// how many sentences came back empty or failed. Saved on the site at the end; the deactivation box sends it.
	var diag = { tr: {}, eng: {}, empty: 0, fail: 0 };
	// 1.8.96 (19/12/2026, deactivation «I couldn't make it work» after 25 minutes, Chrome, wizard done, «last run: no
	// run»): the run was saved only at its end, so a run left halfway looked like no click at all. Now the click, the end
	// of the reading and leaving the page halfway are saved too (the end still replaces them).
	var phase = '';
	function savePhase( p ) {
		phase = p;
		saveDiag( p, 0 );
	}
	window.addEventListener( 'pagehide', function () {
		if ( ! busy || ! phase || ! navigator.sendBeacon ) { return; }
		var b = new FormData();
		b.append( 'action', 'trrocket_oneclick_diag' );
		b.append( 'nonce', C.nonce );
		b.append( 'outcome', 'left-' + phase );
		b.append( 'missing', '0' );
		b.append( 'langs', '' );
		b.append( 'empty', String( diag.empty ) );
		b.append( 'fail', String( diag.fail ) );
		navigator.sendBeacon( C.ajax, b );
	} );
	function saveDiag( outcome, missing ) {
		var langs = C.langs.map( function ( l ) { return l.code + ':' + ( diag.eng[ l.code ] || '-' ) + ( diag.tr[ l.code ] ? '/' + diag.tr[ l.code ] : '' ); } ).join( ',' );
		post( { action: 'trrocket_oneclick_diag', nonce: C.nonce, outcome: outcome, missing: String( missing || 0 ), langs: langs, empty: String( diag.empty ), fail: String( diag.fail ) } ).catch( function () {} );
	}

	// 1.8.74 (6/12/2026, the fa_IR deactivation: 6 minutes before the card said the server could not reach MyMemory, then
	// back to TranslatePress): when MyMemory is the engine that will work, ask before the click whether this server reaches
	// it, and say it at once with the two free ways around it. The run then does not wait for it either.
	var warn = document.getElementById( 'trr-oneclick-warn' ), preUnreach = '';
	function keyButton( box, primary ) {
		if ( C.hasKey || ! C.aiUrl || ! T.keyBtn ) { return; }
		var a = document.createElement( 'a' );
		a.className = primary ? 'button button-primary' : 'button';
		a.href = C.aiUrl;
		a.textContent = T.keyBtn;
		box.appendChild( a );
	}
	// 1.8.86 (12/12/2026, Federico: «per Safari non c'è un traduttore alternativo?»): Safari, Firefox and the phones have no
	// translator a site can use. Before the click, the three free ways in plain words, with Safari's limits said openly;
	// then one real word through MyMemory says whether its free day is already over on this server.
	var noBrowser = ! C.hasKey && ! browserOk && typeof window.Translator === 'undefined' && T.nbTitle;
	var isSafari = /^((?!chrome|chromium|android|crios|fxios|edg|opr).)*safari/i.test( navigator.userAgent || '' );
	var nbList = null;
	function noBrowserBox() {
		warn.innerHTML = '';
		warn.setAttribute( 'data-trrocket', 'no-browser-translator' );
		var h = document.createElement( 'p' );
		var hs = document.createElement( 'strong' );
		hs.textContent = T.nbTitle;
		h.appendChild( hs );
		if ( isSafari && T.nbSafari ) { h.appendChild( document.createTextNode( ' ' + T.nbSafari ) ); }
		warn.appendChild( h );
		var c = document.createElement( 'p' );
		c.textContent = T.nbChoose;
		warn.appendChild( c );
		nbList = document.createElement( 'ol' );
		nbList.className = 'trr-oneclick-ways';
		var l1 = document.createElement( 'li' );
		l1.className = 'trr-way-mm';
		l1.textContent = T.nbMm;
		nbList.appendChild( l1 );
		var l2 = document.createElement( 'li' );
		l2.className = 'trr-way-key';
		l2.appendChild( document.createTextNode( T.nbKey + ' ' ) );
		keyButton( l2, false );
		nbList.appendChild( l2 );
		var l3 = document.createElement( 'li' );
		l3.className = 'trr-way-open';
		l3.appendChild( document.createTextNode( T.nbOpen + ' ' ) );
		var cp = document.createElement( 'button' );
		cp.type = 'button';
		cp.className = 'button';
		cp.textContent = T.nbCopy;
		var ok = document.createElement( 'span' );
		ok.className = 'description';
		ok.setAttribute( 'role', 'status' );
		cp.addEventListener( 'click', function () {
			var u = String( window.location.href );
			var done = function () { ok.textContent = ' ' + T.nbCopied; };
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( u ).then( done ).catch( function () { window.prompt( T.nbCopy, u ); } );
			} else {
				window.prompt( T.nbCopy, u );
			}
		} );
		l3.appendChild( cp );
		l3.appendChild( ok );
		nbList.appendChild( l3 );
		warn.appendChild( nbList );
		warn.hidden = false;
	}
	if ( warn && noBrowser ) { noBrowserBox(); }
	if ( warn && ! C.hasKey && ! browserOk && T.warnReach ) {
		post( { action: 'trrocket_oneclick_reach', nonce: C.nonce, 'try': noBrowser ? '1' : '' } ).then( function ( j ) {
			var d = j && j.success && j.data;
			if ( ! d || d.ok ) { return; }
			if ( 'limit' === d.state && nbList ) {
				// MyMemory answers, but today's free share of this server is gone: way 1 is crossed out, way 2 comes first
				warn.setAttribute( 'data-trr-mm', 'limit' );
				nbList.firstChild.style.textDecoration = 'line-through';
				var lim = document.createElement( 'p' );
				var ls = document.createElement( 'strong' );
				ls.textContent = T.nbLimit;
				lim.appendChild( ls );
				warn.insertBefore( lim, nbList );
				var kb = nbList.querySelector( '.trr-way-key .button' );
				if ( kb ) { kb.className = 'button button-primary'; }
				return;
			}
			if ( 'limit' === d.state ) { return; }
			preUnreach = String( d.detail || d.state || '?' );
			warn.innerHTML = '';
			warn.setAttribute( 'data-trrocket', 'unreach-before' );
			var a = document.createElement( 'p' );
			var s = document.createElement( 'strong' );
			s.textContent = fmt( T.warnReach, preUnreach );
			a.appendChild( s );
			warn.appendChild( a );
			var b = document.createElement( 'p' );
			b.textContent = ( T.warnWays || '' ) + ' ';
			keyButton( b, true );
			warn.appendChild( b );
			warn.hidden = false;
		} ).catch( function () {} );
	}

	// 1.8.74: under a run that failed, one button sends the error to the developer — only when the owner presses it.
	function reportBox( kind, detail ) {
		if ( ! T.reportBtn ) { return null; }
		var box = document.createElement( 'div' );
		box.className = 'trr-oneclick-report';
		box.setAttribute( 'data-trrocket', 'report' );
		var q = document.createElement( 'p' );
		q.textContent = T.reportAsk + ' ';
		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'button';
		btn.textContent = T.reportBtn;
		q.appendChild( btn );
		var w = document.createElement( 'p' );
		w.className = 'description';
		w.textContent = T.reportWhat || '';
		btn.addEventListener( 'click', function () {
			btn.disabled = true;
			post( { action: 'trrocket_oneclick_report', nonce: C.nonce, kind: kind, detail: String( detail || '' ).slice( 0, 500 ) } ).then( function ( j ) {
				w.textContent = j && j.success ? T.reportOk : T.reportNo;
				box.setAttribute( 'data-sent', j && j.success ? '1' : '0' );
				if ( ! ( j && j.success ) ) { btn.disabled = false; }
			} ).catch( function () { w.textContent = T.reportNo; btn.disabled = false; box.setAttribute( 'data-sent', '0' ); } );
		} );
		box.appendChild( q );
		box.appendChild( w );
		return box;
	}

	function prepare( l ) {
		if ( ! browserOk ) {
			return Promise.resolve( null );
		}
		var lastPct = -1;
		var p = Promise.resolve( window.Translator.availability ? window.Translator.availability( { sourceLanguage: C.source, targetLanguage: l.bcp } ) : 'available' ).then( function ( st ) {
			if ( ! st || 'unavailable' === st ) { diag.tr[ l.code ] = 'unavailable'; return null; }
			diag.tr[ l.code ] = 'available' === st ? 'ready' : 'download';
			return window.Translator.create( {
				sourceLanguage: C.source,
				targetLanguage: l.bcp,
				monitor: function ( m ) {
					m.addEventListener( 'downloadprogress', function ( e ) {
						var pct = Math.round( ( e.loaded || 0 ) * 100 );
						if ( pct !== lastPct && pct < 100 ) { lastPct = pct; say( fmt( T.download, pct + '%' ) ); }
					} );
				},
			} );
		} ).then( function ( tr ) {
			if ( tr && 'download' === diag.tr[ l.code ] ) { diag.tr[ l.code ] = 'downloaded'; }
			return tr;
		} ).catch( function ( e ) { diag.tr[ l.code ] = 'error-' + String( ( e && e.name ) || 'x' ).replace( /[^A-Za-z]/g, '' ).slice( 0, 24 ); return null; } );
		var settled = false;
		p = p.then( function ( tr ) { settled = true; return tr; } );
		// A model that never arrives must not hold the whole run: after 90 s this language goes to the server.
		return Promise.race( [ p, wait( 90 ).then( function () { if ( ! settled ) { diag.tr[ l.code ] = 'stuck' + ( lastPct >= 0 ? lastPct : '' ); } return null; } ) ] );
	}

	// 15/12/2026: a button for the language model Chrome would not download without a click of its own.
	function askClick( l ) {
		return new Promise( function ( ok ) {
			var box = document.createElement( 'p' );
			box.className = 'trr-oneclick-needclick';
			var msg = document.createElement( 'span' );
			msg.textContent = fmt( T.needClick, l.label || l.code ) + ' ';
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'button button-primary';
			b.textContent = fmt( T.needClickBtn, l.label || l.code );
			var s = document.createElement( 'button' );
			s.type = 'button';
			s.className = 'button-link';
			s.textContent = T.needClickSkip;
			box.appendChild( msg );
			box.appendChild( b );
			box.appendChild( document.createTextNode( ' ' ) );
			box.appendChild( s );
			step.parentNode.insertBefore( box, step.nextSibling );
			var done = false;
			function finish( tr ) {
				if ( done ) { return; }
				done = true;
				if ( box.parentNode ) { box.parentNode.removeChild( box ); }
				ok( tr );
			}
			b.addEventListener( 'click', function () {
				b.disabled = true;
				s.disabled = true;
				diag.tr[ l.code ] = 'clicked';
				prepare( l ).then( finish ); // inside this click: Chrome lets this download start
			} );
			s.addEventListener( 'click', function () { diag.tr[ l.code ] = 'skipped'; finish( null ); } );
			wait( 120 ).then( function () { if ( ! b.disabled ) { diag.tr[ l.code ] = 'noclick'; finish( null ); } } );
		} );
	}

	var MARK = /<\/?\d{1,3}\/?>/g;
	function marks( t ) { return ( String( t ).match( MARK ) || [] ).join( '' ); }
	function firstLetter( t ) {
		var re = /<\/?\d{1,3}\/?>|\p{L}/gu, m;
		while ( ( m = re.exec( String( t ) ) ) ) { if ( /^\p{L}$/u.test( m[ 0 ] ) ) { return m; } }
		return null;
	}
	function keepCapital( src, out, bcp ) {
		if ( ! out ) { return out; }
		var a = firstLetter( src ), b = firstLetter( out );
		if ( ! a || ! b || a[ 0 ] === a[ 0 ].toLowerCase() || b[ 0 ] === b[ 0 ].toUpperCase() ) { return out; }
		var up;
		try { up = b[ 0 ].toLocaleUpperCase( bcp ); } catch ( e ) { up = b[ 0 ].toUpperCase(); }
		return out.slice( 0, b.index ) + up + out.slice( b.index + b[ 0 ].length );
	}
	// A sentence with a link travels with numbered marks: the whole sentence first; if the marks do not come back as
	// they left, the pieces between them one by one (as browser-engine.js).
	function tagSafe( tr, text ) {
		var want = marks( text );
		var p = '' === want ? tr.translate( text ) : tr.translate( text ).then( function ( w ) {
			return w && marks( w ) === want ? w : null;
		}, function () { return null; } ).then( function ( w ) {
			if ( w ) { return w; }
			var bits = String( text ).split( /(<\/?\d{1,3}\/?>)/ );
			return bits.reduce( function ( ch, bit, k ) {
				return ch.then( function ( acc ) {
					if ( k % 2 === 1 || '' === bit.trim() ) { return acc + bit; }
					var lead = bit.match( /^\s*/ )[ 0 ], tail = bit.match( /\s*$/ )[ 0 ];
					return tr.translate( bit.trim() ).catch( function () { return ''; } ).then( function ( t ) {
						return acc + lead + ( t && t.trim() ? t.trim() : bit.trim() ) + tail;
					} );
				} );
			}, Promise.resolve( '' ) );
		} );
		return p;
	}

	// Sentences a language had to do when it started: the languages still to come have about as many (same site).
	var perLang = 0;
	// 28/12/2026 (error report 1453, «HTTP 500 (browser_store)» after 7,396 sentences): one bad answer of the site ended
	// the whole run in the browser, while onServer() has always tried again. Same patience here: 5 more tries (15 for a
	// network error), and «Stop» still ends the wait. A site that refuses the request (4xx) is not asked again.
	function postAgain( data, retry ) {
		return post( data ).catch( function ( e ) {
			var no = ! e || STOP === e.message || /^HTTP 4/.test( e.message || '' );
			if ( no || retry >= ( isNet( e ) ? 15 : 5 ) ) { throw e; }
			return wait( Math.min( 60, 10 * ( retry + 1 ) ) ).then( gate ).then( function () { return postAgain( data, retry + 1 ); } );
		} );
	}
	function inBrowser( l, tr, share, after ) {
		var tried = {}, seen = 0, total = Math.max( 1, l.missing ), since = Date.now();
		function round() {
			return postAgain( { action: 'trrocket_browser_pending', nonce: C.brNonce, lang: l.code, first: seen ? '' : '1' }, 0 ).then( function ( j ) {
				var d = ( j && j.data ) || {};
				guard( d );
				var items =( d.items || [] ).filter( function ( it ) { return ! Object.prototype.hasOwnProperty.call( tried, it.text ); } );
				if ( ! items.length ) { return; }
				// 1.8.63: the server says how many are still missing — the real total, not the count from when the page opened
				var miss = parseInt( d.missing, 10 );
				if ( miss >= 0 ) { total = seen + miss; }
				total = Math.max( total, seen + items.length );
				perLang = Math.max( perLang, total );
				var out = [], halt = null;
				return items.reduce( function ( ch, it ) {
					return ch.then( function () {
						// 7/11/2026: every 10 sentences a light heartbeat, so «Stop» from another tab arrives within seconds
						if ( seen > 0 && seen % 10 === 0 ) {
							return post( { action: 'trrocket_browser_beat', nonce: C.brNonce, lang: l.code } ).then( function ( j ) { guard( j && j.data ); }, function ( e ) { if ( e && STOP === e.message ) { throw e; } } );
						}
					} ).then( gate ).then( function () {
						tried[ it.text ] = true;
						now( T.nowText, shortText( it.text ) );
						return tagSafe( tr, it.text ).then( function ( t ) {
							t = keepCapital( it.text, t, l.bcp );
							if ( t && t.trim() ) { out.push( { text: it.text, ids: it.ids, translation: t } ); } else { diag.empty++; }
						}, function () { diag.fail++; } ).then( function () {
							seen++;
							say( fmt( T.translating, l.label, seen, total ) + eta( total - seen + ( after || 0 ) * perLang, seen, since ) );
							share( seen / total );
						} );
					} );
				}, Promise.resolve() ).catch( function ( e ) { halt = e; } ).then( function () {
					// on Stop too: what the browser has translated so far is saved before stopping
					if ( ! out.length ) { return null; }
					var save = { action: 'trrocket_browser_store', nonce: C.brNonce, lang: l.code, items: JSON.stringify( out ) };
					return halt ? post( save ) : postAgain( save, 0 );
				} ).then( function () {
					if ( halt ) { throw halt; }
					return round();
				} );
			} );
		}
		return round().then( function () { return { left: 0 }; } );
	}

	/* ---- on the server: the owner's key, or MyMemory ---- */
	function onServer( l, engine, share, after ) {
		now(); // the server works on many sentences at once: no single one to show
		var done = 0, laps = 0, retry = 0, since = Date.now(), first = -1;
		function lap() {
			return gate().then( function () {
				return post( { action: 'trrocket_translate_step', trrocket_auto_nonce: C.stepNonce, lang: l.code, engine: engine, done: done } ).then( function ( j ) {
				if ( ! j || ! j.success ) { throw new Error( ( j && j.data && j.data.error ) || '?' ); }
				var x = j.data;
				guard( x );
				retry = 0;
				done = x.total || done;
				laps++;
				var left = x.left >= 0 ? x.left : 0;
				if ( first < 0 ) { first = done; }
				perLang = Math.max( perLang, done + left );
				say( fmt( T.translating, l.label, done, done + left ) + ( ( engine === C.free && pace( left + ( after || 0 ) * perLang ) ) || eta( left + ( after || 0 ) * perLang, done - first, since ) ) );
				share( done / Math.max( 1, done + left ) );
				if ( x.wait && laps < 2000 ) { return wait( x.wait ).then( lap ); }
				if ( x.error && ! x.count ) {
					// MyMemory's day is over (or the engine stopped): what is done stays, the rest waits.
					return { left: left, error: x.error, rest: !! x.rest };
				}
				if ( x.more && x.count > 0 && laps < 400 ) { return lap(); }
				return { left: left };
			}, function ( e ) {
				if ( e && STOP === e.message ) { throw e; }
				if ( retry < 5 || ( isNet( e ) && retry < 15 ) ) { retry++; return wait( Math.min( 60, 10 * retry ) ).then( lap ); } // network: about 12 minutes
				throw e;
			} );
			} );
		}
		return lap();
	}

	/* ---- 1. read the site ---- */
	// 16/12/2026 (night check, three nights): a site whose firewall refuses every page (403) on a day MyMemory's limit
	// was already over was told «the free daily limit was already reached… press the button again tomorrow» — the
	// estimate of the sentences still counted. Tomorrow the pages are still refused: count what the reading got back.
	var readOk = 0, readBad = 0;
	function readSite( share ) {
		var S = C.scan || {};
		var urls = ( S.urls || [] ).slice();
		var total = Math.max( urls.length, 1 + ( parseInt( S.total, 10 ) || 0 ) );
		var planned = total; // the server's own count: a page it lists but cannot link must not look like a site that grew
		var given = urls.length - 1, block = parseInt( S.block, 10 ) || 500, i = 0;
		// 1.8.63 (28/11/2026): «Stop» said «continue from where it stopped» and the next click read every page again from
		// the first (2,023 pages, 3.7 hours on the test shop). The server keeps the place; read in the last day: skipped.
		var R = C.read || {};
		if ( R.fresh ) {
			say( T.readSkip || '' );
			share( 1 );
			return wait( 1.5 );
		}
		i = Math.max( 0, parseInt( R.from, 10 ) || 0 );
		var startAt = i, since = Date.now();
		function keep( last ) {
			var d = { action: 'trrocket_oneclick_read', nonce: C.nonce, i: String( i ), total: String( planned ) };
			if ( last ) { d.done = '1'; }
			C.read = last ? { fresh: true } : { from: i }; // a second click without reloading the page
			// 9/12/2026: at the end of the reading the server says how long a sentence of this site is (for pace())
			return post( d ).then( function ( j ) {
				var a = j && j.success && j.data ? parseFloat( j.data.avg ) : 0;
				if ( a > 0 && EST ) { EST.avg = a; EST.read = true; }
			} ).catch( function () {} );
		}
		function more() {
			if ( given >= total - 1 ) { return Promise.resolve( false ); }
			return post( { action: 'trrocket_scan_urls', _ajax_nonce: S.nonce, offset: String( given ) } ).then( function ( j ) {
				var got = ( j && j.success && j.data && j.data.urls ) ? j.data.urls : [];
				given += block;
				got.forEach( function ( u ) { if ( urls.indexOf( u ) < 0 ) { urls.push( u ); } } );
				return got.length > 0;
			} ).catch( function () { return false; } );
		}
		function next() {
			if ( i >= urls.length && i < total ) {
				return more().then( function ( ok ) { if ( ! ok ) { total = urls.length; } return next(); } );
			}
			if ( i >= total || i >= urls.length ) { return keep( true ); }
			return gate().then( readOne, function ( e ) { return keep( false ).then( function () { throw e; } ); } );
		}
		function readOne() {
			if ( i > startAt && 0 === ( i - startAt ) % 20 ) { keep( false ); }
			say( fmt( T.reading, i + 1, total ) + eta( total - i, i - startAt, since, true ) );
			now( T.nowPage, pagePath( urls[ i ] ) );
			share( i / total );
			// The visit itself collects the page's sentences; the answer is thrown away.
			// 1.8.77: a site address on another origin than the dashboard carries the guest token (GuestScan::for_reader): no login cookie goes there, so it is asked without one (an opaque answer is enough: the visit collects).
			return fetch( urls[ i ], ( function ( u ) { var x = false; try { x = new URL( u, location.href ).origin !== location.origin; } catch ( e ) {} return x ? { mode: 'no-cors', credentials: 'omit', cache: 'no-store' } : { credentials: 'same-origin', cache: 'no-store' }; } )( urls[ i ] ) ).then( function ( r ) {
				if ( r && 'opaque' !== r.type && ! r.ok ) { readBad++; } else { readOk++; }
			}, function () { readBad++; } ).then( function () {
				i++;
				return wait( 0.12 ).then( next );
			} );
		}
		return next();
	}

	var live = document.getElementById( 'trr-oneclick-live' );
	function langDone( l ) {
		return post( { action: 'trrocket_oneclick_done', nonce: C.nonce, lang: l.code } ).then( function ( j ) {
			var d = ( j && j.success && j.data ) || {};
			if ( ! d.online || ! live ) { return; }
			var row = document.createElement( 'span' );
			row.className = 'trr-oneclick-live-row';
			row.appendChild( document.createTextNode( '✅ ' + fmt( T.langOnline, d.label || l.label ) + ' ' ) );
			var a = document.createElement( 'a' );
			a.href = d.home;
			a.target = '_blank';
			a.rel = 'noopener';
			a.textContent = T.see + ' ↗';
			row.appendChild( a );
			live.appendChild( row );
			live.hidden = false;
		} ).catch( function () {} );
	}

	function finish( left, limited, unreach ) {
		say( T.finishing );
		var tries = 0;
		function ask() {
			return post( { action: 'trrocket_oneclick_done', nonce: C.nonce } ).catch( function ( e ) {
				// 29/12/2026 (error report 1460): one bad answer (HTTP 500, an error page) here ended a finished run on
				// «Something went wrong»: tried again as in postAgain(). A refusal (4xx) is not asked again.
				if ( ! /^HTTP 4/.test( ( e && e.message ) || '' ) && tries < ( isNet( e ) ? 6 : 5 ) ) { tries++; return wait( 10 * tries ).then( ask ); }
				throw e;
			} );
		}
		return ask().then( function ( j ) {
			var d = ( j && j.data ) || {};
			var langs = d.langs || [];
			var missing = 0;
			end.innerHTML = '';
			// d998 (26/11/2026): «Done! Your site is now in» listed 76 languages, 74 of them with 0 sentences. Only the
			// languages that went online are named; the others are counted as waiting.
			var live = langs.filter( function ( x ) { return false !== x.online; } );
			var h = document.createElement( 'p' );
			h.className = live.length === langs.length ? 'trr-oneclick-ok' : 'trr-oneclick-part';
			var names = live.map( function ( x ) { return x.label; } ).join( ', ' );
			langs.forEach( function ( x ) { missing += x.missing || 0; } );
			// 3/12/2026 (disattivazione «Passo a TranslatePress»: Safari, nessuna chiave, 55% dopo 33 minuti): con il
			// limite del giorno finito la scheda diceva «Done!» con 68 frasi ancora da fare, e solo «riprova domani».
			// 3/12/2026: no sentence at all (the reading found no text) is not «the free daily limit» — say what it is.
			// 5/12/2026 (deactivation fa_IR: Firefox, no key, 0 of 174 after 6 minutes, back to TranslatePress): a server that
			// cannot reach MyMemory (a firewall, a blocked country) was told «the free daily limit was already reached…
			// press the button again tomorrow». Tomorrow is the same: say what happened, and the two free ways around it.
			// every page refused (none read): «no text found» and its why (firewall, security plugin, maintenance mode)
			var refused = readBad > 0 && 0 === readOk && ! live.length;
			if ( refused ) { limited = false; unreach = ''; }
			unreach = ! limited && unreach ? String( unreach ) : '';
			var empty = refused || ( ! limited && ! unreach && 0 === missing && ! live.length );
			h.textContent = live.length === langs.length ? fmt( missing > 0 && T.doneSome ? T.doneSome : T.done, names )
				: ( live.length ? ( 1 === langs.length - live.length && T.donePart1 ? fmt( T.donePart1, names ) : fmt( T.donePart, names, langs.length - live.length ) ) : ( empty ? ( T.nothing || '' ) : ( unreach && T.noneReach ? T.noneReach : ( T.noneYet || '' ) ) ) );
			if ( missing > 0 ) { h.className = 'trr-oneclick-part'; }
			end.appendChild( h );
			if ( empty && T.nothingWhy ) {
				var nw = document.createElement( 'p' );
				nw.className = 'description trr-oneclick-nothing';
				nw.textContent = T.nothingWhy;
				end.appendChild( nw );
			}
			if ( unreach && T.reachWhy ) {
				var rw = document.createElement( 'p' );
				rw.className = 'description trr-oneclick-unreach';
				rw.textContent = fmt( T.reachWhy, unreach );
				end.appendChild( rw );
			}
			// 1.8.74: what happened, for tests and for the report — the words of the card change with the admin language.
			// 6/12/2026: the night check read «daily limit» in English and took three sites in es/id/fa for broken ones.
			var outcome = empty ? 'nothing' : ( unreach && ! live.length ? 'unreach' : ( limited && ! live.length ? 'limit' : ( live.length === langs.length ? ( missing > 0 ? 'done-some' : 'done' ) : ( live.length ? 'part' : 'none' ) ) ) );
			end.setAttribute( 'data-trr-outcome', outcome );
			saveDiag( outcome + ( unreach ? '-unreach' : '' ) + ( limited ? '-limit' : '' ), missing );
			if ( 'nothing' === outcome || 'unreach' === outcome ) {
				var rb = reportBox( outcome, 'unreach' === outcome ? unreach : 'reading found no text, ' + ( C.scan && C.scan.urls ? C.scan.urls.length : 0 ) + ' pages listed' );
				if ( rb ) { end.appendChild( rb ); }
			}
			var p = document.createElement( 'p' );
			langs.forEach( function ( x ) {
				if ( false === x.online ) { return; }
				var a = document.createElement( 'a' );
				a.className = 'button';
				a.href = x.home;
				a.target = '_blank';
				a.rel = 'noopener';
				a.textContent = T.see + ': ' + x.label + ' ↗';
				p.appendChild( a );
				p.appendChild( document.createTextNode( ' ' ) );
			} );
			end.appendChild( p );
			if ( missing > 0 ) {
				var w = document.createElement( 'p' );
				w.className = 'description';
				w.textContent = unreach && T.partialReach ? fmt( T.partialReach, missing ) : ( limited ? T.limit + ' ' : '' ) + fmt( T.partial, missing );
				end.appendChild( w );
				// 9/12/2026: «press the button again tomorrow» did not say for how many tomorrows — 7 languages × 1,561
				// sentences is months of free days. Said here, right above the two free ways to finish sooner.
				var pl = limited && ! C.hasKey && EST && EST.pace && T.paceLeft ? EST.pace( missing, !! C.mmEmail ) : '';
				if ( pl ) {
					var pw = document.createElement( 'p' );
					pw.className = 'description trr-oneclick-pace';
					pw.id = 'trr-oneclick-pace';
					pw.textContent = fmt( T.paceLeft, pl );
					end.appendChild( pw );
				}
				// MyMemory's free day ran out: ten times more with the owner's e-mail, only if they say so.
				// 1.8.76 (7/12/2026, deactivation fr_FR: Firefox, no key, 2706 sentences read, 0 translated in 11 minutes): the
				// day is counted per server address, and on a shared hosting other sites often used it up already. With the
				// e-mail MyMemory counts a share of its own at once (tried from an address with the day used up). So it comes
				// first, says it works now, and starts the run again by itself after the click.
				if ( limited && ! C.mmEmail && C.myEmail ) {
					var mm = document.createElement( 'p' );
					var mb = document.createElement( 'button' );
					mb.type = 'button';
					mb.className = 'button button-primary';
					mb.id = 'trr-oneclick-mm';
					var nowMm = ! live.length && T.mmNow;
					mb.textContent = fmt( nowMm ? T.mmNow : T.mmAsk, C.myEmail );
					var why = document.createElement( 'span' );
					why.className = 'description';
					why.style.display = 'block';
					why.textContent = nowMm && T.mmNowWhy ? T.mmNowWhy : T.mmWhy;
					// the pencil next to the button: another address instead of the WordPress one
					var pen = document.createElement( 'button' );
					pen.type = 'button';
					pen.className = 'button-link trr-mm-edit';
					pen.title = T.mmEdit || '';
					pen.setAttribute( 'aria-label', T.mmEdit || '' );
					pen.innerHTML = '<span class="dashicons dashicons-edit" aria-hidden="true"></span>';
					pencil( pen, null, function ( v ) { C.myEmail = v; mb.textContent = fmt( nowMm ? T.mmNow : T.mmAsk, v ); return true; } );
					mb.addEventListener( 'click', function () {
						mb.disabled = true;
						post( { action: 'trrocket_oneclick_mm', nonce: C.nonce, email: C.myEmail || '' } ).then( function ( j ) {
							if ( j && j.success ) {
								C.mmEmail = true;
								why.textContent = T.mmGo || T.mmOk;
								if ( consent ) { consent.hidden = true; }
								setTimeout( function () { if ( ! busy ) { go.click(); } }, 1200 );
							} else {
								mb.disabled = false;
							}
						} ).catch( function () { mb.disabled = false; } );
					} );
					mm.appendChild( mb );
					mm.appendChild( document.createTextNode( ' ' ) );
					mm.appendChild( pen );
					mm.appendChild( why );
					end.appendChild( mm );
				}
				// the free way to finish today: an AI key, offered only to who has none
				if ( ! C.hasKey && C.aiUrl && T.keyToday ) {
					var g = document.createElement( 'p' );
					g.className = 'trr-oneclick-key';
					g.appendChild( document.createTextNode( T.keyToday + ' ' ) );
					var ga = document.createElement( 'a' );
					ga.className = 'button button-primary';
					ga.href = C.aiUrl;
					ga.textContent = T.keyBtn;
					g.appendChild( ga );
					end.appendChild( g );
				}
				// 1.8.81: the 14-day trial of Premium, after the free ways (a link to the checkout, nothing installed from here)
				if ( C.trialUrl && T.premTry && T.premBtn ) {
					var pt = document.createElement( 'p' );
					pt.className = 'trr-oneclick-prem description';
					pt.appendChild( document.createTextNode( T.premTry + ' ' ) );
					var pa = document.createElement( 'a' );
					pa.className = 'trr-premium-trial';
					pa.href = C.trialUrl;
					pa.target = '_blank';
					pa.rel = 'noopener';
					pa.textContent = T.premBtn + ' ↗';
					pt.appendChild( pa );
					end.appendChild( pt );
				}
			}
			end.hidden = false;
			run.hidden = true;
			bar( 100 );
		} );
	}

	// The e-mail opt-in for MyMemory: only where MyMemory is what will work (no key, no translator in this browser).
	var consent = document.getElementById( 'trr-oneclick-consent' );
	var consentBox = document.getElementById( 'trr-oneclick-mm-ok' );
	if ( consent && ! C.hasKey && ! C.mmEmail && ! ( 'Translator' in self && self.Translator ) ) {
		consent.hidden = false;
	}

	// 6/11/2026 (Federico): the pencil next to the e-mail opens a field, so the owner can give MyMemory any other address.
	function pencil( btn, shown, save ) {
		if ( ! btn ) { return; }
		btn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			e.stopPropagation();
			var inp = document.createElement( 'input' );
			inp.type = 'email';
			inp.required = true;
			inp.className = 'trr-mm-input';
			inp.value = shown ? shown.textContent : ( C.myEmail || '' );
			inp.setAttribute( 'aria-label', T.mmEdit || '' );
			var ok = document.createElement( 'button' );
			ok.type = 'button';
			ok.className = 'button button-small trr-mm-save';
			ok.textContent = T.mmSave || 'Save';
			var bad = document.createElement( 'span' );
			bad.className = 'trr-mm-bad';
			bad.setAttribute( 'role', 'alert' );
			var hid = shown ? [ btn, shown ] : [ btn ];
			hid.forEach( function ( h ) { h.hidden = true; } );
			btn.parentNode.insertBefore( inp, btn );
			btn.parentNode.insertBefore( ok, btn );
			btn.parentNode.insertBefore( bad, btn );
			inp.focus();
			inp.select();
			function close() {
				[ inp, ok, bad ].forEach( function ( n ) { if ( n.parentNode ) { n.parentNode.removeChild( n ); } } );
				hid.forEach( function ( h ) { h.hidden = false; } );
				btn.focus();
			}
			function done() {
				var v = inp.value.trim();
				inp.value = v;
				if ( ! v || ! inp.checkValidity() ) { bad.textContent = T.mmBad || ''; inp.focus(); return; }
				ok.disabled = true;
				Promise.resolve( save( v ) ).then( function ( r ) {
					if ( false === r ) { ok.disabled = false; bad.textContent = T.mmBad || ''; return; }
					if ( shown ) { shown.textContent = v; }
					close();
				} ).catch( function () { ok.disabled = false; bad.textContent = T.mmBad || ''; } );
			}
			// inside the consent label a click must not tick or untick the box
			[ inp, ok ].forEach( function ( n ) { n.addEventListener( 'click', function ( ev ) { ev.stopPropagation(); } ); } );
			ok.addEventListener( 'click', function ( ev ) { ev.preventDefault(); done(); } );
			inp.addEventListener( 'keydown', function ( ev ) {
				if ( 'Enter' === ev.key ) { ev.preventDefault(); done(); }
				if ( 'Escape' === ev.key ) { ev.preventDefault(); close(); }
			} );
		} );
	}
	// before the first translation: the new address is used when the box is ticked (writing it means yes)
	if ( consent ) {
		pencil( consent.querySelector( '.trr-mm-edit' ), consent.querySelector( '.trr-mm-addr' ), function ( v ) {
			C.myEmail = v;
			if ( consentBox ) { consentBox.checked = true; }
			return true;
		} );
	}
	// MyMemory already has an address: it is changed at once
	var mmOn = document.getElementById( 'trr-oneclick-mm-on' );
	if ( mmOn ) {
		pencil( mmOn.querySelector( '.trr-mm-edit' ), mmOn.querySelector( '.trr-mm-addr' ), function ( v ) {
			return post( { action: 'trrocket_oneclick_mm', nonce: C.nonce, email: v } ).then( function ( j ) {
				if ( j && j.success ) { C.mmEmail = true; C.myEmail = v; return true; }
				return false;
			} );
		} );
	}

	// «Remove it»: MyMemory no longer receives the e-mail.
	var off = document.getElementById( 'trr-oneclick-mm-off' );
	if ( off ) {
		off.addEventListener( 'click', function () {
			off.disabled = true;
			post( { action: 'trrocket_oneclick_mm', nonce: C.nonce, off: '1' } ).then( function ( j ) {
				if ( j && j.success ) {
					C.mmEmail = false;
					off.parentNode.textContent = T.mmOff;
				} else { off.disabled = false; }
			} ).catch( function () { off.disabled = false; } );
		} );
	}

	// the button is printed disabled: a click before this script is ready would otherwise be lost without a word
	go.disabled = false;
	go.addEventListener( 'click', function () {
		if ( busy ) { return; }
		busy = true;
		stopped = false;
		setPaused( false );
		if ( pauseBtn ) { pauseBtn.disabled = false; }
		if ( stopBtn ) { stopBtn.disabled = false; }
		go.disabled = true;
		go.classList.add( 'is-flying' ); // 10/11/2026 (Federico): the rocket moves slowly, with smoke, while it works
		end.hidden = true;
		run.hidden = false;
		bar( 2 );
		say( T.preparing );
		readOk = 0;
		readBad = 0;
		savePhase( 'started-reading' );
		// Inside the click: Chrome downloads a language model only after a real gesture of the user.
		C.langs.forEach( function ( l ) { translators[ l.code ] = prepare( l ); } );
		// 1.8.74: the check before the click already said the free engine cannot be reached — no minutes spent waiting for it.
		var limited = false, left = 0, unreach = preUnreach;
		run.removeAttribute( 'data-trr-outcome' );
		var oldRep = run.querySelector( '.trr-oneclick-report' );
		if ( oldRep ) { oldRep.parentNode.removeChild( oldRep ); }
		var nL = C.langs.length;
		perLang = 0;
		if ( live ) { live.innerHTML = ''; live.hidden = true; }
		// The owner ticked the box: the e-mail is saved before the first sentence, so the larger day counts from the start.
		var agreed = ( consent && ! consent.hidden && consentBox && consentBox.checked && ! C.mmEmail )
			? post( { action: 'trrocket_oneclick_mm', nonce: C.nonce, email: C.myEmail || '' } ).then( function ( j ) {
				if ( j && j.success ) { C.mmEmail = true; consent.hidden = true; }
			} ).catch( function () {} )
			: Promise.resolve();
		agreed.then( function () {
			return readSite( function ( f ) { bar( 2 + f * 18 ); } );
		} ).then( function () {
			savePhase( 'translating-read-' + readOk + '-of-' + ( readOk + readBad ) );
			return C.langs.reduce( function ( ch, l, k ) {
				return ch.then( function () {
					var share = function ( f ) { bar( 20 + ( 78 * ( k + Math.min( 1, f ) ) ) / nL ); };
					var after = nL - k - 1;
					return translators[ l.code ].then( function ( tr ) {
						// One click gives Chrome ONE model download: the next languages answer NotAllowedError. Ask for
						// a click for this one; nobody there (2 minutes) → the free online service, as before.
						if ( ! tr && ! C.hasKey && 'error-NotAllowedError' === diag.tr[ l.code ] ) { return askClick( l ); }
						return tr;
					} ).then( function ( tr ) {
						if ( C.hasKey ) {
							eng.textContent = T.withKey;
							diag.eng[ l.code ] = 'key';
							return onServer( l, '', share, after );
						}
						if ( tr ) {
							eng.textContent = T.withBrowser;
							diag.eng[ l.code ] = 'browser';
							return inBrowser( l, tr, share, after );
						}
						eng.textContent = C.mmEmail && T.withFreeMail ? T.withFreeMail : T.withFree;
						diag.eng[ l.code ] = C.mmEmail ? 'mymemory-mail' : 'mymemory';
						// d998 (26/11/2026): MyMemory's day is over — the other languages are not asked one by one
						// («Español: 0 of 69», «Français: 0 of 69»… for 74 languages, five minutes of a bar that moved for nothing).
						if ( limited || unreach ) { return { left: l.missing || 0 }; }
						return onServer( l, C.free, share, after );
					} ).then( function ( r ) {
						left += ( r && r.left ) || 0;
						if ( r && r.error ) { if ( r.rest || C.hasKey ) { limited = true; } else { unreach = r.error; } }
						// 1.8.63 (28/11/2026): a language that is finished goes online now, not after the last one — the
						// 88,695-sentence shop had nothing public after 10 hours. Half-done languages still wait for the end.
						if ( r && ! r.left && ! r.error && after > 0 ) { return langDone( l ); }
					} );
				} );
			}, Promise.resolve() );
		} ).then( function () {
			if ( pauseBtn ) { pauseBtn.disabled = true; }
			if ( stopBtn ) { stopBtn.disabled = true; }
			now();
			return finish( left, limited, unreach );
		} ).catch( function ( e ) {
			now();
			if ( e && STOP === e.message ) {
				say( T.stopped || '' );
				return;
			}
			if ( e && 0 === String( e.message ).indexOf( ALREADY ) ) {
				say( String( e.message ).slice( ALREADY.length ) );
				return;
			}
			say( fmt( T.error, e && e.message ? e.message : '?' ) );
			run.setAttribute( 'data-trr-outcome', 'error' );
			saveDiag( 'error', 0 );
			var old = run.querySelector( '.trr-oneclick-report' );
			if ( old ) { old.parentNode.removeChild( old ); }
			var rb = reportBox( 'error', e && e.message ? e.message : '?' );
			if ( rb ) { run.appendChild( rb ); }
		} ).then( function () {
			busy = false;
			stopped = false;
			setPaused( false );
			if ( pauseBtn ) { pauseBtn.disabled = true; }
			if ( stopBtn ) { stopBtn.disabled = true; }
			go.disabled = false;
			go.classList.remove( 'is-flying', 'is-paused' );
		} );
	} );

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( busy ) { e.preventDefault(); e.returnValue = T.leave || ''; return T.leave; }
	} );
}() );
