/* TranslateRocket — «Word explanations» screen: live preview, picture, example, copy. */
( function () {
	'use strict';
	var C = window.TRRocketExplain || {}, $ = function ( id ) { return document.getElementById( id ); };
	var word = $( 'trr-wx-w' ), forms = $( 'trr-wx-f' ), text = $( 'trr-wx-t' ), url = $( 'trr-wx-u' ), pic = $( 'trr-wx-i' ), img = $( 'trr-wx-img' ), demo = $( 'trr-wx-demo' );
	if ( ! word || ! demo ) { return; }
	var line = demo.querySelector( '.trr-wx-line' ), box = demo.querySelector( '.trrocket-we-box' );

	function style() {
		var s = document.querySelector( '#trr-wx-look input[name="style"]:checked' );
		return s ? s.value : $( 'trr-wx-style-now' ).value;
	}
	/* The sentence and the box, as they will be on the page. Before anything is typed, the example. */
	function draw() {
		var w = word.value.trim() || C.word, t = text.value.replace( /\s+/g, ' ' ).trim() || ( word.value.trim() ? '…' : C.text );
		var parts = String( C.sentence ).split( '%s' ), s = document.createElement( 'span' );
		s.className = 'trrocket-we trrocket-we--' + style();
		s.textContent = w;
		line.textContent = parts[0].replace( /«\s*$/, '' );
		line.appendChild( s );
		line.appendChild( document.createTextNode( ( parts[1] || '' ).replace( /^\s*»/, '' ) ) );
		box.querySelector( '.trrocket-we-word' ).textContent = w;
		box.querySelector( '.trrocket-we-text' ).textContent = t;
		box.querySelector( '.trrocket-we-more' ).hidden = ! ( url && url.value.trim() );
		var i = box.querySelector( '.trrocket-we-img' );
		i.hidden = img.hidden;
		if ( ! img.hidden ) { i.src = img.src; }
		$( 'trr-wx-left' ).textContent = text.value.length > C.max - 150 ? String( C.left ).replace( '%d', C.max - text.value.length ) : '';
	}
	[ word, text, url ].forEach( function ( f ) { if ( f ) { f.addEventListener( 'input', draw ); } } );
	document.addEventListener( 'change', function ( e ) { if ( 'style' === e.target.name ) { draw(); } } );
	draw();

	var again = $( 'trr-wx-try' );
	if ( again ) {
		again.addEventListener( 'click', function () {
			word.value = C.word; forms.value = C.forms; text.value = C.text;
			draw();
			$( 'trr-wx-word' ).scrollIntoView( { block: 'start' } );
			word.focus( { preventScroll: true } );
			word.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
	}

	/* Pictures: the media library only. */
	var frame = null, pick = $( 'trr-wx-pick' ), no = $( 'trr-wx-nopic' );
	pick.addEventListener( 'click', function () {
		if ( ! window.wp || ! wp.media ) { return; }
		if ( ! frame ) {
			frame = wp.media( { title: C.choose, button: { text: C.use }, library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first().toJSON();
				pic.value = a.id;
				img.src = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
				img.hidden = false; no.hidden = false;
				draw();
			} );
		}
		frame.open();
	} );
	no.addEventListener( 'click', function () { pic.value = '0'; img.hidden = true; img.removeAttribute( 'src' ); no.hidden = true; draw(); pick.focus(); } );

	Array.prototype.forEach.call( document.querySelectorAll( '.trr-wx-del' ), function ( f ) {
		f.addEventListener( 'submit', function ( e ) { if ( ! window.confirm( C.delete ) ) { e.preventDefault(); } } );
	} );

	var copy = $( 'trr-wx-copy' );
	copy.addEventListener( 'click', function () {
		var c = $( 'trr-wx-sc' ), old = copy.textContent, r = document.createRange(), sel = window.getSelection();
		function done() { copy.textContent = C.copied; setTimeout( function () { copy.textContent = old; }, 1600 ); }
		if ( navigator.clipboard && window.isSecureContext ) { navigator.clipboard.writeText( c.textContent ).then( done, function () {} ); return; }
		r.selectNodeContents( c ); sel.removeAllRanges(); sel.addRange( r );
		try { if ( document.execCommand( 'copy' ) ) { done(); } } catch ( e ) {}
	} );
} )();
