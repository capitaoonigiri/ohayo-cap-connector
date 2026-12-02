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
					refresh();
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
				refresh();
				return;
			}
			img.hidden = true;
			refresh();
		} );
	} );


	// The galera grid: reorder by drag or arrows, pick several photos at once, drop files to upload them to the library.
	var gallery = document.querySelector( '[data-gallery]' );

	if ( gallery ) {
		var slots = Array.prototype.slice.call( gallery.querySelectorAll( '[data-slot]' ) );
		var dragFrom = null;

		var slotParts = function ( slot ) {
			return {
				id: slot.querySelector( 'input[type="hidden"]' ),
				caption: slot.querySelector( 'input[type="text"]' ),
				img: slot.querySelector( 'img' ),
				note: slot.querySelector( '.oc-slot__note' ),
				clear: slot.querySelector( '[data-slot-clear]' ),
				busy: slot.querySelector( '.oc-slot__busy' ),
			};
		};

		// A slot shows its own photo of the site while no attachment is chosen.
		var paint = function ( slot, src ) {
			var p = slotParts( slot );
			var chosen = p.id.value !== '' && p.id.value !== '0';
			var shown = chosen ? src : ( slot.dataset.default || '' );
			p.img.src = shown;
			p.img.hidden = ! shown;
			p.note.hidden = chosen;
			p.clear.hidden = ! chosen;
		};

		var setPhoto = function ( slot, id, src ) {
			slotParts( slot ).id.value = String( id );
			paint( slot, src );
			refresh();
		};

		var chosenSrc = function ( slot ) {
			var p = slotParts( slot );
			return p.id.value !== '0' && p.id.value !== '' ? p.img.src : '';
		};

		var swap = function ( a, b ) {
			if ( a === b ) {
				return;
			}
			var pa = slotParts( a );
			var pb = slotParts( b );
			var srcA = chosenSrc( a );
			var srcB = chosenSrc( b );
			var idA = pa.id.value;
			var capA = pa.caption.value;
			pa.id.value = pb.id.value;
			pa.caption.value = pb.caption.value;
			pb.id.value = idA;
			pb.caption.value = capA;
			paint( a, srcB );
			paint( b, srcA );
			refresh();
		};

		var attachmentSrc = function ( attachment ) {
			return ( attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium : attachment ).url;
		};

		// Library picker: one slot (Trocar) or many at once (fills from the first slot on).
		var openPicker = function ( startAt, multiple ) {
			var frame = wp.media( {
				title: multiple ? window.ohayoCap.many : window.ohayoCap.pick,
				button: { text: window.ohayoCap.choose },
				library: { type: 'image' },
				multiple: multiple ? 'add' : false,
			} );
			frame.on( 'select', function () {
				var picked = frame.state().get( 'selection' ).toJSON();
				picked.slice( 0, slots.length - startAt ).forEach( function ( attachment, i ) {
					setPhoto( slots[ startAt + i ], attachment.id, attachmentSrc( attachment ) );
				} );
			} );
			frame.open();
		};

		// Drop of files from the computer: upload each one to the WordPress library, then put it in a slot.
		var upload = function ( file, slot ) {
			var p = slotParts( slot );
			var body = new FormData();
			body.append( 'file', file, file.name );
			p.busy.hidden = false;
			p.busy.textContent = window.ohayoCap.busy;
			return fetch( window.ohayoCap.upload, { method: 'POST', headers: { 'X-WP-Nonce': window.ohayoCap.nonce }, body: body, credentials: 'same-origin' } )
				.then( function ( response ) {
					return response.json().then( function ( data ) {
						if ( ! response.ok || ! data.id ) {
							throw new Error( data && data.message ? data.message : window.ohayoCap.failed );
						}
						return data;
					} );
				} )
				.then( function ( media ) {
					var sizes = media.media_details && media.media_details.sizes;
					setPhoto( slot, media.id, sizes && sizes.medium ? sizes.medium.source_url : media.source_url );
				} )
				.catch( function ( error ) {
					window.alert( error.message || window.ohayoCap.failed );
				} )
				.then( function () {
					p.busy.hidden = true;
				} );
		};

		gallery.querySelector( '[data-gallery-many]' ).addEventListener( 'click', function () {
			openPicker( 0, true );
		} );

		slots.forEach( function ( slot, index ) {
			slot.querySelector( '[data-slot-pick]' ).addEventListener( 'click', function () {
				openPicker( index, false );
			} );
			slot.querySelector( '[data-slot-clear]' ).addEventListener( 'click', function () {
				setPhoto( slot, 0, '' );
			} );
			slot.querySelector( '[data-slot-left]' ).addEventListener( 'click', function () {
				if ( index > 0 ) {
					swap( slot, slots[ index - 1 ] );
				}
			} );
			slot.querySelector( '[data-slot-right]' ).addEventListener( 'click', function () {
				if ( index < slots.length - 1 ) {
					swap( slot, slots[ index + 1 ] );
				}
			} );

			slot.addEventListener( 'dragstart', function ( event ) {
				// Text selection inside the caption must not start a card drag.
				if ( event.target !== slot ) {
					return;
				}
				dragFrom = slot;
				slot.classList.add( 'is-dragging' );
				event.dataTransfer.effectAllowed = 'move';
				event.dataTransfer.setData( 'text/plain', String( index + 1 ) );
			} );
			slot.addEventListener( 'dragend', function () {
				dragFrom = null;
				slots.forEach( function ( node ) {
					node.classList.remove( 'is-dragging', 'is-over' );
				} );
			} );
			slot.addEventListener( 'dragover', function ( event ) {
				event.preventDefault();
				slot.classList.add( 'is-over' );
			} );
			slot.addEventListener( 'dragleave', function () {
				slot.classList.remove( 'is-over' );
			} );
			slot.addEventListener( 'drop', function ( event ) {
				event.preventDefault();
				slot.classList.remove( 'is-over' );
				var files = Array.prototype.filter.call( event.dataTransfer.files || [], function ( file ) {
					return /^image\//.test( file.type );
				} );
				if ( dragFrom ) {
					swap( dragFrom, slot );
				} else if ( files.length ) {
					// Several files fill this slot and the next ones, one after another.
					files.slice( 0, slots.length - index ).reduce( function ( chain, file, i ) {
						return chain.then( function () {
							return upload( file, slots[ index + i ] );
						} );
					}, Promise.resolve() );
				}
			} );
		} );
	}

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
		document.querySelectorAll( '[data-bind-scale]' ).forEach( function ( node ) {
			var pct = parseInt( value( node.dataset.bindScale ), 10 );
			node.style.setProperty( '--oc-scale', String( pct >= 50 && pct <= 150 ? pct / 100 : 1 ) );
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
			lines( box.dataset.bindTracks ).forEach( function ( line, index ) {
				var parts = line.split( '|' ).map( function ( part ) {
					return part.trim();
				} );
				var item = document.createElement( 'li' );
				var number = document.createElement( 'b' );
				var names = document.createElement( 'span' );
				var title = document.createElement( 'strong' );
				var artist = document.createElement( 'em' );
				var time = document.createElement( 'time' );
				number.textContent = String( index + 1 ).padStart( 2, '0' );
				title.textContent = parts[ 0 ];
				artist.textContent = parts[ 1 ] || '';
				time.textContent = parts[ 2 ] || '[0:00]';
				names.appendChild( title );
				names.appendChild( artist );
				item.appendChild( number );
				item.appendChild( names );
				item.appendChild( time );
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
		var when = dateParts( value( 'event_starts_at' ) );
		document.querySelectorAll( '[data-bind-date-part]' ).forEach( function ( node ) {
			node.textContent = when[ node.dataset.bindDatePart ];
		} );
		document.querySelectorAll( '[data-snap]' ).forEach( function ( snap ) {
			snap.hidden = ! value( 'galera_snap_' + snap.dataset.snap + '_caption' );
		} );
		// Photos follow the image fields (the picker's thumbnail, or the site's photo while none is chosen).
		document.querySelectorAll( '[data-bind-img]' ).forEach( function ( node ) {
			var input = document.getElementById( 'ohayo-' + node.dataset.bindImg );
			var holder = input ? input.closest( '[data-image-field], [data-slot]' ) : null;
			var thumb = holder ? holder.querySelector( 'img' ) : null;
			if ( thumb && ! thumb.hidden && thumb.getAttribute( 'src' ) ) {
				node.src = thumb.src;
			}
		} );
		document.querySelectorAll( '[data-bind-pages="galera"]' ).forEach( function ( node ) {
			var second = [ 5, 6, 7, 8 ].some( function ( n ) {
				return value( 'galera_snap_' + n + '_caption' );
			} );
			node.textContent = '1 / ' + ( second ? 2 : 1 );
		} );
	}

	// The poster's "SEXTA" / "20H" / "04/12" from the date field, the way the landing writes them (S\u00e3o Paulo time).
	function dateParts( raw ) {
		var match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec( raw );
		if ( ! match ) {
			return { day: 'SEXTA', time: '20H', date: '[dd/mm]' };
		}
		var date = new Date( Number( match[ 1 ] ), Number( match[ 2 ] ) - 1, Number( match[ 3 ] ), Number( match[ 4 ] ), Number( match[ 5 ] ) );
		var day = new Intl.DateTimeFormat( 'pt-BR', { weekday: 'long' } ).format( date ).split( '-' )[ 0 ].toUpperCase();
		var time = Number( match[ 5 ] ) === 0 ? Number( match[ 4 ] ) + 'H' : Number( match[ 4 ] ) + 'H' + match[ 5 ];
		return { day: day, time: time, date: match[ 3 ] + '/' + match[ 2 ] };
	}

	function mark( id ) {
		document.querySelectorAll( '.is-focus' ).forEach( function ( node ) {
			node.classList.remove( 'is-focus' );
		} );
		if ( ! id ) {
			return;
		}
		document.querySelectorAll( '[data-bind="' + id + '"], [data-bind-chips="' + id + '"], [data-bind-ticker="' + id + '"], [data-bind-lines="' + id + '"], [data-bind-links="' + id + '"], [data-bind-tracks="' + id + '"], [data-bind-img="' + id + '"]' ).forEach( function ( node ) {
			node.classList.add( 'is-focus' );
		} );
		if ( id === 'event_starts_at' ) {
			document.querySelectorAll( '[data-bind-date-part]' ).forEach( function ( node ) {
				node.classList.add( 'is-focus' );
			} );
		}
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
