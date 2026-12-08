/* Light / Dark / System switch (includes/ui.php chkm_theme_switch()). The choice lives on this device only. */
( function () {
	'use strict';
	var KEY = 'chkmTheme';
	var ORDER = [ 'system', 'light', 'dark' ];
	var root = document.documentElement;

	function get() {
		try {
			var t = localStorage.getItem( KEY );
			return 'light' === t || 'dark' === t ? t : 'system';
		} catch ( e ) {
			return 'system';
		}
	}

	function isDark( choice ) {
		return 'dark' === choice || ( 'system' === choice && window.matchMedia && window.matchMedia( '(prefers-color-scheme: dark)' ).matches );
	}

	function apply( choice ) {
		if ( 'system' === choice ) {
			root.removeAttribute( 'data-theme' );
		} else {
			root.setAttribute( 'data-theme', choice );
		}
		document.querySelectorAll( '[data-chkm-theme]' ).forEach( function ( b ) {
			b.setAttribute( 'aria-checked', b.getAttribute( 'data-chkm-theme' ) === choice ? 'true' : 'false' );
		} );
		document.querySelectorAll( '[data-chkm-theme-cycle]' ).forEach( function ( b ) {
			var labels = {};
			try {
				labels = JSON.parse( b.getAttribute( 'data-labels' ) ) || {};
			} catch ( e ) {}
			if ( ! b.hasAttribute( 'data-base-label' ) ) {
				b.setAttribute( 'data-base-label', b.getAttribute( 'aria-label' ) || '' );
			}
			b.setAttribute( 'data-current', choice );
			b.setAttribute( 'title', labels[ choice ] || choice );
			b.setAttribute( 'aria-label', b.getAttribute( 'data-base-label' ) + ': ' + ( labels[ choice ] || choice ) );
		} );
		root.classList.toggle( 'chkm-is-dark', isDark( choice ) );
	}

	function set( choice ) {
		try {
			if ( 'system' === choice ) {
				localStorage.removeItem( KEY );
			} else {
				localStorage.setItem( KEY, choice );
			}
		} catch ( e ) {}
		apply( choice );
	}

	document.addEventListener( 'click', function ( ev ) {
		var pick = ev.target.closest( '[data-chkm-theme]' );
		if ( pick ) {
			set( pick.getAttribute( 'data-chkm-theme' ) );
			return;
		}
		var cycle = ev.target.closest( '[data-chkm-theme-cycle]' );
		if ( cycle ) {
			set( ORDER[ ( ORDER.indexOf( get() ) + 1 ) % ORDER.length ] );
		}
	} );

	if ( window.matchMedia ) {
		var mq = window.matchMedia( '(prefers-color-scheme: dark)' );
		var onChange = function () {
			apply( get() );
		};
		if ( mq.addEventListener ) {
			mq.addEventListener( 'change', onChange );
		} else if ( mq.addListener ) {
			mq.addListener( onChange );
		}
	}
	apply( get() );
}() );
