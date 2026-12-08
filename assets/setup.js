/* Setup wizard (admin/setup.php): copy a link, show a QR code full screen, print one QR code. */
( function () {
	'use strict';
	document.querySelectorAll( '[data-chkm-copy]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var text = button.getAttribute( 'data-chkm-copy' );
			var label = button.textContent;
			var done = function () {
				button.textContent = button.getAttribute( 'data-done' ) || label;
				window.setTimeout( function () {
					button.textContent = label;
				}, 2000 );
			};
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( text ).then( done, function () {} );
			} else {
				var input = button.closest( '.chkm-setup-qr' ).querySelector( 'input' );
				input.select();
				document.execCommand( 'copy' );
				done();
			}
		} );
	} );

	function close() {
		if ( document.fullscreenElement && document.exitFullscreen ) {
			document.exitFullscreen().catch( function () {} );
		}
		document.querySelectorAll( '.chkm-setup-qr-full' ).forEach( function ( card ) {
			card.classList.remove( 'chkm-setup-qr-full' );
		} );
		document.documentElement.classList.remove( 'chkm-setup-showing' );
	}
	document.querySelectorAll( '[data-chkm-show]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var card = button.closest( '.chkm-setup-qr' );
			card.classList.add( 'chkm-setup-qr-full' );
			document.documentElement.classList.add( 'chkm-setup-showing' );
			if ( card.requestFullscreen ) {
				card.requestFullscreen().catch( function () {} );
			}
		} );
	} );
	document.addEventListener( 'click', function ( e ) {
		var card = e.target.closest ? e.target.closest( '.chkm-setup-qr-full' ) : null;
		if ( card && ! e.target.closest( 'button' ) ) {
			close();
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key ) {
			close();
		}
	} );
	document.addEventListener( 'fullscreenchange', function () {
		if ( ! document.fullscreenElement ) {
			close();
		}
	} );

	document.querySelectorAll( '[data-chkm-print]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var card = button.closest( '.chkm-setup-qr' );
			card.classList.add( 'chkm-setup-qr-print' );
			document.documentElement.classList.add( 'chkm-setup-printing' );
			window.print();
			window.setTimeout( function () {
				card.classList.remove( 'chkm-setup-qr-print' );
				document.documentElement.classList.remove( 'chkm-setup-printing' );
			}, 500 );
		} );
	} );
}() );
