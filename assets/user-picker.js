/**
 * Suggest existing accounts under a "Name, username or email" box
 * (includes/user-picker.php). Picking one fills the box and a hidden field
 * with the account's id; typing again clears that choice, so a typed
 * username or email still works as before.
 */
( function () {
	'use strict';
	var ready = function ( fn ) {
		if ( 'loading' === document.readyState ) {
			document.addEventListener( 'DOMContentLoaded', fn );
		} else {
			fn();
		}
	};
	var setup = function ( box ) {
		var input = box.querySelector( 'input[type="text"]' );
		var hidden = box.querySelector( 'input[type="hidden"]' );
		var list = box.querySelector( '[role="listbox"]' );
		var status = box.querySelector( '.chkm-user-picker-status' );
		if ( ! input || ! hidden || ! list ) {
			return;
		}
		var text = {};
		try {
			text = JSON.parse( box.getAttribute( 'data-text' ) || '{}' );
		} catch ( e ) {}
		var min = parseInt( box.getAttribute( 'data-min' ), 10 ) || 2;
		var rows = [];
		var active = -1;
		var timer = null;
		var asked = 0;
		var cache = {};

		var say = function ( msg ) {
			if ( status ) {
				status.textContent = msg;
			}
		};
		var close = function () {
			list.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
			input.removeAttribute( 'aria-activedescendant' );
			active = -1;
		};
		var mark = function ( i ) {
			var items = list.querySelectorAll( 'li[role="option"]' );
			active = i;
			items.forEach( function ( li, n ) {
				li.setAttribute( 'aria-selected', n === i ? 'true' : 'false' );
			} );
			if ( items[ i ] ) {
				input.setAttribute( 'aria-activedescendant', items[ i ].id );
				items[ i ].scrollIntoView( { block: 'nearest' } );
			} else {
				input.removeAttribute( 'aria-activedescendant' );
			}
		};
		var pick = function ( i ) {
			var row = rows[ i ];
			if ( ! row ) {
				return;
			}
			input.value = row.full && row.detail ? row.name + ' (' + row.detail + ')' : row.name;
			hidden.value = String( row.id );
			input.setCustomValidity( '' );
			close();
			say( ( text.picked || '' ) + ' ' + row.name );
		};
		var message = function ( msg ) {
			list.innerHTML = '';
			var li = document.createElement( 'li' );
			li.className = 'chkm-up-empty';
			li.setAttribute( 'role', 'presentation' );
			li.textContent = msg;
			list.appendChild( li );
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
			say( msg );
		};
		var show = function ( found ) {
			rows = found || [];
			active = -1;
			if ( ! rows.length ) {
				message( text.none || '' );
				return;
			}
			list.innerHTML = '';
			rows.forEach( function ( row, i ) {
				var li = document.createElement( 'li' );
				li.id = list.id + '-' + i;
				li.setAttribute( 'role', 'option' );
				li.setAttribute( 'aria-selected', 'false' );
				var name = document.createElement( 'span' );
				name.className = 'chkm-up-name';
				name.textContent = row.name;
				li.appendChild( name );
				if ( row.detail ) {
					var detail = document.createElement( 'span' );
					detail.className = 'chkm-up-detail';
					detail.textContent = row.detail;
					li.appendChild( detail );
				}
				if ( row.note ) {
					var note = document.createElement( 'span' );
					note.className = 'chkm-up-note';
					note.textContent = row.note;
					li.appendChild( note );
				}
				// Mousedown, not click, so the box keeps focus and blur does not close the list first.
				li.addEventListener( 'mousedown', function ( e ) {
					e.preventDefault();
					pick( i );
				} );
				list.appendChild( li );
			} );
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
			say( ( text.count || '%d' ).replace( '%d', rows.length ) );
		};
		var search = function () {
			var q = input.value.trim();
			if ( q.length < min ) {
				close();
				return;
			}
			if ( cache[ q ] ) {
				show( cache[ q ] );
				return;
			}
			var mine = ++asked;
			var url = box.getAttribute( 'data-url' ) + '?action=chkm_user_search' +
				'&nonce=' + encodeURIComponent( box.getAttribute( 'data-nonce' ) || '' ) +
				'&scope=' + encodeURIComponent( box.getAttribute( 'data-scope' ) || '' ) +
				'&ws=' + encodeURIComponent( box.getAttribute( 'data-ws' ) || '0' ) +
				'&q=' + encodeURIComponent( q );
			fetch( url, { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( json ) {
					if ( mine !== asked ) {
						return;
					}
					if ( ! json || ! json.success ) {
						message( text.failed || '' );
						return;
					}
					cache[ q ] = json.data;
					show( json.data );
				} )
				.catch( function () {
					if ( mine === asked ) {
						message( text.failed || '' );
					}
				} );
		};

		input.addEventListener( 'input', function () {
			hidden.value = '';
			clearTimeout( timer );
			timer = setTimeout( search, 200 );
		} );
		input.addEventListener( 'focus', function () {
			if ( ! hidden.value && input.value.trim().length >= min ) {
				search();
			}
		} );
		input.addEventListener( 'blur', function () {
			setTimeout( close, 120 );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			var open = ! list.hidden && rows.length;
			if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				if ( list.hidden ) {
					search();
					return;
				}
				if ( open ) {
					e.preventDefault();
					var next = active + ( 'ArrowDown' === e.key ? 1 : -1 );
					if ( next < 0 ) {
						next = rows.length - 1;
					} else if ( next >= rows.length ) {
						next = 0;
					}
					mark( next );
				}
			} else if ( 'Enter' === e.key && open && active >= 0 ) {
				e.preventDefault();
				pick( active );
			} else if ( 'Escape' === e.key && ! list.hidden ) {
				e.preventDefault();
				close();
			}
		} );
	};
	ready( function () {
		document.querySelectorAll( '[data-chkm-user-picker]' ).forEach( setup );
	} );
}() );
