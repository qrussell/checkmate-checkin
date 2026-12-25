/* CheckMate sign-up and check-in forms: add rows for more people, suggest a class, confirm cancelling. */
( function () {
	'use strict';

	document.querySelectorAll( '.chkm-form' ).forEach( function ( form ) {
		var rows = form.querySelector( '.chkm-people-rows' );
		var add = form.querySelector( '.chkm-add-person' );
		if ( ! rows || ! add ) {
			return;
		}
		var max = 12;
		add.addEventListener( 'click', function () {
			var count = rows.children.length;
			if ( count >= max ) {
				return;
			}
			var next = parseInt( rows.getAttribute( 'data-next' ), 10 ) || count;
			var row = rows.firstElementChild.cloneNode( true );
			row.querySelectorAll( 'input, select, textarea' ).forEach( function ( input ) {
				if ( input.tagName === 'SELECT' ) {
					input.selectedIndex = 0;
				} else if ( input.type === 'checkbox' || input.type === 'radio' ) {
					input.checked = false;
				} else {
					input.value = '';
				}
				input.name = input.name.replace( /people\[\d+\]/, 'people[' + next + ']' );
			} );
			// Questions asked of each person: their labels must point at this row's fields.
			row.querySelectorAll( '[id^="chkm-p"], [for^="chkm-p"]' ).forEach( function ( el ) {
				var attr = el.hasAttribute( 'for' ) ? 'for' : 'id';
				el.setAttribute( attr, el.getAttribute( attr ).replace( /^chkm-p\d+-/, 'chkm-p' + next + '-' ) );
			} );
			row.querySelectorAll( '.chkm-error' ).forEach( function ( el ) {
				el.remove();
			} );
			rows.setAttribute( 'data-next', String( next + 1 ) );
			rows.appendChild( row );
			suggestRoom( row );
			row.querySelector( 'input' ).focus();
			if ( count + 1 >= max ) {
				add.hidden = true;
			}
		} );
	} );

	/*
	 * Typed check-in rows: name the suggested class as the child's date of
	 * birth or grade is chosen (the same rule the server uses). The family
	 * may still pick another class from the list.
	 */
	function roomData( row ) {
		var rows = row.closest( '[data-chkm-rooms]' );
		if ( ! rows ) {
			return null;
		}
		try {
			return JSON.parse( rows.getAttribute( 'data-chkm-rooms' ) );
		} catch ( e ) {
			return null;
		}
	}

	function ageInMonths( row, today ) {
		var get = function ( cls ) {
			var el = row.querySelector( '.' + cls );
			return el ? parseInt( el.value, 10 ) : NaN;
		};
		var y = get( 'chkm-dob-y' ), m = get( 'chkm-dob-m' ), d = get( 'chkm-dob-d' );
		if ( isNaN( y ) || isNaN( m ) || isNaN( d ) ) {
			return null;
		}
		var t = today.split( '-' ).map( Number );
		var months = ( t[ 0 ] - y ) * 12 + ( t[ 1 ] - m ) - ( t[ 2 ] < d ? 1 : 0 );
		return months >= 0 ? months : null;
	}

	function fits( room, months, grade ) {
		var hasAge = room.minAge !== null || room.maxAge !== null;
		var hasGrade = room.minGrade !== null || room.maxGrade !== null;
		if ( ! hasAge && ! hasGrade ) {
			return true;
		}
		var ageOk = hasAge && months !== null &&
			( room.minAge === null || months >= room.minAge ) &&
			( room.maxAge === null || months < room.maxAge + 12 );
		var gradeOk = hasGrade && grade !== null &&
			( room.minGrade === null || grade >= room.minGrade ) &&
			( room.maxGrade === null || grade <= room.maxGrade );
		return ageOk || gradeOk;
	}

	function suggestRoom( row ) {
		var pick = row.querySelector( '[data-chkm-room-pick]' );
		var data = pick && roomData( row );
		if ( ! data ) {
			return;
		}
		var gradeEl = row.querySelector( 'select[name$="[grade]"]' );
		var grade = gradeEl && gradeEl.value !== '' ? parseInt( gradeEl.value, 10 ) : null;
		var months = ageInMonths( row, data.today );
		var found = null;
		if ( months !== null || grade !== null ) {
			for ( var i = 0; i < data.rooms.length; i++ ) {
				if ( fits( data.rooms[ i ], months, grade ) ) {
					found = data.rooms[ i ];
					break;
				}
			}
		}
		var auto = pick.querySelector( 'option[data-auto]' );
		if ( auto ) {
			auto.textContent = found ? data.suggested.replace( '%s', found.name ) : data.unknown;
		}
	}

	document.querySelectorAll( '[data-chkm-rooms]' ).forEach( function ( rows ) {
		rows.addEventListener( 'change', function ( e ) {
			var row = e.target.closest( '.chkm-person-block' ) || e.target.closest( '.chkm-person' );
			if ( row && ! e.target.hasAttribute( 'data-chkm-room-pick' ) ) {
				suggestRoom( row );
			}
		} );
		Array.prototype.forEach.call( rows.children, suggestRoom );
	} );

	document.querySelectorAll( 'form.chkm-cancel' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( form.getAttribute( 'data-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );
}() );
