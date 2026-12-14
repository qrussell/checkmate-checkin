/* CheckMate: draw the QR code for a secret check-in URL (site-wide or one event), copy, download, print. */
( function () {
	'use strict';

	var cfg = window.CHKM_ADMIN;
	var box = document.getElementById( 'chkm-qr' );
	if ( ! cfg || ! box || typeof window.qrcode !== 'function' ) {
		return;
	}

	// Error correction "M" survives smudges on a printed sign and keeps the code small.
	var qr = window.qrcode( 0, 'M' );
	qr.addData( cfg.url );
	qr.make();
	var count = qr.getModuleCount();
	var margin = 4; // Quiet zone, in modules, that scanners need.

	/** The QR code as a standalone SVG document (black on white). */
	function svgMarkup() {
		var size = count + margin * 2;
		var path = '';
		for ( var r = 0; r < count; r++ ) {
			for ( var c = 0; c < count; c++ ) {
				if ( qr.isDark( r, c ) ) {
					path += 'M' + ( c + margin ) + ',' + ( r + margin ) + 'h1v1h-1z';
				}
			}
		}
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + size + ' ' + size + '" shape-rendering="crispEdges">' +
			'<rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="' + path + '"/></svg>';
	}

	/** The QR code drawn on a canvas about px pixels wide. */
	function canvas( px ) {
		var size = count + margin * 2;
		var cell = Math.max( 1, Math.floor( px / size ) );
		var el = document.createElement( 'canvas' );
		el.width = el.height = cell * size;
		var ctx = el.getContext( '2d' );
		ctx.fillStyle = '#fff';
		ctx.fillRect( 0, 0, el.width, el.height );
		ctx.fillStyle = '#000';
		for ( var r = 0; r < count; r++ ) {
			for ( var c = 0; c < count; c++ ) {
				if ( qr.isDark( r, c ) ) {
					ctx.fillRect( ( c + margin ) * cell, ( r + margin ) * cell, cell, cell );
				}
			}
		}
		return el;
	}

	function download( blob, name ) {
		var a = document.createElement( 'a' );
		a.href = URL.createObjectURL( blob );
		a.download = name;
		document.body.appendChild( a );
		a.click();
		setTimeout( function () {
			URL.revokeObjectURL( a.href );
			a.remove();
		}, 0 );
	}

	function on( id, fn ) {
		var el = document.getElementById( id );
		if ( el ) {
			el.addEventListener( 'click', fn );
		}
	}

	box.innerHTML = svgMarkup();

	on( 'chkm-copy', function ( e ) {
		var input = document.getElementById( 'chkm-url' );
		var done = function () {
			e.target.textContent = cfg.i18n.copied;
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( cfg.url ).then( done );
		} else {
			input.select();
			document.execCommand( 'copy' );
			done();
		}
	} );

	on( 'chkm-download-png', function () {
		canvas( 1200 ).toBlob( function ( blob ) {
			download( blob, cfg.filename + '.png' );
		}, 'image/png' );
	} );

	on( 'chkm-download-svg', function () {
		download( new Blob( [ svgMarkup() ], { type: 'image/svg+xml' } ), cfg.filename + '.svg' );
	} );

	on( 'chkm-print', function () {
		var w = window.open( '', '_blank' );
		if ( ! w ) {
			return;
		}
		var esc = function ( s ) {
			var d = document.createElement( 'div' );
			d.textContent = s;
			return d.innerHTML;
		};
		w.document.write(
			'<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + esc( cfg.title ) + '</title>' +
			'<meta name="referrer" content="no-referrer">' +
			'<style>body{font-family:system-ui,sans-serif;text-align:center;margin:40px}' +
			'h1{font-size:40px;margin:0 0 8px}p{font-size:24px;margin:0 0 24px}' +
			'svg{width:70vmin;height:70vmin}</style></head><body>' +
			'<h1>' + esc( cfg.title ) + '</h1><p>' + esc( cfg.i18n.scan ) + '</p>' + svgMarkup() +
			'</body></html>'
		);
		w.document.close();
		w.focus();
		w.print();
	} );

	var form = document.getElementById( 'chkm-regenerate-form' );
	if ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( cfg.i18n.confirm ) ) {
				e.preventDefault();
			}
		} );
	}
}() );

/* Copy buttons next to read-only fields: <button class="chkm-copy-field" data-target="field-id">. */
( function () {
	'use strict';

	var copied = window.CHKM_ADMIN && window.CHKM_ADMIN.i18n ? window.CHKM_ADMIN.i18n.copied : 'Copied';
	document.addEventListener( 'click', function ( e ) {
		var button = e.target.closest ? e.target.closest( '.chkm-copy-field' ) : null;
		var input = button ? document.getElementById( button.getAttribute( 'data-target' ) ) : null;
		if ( ! input ) {
			return;
		}
		var done = function () {
			button.textContent = copied;
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( input.value ).then( done );
		} else {
			input.select();
			document.execCommand( 'copy' );
			done();
		}
	} );
}() );

/*
 * "Use the sample text" boxes: <input type="checkbox" data-target="textarea-id" data-sample="...">.
 * Ticking fills the text area with the sample to edit; unticking puts back what
 * was there if the sample was not changed. Editing the sample away unticks it.
 */
( function () {
	'use strict';

	var norm = function ( s ) {
		return String( s ).replace( /[ \t]*(\r\n|\r|\n)[ \t]*/g, '\n' ).trim();
	};
	var boxes = document.querySelectorAll( '.chkm-use-sample input[data-target]' );
	Array.prototype.forEach.call( boxes, function ( box ) {
		var area = document.getElementById( box.getAttribute( 'data-target' ) );
		if ( ! area ) {
			return;
		}
		var sample = box.getAttribute( 'data-sample' ) || '';
		var before = '';
		box.addEventListener( 'change', function () {
			if ( box.checked ) {
				before = norm( area.value ) === norm( sample ) ? '' : area.value;
				area.value = sample;
				area.focus();
			} else if ( norm( area.value ) === norm( sample ) ) {
				area.value = before;
			}
		} );
		area.addEventListener( 'input', function () {
			box.checked = '' !== norm( area.value ) && norm( area.value ) === norm( sample );
		} );
	} );
}() );
