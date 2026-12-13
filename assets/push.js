/*
 * App notifications on this device (includes/push.php).
 *
 * [data-chkm-push] blocks (the Notifications screen and the Home card) get a
 * state: on, off, blocked, unsupported or install (iPhone or iPad, not yet
 * opened from the home screen: Safari shows notifications only in installed
 * apps). Buttons inside: [data-push-on], [data-push-off], [data-push-test].
 * Text: [data-push-status]. The Home card ([data-chkm-push="card"]) shows only
 * when notifications are off and can be turned on, and hides for 30 days when
 * closed.
 */
( function () {
	'use strict';
	var config = window.chkmPush || {};
	var blocks = document.querySelectorAll( '[data-chkm-push]' );
	if ( ! blocks.length || ! config.key ) {
		return;
	}
	var i18n = config.i18n || {};
	var nav = window.navigator;
	var ua = nav.userAgent;
	var ios = /iPad|iPhone|iPod/.test( ua ) || ( ua.indexOf( 'Macintosh' ) > -1 && nav.maxTouchPoints > 1 );
	var standalone = ( window.matchMedia && window.matchMedia( '(display-mode: standalone)' ).matches ) || nav.standalone === true;
	var supported = 'serviceWorker' in nav && 'PushManager' in window && 'Notification' in window;
	var CARD_KEY = 'chkmPushCardClosed';

	var keyBytes = function ( text ) {
		var b64 = ( text + '==='.slice( ( text.length + 3 ) % 4 ) ).replace( /-/g, '+' ).replace( /_/g, '/' );
		var raw = window.atob( b64 );
		var out = new Uint8Array( raw.length );
		for ( var i = 0; i < raw.length; i++ ) {
			out[ i ] = raw.charCodeAt( i );
		}
		return out;
	};
	var b64url = function ( buffer ) {
		var bytes = new Uint8Array( buffer );
		var s = '';
		for ( var i = 0; i < bytes.length; i++ ) {
			s += String.fromCharCode( bytes[ i ] );
		}
		return window.btoa( s ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
	};
	var tapped = null; // The button last tapped, for its spinner.
	var post = function ( data ) {
		var body = new window.FormData();
		body.append( 'action', 'chkm_push' );
		body.append( 'nonce', config.nonce );
		Object.keys( data ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		var call = window.fetch( config.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
			return r.json();
		} );
		// Loading feedback (assets/loading.js): bar and a spinner on the tapped button.
		return window.chkmBusy ? window.chkmBusy.track( call, tapped ) : call;
	};
	var registration = function () {
		return nav.serviceWorker.ready;
	};

	var render = function ( state, note ) {
		blocks.forEach( function ( block ) {
			block.setAttribute( 'data-state', state );
			var status = block.querySelector( '[data-push-status]' );
			if ( status ) {
				status.textContent = note || i18n[ state ] || '';
			}
			var on = block.querySelector( '[data-push-on]' );
			var off = block.querySelector( '[data-push-off]' );
			var test = block.querySelector( '[data-push-test]' );
			var install = block.querySelector( '[data-push-install]' );
			if ( on ) {
				on.hidden = state !== 'off';
			}
			if ( off ) {
				off.hidden = state !== 'on';
			}
			if ( test ) {
				test.hidden = state !== 'on';
			}
			if ( install ) {
				install.hidden = state !== 'install';
			}
			if ( block.getAttribute( 'data-chkm-push' ) === 'card' ) {
				var closed = 0;
				try {
					closed = parseInt( window.localStorage.getItem( CARD_KEY ) || '0', 10 ) || 0;
				} catch ( e ) {}
				block.hidden = ! ( state === 'off' || state === 'install' ) || ( closed && Date.now() - closed < 30 * 86400000 );
			} else {
				block.hidden = false;
			}
		} );
	};

	var current = function () {
		if ( ios && ! standalone ) {
			return Promise.resolve( 'install' );
		}
		if ( ! supported ) {
			return Promise.resolve( 'unsupported' );
		}
		if ( window.Notification.permission === 'denied' ) {
			return Promise.resolve( 'blocked' );
		}
		return registration().then( function ( reg ) {
			return reg.pushManager.getSubscription();
		} ).then( function ( sub ) {
			if ( ! sub ) {
				return 'off';
			}
			// Subscribed in this browser, but maybe for someone who signed out.
			return post( { op: 'status', endpoint: sub.endpoint } ).then( function ( res ) {
				return res && res.success && res.data.on ? 'on' : 'off';
			} );
		} );
	};

	var turnOn = function () {
		render( 'working', i18n.working );
		return window.Notification.requestPermission().then( function ( permission ) {
			if ( permission !== 'granted' ) {
				throw new Error( permission === 'denied' ? 'blocked' : 'off' );
			}
			return registration();
		} ).then( function ( reg ) {
			return reg.pushManager.getSubscription().then( function ( sub ) {
				return sub || reg.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: keyBytes( config.key ) } );
			} );
		} ).then( function ( sub ) {
			return post( {
				op: 'subscribe',
				endpoint: sub.endpoint,
				p256dh: b64url( sub.getKey( 'p256dh' ) ),
				auth: b64url( sub.getKey( 'auth' ) )
			} );
		} ).then( function ( res ) {
			if ( res && res.success ) {
				render( 'on' );
				return 'on';
			}
			render( 'off', ( res && res.data && res.data.message ) || i18n.failed );
			return 'off';
		} ).catch( function ( err ) {
			var state = err && err.message === 'blocked' ? 'blocked' : 'off';
			render( state, state === 'off' && err && err.message !== 'off' ? i18n.failed : '' );
			return state;
		} );
	};

	var turnOff = function () {
		render( 'working', i18n.working );
		registration().then( function ( reg ) {
			return reg.pushManager.getSubscription();
		} ).then( function ( sub ) {
			if ( ! sub ) {
				return null;
			}
			return post( { op: 'unsubscribe', endpoint: sub.endpoint } ).then( function () {
				return sub.unsubscribe();
			} );
		} ).then( function () {
			render( 'off' );
		} ).catch( function () {
			render( 'off' );
		} );
	};

	var test = function ( button ) {
		registration().then( function ( reg ) {
			return reg.pushManager.getSubscription();
		} ).then( function ( sub ) {
			return sub ? post( { op: 'test', endpoint: sub.endpoint } ) : null;
		} ).then( function ( res ) {
			var note = res && res.data && res.data.message ? res.data.message : i18n.failed;
			var status = button.closest( '[data-chkm-push]' ).querySelector( '[data-push-status]' );
			if ( status ) {
				status.textContent = note;
			}
		} );
	};

	blocks.forEach( function ( block ) {
		block.addEventListener( 'click', function ( e ) {
			var t = e.target.closest( 'button' );
			if ( ! t ) {
				return;
			}
			tapped = t;
			if ( t.hasAttribute( 'data-push-on' ) ) {
				turnOn();
			} else if ( t.hasAttribute( 'data-push-off' ) ) {
				turnOff();
			} else if ( t.hasAttribute( 'data-push-test' ) ) {
				test( t );
			} else if ( t.hasAttribute( 'data-push-close' ) ) {
				block.hidden = true;
				try {
					window.localStorage.setItem( CARD_KEY, String( Date.now() ) );
				} catch ( err ) {}
			}
		} );
	} );

	// "Tell me by: App notification" (Notifications screen). Saving it on a
	// phone that cannot get notifications would leave a dead choice, so check
	// permission and this device's subscription first, and offer to turn them
	// on (or, on iPhone in Safari, to add the app) right there. "Save anyway"
	// keeps the choice: the server sends by email or text until a device works.
	document.querySelectorAll( '[data-chkm-push-pref]' ).forEach( function ( form ) {
		var note = form.querySelector( '[data-push-pref-note]' );
		var text = form.querySelector( '[data-push-pref-text]' );
		var onBtn = form.querySelector( '[data-push-pref-on]' );
		var installLink = form.querySelector( '[data-push-pref-install]' );
		var anyway = form.querySelector( '[data-push-pref-anyway]' );
		if ( ! note ) {
			return;
		}
		var go = function () {
			form.setAttribute( 'data-push-checked', '1' );
			if ( form.requestSubmit ) {
				form.requestSubmit();
			} else {
				form.submit();
			}
		};
		var show = function ( state ) {
			var key = { install: 'prefInstall', blocked: 'prefBlocked', unsupported: 'prefNo' }[ state ] || 'prefOff';
			text.textContent = i18n[ key ] || '';
			onBtn.hidden = state !== 'off';
			installLink.hidden = state !== 'install';
			note.hidden = false;
		};
		form.addEventListener( 'submit', function ( e ) {
			var picked = form.querySelector( 'input[name="received_via"]:checked' );
			if ( ! picked || picked.value !== 'app' || form.getAttribute( 'data-push-checked' ) === '1' ) {
				return;
			}
			e.preventDefault();
			current().then( function ( state ) {
				if ( state === 'on' ) {
					go();
				} else {
					show( state );
				}
			} ).catch( function () {
				show( 'unsupported' );
			} );
		} );
		onBtn.addEventListener( 'click', function () {
			tapped = onBtn;
			turnOn().then( function ( state ) {
				if ( state === 'on' ) {
					go();
				} else {
					show( state );
				}
			} );
		} );
		anyway.addEventListener( 'click', go );
	} );

	current().then( function ( state ) {
		render( state );
	} ).catch( function () {
		render( 'unsupported' );
	} );
}() );
