/* Branding fields (includes/branding.php): pick a logo from the media library, show the fields for the chosen source. */
( function () {
	'use strict';
	document.querySelectorAll( '.chkm-branding' ).forEach( function ( row ) {
		var idInput = row.querySelector( '.chkm-logo-id' );
		var preview = row.querySelector( '.chkm-logo-preview' );
		var clear = row.querySelector( '.chkm-logo-clear' );
		var pick = row.querySelector( '.chkm-logo-pick' );
		var frame = null;

		function showSource() {
			var checked = row.querySelector( 'input[type="radio"]:checked' );
			var source = checked ? checked.value : 'default';
			row.querySelector( '.chkm-branding-site' ).hidden = 'site' !== source;
			row.querySelector( '.chkm-branding-custom' ).hidden = 'custom' !== source;
		}
		// The top bar follows the main color until someone changes it.
		var primary = row.querySelector( 'input[type="color"][name$="[primary]"]' );
		var header = row.querySelector( 'input[type="color"][name$="[header]"]' );
		if ( primary && header ) {
			var follow = primary.value === header.value;
			[ 'input', 'change' ].forEach( function ( type ) {
				primary.addEventListener( type, function () {
					if ( follow ) {
						header.value = primary.value;
					}
				} );
				header.addEventListener( type, function () {
					follow = header.value === primary.value;
				} );
			} );
		}
		row.querySelectorAll( 'input[type="radio"]' ).forEach( function ( r ) {
			r.addEventListener( 'change', showSource );
		} );
		showSource();

		if ( pick && window.wp && wp.media ) {
			pick.addEventListener( 'click', function () {
				if ( ! frame ) {
					frame = wp.media( { title: pick.getAttribute( 'data-title' ), library: { type: 'image' }, multiple: false } );
					frame.on( 'select', function () {
						var att = frame.state().get( 'selection' ).first().toJSON();
						var url = att.sizes && att.sizes.medium ? att.sizes.medium.url : att.url;
						idInput.value = att.id;
						preview.innerHTML = '';
						var img = document.createElement( 'img' );
						img.src = url;
						img.alt = '';
						preview.appendChild( img );
						clear.hidden = false;
					} );
				}
				frame.open();
			} );
		}
		if ( clear ) {
			clear.addEventListener( 'click', function () {
				idInput.value = '0';
				preview.innerHTML = '';
				clear.hidden = true;
			} );
		}
	} );
}() );
