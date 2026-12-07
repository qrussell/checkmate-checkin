/* CheckMate: draw sign-in and sign-up QR codes ([checkmate_qr] and the settings page). */
( function () {
	'use strict';

	if ( typeof window.qrcode !== 'function' ) {
		return;
	}
	document.querySelectorAll( '.chkm-qr[data-url]' ).forEach( function ( box ) {
		var qr = window.qrcode( 0, 'M' );
		qr.addData( box.getAttribute( 'data-url' ) );
		qr.make();
		var size = parseInt( box.getAttribute( 'data-size' ), 10 ) || 200;
		box.innerHTML = qr.createSvgTag( { cellSize: 8, margin: 16, scalable: true } );
		var svg = box.querySelector( 'svg' );
		if ( svg ) {
			svg.setAttribute( 'width', size );
			svg.setAttribute( 'height', size );
			svg.setAttribute( 'aria-hidden', 'true' );
		}
	} );
}() );
