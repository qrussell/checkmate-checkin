<?php
/**
 * Bring families in from a spreadsheet: a CSV exported from KidCheck,
 * Planning Center, CheckMate itself or any other list with one person per row.
 *
 * A workspace admin uploads the file on the workspace's Import tab, checks
 * which column holds what (CheckMate guesses from the headers), sees a
 * preview, then imports. Rows are grouped into households, households that
 * already exist are matched by email or phone so nobody is added twice, and
 * each imported household is tied to the workspace (household_workspaces), so
 * the workspace's People directory shows it. When the family later signs up
 * with the household's email, the household becomes theirs
 * (chkm_claim_imported_household()).
 *
 * The parsing and grouping functions are pure, so tests cover them without
 * WordPress; chkm_import_match_household() and chkm_import_run() use the
 * database.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most data rows one file may hold. */
define( 'CHKM_IMPORT_MAX_ROWS', 5000 );

/** Largest file accepted, in bytes. */
define( 'CHKM_IMPORT_MAX_BYTES', 2 * 1024 * 1024 );

/**
 * What a column can hold, by key, in the order the mapping form lists them.
 *
 * @return array<string, string>
 */
function chkm_import_fields() {
	return array(
		'family'         => __( 'Family or household ID', 'checkmate-checkin' ),
		'household_name' => __( 'Household name', 'checkmate-checkin' ),
		'first_name'     => __( 'First name', 'checkmate-checkin' ),
		'last_name'      => __( 'Last name', 'checkmate-checkin' ),
		'full_name'      => __( 'Full name', 'checkmate-checkin' ),
		'type'           => __( 'Child or adult', 'checkmate-checkin' ),
		'birthdate'      => __( 'Date of birth', 'checkmate-checkin' ),
		'grade'          => __( 'School grade', 'checkmate-checkin' ),
		'email'          => __( 'Email', 'checkmate-checkin' ),
		'phone'          => __( 'Phone', 'checkmate-checkin' ),
		'alerts'         => __( 'Allergies and medical alerts', 'checkmate-checkin' ),
		'notes'          => __( 'Notes for staff', 'checkmate-checkin' ),
		'pickups'        => __( 'Authorized pickups', 'checkmate-checkin' ),
	);
}

/**
 * Headers each field is guessed from, written as chkm_import_header_key()
 * leaves them (lowercase letters and digits only). Covers KidCheck,
 * Planning Center People and CheckMate's own People export.
 *
 * @return array<string, string[]>
 */
function chkm_import_header_aliases() {
	return array(
		'family'         => array( 'householdid', 'familyid', 'guardianid', 'familykey', 'householdkey', 'householdcode', 'familycode', 'familynumber', 'accountid', 'familyaccountid' ),
		'household_name' => array( 'householdname', 'household', 'familyname', 'family' ),
		'first_name'     => array( 'firstname', 'givenname', 'first', 'childfirstname', 'preferredname' ),
		'last_name'      => array( 'lastname', 'surname', 'last', 'childlastname' ),
		'full_name'      => array( 'name', 'fullname', 'personname', 'childname' ),
		'type'           => array( 'type', 'membertype', 'persontype', 'role', 'child', 'ischild', 'isguardian', 'guardian', 'isparent', 'isadult', 'relationship', 'householdrole', 'familyrole', 'adultchild' ),
		'birthdate'      => array( 'birthdate', 'dateofbirth', 'birthday', 'dob', 'birthdt' ),
		'grade'          => array( 'grade', 'schoolgrade', 'gradelevel', 'currentgrade' ),
		'email'          => array( 'email', 'emailaddress', 'homeemail', 'primaryemail', 'personalemail', 'guardianemail', 'parentemail', 'email1', 'workemail', 'otheremail' ),
		'phone'          => array( 'phone', 'mobilephone', 'mobilephonenumber', 'cellphone', 'cell', 'mobile', 'cellphonenumber', 'phonenumber', 'primaryphone', 'guardianphone', 'parentphone', 'homephone', 'homephonenumber', 'phone1', 'workphone' ),
		'alerts'         => array( 'allergies', 'allergy', 'medicalnotes', 'medical', 'medicalinfo', 'medicalconditions', 'alerts', 'allergiesmedical', 'medicalalerts', 'medicalallergies', 'specialneeds' ),
		'notes'          => array( 'notes', 'note', 'comments', 'comment', 'custodynotes', 'staffnotes' ),
		'pickups'        => array( 'authorizedadults', 'authorizedpickup', 'authorizedpickups', 'pickup', 'pickups', 'approvedpickups', 'authorizedpickuppeople' ),
	);
}

