/**
 * "Who's here": type part of a name to show only the matching people.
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
	document.querySelectorAll( '[data-chkm-roster-find]' ).forEach( function ( input ) {
		var list = input.closest( 'label' ).nextElementSibling;
		while ( list && ! list.classList.contains( 'chkm-roster' ) ) {
			list = list.nextElementSibling;
		}
		if ( ! list ) {
			return;
		}
		input.addEventListener( 'input', function () {
			var q = input.value.trim().toLowerCase();
			list.querySelectorAll( '.chkm-roster-item' ).forEach( function ( item ) {
				// A family card on Check out carries every name in data-chkm-find.
				var head = item.querySelector( '.chkm-roster-head strong' );
				var name = item.getAttribute( 'data-chkm-find' ) || ( head ? head.textContent.toLowerCase() : '' );
				item.hidden = '' !== q && -1 === name.indexOf( q );
			} );
		} );
	} );
	} );
}() );
