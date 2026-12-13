/*
 * Fill in the delivery badges of staff messages that were still going out
 * when the page loaded ([data-chkm-delivery="<message id>"],
 * includes/send-queue.php). Asks every 2 seconds for up to a minute.
 */
( function () {
	'use strict';
	var config = window.chkmDelivery || {};
	var tries = 0;
	var poll = function () {
		var waiting = document.querySelectorAll( '[data-chkm-delivery]' );
		if ( ! waiting.length || ! config.ajax || tries++ > 30 ) {
			return;
		}
		var ids = Array.prototype.map.call( waiting, function ( el ) {
			return el.getAttribute( 'data-chkm-delivery' );
		} );
		var url = config.ajax + '?action=chkm_delivery&nonce=' + encodeURIComponent( config.nonce ) + '&ids=' + encodeURIComponent( ids.join( ',' ) );
		window.fetch( url, { credentials: 'same-origin' } ).then( function ( r ) {
			return r.json();
		} ).then( function ( res ) {
			var done = ( res && res.success && res.data ) || {};
			waiting.forEach( function ( el ) {
				var html = done[ el.getAttribute( 'data-chkm-delivery' ) ];
				if ( html ) {
					var box = document.createElement( 'span' );
					box.innerHTML = html;
					el.replaceWith.apply( el, Array.prototype.slice.call( box.childNodes ) );
				}
			} );
		} ).catch( function () {} ).then( function () {
			window.setTimeout( poll, 2000 );
		} );
	};
	window.setTimeout( poll, 1500 );
}() );
