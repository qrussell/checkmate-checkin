/* The CheckMate app: service worker and "add to home screen". */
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

	// Kiosk-mode steps: show only this device's when we can tell which it is.
	var agent = window.navigator.userAgent;
	var apple = /iPad|iPhone|iPod/.test( agent ) || ( agent.indexOf( 'Macintosh' ) > -1 && navigator.maxTouchPoints > 1 );
	var android = /Android/.test( agent );
	if ( apple || android ) {
		document.querySelectorAll( apple ? '.chkm-lockdown-android' : '.chkm-lockdown-ios' ).forEach( function ( el ) {
			el.hidden = true;
		} );
	}

	// My pass: draw the household code as a QR code (assets/vendor/qrcode.js).
	var pass = document.querySelector( '.chkm-pass-qr' );
	if ( pass && window.qrcode ) {
		var qr = window.qrcode( 0, 'M' );
		qr.addData( pass.getAttribute( 'data-code' ) );
		qr.make();
		pass.innerHTML = qr.createSvgTag( { cellSize: 8, margin: 32, scalable: true } );
	}

	// Stations: scan a pass with the camera, where the browser can read QR codes.
	var scan = document.querySelector( '.chkm-scan-pass' );
	if ( scan && 'BarcodeDetector' in window && navigator.mediaDevices && navigator.mediaDevices.getUserMedia ) {
		scan.hidden = false;
		scan.addEventListener( 'click', function () {
			var form = scan.form;
			var input = form.querySelector( 'input[name="code"]' );
			var detector = new window.BarcodeDetector( { formats: [ 'qr_code' ] } );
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
			var look = function () {
				if ( done ) {
					return;
				}
				detector.detect( video ).then( function ( codes ) {
					var value = codes.length ? String( codes[ 0 ].rawValue || '' ).replace( /[^A-Za-z0-9]/g, '' ).toUpperCase() : '';
					if ( value && value.length <= 10 ) {
						close();
						input.value = value;
						form.submit();
						return;
					}
					window.setTimeout( look, 250 );
				} ).catch( function () {
					window.setTimeout( look, 500 );
				} );
			};
			navigator.mediaDevices.getUserMedia( { video: { facingMode: 'environment' } } ).then( function ( s ) {
				stream = s;
				video.srcObject = s;
				return video.play();
			} ).then( look ).catch( close );
		} );
	}

	var box = document.querySelector( '.chkm-app-install' );
	if ( ! box ) {
		return;
	}
	var standalone = window.matchMedia( '(display-mode: standalone)' ).matches || window.navigator.standalone === true;
	var dismissed = false;
	try {
		dismissed = window.localStorage.getItem( 'chkmInstallDismissed' ) === '1';
	} catch ( e ) {}
	if ( standalone || dismissed ) {
		return;
	}
	box.querySelector( '.chkm-app-install-close' ).addEventListener( 'click', function () {
		box.hidden = true;
		try {
			window.localStorage.setItem( 'chkmInstallDismissed', '1' );
		} catch ( e ) {}
	} );

	// iPhone and iPad: no install prompt, so say how.
	var ua = window.navigator.userAgent;
	var ios = /iPad|iPhone|iPod/.test( ua ) || ( ua.indexOf( 'Macintosh' ) > -1 && navigator.maxTouchPoints > 1 );
	if ( ios ) {
		box.querySelector( '.chkm-app-install-ios' ).hidden = false;
		box.hidden = false;
		return;
	}

	var prompt = null;
	var button = box.querySelector( '.chkm-app-install-button' );
	window.addEventListener( 'beforeinstallprompt', function ( event ) {
		event.preventDefault();
		prompt = event;
		button.hidden = false;
		box.hidden = false;
	} );
	button.addEventListener( 'click', function () {
		if ( ! prompt ) {
			return;
		}
		prompt.prompt();
		prompt = null;
		box.hidden = true;
	} );
} )();
