/**
 * "Download pickup code": saves a picture with the activity, the names, the
 * code and its QR code. Without this script the link downloads the QR code
 * alone, from the server.
 */
( function () {
	'use strict';
	document.querySelectorAll( '[data-chkm-pickup-download]' ).forEach( function ( link ) {
		link.addEventListener( 'click', function ( e ) {
			var canvas = document.createElement( 'canvas' );
			if ( ! canvas.getContext || ! canvas.toBlob ) {
				return;
			}
			e.preventDefault();
			var img = new Image();
			img.onerror = function () {
				window.location.href = link.href;
			};
			img.onload = function () {
				var w = 720;
				var h = 920;
				var ctx = canvas.getContext( '2d' );
				canvas.width = w;
				canvas.height = h;
				ctx.fillStyle = '#ffffff';
				ctx.fillRect( 0, 0, w, h );
				ctx.textAlign = 'center';
				ctx.fillStyle = '#1d2333';
				var font = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif';
				var line = function ( text, size, weight, y ) {
					ctx.font = weight + ' ' + size + 'px ' + font;
					var words = String( text || '' ).split( ' ' );
					var row = '';
					words.forEach( function ( word ) {
						var next = row ? row + ' ' + word : word;
						if ( ctx.measureText( next ).width > w - 80 && row ) {
							ctx.fillText( row, w / 2, y );
							y += size * 1.3;
							row = word;
						} else {
							row = next;
						}
					} );
					ctx.fillText( row, w / 2, y );
					return y + size * 1.3;
				};
				var y = line( link.dataset.title, 34, '700', 70 );
				y = line( link.dataset.names, 26, '400', y + 6 );
				ctx.fillStyle = '#ffd25a';
				ctx.fillRect( 60, y + 10, w - 120, 150 );
				ctx.fillStyle = '#1d2333';
				line( link.dataset.label, 24, '600', y + 52 );
				line( link.dataset.code, 64, '800', y + 130 );
				var size = Math.min( 520, h - ( y + 190 ) - 20 );
				ctx.imageSmoothingEnabled = false;
				ctx.drawImage( img, ( w - size ) / 2, y + 190, size, size );
				canvas.toBlob( function ( blob ) {
					var a = document.createElement( 'a' );
					a.href = URL.createObjectURL( blob );
					a.download = link.getAttribute( 'download' ) || 'pickup-code.png';
					document.body.appendChild( a );
					a.click();
					setTimeout( function () {
						URL.revokeObjectURL( a.href );
						a.remove();
					}, 1000 );
				}, 'image/png' );
			};
			img.src = link.href;
		} );
	} );
}() );
