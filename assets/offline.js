/*
 * CheckMate offline check-in (see includes/offline.php for the rules).
 *
 * On app pages, while online: keeps today's check-in list for the activities
 * the site allows this device (window.chkmOffline.events), sends check-ins
 * kept offline, and deletes what the device may no longer hold. On the
 * offline page (served by the service worker when the site cannot be
 * reached): a small check-in and check-out screen that works from the list.
 *
 * Everything is kept in IndexedDB, encrypted with AES-GCM under a key the
 * browser generates and will not export.
 */
( function () {
	'use strict';
	var cfg = window.chkmOffline || {};
	var t = cfg.i18n || {};
	var DB = 'chkm-offline';
	var REFRESH = 10 * 60 * 1000;
	var root = document.getElementById( 'chkm-offline-app' );

	var supported = !! ( window.indexedDB && window.crypto && window.crypto.subtle && window.TextEncoder && window.fetch );
	if ( ! supported ) {
		if ( cfg.offlinePage && root ) {
			root.appendChild( el( 'p', 'chkm-alert', t.unsupported ) );
		}
		return;
	}

	// -----------------------------------------------------------------------
	// Small helpers
	// -----------------------------------------------------------------------

	function el( tag, cls, text ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( text !== undefined && text !== null ) {
			node.textContent = text;
		}
		return node;
	}

	/** Fill %d, %s, %1$s, %2$s in a translated string. */
	function fmt( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( str || '' ).replace( /%(\d)\$[sd]|%[sd]/g, function ( match, n ) {
			var value = n ? args[ Number( n ) - 1 ] : args[ i++ ];
			return value === undefined ? '' : String( value );
		} );
	}

	function normalize( code ) {
		return String( code || '' ).replace( /[\s-]+/g, '' ).toUpperCase();
	}

	// A card number as the site cleans it (chkm_normalize_card_number()):
	// '' when empty, null when it can't be a card number.
	function cardNumber( typed, cards ) {
		var card = normalize( typed );
		if ( ! card ) {
			return '';
		}
		if ( ! ( cards.format === 'letters' ? /^[A-Z0-9]+$/ : /^[0-9]+$/ ).test( card ) ) {
			return null;
		}
		if ( /^[0-9]+$/.test( card ) ) {
			card = card.replace( /^0+/, '' ) || '0';
		}
		return card.length > cards.length ? null : card;
	}

	function hex( buffer ) {
		return Array.prototype.map.call( new Uint8Array( buffer ), function ( b ) {
			return ( '0' + b.toString( 16 ) ).slice( -2 );
		} ).join( '' );
	}

	function sha( text ) {
		return window.crypto.subtle.digest( 'SHA-256', new TextEncoder().encode( text ) ).then( hex );
	}

	// The hash of a typed code, as the list holds it: slow PBKDF2, shortened
	// (lists from before 0.1.0-beta.26 hold plain SHA-256).
	function codeHash( roster, code ) {
		if ( 'pbkdf2' !== roster.hash ) {
			return sha( roster.salt + code );
		}
		var enc = new TextEncoder();
		return window.crypto.subtle.importKey( 'raw', enc.encode( code ), 'PBKDF2', false, [ 'deriveBits' ] ).then( function ( key ) {
			return window.crypto.subtle.deriveBits( { name: 'PBKDF2', salt: enc.encode( roster.salt ), iterations: roster.rounds, hash: 'SHA-256' }, key, roster.bits );
		} ).then( hex );
	}

	function newRef() {
		if ( window.crypto.randomUUID ) {
			return window.crypto.randomUUID();
		}
		return hex( window.crypto.getRandomValues( new Uint8Array( 16 ) ) );
	}

	function pickupCode( alphabet, length ) {
		var bytes = window.crypto.getRandomValues( new Uint8Array( length ) );
		var out = '';
		for ( var i = 0; i < length; i++ ) {
			out += alphabet.charAt( bytes[ i ] % alphabet.length );
		}
		return out;
	}

	// -----------------------------------------------------------------------
	// Encrypted storage
	// -----------------------------------------------------------------------

	var dbPromise = null;
	function db() {
		if ( ! dbPromise ) {
			dbPromise = new Promise( function ( resolve, reject ) {
				var req = window.indexedDB.open( DB, 1 );
				req.onupgradeneeded = function () {
					var d = req.result;
					d.createObjectStore( 'keys' );
					d.createObjectStore( 'rosters', { keyPath: 'id' } );
					d.createObjectStore( 'queue', { keyPath: 'ref' } );
				};
				req.onsuccess = function () {
					resolve( req.result );
				};
				req.onerror = function () {
					reject( req.error );
				};
			} );
		}
		return dbPromise;
	}

	function store( name, mode, work ) {
		return db().then( function ( d ) {
			return new Promise( function ( resolve, reject ) {
				var tx = d.transaction( name, mode );
				var result;
				var req = work( tx.objectStore( name ) );
				if ( req ) {
					req.onsuccess = function () {
						result = req.result;
					};
				}
				tx.oncomplete = function () {
					resolve( result );
				};
				tx.onerror = tx.onabort = function () {
					reject( tx.error );
				};
			} );
		} );
	}

	function all( name ) {
		return store( name, 'readonly', function ( s ) {
			return s.getAll();
		} ).then( function ( rows ) {
			return rows || [];
		} );
	}

	function put( name, value ) {
		return store( name, 'readwrite', function ( s ) {
			return s.put( value );
		} );
	}

	function remove( name, key ) {
		return store( name, 'readwrite', function ( s ) {
			return s.delete( key );
		} );
	}

	var keyPromise = null;
	function key() {
		if ( ! keyPromise ) {
			keyPromise = store( 'keys', 'readonly', function ( s ) {
				return s.get( 'main' );
			} ).then( function ( found ) {
				if ( found ) {
					return found;
				}
				return window.crypto.subtle.generateKey( { name: 'AES-GCM', length: 256 }, false, [ 'encrypt', 'decrypt' ] ).then( function ( made ) {
					return store( 'keys', 'readwrite', function ( s ) {
						return s.put( made, 'main' );
					} ).then( function () {
						return made;
					} );
				} );
			} );
		}
		return keyPromise;
	}

	function seal( value ) {
		var iv = window.crypto.getRandomValues( new Uint8Array( 12 ) );
		return key().then( function ( k ) {
			return window.crypto.subtle.encrypt( { name: 'AES-GCM', iv: iv }, k, new TextEncoder().encode( JSON.stringify( value ) ) );
		} ).then( function ( data ) {
			return { iv: iv, data: data };
		} );
	}

	function unseal( record ) {
		return key().then( function ( k ) {
			return window.crypto.subtle.decrypt( { name: 'AES-GCM', iv: record.iv }, k, record.data );
		} ).then( function ( plain ) {
			return JSON.parse( new TextDecoder().decode( plain ) );
		} );
	}

	/** Save a roster with its local changes (check-ins and check-outs done here). */
	function saveRoster( roster ) {
		return seal( roster ).then( function ( box ) {
			return put( 'rosters', {
				id: roster.event.id,
				title: roster.event.title,
				session: roster.event.session,
				expires: roster.expires,
				fetched: roster.fetched,
				iv: box.iv,
				data: box.data
			} );
		} );
	}

	function loadRosters() {
		return all( 'rosters' ).then( function ( rows ) {
			return Promise.all( rows.map( function ( row ) {
				return unseal( row ).catch( function () {
					return remove( 'rosters', row.id ).then( function () {
						return null;
					} );
				} );
			} ) );
		} ).then( function ( list ) {
			return list.filter( Boolean );
		} );
	}

	function queueItem( eventId, item ) {
		return seal( item ).then( function ( box ) {
			return put( 'queue', {
				ref: item.ref,
				event: eventId,
				expires: item.expires,
				iv: box.iv,
				data: box.data
			} );
		} );
	}

	// -----------------------------------------------------------------------
	// Talking to the site
	// -----------------------------------------------------------------------

	function request( method, eventId, body ) {
		var url = cfg.endpoint + ( method === 'GET' ? '&event=' + encodeURIComponent( eventId ) : '' );
		var opts = {
			method: method,
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { 'X-CheckMate': '1' }
		};
		if ( body ) {
			opts.headers[ 'Content-Type' ] = 'application/json';
			opts.body = JSON.stringify( body );
		}
		return fetch( url, opts ).then( function ( res ) {
			return res.json().catch( function () {
				return {};
			} ).then( function ( json ) {
				return { status: res.status, json: json };
			} );
		} );
	}

	/** Send every kept check-in and check-out. Resolves with what happened. */
	function sync() {
		var summary = { sent: 0, failed: 0, changed: [], signin: false, left: 0 };
		return all( 'queue' ).then( function ( rows ) {
			var byEvent = {};
			rows.forEach( function ( row ) {
				( byEvent[ row.event ] = byEvent[ row.event ] || [] ).push( row );
			} );
			return Object.keys( byEvent ).reduce( function ( chain, eventId ) {
				return chain.then( function () {
					return Promise.all( byEvent[ eventId ].map( unseal ) ).then( function ( items ) {
						return request( 'POST', eventId, { event: Number( eventId ), items: items } ).then( function ( res ) {
							if ( res.status !== 200 ) {
								summary.signin = summary.signin || ( res.json && res.json.error === 'signin' );
								summary.left += items.length;
								return null;
							}
							var gone = ( res.json.done || [] ).concat( Object.keys( res.json.failed || {} ) );
							summary.sent += ( res.json.done || [] ).length;
							summary.failed += Object.keys( res.json.failed || {} ).length;
							Object.keys( res.json.changed || {} ).forEach( function ( ref ) {
								var item = items.filter( function ( i ) {
									return i.ref === ref;
								} )[ 0 ];
								summary.changed.push( fmt( t.changed, item ? item.name : '', res.json.changed[ ref ] ) );
							} );
							summary.left += items.length - gone.length;
							return Promise.all( gone.map( function ( ref ) {
								return remove( 'queue', ref );
							} ) );
						} );
					} );
				} );
			}, Promise.resolve() );
		} ).then( function () {
			return summary;
		}, function () {
			return summary;
		} );
	}

	/** Download today's list for one activity, keeping what this device did today. */
	function refresh( eventId, old ) {
		return request( 'GET', eventId ).then( function ( res ) {
			if ( res.status !== 200 || ! res.json.event ) {
				return remove( 'rosters', eventId );
			}
			var roster = res.json;
			roster.fetched = Date.now();
			roster.local = old && old.event.session === roster.event.session && old.local ? old.local : { ins: [], outs: [] };
			// Check-ins the site now has come back in the list; drop them from what is kept here.
			return all( 'queue' ).then( function ( rows ) {
				var waiting = {};
				rows.forEach( function ( row ) {
					waiting[ row.ref ] = true;
				} );
				roster.local.ins = roster.local.ins.filter( function ( i ) {
					return waiting[ i.ref ];
				} );
				roster.local.outs = roster.local.outs.filter( function ( ref ) {
					return waiting[ ref ];
				} );
				return saveRoster( roster );
			} );
		} );
	}

	/** Delete what this device may no longer hold. */
	function tidy() {
		var now = Date.now();
		var allowed = {};
		( cfg.events || [] ).forEach( function ( e ) {
			allowed[ e.id ] = true;
		} );
		return all( 'rosters' ).then( function ( rows ) {
			return Promise.all( rows.map( function ( row ) {
				// Signed out, not allowed any more, another day, or too old.
				if ( ! cfg.signedIn || ! cfg.enabled || ! allowed[ row.id ] || row.session !== cfg.today || row.expires < now ) {
					return remove( 'rosters', row.id );
				}
				return null;
			} ) );
		} ).then( function () {
			return all( 'queue' );
		} ).then( function ( rows ) {
			return Promise.all( rows.map( function ( row ) {
				return row.expires < now ? remove( 'queue', row.ref ) : null;
			} ) );
		} );
	}

	// -----------------------------------------------------------------------
	// Online app pages: keep the list fresh, send what was kept
	// -----------------------------------------------------------------------

	function statusBox() {
		var main = document.querySelector( '.chkm-app-main' );
		var body = document.body.classList;
		if ( ! main || ! ( body.contains( 'chkm-app-station-mode' ) || body.contains( 'chkm-app-station' ) || body.contains( 'chkm-app-checkin' ) ) ) {
			return null;
		}
		var box = main.querySelector( '.chkm-offline-status' );
		if ( ! box ) {
			box = el( 'div', 'chkm-offline-status chkm-note' );
			main.appendChild( box );
		}
		return box;
	}

	function showStatus( summary ) {
		var box = statusBox();
		if ( ! box ) {
			return;
		}
		Promise.all( [ loadRosters(), all( 'queue' ) ] ).then( function ( res ) {
			var homes = 0;
			res[ 0 ].forEach( function ( r ) {
				homes += r.homes.length;
			} );
			box.textContent = '';
			if ( res[ 0 ].length ) {
				box.appendChild( el( 'p', '', fmt( t.ready, homes ) ) );
			}
			if ( summary && summary.sent ) {
				box.appendChild( el( 'p', 'chkm-ok', t.sent ) );
			}
			( summary ? summary.changed : [] ).forEach( function ( line ) {
				box.appendChild( el( 'p', 'chkm-alert', line ) );
			} );
			if ( summary && summary.failed ) {
				box.appendChild( el( 'p', 'chkm-alert', fmt( t.failed, summary.failed ) ) );
			}
			if ( res[ 1 ].length ) {
				box.appendChild( el( 'p', 'chkm-alert', summary && summary.signin ? t.signin : fmt( t.queued, res[ 1 ].length ) ) );
				var send = el( 'button', 'chkm-button', t.send );
				send.type = 'button';
				send.addEventListener( 'click', function () {
					sync().then( showStatus );
				} );
				box.appendChild( send );
			}
		} );
	}

	function online() {
		tidy().then( sync ).then( function ( summary ) {
			if ( ! cfg.enabled || ! cfg.signedIn ) {
				return summary;
			}
			return loadRosters().then( function ( rosters ) {
				var have = {};
				rosters.forEach( function ( r ) {
					have[ r.event.id ] = r;
				} );
				return Promise.all( ( cfg.events || [] ).map( function ( e ) {
					var old = have[ e.id ];
					if ( old && Date.now() - ( old.fetched || 0 ) < REFRESH ) {
						return null;
					}
					return refresh( e.id, old ).catch( function () {} );
				} ) );
			} ).then( function () {
				return summary;
			} );
		} ).then( showStatus, function () {} );
	}

	// -----------------------------------------------------------------------
	// The offline page
	// -----------------------------------------------------------------------

	function offlinePage() {
		var state = { rosters: [], roster: null, queued: 0 };

		function here( roster ) {
			var ids = {};
			var outs = {};
			roster.local.outs.forEach( function ( ref ) {
				outs[ ref ] = true;
			} );
			roster.open.forEach( function ( o ) {
				if ( ! outs[ 'c' + o.id ] ) {
					ids[ o.member ] = true;
				}
			} );
			roster.local.ins.forEach( function ( i ) {
				if ( ! outs[ i.ref ] ) {
					ids[ i.member ] = true;
				}
			} );
			return ids;
		}

		function section( title ) {
			var box = el( 'section', 'chkm-section chkm-form' );
			box.appendChild( el( 'h2', '', title ) );
			root.appendChild( box );
			return box;
		}

		function field( label, name ) {
			var wrap = el( 'label' );
			wrap.appendChild( el( 'span', '', label ) );
			var input = el( 'input', 'chkm-code-input' );
			input.name = name;
			input.autocomplete = 'off';
			input.setAttribute( 'autocapitalize', 'characters' );
			input.spellcheck = false;
			wrap.appendChild( input );
			return { wrap: wrap, input: input };
		}

		function render( message ) {
			root.textContent = '';
			root.appendChild( el( 'h1', '', t.title ) );
			if ( message ) {
				root.appendChild( message );
			}
			if ( ! state.rosters.length ) {
				root.appendChild( el( 'p', '', t.none ) );
			}
			if ( state.queued ) {
				root.appendChild( el( 'p', 'chkm-note', fmt( t.queued, state.queued ) ) );
			}
			if ( ! state.roster ) {
				return;
			}
			if ( state.rosters.length > 1 ) {
				var pick = el( 'select' );
				pick.setAttribute( 'aria-label', t.activity );
				state.rosters.forEach( function ( r ) {
					var opt = el( 'option', '', r.event.title );
					opt.value = r.event.id;
					opt.selected = r === state.roster;
					pick.appendChild( opt );
				} );
				pick.addEventListener( 'change', function () {
					state.roster = state.rosters.filter( function ( r ) {
						return String( r.event.id ) === pick.value;
					} )[ 0 ];
					render();
				} );
				root.appendChild( pick );
			} else {
				root.appendChild( el( 'p', 'chkm-meta', state.roster.event.title ) );
			}
			renderCheckin();
			if ( state.roster.check_out ) {
				renderCheckout();
			}
			if ( state.roster.staff ) {
				renderRollCall();
			}
		}

		// Evacuation roll call: tick everyone here at the meeting point. The
		// ticks stay (encrypted) with the list and go to the site as one item.
		function renderRollCall() {
			var roster = state.roster;
			var box = section( t.roll );
			var roll = roster.local.roll;
			if ( ! roll ) {
				box.appendChild( el( 'p', 'chkm-note', t.rollnote ) );
				var start = el( 'button', 'chkm-button chkm-danger', t.rollstart );
				start.addEventListener( 'click', function () {
					roster.local.roll = { started: Date.now(), ticks: {} };
					saveRoster( roster ).then( function () {
						render();
					} );
				} );
				box.appendChild( start );
				return;
			}
			var outs = {};
			roster.local.outs.forEach( function ( ref ) {
				outs[ ref ] = true;
			} );
			var people = [];
			roster.open.forEach( function ( o ) {
				if ( o.name && ! outs[ 'c' + o.id ] ) {
					people.push( { key: 'c' + o.id, checkin: o.id, in_ref: '', name: o.name, room: o.room || '' } );
				}
			} );
			roster.local.ins.forEach( function ( i ) {
				if ( ! outs[ i.ref ] ) {
					people.push( { key: i.ref, checkin: 0, in_ref: i.ref, name: i.name, room: '' } );
				}
			} );
			people.sort( function ( a, b ) {
				return ( a.room + '\u0000' + a.name ).localeCompare( b.room + '\u0000' + b.name );
			} );
			var total = el( 'p', 'chkm-rollcall-total' );
			total.setAttribute( 'role', 'status' );
			box.appendChild( total );
			function count() {
				var here = people.filter( function ( p ) {
					return roll.ticks[ p.key ];
				} ).length;
				total.className = 'chkm-rollcall-total ' + ( here < people.length ? 'chkm-alert' : 'chkm-ok' );
				total.textContent = fmt( t.rolltotal, here, people.length, people.length - here );
			}
			var room = null;
			var list = null;
			people.forEach( function ( p ) {
				if ( room !== p.room ) {
					room = p.room;
					box.appendChild( el( 'h3', '', room || t.noroom ) );
					list = el( 'ul', 'chkm-rollcall-list' );
					box.appendChild( list );
				}
				var li = el( 'li', 'chkm-rollcall-person' );
				var button = el( 'button', 'chkm-rollcall-tick' );
				button.type = 'button';
				var mark = el( 'span', 'chkm-rollcall-box' );
				button.appendChild( mark );
				button.appendChild( el( 'strong', '', p.name ) );
				function show() {
					var on = !! roll.ticks[ p.key ];
					li.classList.toggle( 'is-here', on );
					mark.textContent = on ? '\u2713' : '';
					button.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				}
				button.addEventListener( 'click', function () {
					if ( roll.ticks[ p.key ] ) {
						delete roll.ticks[ p.key ];
					} else {
						roll.ticks[ p.key ] = { checkin: p.checkin, in_ref: p.in_ref, at: Date.now() };
					}
					show();
					count();
					saveRoster( roster );
				} );
				show();
				li.appendChild( button );
				list.appendChild( li );
			} );
			count();
			var end = el( 'button', 'chkm-button chkm-button-secondary', t.rollend );
			end.addEventListener( 'click', function () {
				var item = {
					ref: newRef(),
					type: 'roll',
					started: roll.started,
					ticks: Object.keys( roll.ticks ).map( function ( k ) {
						return roll.ticks[ k ];
					} ),
					expires: roster.expires
				};
				delete roster.local.roll;
				queueItem( roster.event.id, item ).then( function () {
					return saveRoster( roster );
				} ).then( function () {
					state.queued += 1;
					render( el( 'p', 'chkm-ok', t.rollsaved ) );
				} );
			} );
			box.appendChild( end );
		}

		function renderCheckin() {
			var roster = state.roster;
			var box = section( t.checkin );
			var code = field( t.code, 'code' );
			var go = el( 'button', 'chkm-button', t.find );
			var out = el( 'div' );
			box.appendChild( code.wrap );
			box.appendChild( go );
			box.appendChild( out );
			go.addEventListener( 'click', function () {
				codeHash( roster, normalize( code.input.value ) ).then( function ( h ) {
					var homes = roster.homes.filter( function ( x ) {
						return x.h === h;
					} );
					// A shortened hash can, very rarely, fit two families: then say not found rather than guess.
					var home = 1 === homes.length ? homes[ 0 ] : null;
					out.textContent = '';
					if ( ! home ) {
						out.appendChild( el( 'p', 'chkm-alert', t.notfound ) );
						return;
					}
					var already = here( roster );
					out.appendChild( el( 'h3', '', home.name ) );
					if ( home.blocked && home.blocked.length ) {
						out.appendChild( el( 'p', 'chkm-alert', fmt( t.blocked, home.blocked.join( ', ' ) ) ) );
					}
					var boxes = [];
					var cards = roster.event.cards;
					home.members.forEach( function ( m ) {
						var line = el( 'label', 'chkm-check' );
						var tick = el( 'input' );
						tick.type = 'checkbox';
						tick.disabled = !! already[ m.id ];
						tick.checked = ! already[ m.id ];
						line.appendChild( tick );
						line.appendChild( document.createTextNode( ' ' + m.name + ( already[ m.id ] ? ' (' + t.here + ')' : '' ) ) );
						if ( m.alerts ) {
							line.appendChild( el( 'span', 'chkm-alert-tag', m.alerts ) );
						}
						out.appendChild( line );
						var card = null;
						if ( cards && m.type === 'child' && ! already[ m.id ] ) {
							card = field( t.card + ( cards.mode === 'required' ? '' : ' ' + t.optional ), 'card' );
							card.wrap.className = 'chkm-card-field';
							card.input.className = 'chkm-card-input';
							if ( cards.format !== 'letters' ) {
								card.input.inputMode = 'numeric';
							}
							out.appendChild( card.wrap );
						}
						boxes.push( { tick: tick, member: m, card: card } );
					} );
					if ( cards && boxes.some( function ( b ) {
						return b.card;
					} ) ) {
						out.appendChild( el( 'p', 'chkm-note', t.cardnote ) );
					}
					var who = field( t.checkedinby, 'signature' );
					who.input.className = '';
					out.appendChild( who.wrap );
					var questions = roster.event.screening || [];
					var letIn = null;
					var problem = el( 'p', 'chkm-alert' );
					problem.hidden = true;
					var say = function ( text ) {
						problem.textContent = text;
						problem.hidden = false;
					};
					if ( questions.length ) {
						var set = el( 'fieldset', 'chkm-fieldset chkm-screening' );
						set.appendChild( el( 'legend', '', t.screening ) );
						questions.forEach( function ( q ) {
							var group = el( 'div', 'chkm-screening-q' );
							group.appendChild( el( 'p', '', q.label ) );
							[ 'yes', 'no' ].forEach( function ( v ) {
								var lab = el( 'label', 'chkm-check' );
								var radio = el( 'input' );
								radio.type = 'radio';
								radio.name = 'screening-' + home.id + '-' + q.key;
								radio.value = v;
								lab.appendChild( radio );
								lab.appendChild( document.createTextNode( ' ' + t[ v ] ) );
								group.appendChild( lab );
							} );
							set.appendChild( group );
						} );
						if ( roster.staff ) {
							var lab = el( 'label', 'chkm-check' );
							letIn = el( 'input' );
							letIn.type = 'checkbox';
							lab.appendChild( letIn );
							lab.appendChild( document.createTextNode( ' ' + t.letin ) );
							set.appendChild( lab );
						}
						out.appendChild( set );
					}
					out.appendChild( problem );
					var save = el( 'button', 'chkm-button', t.checkin );
					out.appendChild( save );
					save.addEventListener( 'click', function () {
						var chosen = boxes.filter( function ( b ) {
							return b.tick.checked && ! b.tick.disabled;
						} );
						if ( ! chosen.length ) {
							return;
						}
						// Screening: only the result is kept, never the answers.
						var screening = '';
						var flagged = [];
						if ( questions.length ) {
							var missing = questions.some( function ( q ) {
								var picked = out.querySelector( 'input[name="screening-' + home.id + '-' + q.key + '"]:checked' );
								if ( picked && picked.value === q.stop ) {
									flagged.push( q.label );
								}
								return ! picked;
							} );
							if ( missing ) {
								say( t.answerall );
								return;
							}
							if ( flagged.length && ! roster.staff ) {
								say( t.seestaff );
								return;
							}
							if ( flagged.length && ! ( letIn && letIn.checked ) ) {
								say( t.needletin );
								return;
							}
							screening = flagged.length ? 'override' : 'passed';
						}
						var badCard = '';
						chosen.forEach( function ( b ) {
							b.cardValue = '';
							if ( ! b.card ) {
								return;
							}
							var v = cardNumber( b.card.input.value, cards );
							if ( v === null || ( v === '' && cards.mode === 'required' ) ) {
								badCard = badCard || b.member.name;
							}
							b.cardValue = v || '';
						} );
						if ( badCard ) {
							say( fmt( t.cardbad, badCard ) );
							return;
						}
						var kids = chosen.some( function ( b ) {
							return b.member.type === 'child';
						} );
						var pickup = roster.event.secure && kids ? pickupCode( roster.alphabet, roster.pickup ) : '';
						var now = Date.now();
						var work = chosen.map( function ( b ) {
							var item = {
								ref: newRef(),
								type: 'in',
								member: b.member.id,
								household: home.id,
								name: b.member.name,
								pickup: pickup,
								card: b.cardValue || '',
								signature: who.input.value,
								screening: screening,
								screening_note: flagged.join( '; ' ),
								at: now,
								expires: roster.expires
							};
							roster.local.ins.push( { ref: item.ref, member: item.member, household: home.id, name: item.name, pickup: pickup, card: item.card, by: item.signature } );
							return queueItem( roster.event.id, item );
						} );
						Promise.all( work ).then( function () {
							return saveRoster( roster );
						} ).then( function () {
							state.queued += chosen.length;
							var done = el( 'div', 'chkm-status' );
							done.appendChild( el( 'p', 'chkm-ok', fmt( t.done, chosen.map( function ( b ) {
								return b.member.name + ( b.cardValue ? ' (' + fmt( t.cardlabel, b.cardValue ) + ')' : '' );
							} ).join( ', ' ) ) ) );
							if ( pickup ) {
								done.appendChild( el( 'p', 'chkm-code-label', t.pickup ) );
								done.appendChild( el( 'p', 'chkm-code', pickup ) );
								done.appendChild( el( 'p', 'chkm-note', t.pickupnote ) );
							}
							var next = el( 'button', 'chkm-button', t.next );
							next.addEventListener( 'click', function () {
								render();
							} );
							done.appendChild( next );
							render( done );
						} );
					} );
				} );
			} );
		}

		function renderCheckout() {
			var roster = state.roster;
			var box = section( t.checkout );
			var byCard = !! ( roster.event.cards && roster.event.cards.checkout && roster.staff );
			var code = field( byCard ? t.pickuporcard : t.pickuptype, 'pickup' );
			var go = el( 'button', 'chkm-button chkm-button-secondary', t.find );
			var out = el( 'div' );
			box.appendChild( code.wrap );
			box.appendChild( go );
			box.appendChild( out );
			go.addEventListener( 'click', function () {
				var typed = normalize( code.input.value );
				var card = byCard ? cardNumber( typed, roster.event.cards ) : '';
				Promise.all( [ codeHash( roster, typed ), card ? codeHash( roster, 'card:' + card ) : Promise.resolve( '' ) ] ).then( function ( hashes ) {
					var h = hashes[ 0 ];
					var hc = hashes[ 1 ];
					var outs = {};
					roster.local.outs.forEach( function ( ref ) {
						outs[ ref ] = true;
					} );
					var found = [];
					var sharedWith = '';
					roster.open.forEach( function ( o ) {
						// A code a parent shared with someone by name.
						var share = ( o.s || [] ).filter( function ( s ) {
							return s.h === h;
						} )[ 0 ];
						if ( share ) {
							sharedWith = share.n;
						}
						if ( ( share || ( o.p && o.p === h ) || ( hc && o.c && o.c === hc ) ) && ! outs[ 'c' + o.id ] ) {
							found.push( { key: 'c' + o.id, checkin: o.id, name: o.name, household: o.household, may: o.v || [], ask: o.q || [] } );
						}
					} );
					roster.local.ins.forEach( function ( i ) {
						if ( ( ( i.pickup && i.pickup === typed ) || ( card && i.card && i.card === card ) ) && ! outs[ i.ref ] ) {
							found.push( { key: i.ref, in_ref: i.ref, name: i.name, household: i.household, by: i.by } );
						}
					} );
					out.textContent = '';
					if ( ! typed || ! found.length ) {
						out.appendChild( el( 'p', 'chkm-alert', t.nomatch ) );
						return;
					}
					var home = roster.homes.filter( function ( x ) {
						return x.id === found[ 0 ].household;
					} )[ 0 ];
					if ( home && home.blocked && home.blocked.length ) {
						out.appendChild( el( 'p', 'chkm-alert', fmt( t.blocked, home.blocked.join( ', ' ) ) ) );
					}
					found.forEach( function ( f ) {
						out.appendChild( el( 'p', '', f.name ) );
					} );
					// The code works only for these names: a shared code for one person, the family's own for its verified people.
					var names = sharedWith ? [ sharedWith ] : ( found[ 0 ].may || ( home && home.may ) || [] );
					if ( ! names.length && found[ 0 ].by ) {
						names = [ found[ 0 ].by ];
					}
					// On the pickup list, but it takes a coordinator to let them.
					var ask = sharedWith ? [] : ( found[ 0 ].ask || ( home && home.ask ) || [] );
					var pick = el( 'select', 'chkm-pickup-pick' );
					pick.name = 'signature_pick';
					var option = function ( parent, value, label ) {
						var o = el( 'option', '', label );
						o.value = value;
						parent.appendChild( o );
					};
					if ( names.length !== 1 ) {
						option( pick, '', t.choose );
					}
					names.forEach( function ( n ) {
						option( pick, n, n );
					} );
					if ( ask.length ) {
						var group = el( 'optgroup' );
						group.label = t.ask;
						ask.forEach( function ( n ) {
							option( group, n, n );
						} );
						pick.appendChild( group );
					}
					// Nobody on record (checked in offline without a name): ask for one.
					var who = field( t.signature, 'signature' );
					who.input.className = '';
					if ( names.length || ask.length ) {
						var pickWrap = el( 'label' );
						pickWrap.appendChild( el( 'span', '', t.signature ) );
						pickWrap.appendChild( pick );
						out.appendChild( pickWrap );
					} else {
						out.appendChild( who.wrap );
					}
					var note = el( 'p', 'chkm-alert', t.asknote );
					note.hidden = true;
					out.appendChild( note );
					pick.addEventListener( 'change', function () {
						note.hidden = ask.indexOf( pick.value ) === -1;
					} );
					var save = el( 'button', 'chkm-button', t.checkout );
					out.appendChild( save );
					save.addEventListener( 'click', function () {
						var from = names.length || ask.length ? pick : who.input;
						var name = from.value.trim();
						if ( ! name ) {
							from.focus();
							return;
						}
						var now = Date.now();
						Promise.all( found.map( function ( f ) {
							var item = {
								ref: newRef(),
								type: 'out',
								checkin: f.checkin || 0,
								in_ref: f.in_ref || '',
								code: typed,
								name: f.name,
								signature: name,
								at: now,
								expires: roster.expires
							};
							roster.local.outs.push( f.key );
							return queueItem( roster.event.id, item );
						} ) ).then( function () {
							return saveRoster( roster );
						} ).then( function () {
							state.queued += found.length;
							render( el( 'p', 'chkm-ok', fmt( t.out, found.map( function ( f ) {
								return f.name;
							} ).join( ', ' ) ) ) );
						} );
					} );
				} );
			} );
		}

		Promise.all( [ loadRosters(), all( 'queue' ) ] ).then( function ( res ) {
			var now = Date.now();
			// Only today's session: a list whose day is over is deleted, even offline.
			state.rosters = res[ 0 ].filter( function ( r ) {
				var keep = r.expires > now && r.event.ends > now;
				if ( ! keep ) {
					remove( 'rosters', r.event.id );
				}
				return keep;
			} );
			state.roster = state.rosters[ 0 ] || null;
			state.queued = res[ 1 ].length;
			render();
		} ).catch( function () {
			root.textContent = '';
			root.appendChild( el( 'p', 'chkm-alert', t.unsupported ) );
		} );

		window.addEventListener( 'online', function () {
			var back = el( 'p', 'chkm-ok', t.online + ' ' );
			var link = el( 'a', '', t.open );
			link.href = window.location.pathname;
			back.appendChild( link );
			root.insertBefore( back, root.firstChild );
		} );
	}

	if ( cfg.offlinePage ) {
		if ( root ) {
			offlinePage();
		}
		return;
	}
	if ( cfg.endpoint ) {
		online();
		window.addEventListener( 'online', online );
	}
} )();