/**
 * A header reduced to lowercase letters and digits, so "Home Email",
 * "home_email" and "HOME EMAIL" all read "homeemail".
 *
 * @param string $header Column header.
 * @return string
 */
function chkm_import_header_key( $header ) {
	return preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $header ) );
}

/**
 * Guess which column holds each field from the headers. Each column is used
 * for one field at most; for fields listed earlier in an alias list (a
 * mobile phone before a work phone), the earlier alias wins.
 *
 * @param string[] $headers Column headers.
 * @return array<string, int> Field key => column index, for the fields found.
 */
function chkm_import_guess_mapping( array $headers ) {
	$keys = array_map( 'chkm_import_header_key', $headers );
	$used = array();
	$map  = array();
	foreach ( chkm_import_header_aliases() as $field => $aliases ) {
		foreach ( $aliases as $alias ) {
			$col = array_search( $alias, $keys, true );
			if ( false !== $col && ! isset( $used[ $col ] ) ) {
				$map[ $field ] = (int) $col;
				$used[ $col ]  = true;
				break;
			}
		}
	}
	// A full name is only needed when there is no first name column.
	if ( isset( $map['first_name'], $map['full_name'] ) ) {
		unset( $map['full_name'] );
	}
	return $map;
}

/**
 * Read a CSV file's text: strips a byte order mark, turns Windows-1252 text
 * into UTF-8, finds the separator (comma, semicolon or tab), drops empty rows.
 *
 * @param string $text File contents.
 * @return array{headers: string[], rows: array<int, string[]>, error: string}
 *         error: '' or one of empty, too_many_rows.
 */
function chkm_import_parse_csv( $text ) {
	$out  = array(
		'headers' => array(),
		'rows'    => array(),
		'error'   => '',
	);
	$text = (string) $text;
	if ( 0 === strpos( $text, "\xEF\xBB\xBF" ) ) {
		$text = substr( $text, 3 );
	}
	if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $text, 'UTF-8' ) ) {
		$text = mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
	}
	$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
	if ( '' === trim( $text ) ) {
		$out['error'] = 'empty';
		return $out;
	}
	$first = strtok( $text, "\n" );
	$sep   = ',';
	$most  = substr_count( (string) $first, ',' );
	foreach ( array( ';', "\t" ) as $other ) {
		if ( substr_count( (string) $first, $other ) > $most ) {
			$sep  = $other;
			$most = substr_count( (string) $first, $other );
		}
	}
	$lines = chkm_import_split_csv( $text, $sep );
	while ( $lines && '' === implode( '', $lines[0] ) ) {
		array_shift( $lines );
	}
	if ( ! $lines ) {
		$out['error'] = 'empty';
		return $out;
	}
	$out['headers'] = array_map( 'trim', array_shift( $lines ) );
	$width          = count( $out['headers'] );
	foreach ( $lines as $cells ) {
		if ( '' === trim( implode( '', $cells ) ) ) {
			continue;
		}
		$out['rows'][] = array_map( 'chkm_import_clean_cell', array_pad( array_slice( $cells, 0, max( $width, 1 ) ), $width, '' ) );
		if ( count( $out['rows'] ) > CHKM_IMPORT_MAX_ROWS ) {
			$out['rows']  = array();
			$out['error'] = 'too_many_rows';
			return $out;
		}
	}
	if ( ! $out['rows'] ) {
		$out['error'] = 'empty';
	}
	return $out;
}

