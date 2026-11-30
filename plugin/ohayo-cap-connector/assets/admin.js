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
		var note = field.querySelector( '.ohayo-cap__default-note' );
		var fallback = field.dataset.default || '';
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
					if ( note ) {
						note.hidden = true;
					}
				} );
			}
			frame.open();
		} );

		clear.addEventListener( 'click', function () {
			input.value = '0';
			clear.hidden = true;
			if ( fallback ) {
				// Back to the photo the site uses today.
				img.src = fallback;
				img.hidden = false;
				if ( note ) {
					note.hidden = false;
				}
				return;
			}
			img.hidden = true;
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
		document.querySelectorAll( '[data-bind-lines]' ).forEach( function ( box ) {
			box.textContent = '';
			lines( box.dataset.bindLines ).forEach( function ( line ) {
				var item = document.createElement( box.dataset.tag || 'span' );
				item.textContent = line;
				box.appendChild( item );
			} );
		} );
		document.querySelectorAll( '[data-bind-links]' ).forEach( function ( box ) {
			box.textContent = '';
			lines( box.dataset.bindLinks ).forEach( function ( line ) {
				var link = document.createElement( 'span' );
				link.className = 'oc-link';
				link.textContent = line.split( '|' )[ 0 ].trim();
				box.appendChild( link );
			} );
		} );
		document.querySelectorAll( '[data-bind-tracks]' ).forEach( function ( box ) {
			box.textContent = '';
			lines( box.dataset.bindTracks ).forEach( function ( line ) {
				var parts = line.split( '|' ).map( function ( part ) {
					return part.trim();
				} );
				var item = document.createElement( 'li' );
				item.textContent = parts[ 0 ] + ' \u2014 ' + ( parts[ 1 ] || '' ) + '   ' + ( parts[ 2 ] || '[0:00]' );
				box.appendChild( item );
			} );
		} );
		document.querySelectorAll( '[data-bind-summary="trilha"]' ).forEach( function ( node ) {
			var tracks = lines( 'trilha_tracks' );
			var total = 0;
			var known = tracks.length > 0;
			tracks.forEach( function ( line ) {
				var match = /^(\d{1,2}):([0-5]\d)$/.exec( ( line.split( '|' )[ 2 ] || '' ).trim() );
				if ( match ) {
					total += Number( match[ 1 ] ) * 60 + Number( match[ 2 ] );
				} else {
					known = false;
				}
			} );
			var shown = known ? Math.floor( total / 60 ) + ':' + String( total % 60 ).padStart( 2, '0' ) : '[tempo total]';
			node.textContent = value( 'trilha_side_label' ) + ' \u00b7 ' + tracks.length + ' faixas \u00b7 ' + shown;
		} );
		document.querySelectorAll( '[data-bind-date]' ).forEach( function ( node ) {
			node.textContent = dateText( value( node.dataset.bindDate ) );
		} );
		document.querySelectorAll( '[data-snap]' ).forEach( function ( snap ) {
			snap.hidden = ! value( 'galera_snap_' + snap.dataset.snap + '_caption' );
		} );
	}

	// The poster's "SEXTA \u00b7 20H \u00b7 04/12" from the date field, the way the landing writes it (S\u00e3o Paulo time).
	function dateText( raw ) {
		var match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec( raw );
		if ( ! match ) {
			return 'SEXTA \u00b7 20H \u00b7 [dd/mm]';
		}
		var date = new Date( Number( match[ 1 ] ), Number( match[ 2 ] ) - 1, Number( match[ 3 ] ), Number( match[ 4 ] ), Number( match[ 5 ] ) );
		var day = new Intl.DateTimeFormat( 'pt-BR', { weekday: 'long' } ).format( date ).split( '-' )[ 0 ].toUpperCase();
		var time = Number( match[ 5 ] ) === 0 ? Number( match[ 4 ] ) + 'H' : Number( match[ 4 ] ) + 'H' + match[ 5 ];
		return day + ' \u00b7 ' + time + ' \u00b7 ' + match[ 3 ] + '/' + match[ 2 ];
	}

	function mark( id ) {
		document.querySelectorAll( '.is-focus' ).forEach( function ( node ) {
			node.classList.remove( 'is-focus' );
		} );
		if ( ! id ) {
			return;
		}
		document.querySelectorAll( '[data-bind="' + id + '"], [data-bind-chips="' + id + '"], [data-bind-ticker="' + id + '"], [data-bind-lines="' + id + '"], [data-bind-links="' + id + '"], [data-bind-tracks="' + id + '"], [data-bind-date="' + id + '"]' ).forEach( function ( node ) {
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
