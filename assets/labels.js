/**
 * CheckMate name labels (see includes/labels.php and chkm_render_labels()).
 *
 * Draws each label on a canvas at 300 dpi, so the preview on screen is what
 * prints, and prints them one of two ways, chosen on this device and kept in
 * its browser (localStorage "chkmLabelPrinter"):
 * - "browser": the print dialog, with one label per page at the label's size
 *   (Chrome started with --kiosk-printing skips the dialog);
 * - "qz": QZ Tray on this computer, silently, to the printer chosen here. The
 *   site signs QZ Tray's requests (admin-ajax chkm_qz_cert / chkm_qz_sign).
 * On a check-in result page it only opens the labels when this device prints
 * right after each check-in.
 */
( function () {
	'use strict';

	var cfg = window.chkmLabels;
	if ( ! cfg ) {
		return;
	}
	var t = cfg.i18n;
	var KEY = 'chkmLabelPrinter';
	var DPI = 300;
	var FONT = 'Arial, Helvetica, sans-serif';
	var MONO = '"Courier New", Courier, monospace';

	function settings() {
		var s = {};
		try {
			s = JSON.parse( window.localStorage.getItem( KEY ) || '{}' ) || {};
		} catch ( e ) {
			s = {};
		}
		return {
			size: sizeOf( s.size ) ? s.size : cfg.sizes[ 0 ].key,
			method: 'qz' === s.method ? 'qz' : 'browser',
			printer: 'string' === typeof s.printer ? s.printer : '',
			auto: !! s.auto
		};
	}

	function save( s ) {
		try {
			window.localStorage.setItem( KEY, JSON.stringify( s ) );
		} catch ( e ) {}
	}

	function sizeOf( key ) {
		for ( var i = 0; i < cfg.sizes.length; i++ ) {
			if ( cfg.sizes[ i ].key === key ) {
				return cfg.sizes[ i ];
			}
		}
		return null;
	}

	// -----------------------------------------------------------------------
	// A check-in result page: open the labels straight away when asked to.
	// -----------------------------------------------------------------------

	var link = document.querySelector( '[data-chkm-labels-link]' );
	if ( link && ! document.querySelector( '[data-chkm-labels]' ) ) {
		var once = 'chkmLabelsAuto:' + link.href;
		var done = false;
		try {
			done = !! window.sessionStorage.getItem( once );
		} catch ( e ) {}
		if ( settings().auto && ! done ) {
			try {
				window.sessionStorage.setItem( once, '1' );
			} catch ( e ) {}
			var url = new URL( link.href, window.location.href );
			url.searchParams.set( 'chkm_autoprint', '1' );
			window.location.replace( url.toString() );
		}
		return;
	}

	var screen = document.querySelector( '[data-chkm-labels]' );
	if ( ! screen ) {
		return;
	}
	var items = [];
	try {
		items = JSON.parse( screen.getAttribute( 'data-chkm-labels' ) ) || [];
	} catch ( e ) {
		items = [];
	}
	var preview = screen.querySelector( '.chkm-labels-preview' );
	var note = screen.querySelector( '.chkm-labels-size-note' );
	var statusEl = screen.querySelector( '.chkm-labels-status' );
	var form = screen.querySelector( '[data-chkm-label-setup]' );
	var printButton = screen.querySelector( '[data-chkm-labels-print]' );
	var canvases = [];

	window.chkmLabelsReady = true;
	document.documentElement.classList.add( 'chkm-labels-js' );

	function say( text, bad ) {
		statusEl.textContent = text || '';
		statusEl.classList.toggle( 'chkm-alert', !! bad );
	}

	// -----------------------------------------------------------------------
	// Drawing
	// -----------------------------------------------------------------------

	function font( ctx, px, bold, mono ) {
		ctx.font = ( bold ? 'bold ' : '' ) + Math.round( px ) + 'px ' + ( mono ? MONO : FONT );
	}

	/** The biggest size from start down to min at which text fits width. */
	function fit( ctx, text, width, start, min, bold, mono ) {
		var px = start;
		font( ctx, px, bold, mono );
		while ( px > min && ctx.measureText( text ).width > width ) {
			px -= 2;
			font( ctx, px, bold, mono );
		}
		return px;
	}

	/** Cut text with an ellipsis so it fits width at the current font. */
	function clip( ctx, text, width ) {
		if ( ctx.measureText( text ).width <= width ) {
			return text;
		}
		while ( text.length > 1 && ctx.measureText( text + '…' ).width > width ) {
			text = text.slice( 0, -1 );
		}
		return text + '…';
	}

	/** Wrap text into at most max lines of width at the current font. */
	function wrap( ctx, text, width, max ) {
		var words = String( text ).split( /\s+/ );
		var lines = [];
		var line = '';
		for ( var i = 0; i < words.length; i++ ) {
			var tryLine = line ? line + ' ' + words[ i ] : words[ i ];
			if ( ctx.measureText( tryLine ).width <= width || ! line ) {
				line = tryLine;
			} else {
				lines.push( line );
				line = words[ i ];
			}
		}
		if ( line ) {
			lines.push( line );
		}
		if ( lines.length > max ) {
			lines = lines.slice( 0, max );
			lines[ max - 1 ] = clip( ctx, lines[ max - 1 ] + '…', width );
		}
		return lines.map( function ( l ) {
			return clip( ctx, l, width );
		} );
	}

	function canvasFor( size ) {
		var c = document.createElement( 'canvas' );
		c.width = Math.round( size.w * DPI );
		c.height = Math.round( size.h * DPI );
		var ctx = c.getContext( '2d' );
		ctx.fillStyle = '#fff';
		ctx.fillRect( 0, 0, c.width, c.height );
		ctx.fillStyle = '#000';
		ctx.textBaseline = 'top';
		return c;
	}

	/** Lay out a child's label at a scale; returns the height it needs. */
	function childLayout( ctx, item, W, H, base, pad, scale, draw ) {
		var inner = W - pad * 2;
		var tall = H > W * 0.8;
		var y = pad;
		// The name on one line if it fits big enough; else the first name big
		// and the rest of the name on a smaller line under it.
		var name = String( item.name || '' ).trim();
		var cut = name.indexOf( ' ' );
		var namePx = fit( ctx, name, inner, base * 0.3 * scale, base * 0.2 * scale, true );
		if ( cut < 1 || ctx.measureText( name ).width <= inner ) {
			if ( draw ) {
				ctx.fillText( clip( ctx, name, inner ), pad, y );
			}
			y += namePx * 1.08;
		} else {
			var first = name.slice( 0, cut );
			var rest = name.slice( cut + 1 );
			namePx = fit( ctx, first, inner, base * 0.3 * scale, base * 0.14 * scale, true );
			if ( draw ) {
				ctx.fillText( clip( ctx, first, inner ), pad, y );
			}
			y += namePx * 1.04;
			var restPx = fit( ctx, rest, inner, base * 0.15 * scale, base * 0.1 * scale, true );
			if ( draw ) {
				ctx.fillText( clip( ctx, rest, inner ), pad, y );
			}
			y += restPx * 1.15;
		}

		var meta = [ item.room, item.event, item.date ].filter( Boolean ).join( ' · ' );
		if ( item.room ) {
			// The room matters most: bold, then the rest.
			font( ctx, base * 0.12 * scale, true );
			var room = clip( ctx, item.room, inner );
			var rw = ctx.measureText( room ).width;
			if ( draw ) {
				ctx.fillText( room, pad, y );
			}
			var rest = [ item.event, item.date ].filter( Boolean ).join( ' · ' );
			if ( tall ) {
				// Room for the rest on lines of their own.
				y += base * 0.12 * scale * 1.2;
				font( ctx, base * 0.1 * scale, false );
				[ item.event, item.date ].filter( Boolean ).forEach( function ( line ) {
					if ( draw ) {
						ctx.fillText( clip( ctx, line, inner ), pad, y );
					}
					y += base * 0.1 * scale * 1.2;
				} );
				y -= base * 0.12 * scale * 1.2;
			} else if ( rest && rw < inner * 0.8 ) {
				font( ctx, base * 0.1 * scale, false );
				if ( draw ) {
					ctx.fillText( clip( ctx, ' · ' + rest, inner - rw ), pad + rw, y + base * 0.015 * scale );
				}
			}
			y += base * 0.12 * scale * 1.2;
		} else if ( meta ) {
			font( ctx, base * 0.1 * scale, false );
			if ( draw ) {
				ctx.fillText( clip( ctx, meta, inner ), pad, y );
			}
			y += base * 0.1 * scale * 1.2;
		}

		if ( item.alert ) {
			var apx = base * 0.11 * scale;
			font( ctx, apx, true );
			var lines = wrap( ctx, '⚠ ' + item.alert, inner - apx * 0.6, tall ? 5 : 2 );
			var boxH = lines.length * apx * 1.15 + apx * 0.35;
			y += apx * 0.15;
			if ( draw ) {
				ctx.fillRect( pad, y, inner, boxH );
				ctx.fillStyle = '#fff';
				for ( var i = 0; i < lines.length; i++ ) {
					ctx.fillText( lines[ i ], pad + apx * 0.3, y + apx * 0.2 + i * apx * 1.15 );
				}
				ctx.fillStyle = '#000';
			}
			y += boxH;
		}

		var codePx = base * 0.2 * scale;
		var bottom = ( item.code || item.card ) ? codePx * 1.05 : 0;
		if ( draw && bottom ) {
			var by = H - pad - codePx;
			if ( item.code ) {
				font( ctx, codePx, true, true );
				ctx.fillText( item.code, pad, by );
			}
			if ( item.card ) {
				font( ctx, base * 0.12 * scale, true );
				ctx.textAlign = 'right';
				ctx.fillText( item.card, W - pad, by + codePx - base * 0.12 * scale );
				ctx.textAlign = 'left';
			}
		}
		return y + base * 0.04 + bottom + pad;
	}

	function drawChild( item, size ) {
		var c = canvasFor( size );
		var ctx = c.getContext( '2d' );
		var W = c.width;
		var H = c.height;
		var base = Math.min( H, W * 0.55 );
		var pad = Math.round( Math.min( W, H ) * 0.06 );
		var scale = 1;
		while ( scale > 0.55 && childLayout( ctx, item, W, H, base, pad, scale, false ) > H ) {
			scale -= 0.05;
		}
		childLayout( ctx, item, W, H, base, pad, scale, true );
		return c;
	}

	function drawStub( item, size ) {
		var c = canvasFor( size );
		var ctx = c.getContext( '2d' );
		var W = c.width;
		var H = c.height;
		var base = Math.min( H, W * 0.55 );
		var pad = Math.round( Math.min( W, H ) * 0.06 );
		var inner = W - pad * 2;
		ctx.textAlign = 'center';
		font( ctx, base * 0.11, true );
		ctx.fillText( clip( ctx, t.pickup + ' · ' + item.date, inner ), W / 2, pad );
		fit( ctx, item.code, inner, base * 0.42, base * 0.2, true, true );
		ctx.textBaseline = 'middle';
		ctx.fillText( item.code, W / 2, H / 2 + base * 0.02 );
		ctx.textBaseline = 'bottom';
		font( ctx, base * 0.09, false );
		ctx.fillText( clip( ctx, t.stubNote, inner ), W / 2, H - pad );
		ctx.textAlign = 'left';
		ctx.textBaseline = 'top';
		return c;
	}

	function drawAll( list, size ) {
		return list.map( function ( item ) {
			return 'stub' === item.kind ? drawStub( item, size ) : drawChild( item, size );
		} );
	}

	function render() {
		var s = settings();
		var size = sizeOf( s.size );
		canvases = drawAll( items, size );
		preview.innerHTML = '';
		canvases.forEach( function ( c ) {
			var img = document.createElement( 'img' );
			img.src = c.toDataURL( 'image/png' );
			img.alt = '';
			img.className = 'chkm-label-image';
			img.style.width = size.w + 'in';
			img.style.aspectRatio = size.w + ' / ' + size.h;
			preview.appendChild( img );
		} );
		preview.hidden = false;
		note.textContent = size.label;
		note.hidden = false;
		printButton.title = 'qz' === s.method && s.printer ? t.printTo.replace( '%s', s.printer ) : t.printDialog;
	}

	// -----------------------------------------------------------------------
	// Printing
	// -----------------------------------------------------------------------

	function printBrowser( list, size ) {
		var old = document.querySelector( '.chkm-labels-print' );
		if ( old ) {
			old.remove();
		}
		var box = document.createElement( 'div' );
		box.className = 'chkm-labels-print';
		list.forEach( function ( c ) {
			var img = document.createElement( 'img' );
			img.src = c.toDataURL( 'image/png' );
			img.alt = '';
			box.appendChild( img );
		} );
		document.body.appendChild( box );
		document.documentElement.classList.add( 'chkm-labels-printing' );
		var style = document.getElementById( 'chkm-label-page' );
		if ( ! style ) {
			style = document.createElement( 'style' );
			style.id = 'chkm-label-page';
			document.head.appendChild( style );
		}
		style.textContent = '@media print{@page{size:' + size.w + 'in ' + size.h + 'in;margin:0}' +
			'.chkm-labels-print img{width:' + size.w + 'in;height:' + size.h + 'in}}';
		return new Promise( function ( resolve ) {
			var finished = false;
			function end() {
				if ( ! finished ) {
					finished = true;
					window.removeEventListener( 'afterprint', end );
					document.documentElement.classList.remove( 'chkm-labels-printing' );
					resolve();
				}
			}
			window.addEventListener( 'afterprint', end );
			// Let the images decode before the browser lays out the print.
			window.setTimeout( function () {
				window.print();
				if ( ! ( 'onafterprint' in window ) ) {
					end();
				}
			}, 50 );
		} );
	}

	var qzLoading = null;
	function loadQz() {
		if ( window.qz ) {
			return Promise.resolve( window.qz );
		}
		if ( ! qzLoading ) {
			qzLoading = new Promise( function ( resolve, reject ) {
				var s = document.createElement( 'script' );
				s.src = cfg.qzSrc;
				s.onload = function () {
					resolve( window.qz );
				};
				s.onerror = reject;
				document.head.appendChild( s );
			} );
		}
		return qzLoading;
	}

	function post( data ) {
		var body = new URLSearchParams();
		Object.keys( data ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.ok ? r.text() : '';
		} );
	}

	function connectQz() {
		return loadQz().then( function ( qz ) {
			if ( qz.websocket.isActive() ) {
				return qz;
			}
			qz.security.setCertificatePromise( function ( resolve ) {
				fetch( cfg.ajax + '?action=chkm_qz_cert', { credentials: 'same-origin' } )
					.then( function ( r ) {
						return r.ok ? r.text() : '';
					} )
					.then( resolve, function () {
						resolve( '' );
					} );
			} );
			qz.security.setSignatureAlgorithm( 'SHA512' );
			qz.security.setSignaturePromise( function ( toSign ) {
				return function ( resolve ) {
					post( { action: 'chkm_qz_sign', nonce: cfg.nonce, request: toSign } ).then( resolve, function () {
						resolve( '' );
					} );
				};
			} );
			say( t.connecting );
			return qz.websocket.connect( { retries: 1, delay: 1 } ).then( function () {
				say( t.connected );
				return qz;
			} );
		} ).catch( function ( err ) {
			throw new Error( err && /connect|websocket|establish/i.test( String( err.message || err ) ) ? t.noQz : String( ( err && err.message ) || err || t.noQz ) );
		} );
	}

	function printQz( list, size, printer ) {
		if ( ! printer ) {
			return Promise.reject( new Error( t.noPrinter ) );
		}
		return connectQz().then( function ( qz ) {
			var config = qz.configs.create( printer, {
				size: { width: size.w, height: size.h },
				units: 'in',
				margins: 0,
				scaleContent: true,
				colorType: 'blackwhite',
				jobName: 'CheckMate labels'
			} );
			var data = list.map( function ( c ) {
				return { type: 'pixel', format: 'image', flavor: 'base64', data: c.toDataURL( 'image/png' ).split( ',' )[ 1 ] };
			} );
			say( t.printing );
			return qz.print( config, data );
		} );
	}

	function printList( list ) {
		var s = settings();
		var size = sizeOf( s.size );
		if ( 'qz' === s.method ) {
			return printQz( list, size, s.printer ).then( function () {
				say( t.printed );
			} );
		}
		return printBrowser( list, size );
	}

	function goBack() {
		window.location.href = screen.getAttribute( 'data-chkm-back' );
	}

	printButton.addEventListener( 'click', function () {
		printList( canvases ).catch( function ( err ) {
			say( t.failed.replace( '%s', err.message || err ), true );
		} );
	} );

	// -----------------------------------------------------------------------
	// This device's printer setup
	// -----------------------------------------------------------------------

	var qzBox = form.querySelector( '.chkm-label-qz' );
	var printerSelect = form.elements.printer;

	function addPrinter( name ) {
		for ( var i = 0; i < printerSelect.options.length; i++ ) {
			if ( printerSelect.options[ i ].value === name ) {
				return;
			}
		}
		var o = document.createElement( 'option' );
		o.value = name;
		o.textContent = name;
		printerSelect.appendChild( o );
	}

	function fill() {
		var s = settings();
		form.elements.size.value = s.size;
		form.querySelector( 'input[name="method"][value="' + s.method + '"]' ).checked = true;
		if ( s.printer ) {
			addPrinter( s.printer );
		}
		printerSelect.value = s.printer;
		form.elements.auto.checked = s.auto;
		qzBox.hidden = 'qz' !== s.method;
	}

	function store() {
		var method = form.querySelector( 'input[name="method"]:checked' );
		save( {
			size: form.elements.size.value,
			method: method ? method.value : 'browser',
			printer: printerSelect.value,
			auto: form.elements.auto.checked
		} );
		qzBox.hidden = ! method || 'qz' !== method.value;
		render();
		say( t.saved );
	}

	form.addEventListener( 'change', store );

	form.querySelector( '[data-chkm-qz-cert]' ).href = cfg.certUrl;

	form.querySelector( '[data-chkm-qz-find]' ).addEventListener( 'click', function () {
		connectQz()
			.then( function ( qz ) {
				return Promise.all( [ qz.printers.find(), qz.printers.getDefault().catch( function () {
					return '';
				} ) ] );
			} )
			.then( function ( found ) {
				var names = [].concat( found[ 0 ] || [] );
				var current = printerSelect.value;
				printerSelect.length = 1;
				names.forEach( addPrinter );
				if ( current && names.indexOf( current ) >= 0 ) {
					printerSelect.value = current;
				} else if ( ! current ) {
					var label = names.filter( function ( n ) {
						return /QL-|DYMO|LabelWriter|Zebra|Rollo|label/i.test( n );
					} )[ 0 ];
					printerSelect.value = label || found[ 1 ] || '';
				}
				store();
			} )
			.catch( function ( err ) {
				say( err.message || String( err ), true );
			} );
	} );

	form.querySelector( '[data-chkm-label-test]' ).addEventListener( 'click', function () {
		var size = sizeOf( settings().size );
		var sample = drawAll( [ {
			kind: 'child',
			name: t.sampleName,
			room: t.sampleRoom,
			event: t.sampleEvent,
			date: new Date().toLocaleDateString(),
			alert: t.sampleAlert,
			code: 'AB12',
			card: ''
		} ], size );
		printList( sample ).catch( function ( err ) {
			say( t.failed.replace( '%s', err.message || err ), true );
		} );
	} );

	fill();
	render();

	if ( new URL( window.location.href ).searchParams.get( 'chkm_autoprint' ) ) {
		say( t.autoprinting );
		printList( canvases ).then( goBack, function ( err ) {
			say( t.failed.replace( '%s', err.message || err ), true );
		} );
	}
}() );
