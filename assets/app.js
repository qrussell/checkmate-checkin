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
