/* The CheckMate app: service worker, stations, passes and scanning. Installing: install.js. */
( function () {
	'use strict';
	var config = window.chkmApp || {};
	if ( 'serviceWorker' in navigator && config.sw ) {
		navigator.serviceWorker.register( config.sw, { scope: config.scope || '/' } ).catch( function () {} );
	}

	// Station mode: keep the screen on, so the tablet is ready for the next family.
	// The wake lock is dropped whenever the page is hidden, so ask again when it is shown.
	if ( document.body.classList.contains( 'chkm-app-station-mode' ) && 'wakeLock' in navigator ) {
		var keepAwake = function () {
			if ( document.visibilityState === 'visible' ) {
				navigator.wakeLock.request( 'screen' ).catch( function () {} );
			}
		};
		keepAwake();
		document.addEventListener( 'visibilitychange', keepAwake );
	}

	// Tab bar: when the tabs do not all fit, fade the edge until it is scrolled to the end.
	var nav = document.querySelector( '.chkm-app-nav' );
	if ( nav ) {
		var edge = function () {
			nav.classList.toggle( 'is-scrollable', nav.scrollWidth > nav.clientWidth + 1 );
			nav.classList.toggle( 'is-scrolled-end', nav.scrollLeft + nav.clientWidth >= nav.scrollWidth - 1 );
		};
		edge();
		nav.addEventListener( 'scroll', edge, { passive: true } );
		window.addEventListener( 'resize', edge );
		var current = nav.querySelector( '[aria-current="page"]' );
		if ( current && current.scrollIntoView && nav.scrollWidth > nav.clientWidth ) {
			nav.scrollLeft = current.offsetLeft - ( nav.clientWidth - current.offsetWidth ) / 2;
		}
	}

	// Kiosk-mode steps: show only this device's when we can tell which it is.
	var agent = window.navigator.userAgent;
	var apple = /iPad|iPhone|iPod/.test( agent ) || ( agent.indexOf( 'Macintosh' ) > -1 && navigator.maxTouchPoints > 1 );
	var android = /Android/.test( agent );
	if ( apple || android ) {
		document.querySelectorAll( apple ? '.chkm-lockdown-android' : '.chkm-lockdown-ios' ).forEach( function ( el ) {
			el.hidden = true;
		} );
	}

	// My pass: draw the family code as a QR code (assets/vendor/qrcode.js).
	var pass = document.querySelector( '.chkm-pass-qr:not(.chkm-pass-qr-ready)' );
	if ( pass && window.qrcode ) {
		var qr = window.qrcode( 0, 'M' );
		qr.addData( pass.getAttribute( 'data-code' ) );
		qr.make();
		pass.innerHTML = qr.createSvgTag( { cellSize: 8, margin: 32, scalable: true } );
	}

	// Staff: scan a pass or pickup code with the camera. Browsers that read
	// QR codes themselves (BarcodeDetector) do; others (iPhone, iPad, Firefox)
	// load the bundled reader (assets/vendor/jsQR.js) the first time.
	var reader = null;
	var loadReader = function () {
		if ( reader ) {
			return reader;
		}
		reader = new Promise( function ( resolve, reject ) {
			if ( 'BarcodeDetector' in window ) {
				try {
					var detector = new window.BarcodeDetector( { formats: [ 'qr_code' ] } );
					resolve( function ( video ) {
						return detector.detect( video ).then( function ( codes ) {
							return codes.length ? String( codes[ 0 ].rawValue || '' ) : '';
						} );
					} );
					return;
				} catch ( e ) {}
			}
			var canvas = document.createElement( 'canvas' );
			var context = canvas.getContext( '2d', { willReadFrequently: true } );
			var read = function ( video ) {
				var w = video.videoWidth;
				var h = video.videoHeight;
				if ( ! w || ! h ) {
					return Promise.resolve( '' );
				}
				var scale = Math.min( 1, 640 / Math.max( w, h ) );
				canvas.width = Math.round( w * scale );
				canvas.height = Math.round( h * scale );
				context.drawImage( video, 0, 0, canvas.width, canvas.height );
				var image = context.getImageData( 0, 0, canvas.width, canvas.height );
				var found = window.jsQR( image.data, image.width, image.height, { inversionAttempts: 'dontInvert' } );
				return Promise.resolve( found ? String( found.data || '' ) : '' );
			};
			if ( window.jsQR ) {
				resolve( read );
				return;
			}
			var script = document.createElement( 'script' );
			script.src = config.jsqr || '';
			script.onload = function () {
				if ( window.jsQR ) {
					resolve( read );
				} else {
					reject();
				}
			};
			script.onerror = reject;
			document.head.appendChild( script );
		} );
		reader.catch( function () {
			reader = null;
		} );
		return reader;
	};
	var canScan = !! ( navigator.mediaDevices && navigator.mediaDevices.getUserMedia ) && ( 'BarcodeDetector' in window || !! config.jsqr );
	document.querySelectorAll( '.chkm-scan-pass' ).forEach( function ( scan ) {
		if ( ! canScan ) {
			return;
		}
		scan.hidden = false;
		scan.addEventListener( 'click', function () {
			var form = scan.form;
			var input = form.querySelector( 'input[name="code"]' );
			var video = document.createElement( 'video' );
			var overlay = document.createElement( 'div' );
			var stop = document.createElement( 'button' );
			var stream = null;
			var done = false;
			overlay.className = 'chkm-scan-overlay';
			video.setAttribute( 'playsinline', '' );
			video.muted = true;
			stop.type = 'button';
			stop.className = 'chkm-button';
			stop.textContent = '×';
			stop.setAttribute( 'aria-label', config.close || 'Close' );
			overlay.appendChild( video );
			overlay.appendChild( stop );
			document.body.appendChild( overlay );
			var close = function () {
				done = true;
				if ( stream ) {
					stream.getTracks().forEach( function ( track ) {
						track.stop();
					} );
				}
				overlay.remove();
			};
			stop.addEventListener( 'click', close );
			var start = function ( read ) {
				var look = function () {
					if ( done ) {
						return;
					}
					read( video ).then( function ( raw ) {
						// A classroom door QR is an address in this app: open it.
						if ( /[?&]s=door&/.test( String( raw || '' ) ) && 0 === String( raw ).indexOf( window.location.origin + '/' ) ) {
							close();
							window.location.href = String( raw );
							return;
						}
						var value = String( raw || '' ).replace( /[^A-Za-z0-9]/g, '' ).toUpperCase();
						// A one-time door code keeps its DOOR- prefix.
						var door = /^DOOR([A-Z0-9]{10})$/.exec( value );
						value = door ? 'DOOR-' + door[ 1 ] : value;
						if ( value && ( door || value.length <= 10 ) ) {
							close();
							input.value = value;
							if ( window.chkmBusy ) {
								window.chkmBusy.start( form.querySelector( '[type="submit"], button:not([type])' ) );
							}
							form.submit();
							return;
						}
						window.setTimeout( look, 200 );
					} ).catch( function () {
						window.setTimeout( look, 500 );
					} );
				};
				look();
			};
			Promise.all( [
				loadReader(),
				navigator.mediaDevices.getUserMedia( { video: { facingMode: 'environment' } } ).then( function ( s ) {
					stream = s;
					if ( done ) {
						close();
						return;
					}
					video.srcObject = s;
					return video.play();
				} ),
			] ).then( function ( got ) {
				start( got[ 0 ] );
			} ).catch( close );
		} );
	} );

	// Buttons that ask before they act (Users screen: decline, lock).
	document.querySelectorAll( '[data-chkm-confirm]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function ( e ) {
			if ( ! window.confirm( button.getAttribute( 'data-chkm-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );
} )();
