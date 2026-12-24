/* TranslateRocket — fetch the live model list for a provider and let the user pick one. */
( function () {
	'use strict';

	var CFG = window.TRRocketModels;
	if ( ! CFG ) {
		return;
	}

	function field( pid, name ) {
		return document.querySelector( '[name="providers[' + pid + '][' + name + ']"]' );
	}

	Array.prototype.forEach.call( document.querySelectorAll( '.trr-load-models' ), function ( btn ) {
		btn.addEventListener( 'click', function () {
			var pid     = btn.getAttribute( 'data-provider' );
			var keyEl   = field( pid, 'api_key' );
			var modelEl = field( pid, 'model' );
			var sel     = document.querySelector( '.trr-models-select[data-provider="' + pid + '"]' );
			if ( ! sel || ! modelEl ) {
				return;
			}

			var msg   = document.querySelector( '.trr-models-msg[data-provider="' + pid + '"]' );
			// 14/10/2026: the plain sentence, and what the provider really answered under «Technical details».
			var say   = function ( text, bad, detail ) {
				if ( ! msg ) {
					if ( bad ) { window.alert( text ); }
					return;
				}
				msg.textContent = text;
				if ( detail ) {
					var d = document.createElement( 'details' );
					var s = document.createElement( 'summary' );
					var c = document.createElement( 'code' );
					s.textContent = CFG.i18n.details || 'Technical details';
					c.textContent = detail;
					c.style.cssText = 'display:block;white-space:pre-wrap;word-break:break-all;margin-top:4px';
					d.appendChild( s );
					d.appendChild( c );
					msg.appendChild( d );
				}
				msg.className   = 'trr-models-msg ' + ( bad ? 'is-bad' : 'is-ok' );
				msg.hidden      = false;
			};
			// No key typed and none saved: say so right away, no round trip.
			if ( keyEl && '' === keyEl.value.trim() && ! keyEl.defaultValue ) {
				sel.style.display = 'none';
				say( CFG.i18n.noKey, true );
				keyEl.focus();
				return;
			}

			var label = btn.textContent;
			btn.disabled  = true;
			btn.textContent = CFG.i18n.loading;
			if ( msg ) { msg.hidden = true; }

			var fd = new FormData();
			fd.append( 'action', 'trrocket_models' );
			fd.append( '_ajax_nonce', CFG.nonce );
			fd.append( 'provider', pid );
			fd.append( 'key', keyEl ? keyEl.value.trim() : '' );

			var why = {
				'no-key': CFG.i18n.noKey,
				'key-refused': CFG.i18n.refused,
				'busy': CFG.i18n.busy,
				'net': CFG.i18n.net,
				'provider-error': CFG.i18n.provErr
			};
			fetch( CFG.ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd } )
				.then( function ( r ) {
					// Our own site did not answer properly (a gateway, a timeout of the host): say so with its code.
					if ( ! r.ok ) { throw new Error( 'HTTP ' + r.status ); }
					return r.json();
				} )
				.then( function ( r ) {
					btn.disabled    = false;
					btn.textContent = label;
					if ( ! r || ! r.success || ! r.data || ! r.data.models || ! r.data.models.length ) {
						sel.style.display = 'none';
						var code = r && r.data && r.data.error ? r.data.error : '';
						say( ( r && r.data && r.data.message ) || why[ code ] || CFG.i18n.none, true, r && r.data && r.data.detail ? r.data.detail : '' );
						if ( ( 'no-key' === code || 'key-refused' === code ) && keyEl ) { keyEl.focus(); }
						return;
					}
					sel.innerHTML = '';
					var ph = document.createElement( 'option' );
					ph.value       = '';
					ph.textContent = CFG.i18n.pick;
					sel.appendChild( ph );
					// 22/10/2026: the recommended model first, marked, and chosen when the field is empty.
					var rec    = sel.getAttribute( 'data-recommended' ) || '';
					var models = r.data.models.slice();
					if ( rec && models.indexOf( rec ) > 0 ) {
						models.splice( models.indexOf( rec ), 1 );
						models.unshift( rec );
					}
					models.forEach( function ( m ) {
						var o = document.createElement( 'option' );
						o.value       = m;
						var nota = r.data.notes && r.data.notes[ m ] ? ' · ' + r.data.notes[ m ] : '';
						o.textContent = m + nota + ( m === rec ? ' — ' + ( CFG.i18n.rec || 'recommended' ) + ' ★' : '' );
						if ( m === modelEl.value || ( ! modelEl.value && m === rec ) ) {
							o.selected = true;
						}
						sel.appendChild( o );
					} );
					sel.style.display = '';
					say( CFG.i18n.found.replace( '%d', r.data.models.length ) + ( r.data.warn ? ' ' + r.data.warn : '' ), !! r.data.warn );
				} )
				.catch( function ( err ) {
					btn.disabled    = false;
					btn.textContent = label;
					say( ( CFG.i18n.site || CFG.i18n.net ).replace( '%s', err && err.message ? err.message : '?' ), true );
				} );
		} );
	} );

	// 24/12/2026, «Your own AI server»: ask the saved address for its models and fill the menu with them.
	Array.prototype.forEach.call( document.querySelectorAll( '.trr-own-test' ), function ( btn ) {
		var msg = btn.parentNode.nextElementSibling;
		var sel = document.getElementById( 'trr-own-model' );
		function say( text, state, detail ) {
			msg.className   = 'trr-own-msg' + ( state ? ' is-' + state : '' );
			msg.textContent = text;
			msg.hidden      = false;
			if ( detail ) {
				var d = document.createElement( 'details' ), s = document.createElement( 'summary' ), c = document.createElement( 'code' );
				s.textContent = btn.getAttribute( 'data-details' );
				c.textContent = detail;
				d.appendChild( s );
				d.appendChild( c );
				msg.appendChild( d );
			}
		}
		btn.addEventListener( 'click', function () {
			var a = document.getElementById( 'trr-own-address' ), k = document.getElementById( 'trr-own-key' );
			if ( a.value !== a.defaultValue || k.value !== k.defaultValue ) {
				say( btn.getAttribute( 'data-save' ), 'bad' );
				return;
			}
			btn.disabled = true;
			say( btn.getAttribute( 'data-wait' ), '' );
			var fd = new FormData();
			fd.append( 'action', 'trrocket_own_test' );
			fd.append( '_ajax_nonce', btn.getAttribute( 'data-nonce' ) );
			fetch( CFG.ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( r ) {
					btn.disabled = false;
					if ( ! r || ! r.success ) {
						say( r.data.message, 'bad', r.data.detail );
						return;
					}
					var now = sel.value;
					sel.innerHTML = '';
					[ '' ].concat( r.data.models ).forEach( function ( m ) {
						var o = document.createElement( 'option' );
						o.value       = m;
						o.textContent = m || sel.getAttribute( 'data-pick' );
						o.selected    = m === now;
						sel.appendChild( o );
					} );
					say( r.data.message + ( r.data.warn ? ' ' + r.data.warn : '' ), r.data.warn ? 'bad' : 'ok' );
				} )
				.catch( function () {
					btn.disabled = false;
					say( btn.getAttribute( 'data-fail' ), 'bad' );
				} );
		} );
	} );

	// DeepL: read used / limit characters from its usage endpoint.
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.trr-deepl-usage' ) : null;
		if ( ! btn ) { return; }
		e.preventDefault();
		var card  = btn.closest( '.trr-ai-provider' );
		var keyEl = card ? card.querySelector( '[name="providers[deepl][api_key]"]' ) : field( 'deepl', 'api_key' );
		var out   = card ? card.querySelector( '.trr-deepl-usage-out' ) : null;
		if ( ! out ) { return; }
		out.textContent = CFG.i18n.loading;
		btn.disabled = true;
		var fd = new FormData();
		fd.append( 'action', 'trrocket_deepl_usage' );
		fd.append( '_ajax_nonce', CFG.nonce );
		fd.append( 'key', keyEl ? keyEl.value : '' );
		fetch( CFG.ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( r ) {
				btn.disabled = false;
				if ( r && r.success && r.data ) {
					var u = ( r.data.used || 0 ).toLocaleString();
					var l = r.data.limit ? ( ' / ' + r.data.limit.toLocaleString() ) : '';
					out.textContent = u + l + ' ' + CFG.i18n.chars;
				} else {
					out.textContent = ( r && r.data && r.data.error ) ? r.data.error : CFG.i18n.none;
				}
			} )
			.catch( function () { btn.disabled = false; out.textContent = CFG.i18n.none; } );
	} );

	// «Use it» next to the recommended model fills the field.
	document.addEventListener( 'click', function ( e ) {
		var t = e.target;
		if ( t && t.classList && t.classList.contains( 'trr-use-model' ) ) {
			var modelEl = field( t.getAttribute( 'data-provider' ), 'model' );
			if ( modelEl ) {
				modelEl.value = t.getAttribute( 'data-model' );
				modelEl.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				modelEl.focus();
			}
		}
	} );

	// Picking from the dropdown fills the model text field.
	document.addEventListener( 'change', function ( e ) {
		var t = e.target;
		if ( t && t.classList && t.classList.contains( 'trr-models-select' ) ) {
			var modelEl = field( t.getAttribute( 'data-provider' ), 'model' );
			if ( modelEl && t.value ) {
				modelEl.value = t.value;
			}
		}
	} );
}() );
