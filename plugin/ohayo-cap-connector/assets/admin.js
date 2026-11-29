( function () {
	'use strict';

	// Tabs: without JS every panel shows (the panels are plain sections), with JS only the active one.
	var tabs = document.querySelectorAll( '.ohayo-cap__tabs [data-tab]' );
	var panels = document.querySelectorAll( '.ohayo-cap__panel' );

	function show( id ) {
		tabs.forEach( function ( tab ) {
			tab.classList.toggle( 'nav-tab-active', tab.dataset.tab === id );
		} );
		panels.forEach( function ( panel ) {
			panel.hidden = panel.dataset.panel !== id;
		} );
	}

	tabs.forEach( function ( tab ) {
		tab.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			show( tab.dataset.tab );
		} );
	} );

	// The page map: each section links to the tab that edits it.
	document.querySelectorAll( '[data-goto]' ).forEach( function ( link ) {
		link.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			show( link.dataset.goto );
			window.scrollTo( { top: 0, behavior: 'smooth' } );
		} );
	} );

	// Media picker for the image fields.
	document.querySelectorAll( '[data-image-field]' ).forEach( function ( field ) {
		var input = field.querySelector( 'input[type="hidden"]' );
		var img = field.querySelector( 'img' );
		var clear = field.querySelector( '[data-clear]' );
		var frame;

		field.querySelector( '[data-pick]' ).addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = wp.media( {
					title: window.ohayoCap.pick,
					button: { text: window.ohayoCap.choose },
					library: { type: 'image' },
					multiple: false,
				} );
				frame.on( 'select', function () {
					var attachment = frame.state().get( 'selection' ).first().toJSON();
					input.value = attachment.id;
					img.src = ( attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium : attachment ).url;
					img.hidden = false;
					clear.hidden = false;
				} );
			}
			frame.open();
		} );

		clear.addEventListener( 'click', function () {
			input.value = '0';
			img.hidden = true;
			clear.hidden = true;
		} );
	} );

	// Page sketch next to the form: it mirrors what is typed, and marks where the focused field shows on the page.
	var form = document.querySelector( '.ohayo-cap form' );

	function value( id ) {
		var input = document.getElementById( 'ohayo-' + id );
		return input ? input.value.trim() : '';
	}

	function lines( id ) {
		return value( id ).split( /\r?\n/ ).map( function ( line ) {
			return line.trim();
		} ).filter( Boolean );
	}

	var TONES = [ 'default', 'drop', 'new', 'acid', 'soldout' ];

	function refresh() {
		document.querySelectorAll( '[data-bind]' ).forEach( function ( node ) {
			node.textContent = value( node.dataset.bind );
		} );
		document.querySelectorAll( '[data-bind-ticker]' ).forEach( function ( box ) {
			box.textContent = '';
			lines( box.dataset.bindTicker ).forEach( function ( item ) {
				var span = document.createElement( 'span' );
				span.textContent = item;
				box.appendChild( span );
			} );
		} );
		document.querySelectorAll( '[data-bind-chips]' ).forEach( function ( box ) {
			box.textContent = '';
			lines( box.dataset.bindChips ).forEach( function ( line ) {
				var parts = line.split( '|' );
				var tone = ( parts[ 1 ] || 'default' ).trim().toLowerCase();
				var chip = document.createElement( 'span' );
				chip.className = 'oc-chip';
				chip.dataset.tone = TONES.indexOf( tone ) === -1 ? 'default' : tone;
				chip.textContent = parts[ 0 ].trim();
				box.appendChild( chip );
			} );
		} );
		document.querySelectorAll( '[data-capmsg]' ).forEach( function ( box ) {
			box.hidden = ! ( value( 'cap_message_label' ) && value( 'cap_message_body' ) );
		} );
	}

	function mark( id ) {
		document.querySelectorAll( '.is-focus' ).forEach( function ( node ) {
			node.classList.remove( 'is-focus' );
		} );
		if ( ! id ) {
			return;
		}
		document.querySelectorAll( '[data-bind="' + id + '"], [data-bind-chips="' + id + '"], [data-bind-ticker="' + id + '"]' ).forEach( function ( node ) {
			node.classList.add( 'is-focus' );
		} );
		if ( id === 'cap_message_label' || id === 'cap_message_body' ) {
			document.querySelectorAll( '[data-capmsg]' ).forEach( function ( node ) {
				node.classList.add( 'is-focus' );
			} );
		}
	}

	if ( form ) {
		form.addEventListener( 'input', refresh );
		form.addEventListener( 'focusin', function ( event ) {
			mark( event.target.id ? event.target.id.replace( /^ohayo-/, '' ) : '' );
		} );
		form.addEventListener( 'focusout', function () {
			mark( '' );
		} );
		refresh();
	}
}() );
