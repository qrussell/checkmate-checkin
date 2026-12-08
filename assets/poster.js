/* CheckMate: the QR poster page. Fits the texts with real font widths, lets
 * people change the words, and prints or saves the poster as PDF, PNG or SVG.
 * Everything happens in the browser: nothing is sent anywhere. */
( function () {
	'use strict';

	var cfg = window.CHKM_POSTER;
	var svg = document.querySelector( 'svg.chkm-poster-svg' );
	if ( ! cfg || ! svg ) {
		return;
	}
	var NS = 'http://www.w3.org/2000/svg';
	var status = document.querySelector( '.chkm-poster-status' );
	var measure = document.createElement( 'canvas' ).getContext( '2d' );

	function say( text ) {
		if ( status ) {
			status.textContent = text || '';
		}
	}

	function fontOf( el, size ) {
		var cs = window.getComputedStyle( el );
		return cs.fontStyle + ' ' + cs.fontWeight + ' ' + size + 'px ' + cs.fontFamily;
	}

	function wrap( text, el, size, width ) {
		measure.font = fontOf( el, size );
		var spacing = parseFloat( el.getAttribute( 'letter-spacing' ) || '0' ) || 0;
		var w = function ( s ) {
			return measure.measureText( s ).width + spacing * s.length;
		};
		var words = text.trim().split( /\s+/ );
		var lines = [];
		var line = '';
		var wide = false;
		words.forEach( function ( word ) {
			var tryLine = line ? line + ' ' + word : word;
			if ( line && w( tryLine ) > width ) {
				lines.push( line );
				line = word;
			} else {
				line = tryLine;
			}
		} );
		if ( line ) {
			lines.push( line );
		}
		lines.forEach( function ( l ) {
			if ( w( l ) > width ) {
				wide = true;
			}
		} );
		return { lines: lines, wide: wide };
	}

	/** Lay out a text block again: largest size that fits, centered on data-cy. */
	function fit( el, text ) {
		var sizes = ( el.getAttribute( 'data-sizes' ) || '' ).split( ',' ).map( Number ).filter( Boolean );
		if ( ! sizes.length ) {
			el.textContent = text;
			return;
		}
		var width = Number( el.getAttribute( 'data-width' ) );
		var max = Number( el.getAttribute( 'data-lines' ) ) || 1;
		var factor = Number( el.getAttribute( 'data-line' ) ) || 1.15;
		var multi = Number( el.getAttribute( 'data-multi' ) ) || 0;
		var cy = Number( el.getAttribute( 'data-cy' ) );
		var colors = el.getAttribute( 'data-words' ) ? el.getAttribute( 'data-words' ).split( ',' ) : null;
		var size = sizes[ sizes.length - 1 ];
		var lines = [];
		for ( var i = 0; i < sizes.length; i++ ) {
			var r = wrap( text, el, sizes[ i ], width );
			if ( r.lines.length <= max && ! r.wide && ( ! multi || 1 === r.lines.length || sizes[ i ] <= multi ) ) {
				size = sizes[ i ];
				lines = r.lines;
				break;
			}
		}
		if ( ! lines.length ) {
			lines = wrap( text, el, size, width ).lines.slice( 0, max );
		}
		var lh = size * factor;
		var x = el.getAttribute( 'x' );
		el.setAttribute( 'font-size', size );
		el.setAttribute( 'y', ( cy - ( lines.length - 1 ) * lh / 2 + size * 0.35 ).toFixed( 1 ) );
		while ( el.firstChild ) {
			el.removeChild( el.firstChild );
		}
		var n = 0;
		lines.forEach( function ( line, li ) {
			var t = document.createElementNS( NS, 'tspan' );
			t.setAttribute( 'x', x );
			if ( li ) {
				t.setAttribute( 'dy', lh.toFixed( 1 ) );
			}
			if ( colors ) {
				var parts = line.split( ' ' );
				parts.forEach( function ( word, j ) {
					var s = document.createElementNS( NS, 'tspan' );
					s.setAttribute( 'fill', colors[ n % colors.length ] );
					s.textContent = word + ( j < parts.length - 1 ? ' ' : '' );
					t.appendChild( s );
					n++;
				} );
			} else {
				t.textContent = line;
			}
			el.appendChild( t );
		} );
	}

	function valueOf( el ) {
		var text = ( el.getAttribute( 'data-text' ) || el.textContent ).replace( /\s+/g, ' ' ).trim();
		var prefix = el.getAttribute( 'data-prefix' );
		if ( prefix && 0 === text.indexOf( prefix.trim() ) ) {
			text = text.slice( prefix.trim().length ).trim();
		}
		return text;
	}

	function setText( el, value ) {
		var text = value;
		if ( el.getAttribute( 'data-upper' ) ) {
			text = text.toLocaleUpperCase();
		}
		if ( el.getAttribute( 'data-prefix' ) ) {
			text = el.getAttribute( 'data-prefix' ) + text;
		}
		el.setAttribute( 'data-text', text );
		fit( el, text );
	}

	var texts = Array.prototype.slice.call( svg.querySelectorAll( 'text[data-field]' ) );

	// Fit the texts with the fonts this browser really has.
	function refit() {
		texts.forEach( function ( el ) {
			if ( el.getAttribute( 'data-sizes' ) ) {
				setText( el, valueOf( el ) );
			}
		} );
	}
	texts.forEach( function ( el ) {
		el.setAttribute( 'data-original', valueOf( el ) );
	} );
	if ( document.fonts && document.fonts.ready ) {
		document.fonts.ready.then( refit );
	} else {
		refit();
	}

	// "Change the words": one box per text.
	var box = document.querySelector( '[data-chkm-poster-fields]' );
	if ( box ) {
		texts.forEach( function ( el ) {
			var field = el.getAttribute( 'data-field' );
			var m = /^step(\d)(b?)$/.exec( field );
			var label = m ? cfg.labels.step + ' ' + m[ 1 ] + ( m[ 2 ] ? ' (2)' : '' ) : ( cfg.labels[ field ] || field );
			var wrapEl = document.createElement( 'label' );
			var span = document.createElement( 'span' );
			span.textContent = label;
			var input = document.createElement( 'input' );
			input.type = 'text';
			input.value = el.getAttribute( 'data-original' );
			input.addEventListener( 'input', function () {
				setText( el, input.value );
			} );
			wrapEl.appendChild( span );
			wrapEl.appendChild( input );
			box.appendChild( wrapEl );
		} );
	}

	// Saving.
	function markup() {
		var copy = svg.cloneNode( true );
		copy.setAttribute( 'width', cfg.width / 100 + 'in' );
		copy.setAttribute( 'height', cfg.height / 100 + 'in' );
		copy.querySelectorAll( '[data-field]' ).forEach( function ( el ) {
			[ 'data-field', 'data-text', 'data-cy', 'data-width', 'data-sizes', 'data-lines', 'data-line', 'data-multi', 'data-words', 'data-upper', 'data-prefix', 'data-original' ].forEach( function ( a ) {
				el.removeAttribute( a );
			} );
		} );
		return '<?xml version="1.0" encoding="UTF-8"?>\n' + new XMLSerializer().serializeToString( copy );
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
		}, 1000 );
	}

	/** The poster drawn on a canvas at 300 dots per inch. */
	function raster( done ) {
		var img = new Image();
		var url = URL.createObjectURL( new Blob( [ markup() ], { type: 'image/svg+xml;charset=utf-8' } ) );
		img.onload = function () {
			try {
				var c = document.createElement( 'canvas' );
				c.width = Math.round( cfg.width * 3 );
				c.height = Math.round( cfg.height * 3 );
				var ctx = c.getContext( '2d' );
				ctx.fillStyle = '#fff';
				ctx.fillRect( 0, 0, c.width, c.height );
				ctx.drawImage( img, 0, 0, c.width, c.height );
				URL.revokeObjectURL( url );
				done( c );
			} catch ( e ) {
				say( cfg.i18n.failed );
			}
		};
		img.onerror = function () {
			URL.revokeObjectURL( url );
			say( cfg.i18n.failed );
		};
		img.src = url;
	}

	function bytesOf( dataUrl ) {
		var bin = atob( dataUrl.split( ',' )[ 1 ] );
		var out = new Uint8Array( bin.length );
		for ( var i = 0; i < bin.length; i++ ) {
			out[ i ] = bin.charCodeAt( i );
		}
		return out;
	}

	/** A one-page PDF holding one JPEG that fills the page. */
	function pdf( jpeg, pxW, pxH ) {
		var pw = ( cfg.width * 0.72 ).toFixed( 2 );
		var ph = ( cfg.height * 0.72 ).toFixed( 2 );
		var enc = new TextEncoder();
		var parts = [];
		var offsets = [];
		var length = 0;
		function add( part ) {
			var b = 'string' === typeof part ? enc.encode( part ) : part;
			parts.push( b );
			length += b.length;
		}
		function obj( n, body ) {
			offsets[ n ] = length;
			add( n + ' 0 obj\n' + body + '\nendobj\n' );
		}
		add( '%PDF-1.4\n%\xE2\xE3\xCF\xD3\n' );
		obj( 1, '<< /Type /Catalog /Pages 2 0 R >>' );
		obj( 2, '<< /Type /Pages /Kids [3 0 R] /Count 1 >>' );
		obj( 3, '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + pw + ' ' + ph + '] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>' );
		offsets[ 4 ] = length;
		add( '4 0 obj\n<< /Type /XObject /Subtype /Image /Width ' + pxW + ' /Height ' + pxH + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + jpeg.length + ' >>\nstream\n' );
		add( jpeg );
		add( '\nendstream\nendobj\n' );
		var draw = 'q ' + pw + ' 0 0 ' + ph + ' 0 0 cm /Im0 Do Q';
		obj( 5, '<< /Length ' + draw.length + ' >>\nstream\n' + draw + '\nendstream' );
		var xref = length;
		var table = 'xref\n0 6\n0000000000 65535 f \n';
		for ( var i = 1; i <= 5; i++ ) {
			table += ( '0000000000' + offsets[ i ] ).slice( -10 ) + ' 00000 n \n';
		}
		add( table + 'trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n' + xref + '\n%%EOF\n' );
		return new Blob( parts, { type: 'application/pdf' } );
	}

	var actions = {
		print: function () {
			window.print();
		},
		svg: function () {
			download( new Blob( [ markup() ], { type: 'image/svg+xml' } ), cfg.file + '.svg' );
		},
		png: function () {
			say( cfg.i18n.working );
			raster( function ( c ) {
				c.toBlob( function ( blob ) {
					say( '' );
					blob ? download( blob, cfg.file + '.png' ) : say( cfg.i18n.failed );
				}, 'image/png' );
			} );
		},
		pdf: function () {
			say( cfg.i18n.working );
			raster( function ( c ) {
				try {
					download( pdf( bytesOf( c.toDataURL( 'image/jpeg', 0.92 ) ), c.width, c.height ), cfg.file + '.pdf' );
					say( '' );
				} catch ( e ) {
					say( cfg.i18n.failed );
				}
			} );
		},
	};

	document.querySelectorAll( '[data-chkm-poster]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var fn = actions[ b.getAttribute( 'data-chkm-poster' ) ];
			if ( fn ) {
				fn();
			}
		} );
	} );
}() );
