/**
 * Settings screen: the "Check connection" button and the confirmation
 * questions on buttons that change something.
 */
( function () {
	'use strict';

	var cfg = window.appconnectAdmin || {};

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		var question = form && form.getAttribute ? form.getAttribute( 'data-appconnect-confirm' ) : '';
		if ( question && ! window.confirm( question ) ) {
			event.preventDefault();
		}
	} );

	var btn = document.getElementById( 'appconnect-test' );
	var out = document.getElementById( 'appconnect-test-result' );
	if ( ! btn || ! out ) {
		return;
	}

	btn.addEventListener( 'click', function () {
		btn.disabled = true;
		out.textContent = cfg.checking || '';
		var body = new URLSearchParams( { action: 'appconnect_test', _ajax_nonce: cfg.nonce || '' } );
		fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( r ) {
				out.innerHTML = '';
				var list = document.createElement( 'ul' );
				( ( r && r.data && r.data.checks ) || [] ).forEach( function ( c ) {
					var li = document.createElement( 'li' );
					li.textContent = ( c.ok ? '✅ ' : '⚠️ ' ) + c.message;
					list.appendChild( li );
				} );
				out.appendChild( list );
			} )
			.catch( function () { out.textContent = cfg.failed || ''; } )
			.finally( function () { btn.disabled = false; } );
	} );
} )();
