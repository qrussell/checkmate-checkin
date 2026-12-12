/*
 * Loading feedback on CheckMate's own pages (app, check-in, sign-up, account).
 *
 * - A slim bar at the top of the screen as soon as a link or button is tapped.
 * - The button that sent a form shows a spinner and stops taking taps, so a
 *   check-in cannot be sent twice. The whole form stops taking a second send.
 * - After a few seconds: a gentle "Still working…" note with what to do if it
 *   never finishes, and the button can be tapped again.
 * - Everything is put back when the page comes back from the browser's
 *   back/forward cache.
 * - Scripts that wait on the server call window.chkmBusy.track( promise, button ).
 *
 * Opt out on a link or form with data-chkm-no-busy (downloads, new windows).
 * Texts come from window.chkmBusyText (includes/ui.php chkm_loading_script()).
 */
( function () {
	'use strict';
	if ( window.chkmBusy ) {
		return;
	}
	var text = window.chkmBusyText || {};
	var LOADING = text.loading || 'Loading…';
	var STILL = text.still || 'Still working…';
	var HINT = text.hint || 'This is taking longer than usual. Check your connection. If nothing happens, tap again or reload the page.';
	var SLOW_MS = 6000;

	var bar = null;
	var live = null;
	var note = null;
	var running = 0; // Server calls (track()) still waiting.
	var navigating = false;
	var slowTimer = 0;
	var doneTimer = 0;
	var busyButtons = [];
	var busyForms = [];

	function parts() {
		if ( bar ) {
			return;
		}
		bar = document.createElement( 'div' );
		bar.className = 'chkm-progress';
		bar.setAttribute( 'aria-hidden', 'true' );
		bar.appendChild( document.createElement( 'span' ) );
		live = document.createElement( 'div' );
		live.className = 'chkm-sr chkm-busy-live';
		live.setAttribute( 'role', 'status' );
		live.setAttribute( 'aria-live', 'polite' );
		note = document.createElement( 'div' );
		note.className = 'chkm-busy-note';
		note.hidden = true;
		var strong = document.createElement( 'strong' );
		strong.textContent = STILL;
		var hint = document.createElement( 'span' );
		hint.textContent = HINT;
		note.appendChild( strong );
		note.appendChild( hint );
		document.body.appendChild( bar );
		document.body.appendChild( live );
		document.body.appendChild( note );
	}

	function say( words ) {
		// Clear first so the same words are read again.
		live.textContent = '';
		window.setTimeout( function () {
			live.textContent = words;
		}, 50 );
	}

	function start() {
		parts();
		window.clearTimeout( doneTimer );
		if ( bar.classList.contains( 'is-on' ) && ! bar.classList.contains( 'is-done' ) ) {
			return;
		}
		bar.classList.remove( 'is-on', 'is-done' );
		void bar.offsetWidth; // Start the fill again from the left.
		bar.classList.add( 'is-on' );
		document.body.setAttribute( 'aria-busy', 'true' );
		say( LOADING );
		window.clearTimeout( slowTimer );
		slowTimer = window.setTimeout( slow, SLOW_MS );
	}

	function slow() {
		note.hidden = false;
		say( STILL + ' ' + HINT );
		// Let them try again: a dropped connection never answers.
		release();
	}

	function stop() {
		window.clearTimeout( slowTimer );
		navigating = false;
		running = 0;
		release();
		if ( ! bar ) {
			return;
		}
		if ( bar.classList.contains( 'is-on' ) ) {
			bar.classList.add( 'is-done' );
			doneTimer = window.setTimeout( function () {
				bar.classList.remove( 'is-on', 'is-done' );
			}, 300 );
		}
		note.hidden = true;
		live.textContent = '';
		document.body.removeAttribute( 'aria-busy' );
	}

	function busyButton( button ) {
		if ( ! button || button.classList.contains( 'is-busy' ) ) {
			return;
		}
		button.classList.add( 'is-busy' );
		button.setAttribute( 'aria-busy', 'true' );
		busyButtons.push( button );
		// Disable after the browser has read the form, so the button's own
		// name and value (such as check_in) are still sent.
		window.setTimeout( function () {
			if ( button.classList.contains( 'is-busy' ) && 'disabled' in button ) {
				button.disabled = true;
				button.setAttribute( 'data-chkm-busy-disabled', '' );
			}
		}, 0 );
	}

	function release() {
		busyButtons.forEach( function ( button ) {
			button.classList.remove( 'is-busy' );
			button.removeAttribute( 'aria-busy' );
			if ( button.hasAttribute( 'data-chkm-busy-disabled' ) ) {
				button.disabled = false;
				button.removeAttribute( 'data-chkm-busy-disabled' );
			}
		} );
		busyButtons = [];
		busyForms.forEach( function ( form ) {
			form.removeAttribute( 'data-chkm-busy' );
			form.removeAttribute( 'aria-busy' );
		} );
		busyForms = [];
	}

	function opensHere( target ) {
		return ! target || '_self' === target || '' === target;
	}

	// Links: start the bar when the tap will load another page in this tab.
	document.addEventListener( 'click', function ( e ) {
		if ( e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey ) {
			return;
		}
		var link = e.target.closest ? e.target.closest( 'a[href]' ) : null;
		if ( ! link || link.hasAttribute( 'download' ) || link.closest( '[data-chkm-no-busy]' ) || ! opensHere( link.getAttribute( 'target' ) ) ) {
			return;
		}
		var url;
		try {
			url = new URL( link.href, window.location.href );
		} catch ( err ) {
			return;
		}
		if ( 'http:' !== url.protocol && 'https:' !== url.protocol ) {
			return; // tel:, sms:, mailto:.
		}
		var here = window.location;
		if ( url.origin === here.origin && url.pathname === here.pathname && url.search === here.search && ( url.hash || '#' === link.getAttribute( 'href' ) ) ) {
			return; // Jumps within this page.
		}
		navigating = true;
		start();
	} );

	// Forms: block a second send, mark the button that sent it.
	document.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		if ( form.hasAttribute( 'data-chkm-busy' ) ) {
			e.preventDefault();
			e.stopImmediatePropagation();
		}
	}, true );
	document.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		if ( e.defaultPrevented || form.hasAttribute( 'data-chkm-no-busy' ) || ! opensHere( ( e.submitter && e.submitter.getAttribute( 'formtarget' ) ) || form.getAttribute( 'target' ) ) ) {
			return;
		}
		var button = e.submitter;
		if ( ! button ) {
			var active = document.activeElement;
			button = active && active.form === form && /^(submit|image)$/.test( active.type ) ? active : form.querySelector( '[type="submit"], button:not([type])' );
		}
		form.setAttribute( 'data-chkm-busy', '' );
		form.setAttribute( 'aria-busy', 'true' );
		busyForms.push( form );
		busyButton( button );
		navigating = true;
		start();
	} );

	// Back from another page: the browser may show this page as it was left.
	window.addEventListener( 'pageshow', function ( e ) {
		if ( e.persisted ) {
			stop();
		}
	} );

	window.chkmBusy = {
		/** Show the bar while the page is about to go somewhere, as on form.submit(). */
		start: function ( button ) {
			navigating = true;
			busyButton( button );
			start();
		},
		/** Undo start(), as when the page stays (a download). */
		stop: stop,
		/**
		 * Show the bar (and the button's spinner) until the promise settles.
		 *
		 * @param {Promise} promise The server call.
		 * @param {Element} [button] The button that started it.
		 * @return {Promise} The same promise.
		 */
		track: function ( promise, button ) {
			running++;
			busyButton( button );
			start();
			var done = function () {
				running = Math.max( 0, running - 1 );
				if ( button ) {
					var i = busyButtons.indexOf( button );
					if ( i > -1 ) {
						busyButtons.splice( i, 1 );
						button.classList.remove( 'is-busy' );
						button.removeAttribute( 'aria-busy' );
						if ( button.hasAttribute( 'data-chkm-busy-disabled' ) ) {
							button.disabled = false;
							button.removeAttribute( 'data-chkm-busy-disabled' );
						}
					}
				}
				if ( ! running && ! navigating ) {
					stop();
				}
			};
			promise.then( done, done );
			return promise;
		}
	};
}() );
