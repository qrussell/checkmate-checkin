/* Share a pickup code: the phone's share sheet, or copy it where there is none.
   On the form that names who picks up, a saved person's email is filled in. */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest && e.target.closest( '[data-chkm-share]' );
		if ( ! btn ) {
			return;
		}
		var text = btn.getAttribute( 'data-chkm-share' );
		var say = function ( message ) {
			var note = btn.parentNode.querySelector( '.chkm-share-note' );
			if ( ! note ) {
				note = document.createElement( 'p' );
				note.className = 'chkm-share-note';
				note.setAttribute( 'role', 'status' );
				btn.insertAdjacentElement( 'afterend', note );
			}
			note.textContent = message;
		};
		// No share sheet and no clipboard: show the text, to copy by hand.
		var show = function () {
			say( text );
		};
		if ( navigator.share ) {
			navigator.share( { text: text } ).catch( function () {} );
		} else if ( navigator.clipboard ) {
			navigator.clipboard.writeText( text ).then( function () {
				say( btn.getAttribute( 'data-chkm-copied' ) );
			}, show );
		} else {
			show();
		}
	} );
	document.addEventListener( 'change', function ( e ) {
		var form = e.target.matches && e.target.matches( 'select[name="name_pick"]' ) ? e.target.form : null;
		if ( ! form ) {
			return;
		}
		var option = e.target.options[ e.target.selectedIndex ];
		form.elements.email.value = ( option && option.getAttribute( 'data-email' ) ) || '';
		// The parent sees the email now, so an empty one means: don't email.
		var shown = form.elements.email_shown;
		if ( ! shown ) {
			shown = document.createElement( 'input' );
			shown.type = 'hidden';
			shown.name = 'email_shown';
			form.appendChild( shown );
		}
		shown.value = '1';
	} );
}() );
