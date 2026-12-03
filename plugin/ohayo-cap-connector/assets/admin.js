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


	// List editors (DVB-725, DVB-726, DVB-736): link lists ([data-links]), chip lists ([data-chips]) and photo lists
	// ([data-photos]). Each row posts as
	// ohayo[id][n][key]; after every add, delete, move or restore the rows are renumbered so the order posted is the order
	// shown. "Restaurar padrão" rebuilds the list from the plugin's defaults (nothing is saved until "Salvar").
	var attachmentSrc = function ( attachment ) {
		return ( attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium : attachment ).url;
	};

	function setupList( box ) {
		var id = box.dataset.links || box.dataset.chips || box.dataset.photos;
		var isChips = !! box.dataset.chips;
		var isPhotos = !! box.dataset.photos;
		var rowsBox = box.querySelector( '[data-rows]' );
		var template = box.querySelector( 'template[data-row-template]' );
		var max = parseInt( box.dataset.max, 10 ) || 0;
		var addBtn = box.querySelector( isPhotos ? '[data-photos-add]' : '[data-rep-add]' );
		var dragFrom = null;

		var rows = function () {
			return Array.prototype.slice.call( rowsBox.querySelectorAll( ':scope > [data-row]' ) );
		};
		var field = function ( row, key ) {
			return row.querySelector( '[data-k="' + key + '"]' );
		};

		var renumber = function () {
			rows().forEach( function ( row, n ) {
				row.querySelectorAll( '[name]' ).forEach( function ( input ) {
					input.name = input.name.replace( /^ohayo\[[^\]]+\]\[[^\]]*\]/, 'ohayo[' + id + '][' + n + ']' );
				} );
				var number = row.querySelector( '[data-n]' );
				if ( number ) {
					number.textContent = String( n + 1 );
				}
			} );
			if ( addBtn ) {
				addBtn.disabled = max > 0 && rows().length >= max;
			}
			refresh();
		};

		// A photo card shows the chosen attachment, or the site's own photo of its slot while none is chosen.
		var paint = function ( row, src, isDefault ) {
			var img = row.querySelector( 'img' );
			var note = row.querySelector( '.oc-slot__note' );
			img.src = src || '';
			img.hidden = ! src;
			note.hidden = ! isDefault;
		};

		var addRow = function ( values ) {
			if ( max > 0 && rows().length >= max ) {
				return null;
			}
			var holder = document.createElement( 'div' );
			holder.innerHTML = template.innerHTML.trim();
			var row = holder.firstElementChild;
			rowsBox.appendChild( row );
			wireRow( row );
			Object.keys( values || {} ).forEach( function ( key ) {
				var input = field( row, key );
				if ( ! input ) {
					return;
				}
				if ( input.type === 'checkbox' ) {
					input.checked = !! values[ key ];
				} else {
					input.value = values[ key ] === undefined || values[ key ] === null ? '' : String( values[ key ] );
				}
			} );
			if ( isPhotos ) {
				paint( row, values && values.src ? values.src : '', !! ( values && values.slot && ! Number( values.image ) ) );
			}
			return row;
		};

		var move = function ( row, step ) {
			var list = rows();
			var at = list.indexOf( row ) + step;
			if ( at < 0 || at >= list.length ) {
				return;
			}
			if ( step < 0 ) {
				rowsBox.insertBefore( row, list[ at ] );
			} else {
				rowsBox.insertBefore( list[ at ], row );
			}
			renumber();
		};

		var openPicker = function ( row ) {
			var frame = wp.media( {
				title: row ? window.ohayoCap.pick : window.ohayoCap.many,
				button: { text: window.ohayoCap.choose },
				library: { type: 'image' },
				multiple: row ? false : 'add',
			} );
			frame.on( 'select', function () {
				var picked = frame.state().get( 'selection' ).toJSON();
				if ( row ) {
					field( row, 'image' ).value = String( picked[ 0 ].id );
					paint( row, attachmentSrc( picked[ 0 ] ), false );
					refresh();
					return;
				}
				picked.forEach( function ( attachment ) {
					var added = addRow( { image: attachment.id, src: attachmentSrc( attachment ), caption: attachment.caption || attachment.title || '' } );
					if ( added && field( added, 'caption' ) && field( added, 'caption' ).maxLength > 0 ) {
						field( added, 'caption' ).value = field( added, 'caption' ).value.slice( 0, field( added, 'caption' ).maxLength );
					}
				} );
				renumber();
			} );
			frame.open();
		};

		// Files dropped from the computer: upload each one to the WordPress library, then add it as a new photo.
		var upload = function ( file ) {
			var row = addRow( { caption: '' } );
			if ( ! row ) {
				return Promise.resolve();
			}
			renumber();
			var busy = row.querySelector( '.oc-slot__busy' );
			var body = new FormData();
			body.append( 'file', file, file.name );
			busy.hidden = false;
			busy.textContent = window.ohayoCap.busy;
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
					field( row, 'image' ).value = String( media.id );
					paint( row, sizes && sizes.medium ? sizes.medium.source_url : media.source_url, false );
					refresh();
				} )
				.catch( function ( error ) {
					row.remove();
					renumber();
					window.alert( error.message || window.ohayoCap.failed );
				} )
				.then( function () {
					busy.hidden = true;
				} );
		};

		function wireRow( row ) {
			row.querySelector( '[data-rep-del]' ).addEventListener( 'click', function () {
				row.remove();
				renumber();
			} );
			row.querySelector( '[data-rep-up]' ).addEventListener( 'click', function () {
				move( row, -1 );
			} );
			row.querySelector( '[data-rep-down]' ).addEventListener( 'click', function () {
				move( row, 1 );
			} );
			if ( ! isPhotos ) {
				return;
			}
			row.querySelector( '[data-slot-pick]' ).addEventListener( 'click', function () {
				openPicker( row );
			} );
			row.addEventListener( 'dragstart', function ( event ) {
				// Text selection inside the caption must not start a card drag.
				if ( event.target !== row ) {
					return;
				}
				dragFrom = row;
				row.classList.add( 'is-dragging' );
				event.dataTransfer.effectAllowed = 'move';
				event.dataTransfer.setData( 'text/plain', 'ohayo-row' );
			} );
			row.addEventListener( 'dragend', function () {
				dragFrom = null;
				rows().forEach( function ( node ) {
					node.classList.remove( 'is-dragging', 'is-over' );
				} );
			} );
			row.addEventListener( 'dragover', function ( event ) {
				if ( dragFrom ) {
					event.preventDefault();
					row.classList.add( 'is-over' );
				}
			} );
			row.addEventListener( 'dragleave', function () {
				row.classList.remove( 'is-over' );
			} );
			row.addEventListener( 'drop', function ( event ) {
				if ( ! dragFrom || dragFrom === row ) {
					return;
				}
				event.preventDefault();
				event.stopPropagation();
				row.classList.remove( 'is-over' );
				var list = rows();
				rowsBox.insertBefore( dragFrom, list.indexOf( dragFrom ) < list.indexOf( row ) ? row.nextSibling : row );
				renumber();
			} );
		}

		rows().forEach( wireRow );

		if ( isPhotos ) {
			addBtn.addEventListener( 'click', function () {
				openPicker( null );
			} );
			box.addEventListener( 'dragover', function ( event ) {
				if ( ! dragFrom ) {
					event.preventDefault();
					box.classList.add( 'is-dropping' );
				}
			} );
			box.addEventListener( 'dragleave', function ( event ) {
				if ( ! box.contains( event.relatedTarget ) ) {
					box.classList.remove( 'is-dropping' );
				}
			} );
			box.addEventListener( 'drop', function ( event ) {
				box.classList.remove( 'is-dropping' );
				if ( dragFrom ) {
					return;
				}
				event.preventDefault();
				var files = Array.prototype.filter.call( event.dataTransfer.files || [], function ( file ) {
					return /^image\//.test( file.type );
				} );
				files.reduce( function ( chain, file ) {
					return chain.then( function () {
						return upload( file );
					} );
				}, Promise.resolve() );
			} );
		} else {
			addBtn.addEventListener( 'click', function () {
				var row = addRow( isChips ? { label: '', tone: 'default' } : { label: '', href: '', store: false } );
				renumber();
				if ( row ) {
					field( row, 'label' ).focus();
				}
			} );
		}

		box.querySelector( '[data-rep-reset]' ).addEventListener( 'click', function () {
			if ( ! window.confirm( window.ohayoCap.restore ) ) {
				return;
			}
			rows().forEach( function ( row ) {
				row.remove();
			} );
			JSON.parse( box.dataset.defaults || '[]' ).forEach( function ( values ) {
				addRow( values );
			} );
			renumber();
		} );

		renumber();
	}

	// What a list holds right now, for the sketch.
	function listRows( id ) {
		var box = document.querySelector( '[data-links="' + id + '"], [data-chips="' + id + '"], [data-photos="' + id + '"]' );
		if ( ! box ) {
			return [];
		}
		return Array.prototype.map.call( box.querySelectorAll( '[data-rows] > [data-row]' ), function ( row ) {
			var get = function ( key ) {
				var input = row.querySelector( '[data-k="' + key + '"]' );
				return input ? input.value.trim() : '';
			};
			var img = row.querySelector( 'img' );
			return { label: get( 'label' ), href: get( 'href' ), tone: get( 'tone' ), caption: get( 'caption' ), src: img && ! img.hidden ? img.src : '' };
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
			listRows( box.dataset.bindChips ).forEach( function ( item ) {
				if ( ! item.label ) {
					return;
				}
				var chip = document.createElement( 'span' );
				chip.className = 'oc-chip';
				chip.dataset.tone = TONES.indexOf( item.tone ) === -1 ? 'default' : item.tone;
				chip.textContent = item.label;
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
			listRows( box.dataset.bindLinks ).forEach( function ( row ) {
				if ( ! row.label ) {
					return;
				}
				var link = document.createElement( 'span' );
				link.className = 'oc-link';
				link.textContent = row.label;
				box.appendChild( link );
			} );
		} );
		document.querySelectorAll( '[data-bind-photos]' ).forEach( function ( box ) {
			var photos = listRows( box.dataset.bindPhotos ).filter( function ( row ) {
				return row.src && row.caption;
			} );
			var limit = parseInt( box.dataset.limit, 10 ) || photos.length;
			box.textContent = '';
			photos.slice( 0, limit ).forEach( function ( row ) {
				var figure = document.createElement( 'figure' );
				var img = document.createElement( 'img' );
				var caption = document.createElement( 'figcaption' );
				figure.className = box.dataset.itemClass || '';
				img.src = row.src;
				img.alt = '';
				caption.className = box.dataset.captionClass || 'oc-label';
				caption.textContent = row.caption;
				figure.appendChild( img );
				figure.appendChild( caption );
				box.appendChild( figure );
			} );
			document.querySelectorAll( '[data-bind-pages="' + box.dataset.bindPhotos + '"]' ).forEach( function ( node ) {
				node.textContent = '1 / ' + Math.max( 1, Math.ceil( photos.length / 4 ) );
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
		// Photos follow the image fields (the picker's thumbnail, or the site's photo while none is chosen).
		document.querySelectorAll( '[data-bind-img]' ).forEach( function ( node ) {
			var input = document.getElementById( 'ohayo-' + node.dataset.bindImg );
			var holder = input ? input.closest( '[data-image-field]' ) : null;
			var thumb = holder ? holder.querySelector( 'img' ) : null;
			if ( thumb && ! thumb.hidden && thumb.getAttribute( 'src' ) ) {
				node.src = thumb.src;
			}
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
		document.querySelectorAll( '[data-bind="' + id + '"], [data-bind-chips="' + id + '"], [data-bind-ticker="' + id + '"], [data-bind-lines="' + id + '"], [data-bind-links="' + id + '"], [data-bind-photos="' + id + '"], [data-bind-tracks="' + id + '"], [data-bind-img="' + id + '"]' ).forEach( function ( node ) {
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

	// Set up after everything the sketch needs is defined (a list renumbers, then refreshes the sketch).
	document.querySelectorAll( '[data-links], [data-chips], [data-photos]' ).forEach( setupList );

	if ( form ) {
		form.addEventListener( 'input', refresh );
		form.addEventListener( 'focusin', function ( event ) {
			var list = event.target.closest( '[data-links], [data-chips], [data-photos]' );
			if ( list ) {
				mark( list.dataset.links || list.dataset.chips || list.dataset.photos );
				return;
			}
			mark( event.target.id ? event.target.id.replace( /^ohayo-/, '' ) : '' );
		} );
		form.addEventListener( 'focusout', function () {
			mark( '' );
		} );
		refresh();
	}
}() );
