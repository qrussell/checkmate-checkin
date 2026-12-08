/*
 * The CheckMate app's service worker. self.CHKM (cache name, files, offline
 * page) is set by the plugin before this file. It keeps the app's own
 * styles, scripts and icons, and an offline notice. Pages are always fetched
 * from the network and never stored, because they hold people's details.
 */
/* global self, caches, fetch */
'use strict';

self.addEventListener( 'install', function ( event ) {
	event.waitUntil(
		caches.open( self.CHKM.cache ).then( function ( cache ) {
			return cache.addAll( self.CHKM.files.concat( [ self.CHKM.offline ] ) );
		} ).then( function () {
			return self.skipWaiting();
		} )
	);
} );

self.addEventListener( 'activate', function ( event ) {
	event.waitUntil(
		caches.keys().then( function ( keys ) {
			return Promise.all( keys.filter( function ( key ) {
				return key.indexOf( 'chkm-app-' ) === 0 && key !== self.CHKM.cache;
			} ).map( function ( key ) {
				return caches.delete( key );
			} ) );
		} ).then( function () {
			return self.clients.claim();
		} )
	);
} );

self.addEventListener( 'fetch', function ( event ) {
	var request = event.request;
	if ( request.method !== 'GET' ) {
		return;
	}
	if ( request.mode === 'navigate' ) {
		event.respondWith( fetch( request ).catch( function () {
			return caches.match( self.CHKM.offline );
		} ) );
		return;
	}
	if ( request.url.indexOf( self.CHKM.assets ) === 0 ) {
		event.respondWith( caches.match( request ).then( function ( hit ) {
			return hit || fetch( request );
		} ) );
	}
} );

// App notifications (includes/push.php). The message arrives encrypted for
// this device; the browser decrypts it before this runs.
self.addEventListener( 'push', function ( event ) {
	var data = {};
	try {
		data = event.data ? event.data.json() : {};
	} catch ( e ) {
		data = { body: event.data ? event.data.text() : '' };
	}
	var options = {
		body: data.body || '',
		icon: data.icon || undefined,
		badge: data.icon || undefined,
		tag: data.tag || undefined,
		renotify: !! data.tag,
		requireInteraction: !! data.urgent,
		data: { url: data.url || self.registration.scope }
	};
	event.waitUntil( self.registration.showNotification( data.title || '', options ) );
} );

self.addEventListener( 'notificationclick', function ( event ) {
	var url = ( event.notification.data && event.notification.data.url ) || self.registration.scope;
	event.notification.close();
	event.waitUntil(
		self.clients.matchAll( { type: 'window', includeUncontrolled: true } ).then( function ( list ) {
			for ( var i = 0; i < list.length; i++ ) {
				if ( list[ i ].url.indexOf( self.registration.scope ) === 0 && 'focus' in list[ i ] ) {
					return list[ i ].focus().then( function ( client ) {
						return client && 'navigate' in client ? client.navigate( url ) : client;
					} );
				}
			}
			return self.clients.openWindow( url );
		} )
	);
} );
