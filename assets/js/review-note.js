/* «Show original» under a translated review: the original words are already in the page, in a <template>. */
( function () {
	'use strict';
	var kept = new WeakMap();

	// The element a <template> belongs to: the review's text is right before the note, its title is in the same review.
	function target( note, part ) {
		if ( part === 'text' ) {
			return note.previousElementSibling;
		}
		for ( var box = note.parentElement, n = 0; box && n < 6; box = box.parentElement, n++ ) {
			var el = box.querySelector( '[data-trr-rn="title"]' );
			if ( el ) {
				return el;
			}
		}
		return null;
	}

	document.addEventListener( 'click', function ( e ) {
		var button = e.target.closest ? e.target.closest( '.trrocket-rn-btn' ) : null;
		if ( ! button ) {
			return;
		}
		e.preventDefault();
		var note = button.closest( '.trrocket-rn' );
		var show = button.getAttribute( 'aria-pressed' ) !== 'true';
		note.querySelectorAll( 'template' ).forEach( function ( tpl ) {
			var el = target( note, tpl.getAttribute( 'data-part' ) );
			if ( ! el ) {
				return;
			}
			var other = show ? tpl.content.cloneNode( true ) : kept.get( tpl );
			if ( ! other ) {
				return;
			}
			if ( show ) {
				var now = document.createDocumentFragment();
				while ( el.firstChild ) {
					now.appendChild( el.firstChild );
				}
				kept.set( tpl, now );
				el.setAttribute( 'translate', 'no' ); // or the words just shown would be translated again
			} else {
				el.textContent = '';
				el.removeAttribute( 'translate' );
			}
			el.appendChild( other );
		} );
		var word = button.textContent;
		button.textContent = button.getAttribute( 'data-other' );
		button.setAttribute( 'data-other', word );
		button.setAttribute( 'aria-pressed', show ? 'true' : 'false' );
	} );
}() );