/**
 * A cell without surrounding spaces, and without the apostrophe that
 * CSV exports (CheckMate's own too) put before a leading =, +, - or @ so a
 * spreadsheet doesn't run it.
 *
 * @param string $cell Cell.
 * @return string
 */
function chkm_import_clean_cell( $cell ) {
	$cell = trim( (string) $cell );
	return preg_match( "/^'[=+\\-@]/", $cell ) ? substr( $cell, 1 ) : $cell;
}

/**
 * Split CSV text into rows of cells (quoted cells may hold the separator,
 * quotes written twice and line breaks).
 *
 * @param string $text Text with "\n" line ends.
 * @param string $sep  Separator.
 * @return array<int, string[]>
 */
function chkm_import_split_csv( $text, $sep ) {
	$rows  = array();
	$row   = array();
	$cell  = '';
	$quote = false;
	$len   = strlen( $text );
	for ( $i = 0; $i < $len; $i++ ) {
		$c = $text[ $i ];
		if ( $quote ) {
			if ( '"' === $c ) {
				if ( $i + 1 < $len && '"' === $text[ $i + 1 ] ) {
					$cell .= '"';
					++$i;
				} else {
					$quote = false;
				}
			} else {
				$cell .= $c;
			}
			continue;
		}
		if ( '"' === $c && '' === trim( $cell ) ) {
			$quote = true;
			$cell  = '';
		} elseif ( $c === $sep ) {
			$row[] = $cell;
			$cell  = '';
		} elseif ( "\n" === $c ) {
			$row[]  = $cell;
			$rows[] = $row;
			$row    = array();
			$cell   = '';
		} else {
			$cell .= $c;
		}
	}
	if ( '' !== $cell || $row ) {
		$row[]  = $cell;
		$rows[] = $row;
	}
	return $rows;
}

/**
 * A date of birth as spreadsheets write it: 2018-04-05, 4/5/2018, 04/05/18,
 * 2018/04/05, "April 5, 2018", with or without a time after it. Slashes
 * read month first (US exports).
 *
 * @param string $value Cell.
 * @param string $today Y-m-d, dates after it are refused.
 * @return string|null Y-m-d.
 */
function chkm_import_parse_date( $value, $today ) {
	$value = trim( preg_replace( '/[T\s]+\d{1,2}:\d{2}(:\d{2})?(\.\d+)?\s*([AaPp][Mm])?\s*(Z|[+-]\d{2}:?\d{2})?$/', '', trim( (string) $value ) ) );
	if ( '' === $value ) {
		return null;
	}
	$y = 0;
	$m = 0;
	$d = 0;
	if ( preg_match( '/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $value, $p ) ) {
		list( , $y, $m, $d ) = $p;
	} elseif ( preg_match( '/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2}|\d{4})$/', $value, $p ) ) {
		list( , $m, $d, $y ) = $p;
		if ( 2 === strlen( $y ) ) {
			$y = ( (int) $y > (int) substr( $today, 2, 2 ) ? 1900 : 2000 ) + (int) $y;
		}
	} else {
		foreach ( array( 'F j, Y', 'M j, Y', 'j F Y', 'j M Y', 'F j Y', 'M j Y' ) as $format ) {
			$date = \DateTimeImmutable::createFromFormat( '!' . $format, $value, new \DateTimeZone( 'UTC' ) );
			if ( $date && $date->format( $format ) === $value ) {
				list( $y, $m, $d ) = explode( '-', $date->format( 'Y-n-j' ) );
				break;
			}
		}
	}
	if ( ! $y || ! checkdate( (int) $m, (int) $d, (int) $y ) ) {
		return null;
	}
	$out = sprintf( '%04d-%02d-%02d', $y, $m, $d );
	return $out <= $today && $out >= '1900-01-01' ? $out : null;
}

/**
 * A school grade as exports write it: 3, 3rd, "3rd Grade", "Grade 3", K,
 * Kindergarten, Pre-K, Preschool, or one of CheckMate's own labels.
 * Planning Center writes kindergarten as 0 and pre-K as -1, like CheckMate.
 *
 * @param string $value Cell.
 * @return int|null A key of chkm_grades().
 */
function chkm_import_parse_grade( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return null;
	}
	$own = array_search( $value, chkm_grades(), true );
	if ( false !== $own ) {
		return (int) $own;
	}
	$v = strtolower( preg_replace( '/[\s._-]+/', '', $value ) );
	if ( in_array( $v, array( 'k', 'kg', 'kinder', 'kindergarten', 'kindergarden', 'grade0', '0' ), true ) ) {
		return 0;
	}
	if ( in_array( $v, array( 'prek', 'pk', 'tk', 'prekindergarten', 'transitionalkindergarten', 'vpk', '-1' ), true ) ) {
		return -1;
	}
	if ( in_array( $v, array( 'preschool', 'ps', 'nursery', '-2' ), true ) ) {
		return -2;
	}
	if ( preg_match( '/^(?:grade)?(\d{1,2})(?:st|nd|rd|th)?(?:grade)?$/', $v, $m ) ) {
		$grade = (int) $m[1];
		return $grade >= 1 && $grade <= 12 ? $grade : null;
	}
	return null;
}

