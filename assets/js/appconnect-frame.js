/**
 * Auto-height for embedded frames. A frame can report its height by
 * posting { type: 'appconnect:height', height: N }.
 * Messages are accepted only from the frame's own window and origin.
 */
( function () {
	'use strict';

	var TYPES = [ 'appconnect:height' ];

	/*
	 * When a frame gets much shorter (a long form replaced by its thank-you
	 * message), the page under the visitor shrinks with it and the browser
	 * leaves them further down, often at the footer. If the top of the frame
	 * has scrolled out of view, bring it back so they see the message.
	 */
	function keepInView( frame, previous, height ) {
		if ( ! previous || previous - height < 150 ) {
			return;
		}
		var top = frame.getBoundingClientRect().top;
		if ( top >= 0 && top < window.innerHeight * 0.6 ) {
			return;
		}
		var offset = 120; // Room for a sticky site header.
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		window.scrollTo( { top: Math.max( 0, window.pageYOffset + top - offset ), behavior: reduce ? 'auto' : 'smooth' } );
	}

	window.addEventListener( 'message', function ( event ) {
		var data = event.data;
		if ( typeof data === 'string' ) {
			try {
				data = JSON.parse( data );
			} catch ( e ) {
				return;
			}
		}
		if ( ! data || TYPES.indexOf( data.type ) === -1 ) {
			return;
		}
		var height = parseInt( data.height, 10 );
		if ( ! ( height > 0 && height < 20000 ) ) {
			return;
		}

		var frames = document.querySelectorAll( 'iframe.appconnect-frame[data-appconnect-auto="1"]' );
		for ( var i = 0; i < frames.length; i++ ) {
			var frame = frames[ i ];
			if ( frame.contentWindow === event.source && frame.getAttribute( 'data-appconnect-origin' ) === event.origin ) {
				var previous = frame.offsetHeight;
				frame.style.height = height + 'px';
				keepInView( frame, previous, height );
				return;
			}
		}
	} );
} )();
