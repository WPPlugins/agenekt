/**
 * AppConnect support form: sends the request to this site's REST route,
 * which forwards it to the workspace's Support Hub.
 */
( function () {
	'use strict';
	var cfg = window.AppConnectSupport || {};

	function setup( form ) {
		if ( form.getAttribute( 'data-ready' ) ) { return; }
		form.setAttribute( 'data-ready', '1' );
		var started = Date.now();
		var status = form.querySelector( '.appconnect-support__status' );
		var button = form.querySelector( 'button[type="submit"]' );
		var label = button ? button.textContent : '';

		function say( text, ok ) {
			status.textContent = text;
			status.className = 'appconnect-support__status ' + ( ok ? 'is-ok' : 'is-error' );
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( ! form.checkValidity() ) { form.reportValidity(); return; }
			var data = { started: started, sourceUrl: window.location.href };
			Array.prototype.forEach.call( form.elements, function ( el ) {
				if ( el.name ) { data[ el.name ] = el.value; }
			} );
			button.disabled = true;
			button.textContent = cfg.sending || '…';
			status.textContent = '';
			fetch( cfg.endpoint, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				credentials: 'same-origin',
				body: JSON.stringify( data )
			} )
				.then( function ( r ) { return r.json().catch( function () { return {}; } ); } )
				.then( function ( r ) {
					if ( r && r.ok ) {
						say( ( cfg.sent || '%s' ).replace( '%s', r.reference || '' ), true );
						form.reset();
						Array.prototype.forEach.call( form.querySelectorAll( '.appconnect-support__row' ), function ( row ) { row.hidden = true; } );
						button.hidden = true;
					} else {
						say( ( r && r.error ) || cfg.error, false );
					}
				} )
				.catch( function () { say( cfg.error, false ); } )
				.finally( function () { button.disabled = false; button.textContent = label; } );
		} );
	}

	function init() {
		Array.prototype.forEach.call( document.querySelectorAll( 'form.appconnect-support' ), setup );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
