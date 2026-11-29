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
}() );
