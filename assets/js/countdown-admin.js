/* TranslateRocket — the «Countdown» screen: what is in the form goes to the server, which answers with the countdown as a
   page would show it and with its shortcode. */
( function () {
	'use strict';
	var C = window.TRRocketCountdown, form = document.getElementById( 'trr-cd-form' );
	if ( ! C || ! form ) { return; }
	function id( n ) { return document.getElementById( 'trr-cd-' + n ); }
	var box = id( 'preview' ), code = id( 'code' ), note = id( 'note' ), lang = id( 'lang' ), wait = 0, turn = 0;

	function values() {
		var v = {};
		Array.prototype.forEach.call( form.elements, function ( f ) {
			if ( ! f.name || ( 'radio' === f.type && ! f.checked ) ) { return; }
			v[ f.name ] = 'checkbox' === f.type ? ( f.checked ? 'yes' : 'no' ) : f.value;
		} );
		v.date = ( v.date || '' ).replace( 'T', ' ' );
		return v;
	}

	/* Only what this style uses is shown — and sent. */
	function fit( v ) {
		Array.prototype.forEach.call( form.querySelectorAll( '[data-for]' ), function ( e ) {
			e.hidden = e.getAttribute( 'data-for' ).split( ' ' ).indexOf( v.style ) < 0;
			Array.prototype.forEach.call( e.querySelectorAll( '[name]' ), function ( f ) { if ( e.hidden ) { delete v[ f.name ]; } } );
		} );
		return v;
	}

	function show() {
		var v = fit( values() ), mine = ++turn, b = new FormData();
		b.append( 'action', C.action );
		b.append( 'nonce', C.nonce );
		if ( lang ) { b.append( 'lang', lang.value ); }
		Object.keys( v ).forEach( function ( k ) { b.append( 'cd[' + k + ']', v[ k ] ); } );
		fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: b } ).then( function ( r ) { return r.json(); } ).then( function ( j ) {
			if ( mine !== turn ) { return; }
			if ( ! j || ! j.success ) { throw new Error( 'no' ); }
			box.innerHTML = j.data.html; // written and escaped by our own server code
			code.value = j.data.code;
			note.textContent = j.data.note;
			id( 'copy' ).disabled = ! j.data.code;
			window.trrocketCountdown.scan( box );
		} ).catch( function () { if ( mine === turn ) { note.textContent = C.error; } } );
	}
	function soon() { clearTimeout( wait ); id( 'copied' ).textContent = ''; wait = setTimeout( show, 250 ); }

	form.addEventListener( 'input', soon );
	form.addEventListener( 'change', soon );
	box.addEventListener( 'click', function ( e ) { if ( e.target.closest( 'a' ) ) { e.preventDefault(); } } );
	id( 'pick' ).addEventListener( 'input', function () { id( 'color' ).value = this.value; } );
	id( 'color' ).addEventListener( 'input', function () { if ( /^#[0-9a-f]{6}$/i.test( this.value ) ) { id( 'pick' ).value = this.value; } } );

	id( 'copy' ).addEventListener( 'click', function () {
		function done() { id( 'copied' ).textContent = C.copied; }
		function old() { code.focus(); code.select(); if ( document.execCommand( 'copy' ) ) { done(); } }
		if ( navigator.clipboard && window.isSecureContext ) { navigator.clipboard.writeText( code.value ).then( done, old ); } else { old(); }
	} );

	id( 'media' ).addEventListener( 'click', function () {
		if ( ! window.wp || ! window.wp.media ) { return; }
		var frame = window.wp.media( { title: C.choose, button: { text: C.use }, library: { type: 'image' }, multiple: false } );
		frame.on( 'select', function () {
			id( 'image' ).value = frame.state().get( 'selection' ).first().get( 'id' );
			soon();
		} );
		frame.open();
	} );
	show();
}() );
