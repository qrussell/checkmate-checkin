/* CheckMate sign-up form: add rows for more people, confirm cancelling. */
( function () {
	'use strict';

	document.querySelectorAll( '.chkm-form' ).forEach( function ( form ) {
		var rows = form.querySelector( '.chkm-people-rows' );
		var add = form.querySelector( '.chkm-add-person' );
		if ( ! rows || ! add ) {
			return;
		}
		var max = 12;
		add.addEventListener( 'click', function () {
			var count = rows.querySelectorAll( '.chkm-person' ).length;
			if ( count >= max ) {
				return;
			}
			var next = parseInt( rows.getAttribute( 'data-next' ), 10 ) || count;
			var row = rows.querySelector( '.chkm-person' ).cloneNode( true );
			row.querySelectorAll( 'input, select' ).forEach( function ( input ) {
				if ( input.tagName === 'SELECT' ) {
					input.selectedIndex = 0;
				} else {
					input.value = '';
				}
				input.name = input.name.replace( /people\[\d+\]/, 'people[' + next + ']' );
			} );
			rows.setAttribute( 'data-next', String( next + 1 ) );
			rows.appendChild( row );
			row.querySelector( 'input' ).focus();
			if ( count + 1 >= max ) {
				add.hidden = true;
			}
		} );
	} );

	document.querySelectorAll( 'form.chkm-cancel' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( form.getAttribute( 'data-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );
}() );
