(function () {
	'use strict';

	const dashboard = document.querySelector( '.lcake-mcp-app' );
	if ( ! dashboard ) return;

	let toastTimeout;
	const config = JSON.parse( dashboard.dataset.mcpConfig );

	// AJAX: Update Server Settings
	function lcakeUpdateServerSetting( key, val ) {
		var payload = {};
		payload[key] = val;

		fetch( config.restUrl + '/settings', {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce
			},
			body: JSON.stringify( payload )
		} )
		.then( function( res ) { return res.json(); } )
		.then( function( data ) {
			if ( data.success ) {
				lcakeShowToast( config.settingsUpdated );
			}
		} );
	}

	// AJAX: Revoke Credential
	function lcakeRevokeConnection( uuid ) {
		if ( ! confirm( config.confirmRevoke ) ) {
			return;
		}

		fetch( config.restUrl + '/revoke-credential', {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce
			},
			body: JSON.stringify( { uuid: uuid } )
		} )
		.then( function( res ) { return res.json(); } )
		.then( function( res ) {
			if ( res.success ) {
				var item = document.getElementById( 'conn-' + uuid );
				if ( item ) item.remove();
				if ( ! document.querySelector( '#lcake-connections-list .lcake-conn-item, #lcake-oauth-connections .lcake-conn-item' ) ) { document.getElementById( 'lcake-active-connections' ).hidden = true; }
				lcakeShowToast( config.connectionRevoked );
			}
		} );
	}

	// Shows a dashicon + text status without parsing any server text as HTML.
	function lcakeSetStatus( el, iconClass, text ) {
		var icon = document.createElement( 'span' );
		icon.className = 'dashicons ' + iconClass;
		el.textContent = '';
		el.appendChild( icon );
		el.appendChild( document.createTextNode( ' ' + ( text || '' ) ) );
	}

	// AJAX: Ping Endpoint
	function lcakePingServer() {
		var statusEl = document.getElementById( 'lcake-ping-status' );
		if ( statusEl ) statusEl.textContent = config.checking;

		fetch( config.restUrl + '/ping', {
			headers: { 'X-WP-Nonce': config.nonce }
		} )
		.then( function( res ) { return res.json(); } )
		.then( function( data ) {
			if ( statusEl ) {
				lcakeSetStatus( statusEl, 'dashicons-yes lcake-health-success', data.message );
				setTimeout( function() { statusEl.textContent = ''; }, 4000 );
			}
			lcakeShowToast( config.healthy );
		} )
		.catch( function() {
			if ( statusEl ) lcakeSetStatus( statusEl, 'dashicons-no lcake-health-error', config.unreachable );
		} );
	}

	// Bulletproof Copy Utilities (Works on HTTPS, HTTP, and local environments)
	function lcakeCopyText( text, btn ) {
		if ( ! text ) {
			text = '';
		}

		function onCopiedSuccess() {
			if ( btn ) {
				var origHtml = btn.getAttribute( 'data-orig-html' );
				if ( ! origHtml ) {
					origHtml = btn.innerHTML;
					btn.setAttribute( 'data-orig-html', origHtml );
				}
				btn.innerHTML = '<span class="dashicons dashicons-yes lcake-copy-success"></span> ' + config.copied;
				btn.classList.add( 'is-copied' );
				setTimeout( function() {
					btn.innerHTML = origHtml;
					btn.classList.remove( 'is-copied' );
				}, 2000 );
			}
			lcakeShowToast( config.clipboardSuccess );
		}

		function execCommandFallback() {
			var textArea = document.createElement( 'textarea' );
			textArea.value = text;
			textArea.setAttribute( 'readonly', '' );
			textArea.className = 'lcake-copy-fallback';
			document.body.appendChild( textArea );
			textArea.focus();
			textArea.select();
			textArea.setSelectionRange( 0, 999999 );

			var success = false;
			try {
				success = document.execCommand( 'copy' );
			} catch ( e ) {
				console.error( 'execCommand copy error:', e );
			}
			document.body.removeChild( textArea );

			if ( success ) {
				onCopiedSuccess();
			} else {
				window.prompt( config.clipboardFallback, text );
			}
		}

		// Try modern Clipboard API if available and context is secure
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text )
				.then( onCopiedSuccess )
				.catch( function( err ) {
					console.warn( 'navigator.clipboard failed, fallback to execCommand:', err );
					execCommandFallback();
				} );
		} else {
			execCommandFallback();
		}
	}

	function lcakeShowToast( msg ) {
		var toast = document.getElementById( 'lcake-toast' );
		var msgEl = document.getElementById( 'lcake-toast-msg' );
		if ( ! toast || ! msgEl ) return;

		msgEl.textContent = msg;
		toast.classList.add( 'is-active' );
		clearTimeout( toastTimeout );
		toastTimeout = setTimeout( function() {
			toast.classList.remove( 'is-active' );
		}, 2500 );
	}

	// Aggressively remove any notices injected by WP core or plugins
	function lcakePurgeNotices() {
		var selectors = ['.notice', '.e-notice', '.elementor-message', '.elementor-admin-notice', '.updated', '.error', '.update-nag', '[class*="elementor-message"]'];
		selectors.forEach( function( sel ) {
			document.querySelectorAll( sel ).forEach( function( el ) {
				el.remove();
			} );
		} );
	}
	lcakePurgeNotices();
	document.addEventListener( 'DOMContentLoaded', lcakePurgeNotices );
	window.addEventListener( 'load', lcakePurgeNotices );
	if ( window.MutationObserver ) {
		var lcakeObserver = new MutationObserver( function( mutations ) {
			mutations.forEach( function( mutation ) {
				mutation.addedNodes.forEach( function( node ) {
					if ( node.nodeType === 1 ) {
						if ( node.matches && ( node.matches( '.notice, .e-notice, .elementor-message, [class*="elementor-message"]' ) ) ) {
							node.remove();
						} else if ( node.querySelectorAll ) {
							node.querySelectorAll( '.notice, .e-notice, .elementor-message, [class*="elementor-message"]' ).forEach( function( child ) {
								child.remove();
							} );
						}
					}
				} );
			} );
		} );
		var targetNode = document.getElementById( 'wpbody-content' ) || document.body;
		lcakeObserver.observe( targetNode, { childList: true, subtree: true } );
	}
	dashboard.querySelector( '[data-mcp-copy]' )?.addEventListener( 'click', function () {
		lcakeCopyText( document.getElementById( 'lcake-endpoint-input' ).value, this );
	} );
	dashboard.querySelectorAll( '[data-mcp-copy-target]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			lcakeCopyText( document.getElementById( button.dataset.mcpCopyTarget ).value, button );
		} );
	} );
	dashboard.querySelectorAll( '[data-mcp-revoke]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			lcakeRevokeConnection( button.dataset.mcpRevoke );
		} );
	} );
	dashboard.querySelectorAll( '[data-mcp-setting]' ).forEach( function ( input ) {
		input.addEventListener( 'change', function () {
			lcakeUpdateServerSetting( input.dataset.mcpSetting, input.checked );
		} );
	} );
	dashboard.querySelector( '[data-mcp-ping]' )?.addEventListener( 'click', lcakePingServer );
}());
