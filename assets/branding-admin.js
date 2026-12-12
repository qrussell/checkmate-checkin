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
			var show = function ( sel, on ) {
				var el = row.querySelector( sel );
				if ( el ) {
					el.hidden = ! on;
				}
			};
			show( '.chkm-branding-site', 'site' === source );
			show( '.chkm-branding-custom', 'custom' === source || 'site_logo' === source );
			show( '.chkm-branding-own-logo', 'custom' === source );
			show( '.chkm-branding-site-logo', 'site_logo' === source );
		}

		// A hex code or rgb value, as #rrggbb; '' if it is not one.
		function toHex( value ) {
			var v = String( value || '' ).trim().toLowerCase();
			var m = /^(?:rgba?\s*\(\s*)?(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*(?:[,\/]\s*[\d.]+%?\s*)?\)?$/.exec( v );
			if ( m ) {
				if ( Math.max( +m[ 1 ], +m[ 2 ], +m[ 3 ] ) > 255 ) {
					return '';
				}
				return '#' + [ m[ 1 ], m[ 2 ], m[ 3 ] ].map( function ( n ) {
					return ( '0' + ( +n ).toString( 16 ) ).slice( -2 );
				} ).join( '' );
			}
			m = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/.exec( v );
			if ( ! m ) {
				return '';
			}
			var h = m[ 1 ];
			return '#' + ( 3 === h.length ? h.replace( /./g, '$&$&' ) : h );
		}

		// Each color: the picker and the code box stay in step.
		var fields = {};
		row.querySelectorAll( '.chkm-color-field' ).forEach( function ( field ) {
			var pickEl = field.querySelector( '.chkm-color-pick' );
			var code = field.querySelector( '.chkm-color-code' );
			var listeners = [];
			var api = {
				get: function () {
					return toHex( code.value );
				},
				set: function ( hex ) {
					pickEl.value = hex;
					code.value = hex;
					code.setCustomValidity( '' );
				},
				on: function ( fn ) {
					listeners.push( fn );
				},
			};
			var changed = function () {
				listeners.forEach( function ( fn ) {
					fn();
				} );
			};
			pickEl.addEventListener( 'input', function () {
				code.value = pickEl.value;
				code.setCustomValidity( '' );
				changed();
			} );
			code.addEventListener( 'input', function () {
				var hex = toHex( code.value );
				code.setCustomValidity( hex || '' === code.value.trim() ? '' : code.getAttribute( 'data-invalid' ) || 'Use a hex code like #2f6fde or rgb(47, 111, 222)' );
				if ( hex ) {
					pickEl.value = hex;
					changed();
				}
			} );
			code.addEventListener( 'change', function () {
				var hex = toHex( code.value );
				if ( hex ) {
					code.value = hex;
				}
			} );
			var name = code.getAttribute( 'name' ) || '';
			fields[ /\[header\]$/.test( name ) ? 'header' : ( /\[primary\]$/.test( name ) ? 'primary' : name ) ] = api;
		} );
		// The top bar follows the main color until someone changes it.
		var primary = fields.primary;
		var header = fields.header;
		if ( primary && header ) {
			var follow = primary.get() === header.get();
			primary.on( function () {
				if ( follow && primary.get() ) {
					header.set( primary.get() );
				}
			} );
			header.on( function () {
				follow = header.get() === primary.get();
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
