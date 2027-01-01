/**
 * Roll call: tapping a person ticks them here (or takes the tick back)
 * without reloading, and every few seconds the screen picks up the ticks
 * made on other phones. Without this script each tap is a normal form post.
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

	function fmt( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return text.replace( /%(\d)\$[sd]|%[sd]/g, function ( m, n ) {
			return String( n ? args[ parseInt( n, 10 ) - 1 ] : args[ i++ ] );
		} );
	}

	ready( function () {
		var box = document.querySelector( '[data-chkm-rollcall]' );
		if ( ! box || ! window.fetch || ! window.FormData ) {
			return;
		}
		var t = JSON.parse( box.getAttribute( 'data-t' ) || '{}' );
		var total = box.querySelector( '.chkm-rollcall-total' );
		var busy = 0;

		function send( fields ) {
			var data = new FormData();
			data.append( 'action', 'chkm_rollcall' );
			data.append( 'event_id', box.getAttribute( 'data-event' ) );
			data.append( 'ajax', '1' );
			if ( box.getAttribute( 'data-nonce' ) ) {
				data.append( '_wpnonce', box.getAttribute( 'data-nonce' ) );
			}
			if ( box.getAttribute( 'data-app' ) ) {
				data.append( 'chkm_app', '1' );
			}
			Object.keys( fields ).forEach( function ( k ) {
				data.append( k, fields[ k ] );
			} );
			return fetch( box.getAttribute( 'data-url' ), { method: 'POST', body: data, credentials: 'same-origin' } ).then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( String( r.status ) );
				}
				return r.json();
			} );
		}

		function show( state ) {
			if ( state.ended ) {
				total.className = 'chkm-rollcall-total chkm-note';
				total.textContent = t.ended;
				window.clearInterval( timer );
				return;
			}
			total.className = 'chkm-rollcall-total ' + ( state.missing ? 'chkm-alert' : 'chkm-ok' );
			total.textContent = fmt( t.total, state.accounted, state.expected, state.missing );
			( state.people || [] ).forEach( function ( p ) {
				var li = box.querySelector( '.chkm-rollcall-person[data-id="' + p.id + '"]' );
				if ( ! li ) {
					return;
				}
				var here = !! ( p.by || p.out );
				li.classList.toggle( 'is-here', here );
				var button = li.querySelector( 'button' );
				button.setAttribute( 'aria-pressed', here ? 'true' : 'false' );
				li.querySelector( '.chkm-rollcall-box' ).textContent = here ? '\u2713' : '';
				li.querySelector( 'input[name="here"]' ).value = p.by ? '0' : '1';
				if ( ! p.out ) {
					li.querySelector( '.chkm-rollcall-by' ).textContent = p.by ? fmt( t.here, p.by ) : '';
				}
			} );
		}

		box.querySelectorAll( '.chkm-rollcall-person form' ).forEach( function ( form ) {
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				var li = form.closest( '.chkm-rollcall-person' );
				var here = form.querySelector( 'input[name="here"]' ).value;
				// Show the tick at once; the answer confirms it.
				li.classList.toggle( 'is-here', '1' === here );
				li.querySelector( '.chkm-rollcall-box' ).textContent = '1' === here ? '\u2713' : '';
				busy++;
				send( { op: 'mark', checkin: li.getAttribute( 'data-id' ), here: here } ).then( show ).catch( function () {
					li.classList.toggle( 'is-here', '1' !== here );
					li.querySelector( '.chkm-rollcall-box' ).textContent = '1' !== here ? '\u2713' : '';
					li.querySelector( '.chkm-rollcall-by' ).textContent = t.failed;
				} ).then( function () {
					busy--;
				} );
			} );
		} );

		var timer = window.setInterval( function () {
			if ( busy || document.hidden ) {
				return;
			}
			send( { op: 'status' } ).then( show ).catch( function () {} );
		}, 5000 );
	} );
}() );
