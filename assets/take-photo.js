/**
 * "Who's here": Take photo sends the photo as soon as it is taken or chosen,
 * with the busy look of other buttons. Without this file the Save photo
 * button does it.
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
		document.querySelectorAll( 'form.chkm-take-photo' ).forEach( function ( form ) {
			var input = form.querySelector( 'input[type="file"][data-chkm-autosubmit]' );
			var save = form.querySelector( '.chkm-take-photo-save' );
			if ( ! input ) {
				return;
			}
			form.classList.add( 'chkm-take-photo-auto' );
			input.addEventListener( 'change', function () {
				if ( ! input.files || ! input.files.length ) {
					return;
				}
				if ( window.chkmBusy && save ) {
					window.chkmBusy.start( save );
				}
				form.submit();
			} );
		} );
	} );
}() );
