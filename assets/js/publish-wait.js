/* TranslateRocket — «Publish when translated»: one panel for the block editor, the classic editor and the lists.
   TRRPublishWait.mount( box, state, hooks ) draws it; TRRPublishWait.open( post, title, hooks ) shows it over the page.
   hooks.before(): Promise — save the page first (block editor); hooks.changed( state ) — the state is new;
   hooks.dated(): a future date is already chosen in the editor itself.
   In the classic editor (data-form) the button is a real submit of the page's form: WordPress saves, then we start. */
( function () {
	'use strict';
	var C = window.trrocketWait;
	if ( ! C ) { return; }
	var T = C.i18n;
	var serial = 0;

	function el( tag, attrs, kids ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( null === v || false === v || undefined === v ) { return; }
			if ( 'on' === k ) { Object.keys( v ).forEach( function ( e ) { n.addEventListener( e, v[ e ] ); } ); }
			else if ( 'text' === k ) { n.textContent = v; }
			else if ( 'checked' === k || 'value' === k || 'open' === k ) { n[ k ] = v; }
			else { n.setAttribute( k, true === v ? '' : v ); }
		} );
		[].concat( kids || [] ).forEach( function ( c ) { if ( c ) { n.appendChild( 'string' === typeof c ? document.createTextNode( c ) : c ); } } );
		return n;
	}

	function ask( post, act, more ) {
		var b = new FormData();
		b.append( 'action', 'trrocket_publish_wait' );
		b.append( 'nonce', C.nonce );
		b.append( 'post', post );
		b.append( 'do', act );
		( more || [] ).forEach( function ( p ) { b.append( p[ 0 ], p[ 1 ] ); } );
		return fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: b } ).then( function ( r ) { return r.json(); } );
	}

	/* What this feature is, the ⓘ and the guide: the same line in every state. */
	function head( box ) {
		var id   = 'trr-pw-info-' + ( ++serial );
		var note = el( 'p', { 'class': 'trr-pw-infotext', id: id, text: T.info, hidden: true } );
		var i    = el( 'button', { type: 'button', 'class': 'trr-pw-i', 'aria-label': T.moreInfo, 'aria-expanded': 'false', 'aria-controls': id, on: { click: function () {
			note.hidden = ! note.hidden;
			box._info = ! note.hidden;
			i.setAttribute( 'aria-expanded', String( ! note.hidden ) );
		} } }, el( 'span', { 'class': 'dashicons dashicons-info-outline', 'aria-hidden': 'true' } ) );
		if ( box._info ) { note.hidden = false; i.setAttribute( 'aria-expanded', 'true' ); }
		return [ el( 'div', { 'class': 'trr-pw-help' }, [ i, el( 'a', { 'class': 'trr-pw-guide', href: C.guide, target: '_blank', rel: 'noopener' }, T.guide + ' ↗' ) ].concat( C.report ? [ el( 'a', { 'class': 'trr-pw-guide', href: C.report, target: '_blank', rel: 'noopener' }, T.report + ' ↗' ) ] : [] ) ), note ];
	}

	function options( box ) {
		var id = 'trr-pw-' + ( ++serial ) + '-';
		var c  = box._opts || { langs: null, not_before: '', door: false, door_text: '', door_style: 'boxes', review: false, hours: 24, then: 'tell' };
		function field( label, input, help ) {
			return el( 'div', { 'class': 'trr-pw-field' }, [ el( 'label', { 'for': input.id, text: label } ), input, help ? el( 'p', { 'class': 'trr-pw-small', text: help } ) : null ] );
		}
		function keep() { box._opts = read( box ); }
		var langs = C.langs.map( function ( l ) {
			return el( 'label', { 'class': 'trr-pw-check' }, [
				el( 'input', { type: 'checkbox', name: 'trr_pw[langs][]', value: l.code, checked: c.langs ? c.langs.indexOf( l.code ) >= 0 : l.online } ),
				el( 'span', {}, [ l.label, l.online ? null : el( 'em', { text: ' (' + T.offline + ')' } ) ] )
			] );
		} );
		var more = el( 'div', { hidden: ! c.door }, [
			el( 'label', { 'for': id + 'dt', text: T.doorText } ), el( 'input', { id: id + 'dt', type: 'text', name: 'trr_pw[door_text]', value: c.door_text, maxlength: '300', placeholder: T.doorHint } ),
			el( 'label', { 'for': id + 'ds', text: T.doorStyle } ), select( id + 'ds', 'trr_pw[door_style]', C.styles, c.door_style )
		] );
		return el( 'details', { 'class': 'trr-pw-options', open: !! box._open, on: { toggle: function () { box._open = this.open; }, change: keep, input: keep } }, [
			el( 'summary', { text: T.options } ),
			el( 'fieldset', {}, [ el( 'legend', { text: T.which } ) ].concat( langs ) ),
			field( T.notBefore, el( 'input', { id: id + 'd', type: 'datetime-local', name: 'trr_pw[not_before]', value: c.not_before } ), T.zone ),
			el( 'div', { 'class': 'trr-pw-field trr-pw-door' }, [
				el( 'label', { 'class': 'trr-pw-check' }, [ el( 'input', { type: 'checkbox', name: 'trr_pw[door]', value: '1', checked: c.door, on: { change: function () { more.hidden = ! this.checked; } } } ), el( 'span', { text: T.door } ) ] ),
				el( 'p', { 'class': 'trr-pw-small', text: T.doorHelp } ),
				more
			] ),
			el( 'div', { 'class': 'trr-pw-field' }, [
				el( 'label', { 'class': 'trr-pw-check' }, [ el( 'input', { type: 'checkbox', name: 'trr_pw[review]', value: '1', checked: c.review } ), el( 'span', { text: T.review } ) ] ),
				el( 'p', { 'class': 'trr-pw-small', text: T.reviewHelp } )
			] ),
			field( T.after, select( id + 'h', 'trr_pw[hours]', C.hours, c.hours ) ),
			field( T.then, select( id + 't', 'trr_pw[then]', [ [ 'tell', T.tell ], [ 'stop', T.stop ] ], c.then ), T.thenHelp )
		] );
	}

	function select( id, name, list, now ) {
		var s = el( 'select', { id: id, name: name }, list.map( function ( o ) { return el( 'option', { value: String( o[ 0 ] ), text: o[ 1 ] } ); } ) );
		s.value = String( now );
		return s;
	}

	function read( box ) {
		function q( n ) { return box.querySelector( '[name="trr_pw[' + n + ']"]' ); }
		return {
			langs: Array.prototype.map.call( box.querySelectorAll( '[name="trr_pw[langs][]"]:checked' ), function ( i ) { return i.value; } ),
			not_before: q( 'not_before' ).value,
			door: q( 'door' ).checked,
			door_text: q( 'door_text' ).value,
			door_style: q( 'door_style' ).value,
			review: q( 'review' ).checked,
			hours: q( 'hours' ).value,
			then: q( 'then' ).value
		};
	}

	function say( box, text, bad ) {
		var m = box.querySelector( '.trr-pw-msg' );
		if ( m ) { m.textContent = text || ''; m.classList.toggle( 'is-bad', !! bad ); }
	}

	function busy( box, on ) {
		box._busy = on;
		Array.prototype.forEach.call( box.querySelectorAll( '.trr-pw-actions button, .trr-pw-lang button' ), function ( b ) { b.disabled = on; } );
	}

	function reply( box, j ) {
		var st = j && j.data ? ( j.success ? j.data : j.data.state ) : null;
		busy( box, false );
		if ( st ) { update( box, st ); follow( box ); }
		if ( ! j || ! j.success ) { say( box, j && j.data && j.data.message ? j.data.message : T.error, true ); }
	}

	function send( box, act, more ) {
		busy( box, true );
		say( box, T.working );
		return ask( box._state.post, act, more ).then( function ( j ) { reply( box, j ); }, function () { busy( box, false ); say( box, T.error, true ); } );
	}

	function press( box, e ) {
		var o = read( box );
		if ( ! o.langs.length ) {
			if ( e ) { e.preventDefault(); }
			box.querySelector( '.trr-pw-options' ).open = true;
			say( box, T.oneLang, true );
			return;
		}
		if ( o.door && ! o.not_before && ! ( box._hooks.dated && box._hooks.dated() ) ) {
			if ( e ) { e.preventDefault(); }
			box.querySelector( '.trr-pw-options' ).open = true;
			say( box, T.doorDate, true );
			return;
		}
		if ( box._hooks.form ) { return; } // a real submit: WordPress saves the page, then the waiting starts
		busy( box, true );
		say( box, box._hooks.before ? T.saving : T.working );
		( box._hooks.before ? box._hooks.before() : Promise.resolve( true ) ).then( function ( ok ) {
			if ( ! ok ) { busy( box, false ); say( box, T.notSaved, true ); return; }
			send( box, 'press', o.langs.map( function ( l ) { return [ 'trr_pw[langs][]', l ]; } ).concat( [
				[ 'trr_pw[not_before]', o.not_before ], [ 'trr_pw[review]', o.review ? '1' : '' ], [ 'trr_pw[hours]', o.hours ], [ 'trr_pw[then]', o.then ],
				[ 'trr_pw[door]', o.door ? '1' : '' ], [ 'trr_pw[door_text]', o.door_text ], [ 'trr_pw[door_style]', o.door_style ]
			] ) );
		}, function () { busy( box, false ); say( box, T.notSaved, true ); } );
	}

	function button( text, main, click, extra ) {
		return el( 'button', Object.assign( { type: 'button', 'class': 'button trr-pw-btn' + ( main ? ' button-primary' : '' ), text: text, on: { click: click } }, extra || {} ) );
	}

	function row( box, l ) {
		var li = el( 'li', { 'class': 'trr-pw-lang' + ( l.ready ? ' is-ready' : '' ) }, [
			el( 'div', { 'class': 'trr-pw-langhead' }, [ el( 'strong', { text: l.label } ), el( 'span', { 'class': 'trr-pw-n', text: l.ready ? T.readyOne + ' · ' + l.text : l.text } ) ] ),
			el( 'div', { 'class': 'trr-pw-bar', 'aria-hidden': 'true' }, el( 'span', { style: 'width:' + l.pct + '%' } ) )
		] );
		if ( l.missing.length ) {
			li.appendChild( el( 'div', { 'class': 'trr-pw-miss' }, [ el( 'span', { text: T.missing + ':' } ), el( 'ul', {}, l.missing.map( function ( m ) { return el( 'li', { text: m, dir: 'auto' } ); } ) ) ] ) );
		}
		if ( l.review && box._state.can ) {
			li.appendChild( button( T.read, false, function () { pairs( box, l, li ); }, { 'class': 'button trr-pw-btn trr-pw-read' } ) );
		}
		return li;
	}

	/* «Wait for my review»: the sentences side by side, and only below them the button that approves exactly those. */
	function pairs( box, l, li ) {
		busy( box, true );
		ask( box._state.post, 'pairs', [ [ 'lang', l.code ] ] ).then( function ( j ) {
			busy( box, false );
			if ( ! j || ! j.success ) { say( box, T.error, true ); return; }
			box._reading = true; // the panel is not redrawn under the reader's eyes
			li.querySelector( '.trr-pw-read' ).remove();
			li.appendChild( el( 'div', { 'class': 'trr-pw-pairs', tabindex: '0', role: 'region', 'aria-label': l.label }, j.data.pairs.map( function ( p ) {
				return el( 'p', {}, [ el( 'span', { text: p[ 0 ], dir: 'auto' } ), el( 'b', { text: p[ 1 ], dir: 'auto', lang: l.code } ) ] );
			} ) ) );
			li.appendChild( el( 'div', { 'class': 'trr-pw-actions' }, [
				button( T.approve + ' · ' + l.label, true, function () { box._reading = false; send( box, 'approve', [ [ 'lang', l.code ], [ 'sig', j.data.sig ] ] ); } ),
				l.url ? el( 'a', { 'class': 'button trr-pw-btn', href: l.url, target: '_blank', rel: 'noopener', text: T.correct } ) : null
			] ) );
		}, function () { busy( box, false ); say( box, T.error, true ); } );
	}

	function draw( box ) {
		var st = box._state, kids = [];
		if ( st.waiting ) {
			kids.push( el( 'p', { 'class': 'trr-pw-line', role: 'status', text: st.line } ) );
			kids.push( el( 'p', { 'class': 'trr-pw-why is-' + st.why.level, text: st.why.text } ) );
			if ( st.why.links.length ) {
				kids.push( el( 'p', { 'class': 'trr-pw-links' }, st.why.links.map( function ( k ) { return el( 'a', { href: k[ 1 ], target: '_blank', rel: 'noopener', text: k[ 0 ] } ); } ) ) );
			}
			if ( st.door ) {
				kids.push( el( 'p', { 'class': 'trr-pw-links' }, el( 'a', { href: st.door[ 0 ], target: '_blank', rel: 'noopener', text: T.doorSee } ) ) );
				kids.push( el( 'p', { 'class': 'trr-pw-small' }, [ T.doorAddr + ': ', el( 'code', { text: st.door[ 1 ] } ) ] ) );
			}
			kids.push( el( 'ul', { 'class': 'trr-pw-langs' }, st.langs.map( function ( l ) { return row( box, l ); } ) ) );
			kids.push( el( 'p', { 'class': 'trr-pw-small', text: st.asked } ) );
			if ( st.can ) {
				var acts = el( 'div', { 'class': 'trr-pw-actions' } );
				var normal = function () {
					acts.textContent = '';
					box._reading = false;
					if ( st.resume ) { acts.appendChild( button( T.keep, true, function () { send( box, 'keep' ); } ) ); }
					acts.appendChild( button( T.anyway, false, function () {
						acts.textContent = '';
						box._reading = true;
						acts.appendChild( el( 'p', { 'class': 'trr-pw-ask', role: 'alert', text: T.anywayAsk } ) );
						var yes = button( T.yes, true, function () { box._reading = false; send( box, 'anyway' ); } );
						acts.appendChild( yes );
						acts.appendChild( button( T.no, false, normal ) );
						yes.focus();
					} ) );
					acts.appendChild( button( T.cancel, false, function () { send( box, 'cancel' ); } ) );
				};
				normal();
				kids.push( acts, el( 'p', { 'class': 'trr-pw-small', text: T.cancelHelp } ) );
			}
		} else {
			if ( st.done ) { kids.push( el( 'p', { 'class': 'trr-pw-why is-' + ( st.view ? 'ok' : 'act' ), role: 'status', text: st.done } ) ); }
			if ( st.view && st.done ) { kids.push( el( 'p', { 'class': 'trr-pw-links' }, el( 'a', { href: st.view, target: '_blank', rel: 'noopener', text: T.view } ) ) ); }
			if ( st.no ) {
				if ( ! st.done ) { kids.push( el( 'p', { 'class': 'trr-pw-small', text: st.no } ) ); }
			} else {
				kids.push( el( 'p', { 'class': 'trr-pw-small', text: T.what } ) );
				kids.push( el( 'div', { 'class': 'trr-pw-actions' }, button( T.button, ! box._hooks.form, function ( e ) { press( box, e ); }, box._hooks.form ? { type: 'submit', name: 'trr_pw_press', value: '1' } : {} ) ) );
				kids.push( el( 'p', { 'class': 'trr-pw-small trr-pw-engine', text: C.engine } ) );
				kids.push( options( box ) );
			}
		}
		// What just happened is said right under the buttons: at the end, a phone would hide it below the options.
		var where = kids.map( function ( k ) { return k.className || ''; } ).indexOf( 'trr-pw-actions' );
		kids.splice( where < 0 ? kids.length : where + 1, 0, el( 'p', { 'class': 'trr-pw-msg', role: 'status' } ) );
		box.textContent = '';
		kids.concat( head( box ) ).forEach( function ( k ) { if ( k ) { box.appendChild( k ); } } );
	}

	function update( box, st ) {
		var before = box._state;
		box._state = st;
		if ( ! box._reading || ! st.waiting ) {
			// Redrawing takes the keyboard's place away: only when something is really different.
			if ( ! before || JSON.stringify( before ) !== JSON.stringify( st ) || ! box.firstChild ) { box._reading = false; draw( box ); }
			else { say( box, '' ); }
		}
		document.dispatchEvent( new CustomEvent( 'trr-publish-wait', { detail: st } ) );
		if ( box._hooks.changed && before && ( before.waiting !== st.waiting || before.status !== st.status ) ) { box._hooks.changed( st ); }
		// The server could not open its own page: this browser asks for it, once per panel.
		if ( st.waiting && st.can && 'read' === st.reason && ! box._helped ) {
			box._helped = true;
			ask( st.post, 'address' ).then( function ( j ) {
				if ( ! j || ! j.success ) { return; }
				return fetch( j.data.url, { credentials: 'omit', mode: 'no-cors', cache: 'no-store' } ).then( function () { return ask( st.post, 'step' ); } ).then( function ( k ) { if ( k && k.success ) { update( box, k.data ); } } );
			} ).catch( function () {} );
		}
	}

	/* While somebody looks: every 5 seconds if the work is going on, every 30 otherwise, never in a hidden tab. */
	function follow( box ) {
		clearTimeout( box._timer );
		var st = box._state;
		box._timer = setTimeout( function () {
			if ( ! document.contains( box ) ) { return; }
			if ( ! box._state.waiting || document.hidden || box._busy ) { follow( box ); return; }
			ask( st.post, 'work' ).then( function ( j ) { if ( j && j.success && ! box._busy ) { update( box, j.data ); } } ).catch( function () {} ).then( function () { follow( box ); } );
		}, st.waiting && ! st.resume && [ 'start', 'working', 'busy' ].indexOf( st.reason ) >= 0 ? 5000 : 30000 );
	}

	function mount( box, state, hooks ) {
		box.classList.add( 'trr-pw' );
		box._hooks = hooks || {};
		update( box, state );
		follow( box );
		return box;
	}

	function open( post, title, hooks ) {
		var last = document.activeElement;
		var box  = el( 'div' );
		var bad  = el( 'button', { type: 'button', 'class': 'trr-pw-x', 'aria-label': T.close, on: { click: close } }, '×' );
		var win  = el( 'div', { 'class': 'trr-pw-win', role: 'dialog', 'aria-modal': 'true', 'aria-label': T.button }, [ el( 'div', { 'class': 'trr-pw-top' }, [ el( 'h2', { text: title || T.button } ), bad ] ), box ] );
		var veil = el( 'div', { 'class': 'trr-pw-veil', on: { click: function ( e ) { if ( e.target === veil ) { close(); } } } }, win );
		function keys( e ) {
			if ( 'Escape' === e.key ) { e.stopPropagation(); close(); }
			if ( 'Tab' === e.key ) {
				var f = Array.prototype.filter.call( win.querySelectorAll( 'a[href],button:not([disabled]),input,select,summary,[tabindex="0"]' ), function ( n ) { return n.offsetParent; } );
				if ( e.shiftKey && document.activeElement === f[ 0 ] ) { e.preventDefault(); f[ f.length - 1 ].focus(); }
				else if ( ! e.shiftKey && document.activeElement === f[ f.length - 1 ] ) { e.preventDefault(); f[ 0 ].focus(); }
			}
		}
		function close() {
			document.removeEventListener( 'keydown', keys, true );
			veil.remove();
			if ( last && last.focus ) { last.focus(); }
			if ( hooks && hooks.closed ) { hooks.closed( box._state ); }
		}
		document.addEventListener( 'keydown', keys, true );
		document.body.appendChild( veil );
		bad.focus();
		box.appendChild( el( 'p', { text: T.working } ) );
		ask( post, 'state' ).then( function ( j ) {
			if ( ! j || ! j.success ) { box.textContent = j && j.data && j.data.message ? j.data.message : T.error; return; }
			box.textContent = '';
			mount( box, j.data, hooks );
		}, function () { box.textContent = T.error; } );
	}

	window.TRRPublishWait = { mount: mount, open: open, i18n: T };

	function start() {
		Array.prototype.forEach.call( document.querySelectorAll( '.trr-pw[data-state]' ), function ( box ) {
			mount( box, JSON.parse( box.getAttribute( 'data-state' ) ), { form: !! box.getAttribute( 'data-form' ), dated: function () {
				// A date chosen in WordPress' own Publish box counts too.
				var p = [ 'aa', 'mm', 'jj', 'hh', 'mn' ].map( function ( n ) { var f = document.getElementById( n ); return f ? Number( f.value ) : 0; } );
				return new Date( p[ 0 ], p[ 1 ] - 1, p[ 2 ], p[ 3 ], p[ 4 ] ) > new Date();
			}, changed: function ( st ) {
				// The classic page still shows the old status in its Publish box: reload, unless there is unsaved text.
				if ( ! ( window.wp && window.wp.autosave && window.wp.autosave.server && window.wp.autosave.server.postChanged() ) ) { location.reload(); }
			} } );
		} );
	}
	if ( 'loading' === document.readyState ) { document.addEventListener( 'DOMContentLoaded', start ); } else { start(); }

	/* The lists: the quick action opens the panel; without JavaScript it is an ordinary link that does the same. */
	document.addEventListener( 'click', function ( e ) {
		var a = e.target.closest ? e.target.closest( 'a.trr-pw-open' ) : null;
		if ( ! a || e.ctrlKey || e.metaKey || e.shiftKey ) { return; }
		e.preventDefault();
		var first = null;
		open( a.getAttribute( 'data-post' ), a.getAttribute( 'data-title' ), {
			changed: function () { first = true; },
			closed: function () { if ( first ) { location.reload(); } }
		} );
	} );
}() );
