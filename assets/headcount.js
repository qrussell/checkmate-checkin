/**
 * Headcount: the - and + buttons around the number, big enough to tap
 * while counting a room.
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
		document.querySelectorAll( '[data-chkm-counter]' ).forEach( function ( box ) {
			var input = box.querySelector( 'input' );
			if ( ! input ) {
				return;
			}
			box.querySelectorAll( '[data-step]' ).forEach( function ( button ) {
				button.addEventListener( 'click', function () {
					var max = parseInt( input.max, 10 ) || 100000;
					var n = ( parseInt( input.value, 10 ) || 0 ) + parseInt( button.getAttribute( 'data-step' ), 10 );
					input.value = String( Math.max( 0, Math.min( max, n ) ) );
				} );
			} );
		} );
	} );
}() );
