/* TranslateRocket — «Publish when translated» in the block editor: a button next to «Publish» on screens wide enough,
   a panel in the page settings, and one in the checks WordPress shows before publishing. «Publish» itself is untouched. */
( function ( wp ) {
	'use strict';
	var W = window.TRRPublishWait, first = window.trrocketWaitPost;
	if ( ! W || ! first || ! wp || ! wp.plugins || ! wp.data || ! wp.element ) { return; }
	var h = wp.element.createElement, useRef = wp.element.useRef, useEffect = wp.element.useEffect;
	// WordPress 6.6 moved these pieces from edit-post to editor.
	var from = wp.editor && wp.editor.PluginDocumentSettingPanel ? wp.editor : wp.editPost;
	var Panel = from.PluginDocumentSettingPanel, Pre = from.PluginPrePublishPanel;
	var state = first.state;
	var editor = function () { return wp.data.select( 'core/editor' ); };

	/* Save the text first. Whatever status was picked in the settings but not saved yet must not travel along:
	   saving would publish, or schedule, right now. */
	function before() {
		var s = editor(), post = s.getCurrentPost();
		if ( 'publish' !== post.status && 'private' !== post.status && [ 'draft', 'pending' ].indexOf( s.getEditedPostAttribute( 'status' ) ) < 0 ) {
			wp.data.dispatch( 'core/editor' ).editPost( { status: 'draft' } );
		}
		if ( ! s.isEditedPostDirty() && 'auto-draft' !== post.status ) { return Promise.resolve( true ); }
		if ( ! s.isEditedPostSaveable() ) { return Promise.resolve( false ); }
		return Promise.resolve( wp.data.dispatch( 'core/editor' ).savePost() ).then( function () { return editor().didPostSaveRequestSucceed(); } );
	}

	/* The page went online (or its appointment was called off) behind the editor's back: tell the editor, so that its
	   next save does not bring the old status back. */
	function changed( st ) {
		var s = editor(), type = s.getCurrentPostType();
		var d = wp.data.dispatch( 'core' );
		wp.apiFetch && wp.data.resolveSelect( 'core' ).getPostType( type ).then( function ( t ) {
			return wp.apiFetch( { path: '/' + ( t.rest_namespace || 'wp/v2' ) + '/' + ( t.rest_base || type ) + '/' + st.post + '?context=edit' } );
		} ).then( function ( rec ) { d.receiveEntityRecords( 'postType', type, rec, undefined, false ); } ).catch( function () {} );
	}

	function dated() { return !! editor().isEditedPostBeingScheduled(); }

	var hooks = { before: before, changed: changed, dated: dated };

	document.addEventListener( 'trr-publish-wait', function ( e ) {
		if ( e.detail.post !== state.post ) { return; }
		state = e.detail;
		label();
	} );

	function Box() {
		var ref = useRef( null );
		useEffect( function () {
			var box = document.createElement( 'div' );
			ref.current.appendChild( box );
			W.mount( box, state, hooks );
			return function () { box.remove(); };
		}, [] );
		return h( 'div', { ref: ref } );
	}

	function show() { W.open( state.post, '', hooks ); }

	wp.plugins.registerPlugin( 'trrocket-publish-wait', { icon: 'translation', render: function () {
		return h( wp.element.Fragment, null,
			Panel && h( Panel, { name: 'trrocket-publish-wait', title: W.i18n.button, className: 'trr-pw-doc' }, h( Box ) ),
			Pre && h( Pre, { title: W.i18n.button, initialOpen: true }, h( 'button', { type: 'button', className: 'components-button is-secondary trr-pw-btn', onClick: show }, W.i18n.button ) )
		);
	} } );

	/* The button in the top bar. WordPress has no slot there: it is put beside «Publish» and put back if the bar is
	   redrawn. If a future WordPress renames the bar, the two panels above are still there. */
	var b = document.createElement( 'button' );
	b.type = 'button';
	b.className = 'components-button is-secondary trr-pw-header';
	b.addEventListener( 'click', show );
	function label() {
		b.textContent = state.waiting ? W.i18n.short.replace( '%1$s', state.ready ).replace( '%2$s', state.count ) : W.i18n.button;
		b.classList.toggle( 'is-waiting', state.waiting );
		b.hidden = ! state.waiting && ( !! state.no || 'publish' === state.status );
	}
	function place() {
		var pub = document.querySelector( '.editor-post-publish-button__button, .editor-post-publish-panel__toggle' );
		var bar = pub && pub.closest( '.editor-header__settings, .edit-post-header__settings' );
		if ( ! bar ) { return; }
		var at = pub;
		while ( at.parentNode !== bar ) { at = at.parentNode; }
		if ( b.nextSibling !== at || b.parentNode !== bar ) { bar.insertBefore( b, at ); }
	}
	label();
	var waiting = false;
	wp.data.subscribe( function () {
		// «Publish» was pressed meanwhile, in the ordinary way: the panel follows.
		var now = editor() && editor().getCurrentPost();
		if ( now && now.status && 'auto-draft' !== now.status && now.status !== state.status && ! editor().isSavingPost() ) {
			b.hidden = ! state.waiting && 'publish' === now.status;
		}
		if ( ! waiting ) { waiting = true; setTimeout( function () { waiting = false; place(); }, 200 ); }
	} );
	setTimeout( place, 500 );
}( window.wp ) );
