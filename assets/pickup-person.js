/**
 * "Who's here" check-out: the name box for "Someone else" (or a guest's "Other parent") shows only when
 * that is chosen in the "Picked up by" list. Without this script the box
 * stays visible, and a typed name wins over the list.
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
	ready( function () {
		document.querySelectorAll( '[data-chkm-pickup-person]' ).forEach( function ( box ) {
			var select = box.querySelector( 'select' );
			var other = box.querySelector( '.chkm-pickup-other' );
			var input = other ? other.querySelector( 'input[type="text"]' ) : null;
			var tick = other ? other.querySelector( 'input[type="checkbox"]' ) : null;
			if ( ! select || ! input ) {
				return;
			}
			var sync = function ( focus ) {
				var on = 'other' === select.value;
				other.hidden = ! on;
				input.disabled = ! on;
				input.required = on;
				if ( tick ) {
					// A guest's other parent: the coordinator's photo ID check.
					tick.disabled = ! on;
					tick.required = on;
				}
				if ( on && focus ) {
					input.focus();
				}
			};
			select.addEventListener( 'change', function () {
				sync( true );
			} );
			sync( false );
		} );
	} );
}() );
