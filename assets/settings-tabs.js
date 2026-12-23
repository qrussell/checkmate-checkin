/* CheckMate → Settings: switch tabs without a reload, so changes not saved yet stay in the form. */
( function () {
	'use strict';

	var links = document.querySelectorAll( '[data-chkm-tab-link]' );
	var panels = document.querySelectorAll( '[data-chkm-tab]' );
	var form = document.getElementById( 'chkm-settings-form' );
	if ( ! links.length || ! form ) {
		return;
	}
	var save = form.querySelector( '.chkm-settings-save' );
	var referer = form.querySelector( 'input[name="_wp_http_referer"]' );

	function show( tab ) {
		links.forEach( function ( link ) {
			var on = link.getAttribute( 'data-chkm-tab-link' ) === tab;
			link.classList.toggle( 'nav-tab-active', on );
			if ( on ) {
				link.setAttribute( 'aria-current', 'page' );
				// Saving comes back to this tab.
				if ( referer ) {
					referer.value = link.pathname + link.search;
				}
				// On a phone the tabs scroll sideways: keep the open one in view.
				link.parentNode.scrollLeft = link.offsetLeft - ( link.parentNode.clientWidth - link.offsetWidth ) / 2;
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );
		var saves = false;
		panels.forEach( function ( panel ) {
			var on = panel.getAttribute( 'data-chkm-tab' ) === tab;
			panel.hidden = ! on;
			saves = saves || ( on && form.contains( panel ) );
		} );
		save.hidden = ! saves;
	}

	/** Open the tab that holds the element the address's #anchor names. */
	function showAnchor() {
		var target = location.hash.length > 1 ? document.getElementById( location.hash.slice( 1 ) ) : null;
		var panel = target && target.closest( '[data-chkm-tab]' );
		if ( panel ) {
			show( panel.getAttribute( 'data-chkm-tab' ) );
			target.scrollIntoView();
		}
	}

	links.forEach( function ( link ) {
		link.addEventListener( 'click', function ( event ) {
			if ( event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ) {
				return;
			}
			event.preventDefault();
			show( link.getAttribute( 'data-chkm-tab-link' ) );
			history.replaceState( null, '', link.href );
		} );
	} );

	// A field the browser rejects on a hidden tab would block Save without a word: open its tab.
	var opened = false;
	form.addEventListener( 'invalid', function ( event ) {
		var panel = event.target.closest( '[data-chkm-tab]' );
		if ( panel && panel.hidden && ! opened ) {
			show( panel.getAttribute( 'data-chkm-tab' ) );
		}
		opened = true;
		setTimeout( function () {
			opened = false;
		}, 0 );
	}, true );

	window.addEventListener( 'hashchange', showAnchor );
	show( document.querySelector( '[data-chkm-tab-link].nav-tab-active' ).getAttribute( 'data-chkm-tab-link' ) );
	showAnchor();
}() );
