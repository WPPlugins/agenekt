/**
 * Draws QR codes as SVG in the browser using the bundled qrcode-generator
 * library (MIT). No external request is made.
 */
( function () {
	'use strict';

	function svgFor( text, size, color, bg ) {
		var qr = window.qrcode( 0, 'M' );
		qr.addData( text );
		qr.make();
		var count = qr.getModuleCount();
		var quiet = 2;
		var total = count + quiet * 2;
		var path = '';
		for ( var r = 0; r < count; r++ ) {
			for ( var c = 0; c < count; c++ ) {
				if ( qr.isDark( r, c ) ) {
					path += 'M' + ( c + quiet ) + ' ' + ( r + quiet ) + 'h1v1h-1z';
				}
			}
		}
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + total + ' ' + total + '" width="' + size + '" height="' + size + '" shape-rendering="crispEdges">' +
			'<rect width="100%" height="100%" fill="' + bg + '"/>' +
			'<path d="' + path + '" fill="' + color + '"/></svg>';
	}

	function safeColor( value, fallback ) {
		return /^#[0-9a-fA-F]{3,8}$/.test( value || '' ) ? value : fallback;
	}

	function render() {
		if ( typeof window.qrcode !== 'function' ) {
			return;
		}
		var nodes = document.querySelectorAll( '.appconnect-qr__code:not([data-done])' );
		for ( var i = 0; i < nodes.length; i++ ) {
			var node = nodes[ i ];
			var size = Math.max( 64, Math.min( 1024, parseInt( node.getAttribute( 'data-size' ), 10 ) || 200 ) );
			var svg;
			try {
				svg = svgFor(
					node.getAttribute( 'data-text' ) || window.location.href,
					size,
					safeColor( node.getAttribute( 'data-color' ), '#0B1020' ),
					safeColor( node.getAttribute( 'data-bg' ), '#FFFFFF' )
				);
			} catch ( e ) {
				continue;
			}
			node.innerHTML = svg;
			node.setAttribute( 'data-done', '1' );

			var link = node.parentNode.querySelector( '.appconnect-qr__download' );
			if ( link ) {
				link.setAttribute( 'href', 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent( svg ) );
			}
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', render );
	} else {
		render();
	}
	// Elementor's editor re-renders widgets without a page load.
	window.addEventListener( 'elementor/frontend/init', function () {
		if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/global', render );
		}
	} );
} )();
