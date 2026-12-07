/* The CheckMate app: service worker and "add to home screen". */
( function () {
	'use strict';
	var config = window.chkmApp || {};
	if ( 'serviceWorker' in navigator && config.sw ) {
		navigator.serviceWorker.register( config.sw, { scope: config.scope || '/' } ).catch( function () {} );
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