/**
 * Whether a person is a child or an adult. A yes/no column says it when its
 * header names a child ("Child", "Is Child") or a grown-up ("IsGuardian");
 * a text column when it reads like "Child", "Student", "Parent", "Guardian".
 * Otherwise a date of birth under 18 years, or a school grade, means child.
 *
 * @param string      $value      The type cell ('' when no column).
 * @param string      $header     The type column's header ('' when none).
 * @param string|null $birthdate  Y-m-d or null.
 * @param int|null    $grade      Grade or null.
 * @param string      $today      Y-m-d.
 * @return string child or adult.
 */
function chkm_import_member_type( $value, $header, $birthdate, $grade, $today ) {
	$v   = strtolower( trim( (string) $value ) );
	$h   = chkm_import_header_key( $header );
	$yes = in_array( $v, array( 'true', 'yes', 'y', '1', 'x', 't' ), true );
	$no  = in_array( $v, array( 'false', 'no', 'n', '0', 'f' ), true );
	if ( $yes || $no ) {
		if ( preg_match( '/guardian|parent|adult/', $h ) ) {
			return $yes ? 'adult' : 'child';
		}
		if ( preg_match( '/child|kid|minor|student/', $h ) ) {
			return $yes ? 'child' : 'adult';
		}
	}
	if ( preg_match( '/child|kid|student|minor|son|daughter|dependent|infant|toddler|youth/', $v ) ) {
		return 'child';
	}
	if ( preg_match( '/adult|parent|guardian|mother|father|mom|dad|spouse|primary|head|caregiver|grand/', $v ) ) {
		return 'adult';
	}
	if ( null !== $birthdate ) {
		$adult_from = ( (int) substr( $today, 0, 4 ) - 18 ) . substr( $today, 4 );
		return $birthdate > $adult_from ? 'child' : 'adult';
	}
	return null !== $grade ? 'child' : 'adult';
}

/**
 * One authorized pickup as CheckMate's export writes it, "Name (relationship)
 * phone", or just a name.
 *
 * @param string $text One entry.
 * @return array{name: string, relationship: string, phone: string}
 */
function chkm_import_parse_pickup( $text ) {
	$text = trim( (string) $text );
	$out  = array(
		'name'         => $text,
		'relationship' => '',
		'phone'        => '',
	);
	if ( preg_match( '/^(.*?)\s*(?:\(([^)]*)\))?\s*(\+?[\d][\d\s().-]{6,})?$/', $text, $m ) && '' !== trim( $m[1] ) ) {
		$out['name']         = trim( $m[1] );
		$out['relationship'] = trim( $m[2] ?? '' );
		$out['phone']        = trim( $m[3] ?? '' );
	}
	return $out;
}

