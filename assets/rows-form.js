/*
 * CheckMate: a table of rows edited together and saved with one button
 * (form[data-chkm-rows-form]), in wp-admin and in the app.
 * - "+ Add another …" adds a blank row from the form's <template>.
 * - Remove marks a saved row for removal (with Undo); nothing goes until Save.
 * - A new row needs a name only once something is typed in it.
 * - Leaving the page with changes not saved asks first.
 * Without this script the form still works: a Remove checkbox per row and
 * one blank row at the bottom for a new one.
 */
( function () {
	'use strict';

	function setup( form ) {
		var tbody = form.querySelector( 'tbody' );
		var template = form.querySelector( 'template.chkm-row-template' );
		var addButton = form.querySelector( '.chkm-row-add' );
		var dirty = false;
		var count = 1;

		function markDirty() {
			dirty = true;
		}

		function fields( row ) {
			return row.querySelectorAll( 'input:not([type=checkbox]):not([type=hidden]), select, textarea' );
		}

		// A new row needs its first field (the name) once anything in it is filled.
		function checkNew( row ) {
			if ( ! row.classList.contains( 'chkm-row-new' ) ) {
				return;
			}
			var list = fields( row );
			var filled = false;
			for ( var i = 0; i < list.length; i++ ) {
				if ( changed( list[ i ] ) ) {
					filled = true;
				}
			}
			list[ 0 ].required = filled;
		}

		// Whether a field differs from what the row started with (Order, a
		// preset number or a first option do not count as typing something).
		function changed( field ) {
			if ( field.tagName === 'SELECT' ) {
				var start = 0;
				for ( var i = 0; i < field.options.length; i++ ) {
					if ( field.options[ i ].defaultSelected ) {
						start = i;
						break;
					}
				}
				return field.selectedIndex !== start;
			}
			return field.value.trim() !== '' && field.value !== field.defaultValue;
		}

		function nextOrder() {
			var max = -1;
			tbody.querySelectorAll( 'input[name$="[sort_order]"]' ).forEach( function ( input ) {
				var v = parseInt( input.value, 10 );
				if ( ! isNaN( v ) && v > max ) {
					max = v;
				}
			} );
			return max + 1;
		}

		// Remove on a saved row: a button that ticks the hidden checkbox, with Undo.
		function wireRemove( row ) {
			var label = row.querySelector( '.chkm-row-remove' );
			if ( ! label ) {
				return;
			}
			var box = label.querySelector( 'input' );
			var button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'button-link button-link-delete chkm-row-remove-button';
			var note = document.createElement( 'span' );
			note.className = 'chkm-row-removed-note';
			note.textContent = form.getAttribute( 'data-removed' ) || '';
			var removeText = label.textContent.trim();
			function show() {
				row.classList.toggle( 'chkm-row-removed', box.checked );
				button.textContent = box.checked ? ( form.getAttribute( 'data-undo' ) || 'Undo' ) : removeText;
				button.classList.toggle( 'button-link-delete', ! box.checked );
				note.hidden = ! box.checked;
				// A row marked for removal is not checked or sent, only its Remove box.
				fields( row ).forEach( function ( field ) {
					field.disabled = box.checked;
				} );
			}
			button.addEventListener( 'click', function () {
				box.checked = ! box.checked;
				markDirty();
				show();
			} );
			label.hidden = true;
			label.parentNode.appendChild( button );
			label.parentNode.appendChild( note );
			show();
		}

		function wireDiscard( row ) {
			var button = row.querySelector( '.chkm-row-discard' );
			if ( ! button ) {
				return;
			}
			button.addEventListener( 'click', function () {
				row.parentNode.removeChild( row );
				markDirty();
			} );
		}

		tbody.querySelectorAll( '[data-chkm-row]' ).forEach( function ( row ) {
			wireRemove( row );
			checkNew( row );
		} );

		form.addEventListener( 'input', function ( e ) {
			markDirty();
			var row = e.target.closest( '[data-chkm-row]' );
			if ( row ) {
				checkNew( row );
			}
		} );
		form.addEventListener( 'change', function ( e ) {
			markDirty();
			var row = e.target.closest( '[data-chkm-row]' );
			if ( row ) {
				checkNew( row );
			}
		} );

		if ( template && addButton ) {
			addButton.hidden = false;
			addButton.addEventListener( 'click', function () {
				var html = template.innerHTML.replace( /__N__/g, String( count++ ) );
				var holder = document.createElement( 'tbody' );
				holder.innerHTML = html;
				var row = holder.querySelector( 'tr' );
				var order = row.querySelector( 'input[name$="[sort_order]"]' );
				if ( order ) {
					order.defaultValue = String( nextOrder() );
				}
				var discard = row.querySelector( '.chkm-row-discard' );
				if ( discard ) {
					discard.hidden = false;
				}
				tbody.appendChild( row );
				wireDiscard( row );
				markDirty();
				fields( row )[ 0 ].focus();
			} );
		}

		form.addEventListener( 'submit', function () {
			dirty = false;
		} );
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( ! dirty ) {
				return undefined;
			}
			var message = form.getAttribute( 'data-unsaved' ) || '';
			e.preventDefault();
			e.returnValue = message;
			return message;
		} );
	}

	document.querySelectorAll( 'form[data-chkm-rows-form]' ).forEach( function ( form ) {
		if ( ! form.getAttribute( 'data-chkm-ready' ) ) {
			form.setAttribute( 'data-chkm-ready', '1' );
			setup( form );
		}
	} );
}() );
