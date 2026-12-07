/*
 * The "Install the app" card (templates/install-banner.php).
 *
 * - Already running from the home screen, on a station, or closed in the last
 *   30 days: nothing shows. Opening the app with ?install=1 (the QR code pages
 *   link there) shows it again.
 * - Pages a QR code opens (data-mode="link"), on a phone or tablet: a link to
 *   the app, which is what gets installed (an iPhone would otherwise save this
 *   page's own address).
 * - The app page: an Install button where the browser offers an install prompt
 *   (Android Chrome, Edge, Samsung Internet), the Add to Home Screen steps on
 *   iPhone and iPad (a hint to open Safari in other browsers there), and on
 *   other Android browsers the menu item to look for.
 */
( function () {
	'use strict';
	var box = document.querySelector( '.chkm-install' );
	if ( ! box ) {
		return;
	}
	var KEY = 'chkmInstallClosed';
	var DAYS = 30;
	var nav = window.navigator;
	var standalone = ( window.matchMedia && window.matchMedia( '(display-mode: standalone)' ).matches ) || nav.standalone === true;
	if ( standalone || document.body.classList.contains( 'chkm-app-station-mode' ) ) {
		return;
	}

	var forced = /[?&]install=1(&|$)/.test( window.location.search );
	var closedAt = 0;
	try {
		closedAt = parseInt( window.localStorage.getItem( KEY ) || '0', 10 ) || 0;
	} catch ( e ) {}
	if ( ! forced && closedAt && Date.now() - closedAt < DAYS * 86400000 ) {
		return;
	}

	var part = function ( name ) {
		return box.querySelector( '[data-show="' + name + '"]' );
	};
	var show = function ( name ) {
		var el = part( name );
		if ( el ) {
			el.hidden = false;
			box.hidden = false;
		}
	};
	var hide = function () {
		box.hidden = true;
	};
	box.querySelector( '.chkm-install-close' ).addEventListener( 'click', function () {
		hide();
		try {
			window.localStorage.setItem( KEY, String( Date.now() ) );
		} catch ( e ) {}
	} );

	var ua = nav.userAgent;
	var ios = /iPad|iPhone|iPod/.test( ua ) || ( ua.indexOf( 'Macintosh' ) > -1 && nav.maxTouchPoints > 1 );
	var android = /Android/.test( ua );

	if ( box.getAttribute( 'data-mode' ) === 'link' ) {
		if ( ios || android ) {
			show( 'link' );
		}
		return;
	}

	if ( ios ) {
		// Safari itself, not Chrome, Firefox, Edge or an app's own browser (Facebook, Instagram, Gmail...).
		var safari = /Safari\//.test( ua ) && ! /CriOS|FxiOS|EdgiOS|OPiOS|GSA\/|FBAN|FBAV|Instagram|Line\/|Snapchat|Twitter|LinkedInApp/.test( ua );
		show( safari ? 'ios' : 'ios-other' );
		var copy = box.querySelector( '.chkm-install-copy' );
		if ( copy ) {
			copy.addEventListener( 'click', function () {
				var url = window.location.href.replace( /([?&])install=1(&|$)/, '$1' ).replace( /[?&]$/, '' );
				var done = function () {
					copy.textContent = copy.getAttribute( 'data-copied' );
				};
				if ( nav.clipboard && nav.clipboard.writeText ) {
					nav.clipboard.writeText( url ).then( done ).catch( function () {
						window.prompt( '', url );
					} );
				} else {
					window.prompt( '', url );
				}
			} );
		}
		return;
	}

	var deferred = null;
	var offered = false;
	var button = part( 'prompt' );
	window.addEventListener( 'beforeinstallprompt', function ( event ) {
		event.preventDefault();
		deferred = event;
		offered = true;
		var menu = part( 'menu' );
		if ( menu ) {
			menu.hidden = true;
		}
		show( 'prompt' );
	} );
	window.addEventListener( 'appinstalled', function () {
		deferred = null;
		offered = true;
		hide();
	} );
	button.addEventListener( 'click', function () {
		if ( ! deferred ) {
			return;
		}
		var event = deferred;
		deferred = null;
		event.prompt();
		// The prompt can be shown once per page; either way the card has done its job.
		( event.userChoice || Promise.resolve() ).then( hide, hide );
	} );

	// Android browsers without an install prompt (Firefox, or Chrome when it holds
	// it back): say which menu item to look for.
	if ( android ) {
		window.setTimeout( function () {
			if ( ! offered ) {
				show( 'menu' );
			}
		}, 2500 );
	}
} )();