/**
 * Turn rows into households, using a mapping of field => column index.
 * Rows are grouped by the family ID column; without one, by household name,
 * then email, then phone, then last name. People are listed once per
 * household, by name.
 *
 * @param array<int, string[]> $rows    Data rows.
 * @param string[]             $headers Headers (for the type column's meaning).
 * @param array<string, int>   $map     Field => column index.
 * @param string               $today   Y-m-d.
 * @return array{families: array<int, array>, skipped: array<int, array{row: int, reason: string}>}
 *         Each family: name, email, phone, people (first_name, last_name,
 *         member_type, birthdate, grade, alerts, notes), pickups (name,
 *         relationship, phone), rows (spreadsheet row numbers).
 */
function chkm_import_plan( array $rows, array $headers, array $map, $today ) {
	$cell     = function ( array $row, $field ) use ( $map ) {
		return isset( $map[ $field ], $row[ $map[ $field ] ] ) ? trim( (string) $row[ $map[ $field ] ] ) : '';
	};
	$families = array();
	$skipped  = array();
	foreach ( $rows as $i => $row ) {
		$line  = (int) $i + 2; // Row 1 holds the headers.
		$first = $cell( $row, 'first_name' );
		$last  = $cell( $row, 'last_name' );
		if ( '' === $first && '' !== $cell( $row, 'full_name' ) ) {
			$parts = preg_split( '/\s+/', $cell( $row, 'full_name' ) );
			if ( false !== strpos( $cell( $row, 'full_name' ), ',' ) ) {
				// "Lee, Jordan".
				list( $last, $first ) = array_map( 'trim', explode( ',', $cell( $row, 'full_name' ), 2 ) );
			} else {
				$last  = count( $parts ) > 1 ? array_pop( $parts ) : $last;
				$first = implode( ' ', $parts );
			}
		}
		if ( '' === $first ) {
			$skipped[] = array(
				'row'    => $line,
				'reason' => 'no_name',
			);
			continue;
		}
		$email = strtolower( $cell( $row, 'email' ) );
		$email = false !== is_email( $email ) ? $email : '';
		$phone = chkm_normalize_phone( $cell( $row, 'phone' ) );
		$hname = $cell( $row, 'household_name' );
		$key   = '';
		foreach ( array( $cell( $row, 'family' ), $hname, $email, $phone, $last ) as $candidate ) {
			if ( '' !== $candidate ) {
				$key = strtolower( $candidate );
				break;
			}
		}
		if ( '' === $key ) {
			$key = 'row' . $line;
		}
		$birth = chkm_import_parse_date( $cell( $row, 'birthdate' ), $today );
		$grade = chkm_import_parse_grade( $cell( $row, 'grade' ) );
		$type  = chkm_import_member_type( $cell( $row, 'type' ), isset( $map['type'] ) ? (string) ( $headers[ $map['type'] ] ?? '' ) : '', $birth, $grade, $today );
		if ( ! isset( $families[ $key ] ) ) {
			$families[ $key ] = array(
				'name'    => '',
				'email'   => '',
				'phone'   => '',
				'people'  => array(),
				'pickups' => array(),
				'rows'    => array(),
			);
		}
		$family           =& $families[ $key ];
		$family['rows'][] = $line;
		if ( '' === $family['name'] && '' !== $hname ) {
			$family['name'] = $hname;
		}
		// An adult's email and phone win over ones on a child's row.
		if ( '' !== $email && ( '' === $family['email'] || ( 'adult' === $type && empty( $family['email_adult'] ) ) ) ) {
			$family['email']       = $email;
			$family['email_adult'] = 'adult' === $type;
		}
		if ( '' !== $phone && ( '' === $family['phone'] || ( 'adult' === $type && empty( $family['phone_adult'] ) ) ) ) {
			$family['phone']       = $phone;
			$family['phone_adult'] = 'adult' === $type;
		}
		$who = strtolower( $first . ' ' . $last );
		if ( ! isset( $family['people'][ $who ] ) ) {
			$family['people'][ $who ] = array(
				'first_name'  => mb_substr( $first, 0, 100 ),
				'last_name'   => mb_substr( $last, 0, 100 ),
				'member_type' => $type,
				'birthdate'   => $birth,
				'grade'       => $grade,
				'alerts'      => mb_substr( $cell( $row, 'alerts' ), 0, 255 ),
				'notes'       => mb_substr( $cell( $row, 'notes' ), 0, 1000 ),
			);
		}
		foreach ( preg_split( '/\s*[;|\n]\s*/', $cell( $row, 'pickups' ) ) as $entry ) {
			$pickup = chkm_import_parse_pickup( $entry );
			if ( '' !== $pickup['name'] ) {
				$family['pickups'][ strtolower( $pickup['name'] ) ] = $pickup;
			}
		}
		unset( $family );
	}
	$out = array();
	foreach ( $families as $family ) {
		if ( '' === $family['name'] ) {
			$last = '';
			foreach ( $family['people'] as $person ) {
				if ( '' !== $person['last_name'] && ( '' === $last || 'adult' === $person['member_type'] ) ) {
					$last = $person['last_name'];
					if ( 'adult' === $person['member_type'] ) {
						break;
					}
				}
			}
			$first = reset( $family['people'] );
			/* translators: %s: family name */
			$family['name'] = sprintf( __( '%s family', 'checkmate-checkin' ), '' !== $last ? $last : $first['first_name'] );
		}
		unset( $family['email_adult'], $family['phone_adult'] );
		$family['name']    = mb_substr( $family['name'], 0, 191 );
		$family['people']  = array_values( $family['people'] );
		$family['pickups'] = array_values( $family['pickups'] );
		$out[]             = $family;
	}
	return array(
		'families' => $out,
		'skipped'  => $skipped,
	);
}

