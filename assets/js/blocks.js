/**
 * AppConnect blocks for the block editor. Plain ES5 with the wp globals,
 * so the plugin needs no build step.
 */
( function ( wp, cfg ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var C = wp.components;
	var ServerSideRender = wp.serverSideRender;
	var brand = ( cfg && cfg.brand ) || 'Agenekt';

	var icon = el(
		'svg',
		{ viewBox: '0 0 24 24', width: 24, height: 24 },
		el( 'rect', { x: 3, y: 6, width: 7, height: 12, rx: 2, fill: 'none', stroke: 'currentColor', strokeWidth: 2 } ),
		el( 'rect', { x: 14, y: 6, width: 7, height: 12, rx: 2, fill: 'none', stroke: 'currentColor', strokeWidth: 2 } ),
		el( 'path', { d: 'M10 12h4', stroke: 'currentColor', strokeWidth: 2, strokeLinecap: 'round' } )
	);

	function preview( name, attrs ) {
		return el(
			'div',
			useBlockProps(),
			el( ServerSideRender, {
				block: name,
				attributes: attrs,
				EmptyResponsePlaceholder: function () {
					return el( C.Placeholder, { icon: icon, label: brand, instructions: __( 'Shows on the live page.', 'agenekt' ) } );
				},
			} )
		);
	}

	function panel( title, children ) {
		return el( InspectorControls, null, el( C.PanelBody, { title: title, initialOpen: true }, children ) );
	}

	function text( label, value, onChange, help ) {
		return el( C.TextControl, { label: label, value: value || '', onChange: onChange, help: help } );
	}

	var heightHelp = __( '"auto" grows with the content. Or enter a height in pixels.', 'agenekt' );

	/* Workspace items for the pickers --------------------------------------
	 * Read once per editor session from this site's REST route, which keeps a
	 * cached copy of the workspace manifest. When the site is not connected
	 * the pickers fall back to typing a slug or pasting a link. */
	var manifestPromise = null;
	function loadManifest( refresh ) {
		if ( ! manifestPromise || refresh ) {
			manifestPromise = wp.apiFetch( { path: '/appconnect/v1/manifest' + ( refresh ? '?refresh=1' : '' ) } )
				.catch( function () { return { connected: false }; } );
		}
		return manifestPromise;
	}
	function useManifest() {
		var state = wp.element.useState( null );
		wp.element.useEffect( function () {
			var alive = true;
			loadManifest( false ).then( function ( m ) { if ( alive ) { state[ 1 ]( m ); } } );
			return function () { alive = false; };
		}, [] );
		return [ state[ 0 ], function () { state[ 1 ]( null ); loadManifest( true ).then( state[ 1 ] ); } ];
	}
	var CUSTOM = '__custom__';

	/**
	 * A list to pick from, with "Other…" to type a value by hand.
	 * items: [{ value, label }]. Returns an array of controls.
	 */
	function picker( label, items, value, onChange, manualLabel, manualHelp, manifest, reload ) {
		if ( ! manifest ) {
			return [ el( C.Spinner, { key: 'spin' } ) ];
		}
		if ( ! manifest.connected || ! items.length ) {
			return [
				text( manualLabel, value, onChange, manifest.connected
					? __( 'Nothing of this kind in your workspace yet. Create one in the app, then reload the list.', 'agenekt' )
					: manualHelp ),
				manifest.connected ? el( C.Button, { key: 'reload', variant: 'link', onClick: reload }, __( 'Reload the list', 'agenekt' ) ) : null,
			];
		}
		var known = items.some( function ( i ) { return i.value === value; } );
		var options = [ { label: __( '— Choose —', 'agenekt' ), value: '' } ]
			.concat( items )
			.concat( [ { label: __( 'Other (type it)…', 'agenekt' ), value: CUSTOM } ] );
		var selected = ! value ? '' : ( known ? value : CUSTOM );
		var out = [
			el( C.SelectControl, {
				key: 'pick',
				label: label,
				value: selected,
				options: options,
				onChange: function ( v ) { onChange( v === CUSTOM ? ( known ? '' : value ) : v ); },
			} ),
		];
		if ( selected === CUSTOM ) {
			out.push( text( manualLabel, value, onChange, manualHelp ) );
		}
		out.push( el( C.Button, { key: 'reload', variant: 'link', onClick: reload }, __( 'Reload the list', 'agenekt' ) ) );
		return out;
	}
	function itemsOf( manifest, kind, valueKey ) {
		var list = ( manifest && manifest.items && manifest.items[ kind ] ) || [];
		return list
			.filter( function ( i ) { return i[ valueKey ]; } )
			.map( function ( i ) {
				var off = i.status && [ 'published', 'active', 'live', 'scheduled' ].indexOf( String( i.status ).toLowerCase() ) === -1;
				var inactive = i.active === false;
				return { value: i[ valueKey ], label: i.name + ( off ? ' (' + i.status + ')' : '' ) + ( inactive ? ' (' + __( 'off', 'agenekt' ) + ')' : '' ) };
			} );
	}
	var KIND_FOR_TYPE = { funnel: 'funnels', store: 'stores', webinar: 'webinars', survey: 'surveys', quiz: 'quizzes', booking: 'calendars' };

	/* Form ---------------------------------------------------------------- */
	registerBlockType( 'appconnect/form', {
		apiVersion: 3,
		title: __( 'Form', 'agenekt' ) + ' (' + brand + ')',
		description: __( 'Show a form from your workspace.', 'agenekt' ),
		icon: icon,
		category: 'appconnect',
		keywords: [ 'form', 'lead', 'contact' ],
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var m = useManifest();
			return [
				panel( __( 'Form', 'agenekt' ), picker(
					__( 'Form', 'agenekt' ), itemsOf( m[ 0 ], 'forms', 'slug' ), a.form, function ( v ) { set( { form: v } ); },
					__( 'Form slug', 'agenekt' ), __( 'The last part of the form link, e.g. "contact-us".', 'agenekt' ), m[ 0 ], m[ 1 ]
				).concat( [
					el( C.SelectControl, {
						label: __( 'Display', 'agenekt' ),
						value: a.mode,
						options: [
							{ label: __( 'In the page', 'agenekt' ), value: 'inline' },
							{ label: __( 'Popup', 'agenekt' ), value: 'popup' },
							{ label: __( 'Slide-in', 'agenekt' ), value: 'slide' },
							{ label: __( 'Floating button', 'agenekt' ), value: 'button' },
						],
						onChange: function ( v ) { set( { mode: v } ); },
					} ),
					text( __( 'Height', 'agenekt' ), a.height, function ( v ) { set( { height: v } ); }, heightHelp ),
				] ) ),
				preview( 'appconnect/form', a ),
			];
		},
		save: function () { return null; },
	} );

	/* Embedded page --------------------------------------------------------- */
	var typeOptions = Object.keys( ( cfg && cfg.types ) || {} ).map( function ( k ) {
		return { label: cfg.types[ k ], value: k };
	} );

	function typeLabel( type ) {
		return ( cfg && cfg.types && cfg.types[ type ] ) || type;
	}

	registerBlockType( 'appconnect/embed', {
		apiVersion: 3,
		title: __( 'Funnel, store, webinar, survey or quiz', 'agenekt' ) + ' (' + brand + ')',
		description: __( 'Embed a page from your workspace.', 'agenekt' ),
		icon: icon,
		category: 'appconnect',
		keywords: [ 'funnel', 'store', 'webinar', 'survey', 'quiz', 'booking' ],
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var m = useManifest();
			var kind = KIND_FOR_TYPE[ a.type ];
			var linkControls = kind
				? picker( typeLabel( a.type ), itemsOf( m[ 0 ], kind, 'url' ), a.url, function ( v ) { set( { url: v } ); },
					__( 'Link', 'agenekt' ), __( 'Paste the public link from your workspace.', 'agenekt' ), m[ 0 ], m[ 1 ] )
				: [ text( __( 'Link', 'agenekt' ), a.url, function ( v ) { set( { url: v } ); }, __( 'Paste the public link from your workspace.', 'agenekt' ) ) ];
			return [
				panel( __( 'What to embed', 'agenekt' ), [
					el( C.SelectControl, { key: 'type', label: __( 'Type', 'agenekt' ), value: a.type, options: typeOptions, onChange: function ( v ) { set( { type: v, url: '' } ); } } ),
				].concat( linkControls ).concat( [
					text( __( 'Height', 'agenekt' ), a.height, function ( v ) { set( { height: v } ); }, heightHelp ),
					text( __( 'Accessible title', 'agenekt' ), a.title, function ( v ) { set( { title: v } ); } ),
				] ) ),
				preview( 'appconnect/embed', a ),
			];
		},
		save: function () { return null; },
	} );

	/* Inline chat ---------------------------------------------------------- */
	registerBlockType( 'appconnect/chat', {
		apiVersion: 3,
		title: __( 'Chat (inline)', 'agenekt' ) + ' (' + brand + ')',
		description: __( 'Show the chat inside the page instead of the floating button.', 'agenekt' ),
		icon: icon,
		category: 'appconnect',
		keywords: [ 'chat', 'support', 'ai' ],
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var m = useManifest();
			return [
				panel( __( 'Chat', 'agenekt' ), picker(
					__( 'Chat widget', 'agenekt' ), itemsOf( m[ 0 ], 'chatWidgets', 'id' ), a.widget, function ( v ) { set( { widget: v } ); },
					__( 'Widget ID (optional)', 'agenekt' ), __( 'Leave empty to use the widget from the plugin settings.', 'agenekt' ), m[ 0 ], m[ 1 ]
				).concat( [
					el( C.RangeControl, { key: 'h', label: __( 'Height', 'agenekt' ), value: a.height, min: 300, max: 1200, onChange: function ( v ) { set( { height: v } ); } } ),
				] ) ),
				el( 'div', useBlockProps(), el( C.Placeholder, { icon: icon, label: __( 'Chat', 'agenekt' ), instructions: __( 'The chat appears here on the live page.', 'agenekt' ) } ) ),
			];
		},
		save: function () { return null; },
	} );

	/* QR code -------------------------------------------------------------- */
	registerBlockType( 'appconnect/qr', {
		apiVersion: 3,
		title: __( 'QR code', 'agenekt' ) + ' (' + brand + ')',
		description: __( 'A QR code for this page or any link.', 'agenekt' ),
		icon: icon,
		category: 'appconnect',
		keywords: [ 'qr', 'code', 'scan' ],
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			return [
				panel( __( 'QR code', 'agenekt' ), [
					text( __( 'Link', 'agenekt' ), a.url, function ( v ) { set( { url: v } ); },
						__( 'Leave empty to use this page\'s address.', 'agenekt' ) ),
					el( C.RangeControl, { label: __( 'Size', 'agenekt' ), value: a.size, min: 64, max: 1024, onChange: function ( v ) { set( { size: v } ); } } ),
					text( __( 'Color', 'agenekt' ), a.color, function ( v ) { set( { color: v } ); } ),
					text( __( 'Caption', 'agenekt' ), a.label, function ( v ) { set( { label: v } ); } ),
					el( C.ToggleControl, { label: __( 'Show a download link', 'agenekt' ), checked: !! a.download, onChange: function ( v ) { set( { download: v } ); } } ),
				] ),
				el( 'div', useBlockProps(), el( C.Placeholder, { icon: icon, label: __( 'QR code', 'agenekt' ), instructions: a.url || __( 'This page\'s address', 'agenekt' ) } ) ),
			];
		},
		save: function () { return null; },
	} );

	/* Support request form ---------------------------------------------------- */
	registerBlockType( 'appconnect/support', {
		apiVersion: 3,
		title: __( 'Support request form', 'agenekt' ) + ' (' + brand + ')',
		description: __( 'Visitors send a request; it arrives as a ticket in your workspace.', 'agenekt' ),
		icon: icon,
		category: 'appconnect',
		keywords: [ 'support', 'ticket', 'help', 'contact' ],
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			return [
				panel( __( 'Support form', 'agenekt' ), [
					text( __( 'Heading', 'agenekt' ), a.title, function ( v ) { set( { title: v } ); } ),
					text( __( 'Button text', 'agenekt' ), a.button, function ( v ) { set( { button: v } ); } ),
					el( C.ToggleControl, { key: 'p', label: __( 'Ask for a phone number', 'agenekt' ), checked: !! a.phone, onChange: function ( v ) { set( { phone: v } ); } } ),
					el( C.ToggleControl, { key: 'c', label: __( 'Ask for a company', 'agenekt' ), checked: !! a.company, onChange: function ( v ) { set( { company: v } ); } } ),
				] ),
				preview( 'appconnect/support', a ),
			];
		},
		save: function () { return null; },
	} );

	/* Reviews -------------------------------------------------------------- */
	registerBlockType( 'appconnect/reviews', {
		apiVersion: 3,
		title: __( 'Reviews', 'agenekt' ) + ' (' + brand + ')',
		description: __( 'Show your reviews widget.', 'agenekt' ),
		icon: icon,
		category: 'appconnect',
		keywords: [ 'reviews', 'testimonials', 'rating', 'stars' ],
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var m = useManifest();
			return [
				panel( __( 'Reviews', 'agenekt' ), picker(
					__( 'Reviews widget', 'agenekt' ), itemsOf( m[ 0 ], 'reviewWidgets', 'id' ), a.widget, function ( v ) { set( { widget: v } ); },
					__( 'Widget key', 'agenekt' ), __( 'Starts with rw_. Copy it from the reviews widget screen in your workspace.', 'agenekt' ), m[ 0 ], m[ 1 ]
				) ),
				preview( 'appconnect/reviews', a ),
			];
		},
		save: function () { return null; },
	} );
} )( window.wp, window.AppConnectBlocks );
