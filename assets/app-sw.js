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