/**
 * Totals for a plan, for the preview.
 *
 * @param array $plan From chkm_import_plan().
 * @return array{families: int, children: int, adults: int, pickups: int, skipped: int}
 */
function chkm_import_totals( array $plan ) {
	$t = array(
		'families' => count( $plan['families'] ),
		'children' => 0,
		'adults'   => 0,
		'pickups'  => 0,
		'skipped'  => count( $plan['skipped'] ),
	);
	foreach ( $plan['families'] as $family ) {
		foreach ( $family['people'] as $person ) {
			++$t[ 'child' === $person['member_type'] ? 'children' : 'adults' ];
		}
		$t['pickups'] += count( $family['pickups'] );
	}
	return $t;
}

// ---------------------------------------------------------------------------
// Database
// ---------------------------------------------------------------------------

/**
 * The household a family from a file is already in, if any: one the
 * importer can see in the People directory with the same email or phone,
 * or the household of the account that uses the family's email.
 *
 * @param array $family  A family from chkm_import_plan().
 * @param int   $user_id The person importing.
 * @return object|null Household row.
 */
function chkm_import_match_household( array $family, $user_id ) {
	global $wpdb;
	if ( '' === $family['email'] && '' === $family['phone'] ) {
		return null;
	}
	$homes = chkm_table( 'households' );
	$scope = chkm_household_scope_sql( chkm_household_workspace_ids( (int) $user_id ), (int) $user_id, $wpdb->prefix . 'chkm_' );
	// Phones match on their last ten digits, so +1 512 555 0142 is 512-555-0142.
	$digits = ltrim( $family['phone'], '+' );
	$tail   = strlen( $digits ) > 10 ? substr( $digits, -10 ) : $digits;
	$sql    = "SELECT h.* FROM {$homes} h WHERE {$scope} AND ( ( %s <> '' AND LOWER(h.email) = %s ) OR ( %s <> '' AND RIGHT(h.phone, %d) = %s ) ) ORDER BY IF(LOWER(h.email) = %s, 0, 1), h.id ASC LIMIT 1";
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from chkm_table(); $scope holds integers only.
	$found = $wpdb->get_row( $wpdb->prepare( $sql, $family['email'], $family['email'], $tail, strlen( $tail ), $tail, $family['email'] ) );
	if ( $found ) {
		return $found;
	}
	if ( '' !== $family['email'] ) {
		$account = get_user_by( 'email', $family['email'] );
		$home    = $account ? chkm_get_household_for_user( $account->ID ) : null;
		if ( $home && empty( $home->practice_ws ) ) {
			return $home;
		}
	}
	return null;
}

/**
 * Tie a household to a workspace, so the workspace's People directory shows it.
 *
 * @param int $household_id Household id.
 * @param int $workspace_id Workspace id.
 */
function chkm_add_household_to_workspace( $household_id, $workspace_id ) {
	global $wpdb;
	$table = chkm_table( 'household_workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (household_id, workspace_id, added_by, created_at) VALUES (%d, %d, %d, %s)", absint( $household_id ), absint( $workspace_id ), get_current_user_id(), current_time( 'mysql', true ) ) );
}

/**
 * Import a plan into a workspace. New households are created; for one that
 * already exists, people and pickups it lacks are added, and a blank email,
 * phone, date of birth, grade or alert is filled in. Nothing it already has
 * is changed. A household whose email belongs to an account with no
 * household yet becomes that account's.
 *
 * A family may name its household already (household_id, from a sync's
 * link); otherwise it is matched by email or phone.
 *
 * @param array      $plan         From chkm_import_plan().
 * @param int        $workspace_id Workspace id.
 * @param array|null $ids          Filled with each family's key => household id.
 * @return array{created: int, updated: int, people: int, pickups: int, linked: int}
 */
function chkm_import_run( array $plan, $workspace_id, &$ids = null ) {
	global $wpdb;
	$me    = get_current_user_id();
	$today = chkm_site_today();
	$stats = array(
		'created' => 0,
		'updated' => 0,
		'people'  => 0,
		'pickups' => 0,
		'linked'  => 0,
	);
	$ids = array();
	foreach ( $plan['families'] as $fkey => $family ) {
		$home = ! empty( $family['household_id'] ) ? chkm_get_household( (int) $family['household_id'] ) : null;
		$home = $home ? $home : chkm_import_match_household( $family, $me );
		if ( $home ) {
			$id   = (int) $home->id;
			$fill = array();
			if ( '' === (string) $home->email && '' !== $family['email'] ) {
				$fill['email'] = $family['email'];
			}
			if ( '' === (string) $home->phone && '' !== $family['phone'] ) {
				$fill['phone'] = $family['phone'];
			}
			if ( $fill ) {
				$wpdb->update( chkm_table( 'households' ), array_merge( $fill, array( 'updated_at' => current_time( 'mysql', true ) ) ), array( 'id' => $id ) );
			}
		} else {
			$id = (int) chkm_create_household(
				array(
					'household_name' => $family['name'],
					'email'          => $family['email'],
					'phone'          => $family['phone'],
					'contact_method' => '' === $family['email'] && '' !== $family['phone'] ? 'phone' : 'email',
				)
			);
			if ( ! $id ) {
				continue;
			}
		}
		chkm_add_household_to_workspace( $id, $workspace_id );
		$ids[ $fkey ] = $id;
		$changed      = false;

		$known = array();
		foreach ( chkm_get_household_members( $id ) as $member ) {
			$known[ strtolower( $member->first_name . ' ' . $member->last_name ) ] = $member;
		}
		foreach ( $family['people'] as $person ) {
			$who = strtolower( $person['first_name'] . ' ' . $person['last_name'] );
			if ( isset( $known[ $who ] ) ) {
				$member = $known[ $who ];
				$fill   = array();
				if ( empty( $member->birthdate ) && null !== $person['birthdate'] ) {
					$fill['birthdate'] = $person['birthdate'];
				}
				if ( ( null === $member->grade || '' === (string) $member->grade ) && null !== $person['grade'] ) {
					$fill['grade'] = $person['grade'];
				}
				if ( '' === (string) $member->alerts && '' !== $person['alerts'] ) {
					$fill['alerts'] = $person['alerts'];
				}
				if ( $fill ) {
					chkm_update_household_member( (int) $member->id, $fill );
					$changed = true;
				}
				continue;
			}
			$now = current_time( 'mysql', true );
			$ok  = $wpdb->insert(
				chkm_table( 'members' ),
				array(
					'household_id' => $id,
					'member_type'  => $person['member_type'],
					'first_name'   => sanitize_text_field( $person['first_name'] ),
					'last_name'    => sanitize_text_field( $person['last_name'] ),
					'birthdate'    => null !== $person['birthdate'] ? chkm_sanitize_birthdate( $person['birthdate'], $today ) : null,
					'grade'        => $person['grade'],
					'alerts'       => sanitize_text_field( $person['alerts'] ),
					'notes'        => sanitize_textarea_field( $person['notes'] ),
					'active'       => 1,
					'created_at'   => $now,
					'updated_at'   => $now,
				)
			);
			if ( $ok ) {
				++$stats['people'];
				$changed = true;
			}
		}

		$have = array();
		foreach ( chkm_get_authorized_adults( $id ) as $adult ) {
			$have[ strtolower( $adult->name ) ] = true;
		}
		foreach ( $family['pickups'] as $pickup ) {
			if ( isset( $have[ strtolower( $pickup['name'] ) ] ) ) {
				continue;
			}
			if ( chkm_add_authorized_adult( $id, $pickup ) ) {
				++$stats['pickups'];
				$changed = true;
			}
		}

		if ( $home ) {
			$stats['updated'] += $changed ? 1 : 0;
		} else {
			++$stats['created'];
		}
		$owner = $home ? (int) $home->owner_user_id : 0;
		if ( ! $owner && '' !== $family['email'] ) {
			$account = get_user_by( 'email', $family['email'] );
			// Only an account whose email is confirmed: an unconfirmed one may have been made by someone else.
			if ( $account && ! get_user_meta( $account->ID, 'chkm_unverified', true ) && ! chkm_get_household_for_user( $account->ID ) ) {
				chkm_set_household_owner( $id, $account->ID );
				++$stats['linked'];
			}
		}
	}
	chkm_log( 'families_imported', $workspace_id, 'workspace', $workspace_id, $stats );
	return $stats;
}

/**
 * When someone's email is confirmed and they have no household yet, give
 * them the imported household that carries their email, if exactly one
 * has no owner. Called from chkm_link_pending_pickups().
 *
 * @param WP_User $user The user.
 * @return int Household id claimed, or 0.
 */
function chkm_claim_imported_household( $user ) {
	global $wpdb;
	if ( ! $user || '' === (string) $user->user_email || chkm_get_household_for_user( $user->ID ) ) {
		return 0;
	}
	$homes = chkm_table( 'households' );
	$links = chkm_table( 'household_workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT h.id FROM {$homes} h WHERE h.owner_user_id IS NULL AND h.practice_ws = 0 AND LOWER(h.email) = %s AND h.id IN (SELECT household_id FROM {$links}) LIMIT 2", strtolower( $user->user_email ) ) );
	if ( 1 !== count( $ids ) ) {
		return 0;
	}
	chkm_set_household_owner( (int) $ids[0], $user->ID );
	chkm_log( 'household_claimed', null, 'household', (int) $ids[0], array( 'user' => $user->ID ) );
	return (int) $ids[0];
}
