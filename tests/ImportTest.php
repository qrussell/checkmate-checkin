<?php
use PHPUnit\Framework\TestCase;

final class ImportTest extends TestCase {

	const TODAY = '2026-12-13';

	public function test_csv_is_read_with_bom_quotes_line_breaks_and_other_separators() {
		$csv = "\xEF\xBB\xBFFirst Name,Last Name,Notes\r\nAva,\"Lee, Jr\",\"two\nlines\"\r\n\r\n,,\r\nNoah,Diaz,\"say \"\"hi\"\"\"\r\n";
		$out = chkm_import_parse_csv( $csv );
		$this->assertSame( '', $out['error'] );
		$this->assertSame( [ 'First Name', 'Last Name', 'Notes' ], $out['headers'] );
		$this->assertSame( [ [ 'Ava', 'Lee, Jr', "two\nlines" ], [ 'Noah', 'Diaz', 'say "hi"' ] ], $out['rows'] );

		$semi = chkm_import_parse_csv( "First;Last\nAva;Lee\n" );
		$this->assertSame( [ [ 'Ava', 'Lee' ] ], $semi['rows'] );
		$tab = chkm_import_parse_csv( "First\tLast\tPhone\nAva\tLee\t'+15551234567\n" );
		$this->assertSame( [ [ 'Ava', 'Lee', '+15551234567' ] ], $tab['rows'] );

		// Short rows are padded, Windows-1252 text becomes UTF-8.
		$latin = chkm_import_parse_csv( "First,Last\nJos\xE9\n" );
		$this->assertSame( [ [ 'José', '' ] ], $latin['rows'] );

		$this->assertSame( 'empty', chkm_import_parse_csv( "First,Last\n" )['error'] );
		$this->assertSame( 'empty', chkm_import_parse_csv( '' )['error'] );
		$this->assertSame( 'too_many_rows', chkm_import_parse_csv( "First\n" . str_repeat( "x\n", CHKM_IMPORT_MAX_ROWS + 1 ) )['error'] );
	}

	public function test_mapping_is_guessed_for_planning_center_kidcheck_and_checkmate() {
		$pco = [ 'Person ID', 'First Name', 'Nickname', 'Last Name', 'Birthdate', 'Grade', 'Child', 'Medical Notes', 'Home Email', 'Work Email', 'Mobile Phone Number', 'Home Phone Number', 'Household ID', 'Household Name' ];
		$map = chkm_import_guess_mapping( $pco );
		$this->assertSame( 12, $map['family'] );
		$this->assertSame( 13, $map['household_name'] );
		$this->assertSame( 1, $map['first_name'] );
		$this->assertSame( 3, $map['last_name'] );
		$this->assertSame( 6, $map['type'] );
		$this->assertSame( 7, $map['alerts'] );
		$this->assertSame( 8, $map['email'] );
		$this->assertSame( 10, $map['phone'] );
		$this->assertArrayNotHasKey( 'full_name', $map );

		$kc  = [ 'Guardian ID', 'IsGuardian', 'First Name', 'Last Name', 'Birth Date', 'Email', 'Cell Phone', 'Allergies' ];
		$map = chkm_import_guess_mapping( $kc );
		$this->assertSame( 0, $map['family'] );
		$this->assertSame( 1, $map['type'] );
		$this->assertSame( 4, $map['birthdate'] );
		$this->assertSame( 6, $map['phone'] );
		$this->assertSame( 7, $map['alerts'] );

		$own = [ 'Household', 'Household code', 'Owner account', 'Email', 'Phone', 'Contact by', 'First name', 'Last name', 'Type', 'Date of birth', 'Grade', 'Alerts', 'Notes', 'Authorized adults', 'Not allowed to pick up' ];
		$map = chkm_import_guess_mapping( $own );
		$this->assertSame( 1, $map['family'] );
		$this->assertSame( 0, $map['household_name'] );
		$this->assertSame( 8, $map['type'] );
		$this->assertSame( 13, $map['pickups'] );

		$this->assertSame( [ 'full_name' => 0 ], chkm_import_guess_mapping( [ 'Name', 'Shoe size' ] ) );
	}

	public function test_dates_grades_and_types() {
		$this->assertSame( '2018-04-05', chkm_import_parse_date( '2018-04-05', self::TODAY ) );
		$this->assertSame( '2018-04-05', chkm_import_parse_date( '4/5/2018', self::TODAY ) );
		$this->assertSame( '2018-04-05', chkm_import_parse_date( '04/05/18', self::TODAY ) );
		$this->assertSame( '1985-04-05', chkm_import_parse_date( '04/05/85', self::TODAY ) );
		$this->assertSame( '2018-04-05', chkm_import_parse_date( '2018-04-05T00:00:00Z', self::TODAY ) );
		$this->assertSame( '2018-04-05', chkm_import_parse_date( '4/5/2018 12:00:00 AM', self::TODAY ) );
		$this->assertSame( '2018-04-05', chkm_import_parse_date( 'April 5, 2018', self::TODAY ) );
		$this->assertNull( chkm_import_parse_date( '2/30/2018', self::TODAY ) );
		$this->assertNull( chkm_import_parse_date( '2030-01-01', self::TODAY ) );
		$this->assertNull( chkm_import_parse_date( 'soon', self::TODAY ) );

		$this->assertSame( 0, chkm_import_parse_grade( 'K' ) );
		$this->assertSame( 0, chkm_import_parse_grade( 'Kindergarten' ) );
		$this->assertSame( 0, chkm_import_parse_grade( '0' ) );
		$this->assertSame( -1, chkm_import_parse_grade( 'Pre-K' ) );
		$this->assertSame( -2, chkm_import_parse_grade( 'Preschool' ) );
		$this->assertSame( 3, chkm_import_parse_grade( '3rd Grade' ) );
		$this->assertSame( 3, chkm_import_parse_grade( 'Grade 3' ) );
		$this->assertSame( 1, chkm_import_parse_grade( '1st' ) );
		$this->assertSame( 12, chkm_import_parse_grade( '12' ) );
		$this->assertNull( chkm_import_parse_grade( '13' ) );
		$this->assertNull( chkm_import_parse_grade( 'college' ) );

		$this->assertSame( 'child', chkm_import_member_type( 'true', 'Child', null, null, self::TODAY ) );
		$this->assertSame( 'adult', chkm_import_member_type( 'false', 'Child', '2018-01-01', null, self::TODAY ) );
		$this->assertSame( 'adult', chkm_import_member_type( 'True', 'IsGuardian', null, null, self::TODAY ) );
		$this->assertSame( 'child', chkm_import_member_type( 'False', 'IsGuardian', null, null, self::TODAY ) );
		$this->assertSame( 'child', chkm_import_member_type( 'Student', 'Role', null, null, self::TODAY ) );
		$this->assertSame( 'adult', chkm_import_member_type( 'Primary Contact', 'Household Role', null, null, self::TODAY ) );
		$this->assertSame( 'child', chkm_import_member_type( '', '', '2015-06-01', null, self::TODAY ) );
		$this->assertSame( 'adult', chkm_import_member_type( '', '', '1990-06-01', null, self::TODAY ) );
		$this->assertSame( 'adult', chkm_import_member_type( '', '', '2008-12-13', null, self::TODAY ) );
		$this->assertSame( 'child', chkm_import_member_type( '', '', '2008-12-14', null, self::TODAY ) );
		$this->assertSame( 'child', chkm_import_member_type( '', '', null, 4, self::TODAY ) );
		$this->assertSame( 'adult', chkm_import_member_type( '', '', null, null, self::TODAY ) );
	}

	public function test_pickups_are_read_from_checkmates_export_format() {
		$this->assertSame(
			[
				'name'         => 'Rosa Diaz',
				'relationship' => 'Grandmother',
				'phone'        => '+1 555 123 4567',
			],
			chkm_import_parse_pickup( 'Rosa Diaz (Grandmother) +1 555 123 4567' )
		);
		$this->assertSame( 'Uncle Bob', chkm_import_parse_pickup( 'Uncle Bob' )['name'] );
	}

	public function test_rows_become_households() {
		$headers = [ 'Household ID', 'First Name', 'Last Name', 'Child', 'Birthdate', 'Grade', 'Email', 'Mobile Phone', 'Allergies', 'Pickups' ];
		$rows    = [
			[ '10', 'Maria', 'Diaz', 'false', '', '', 'MARIA@example.com', '555-000-1111', '', 'Rosa Diaz (Grandmother); Tío Juan' ],
			[ '10', 'Ana', 'Diaz', 'true', '3/2/2019', 'Pre-K', 'kidmail@example.com', '', 'Peanuts', '' ],
			[ '10', 'Ana', 'Diaz', 'true', '', '', '', '', '', 'Rosa Diaz (Grandmother)' ],
			[ '11', '', '', '', '', '', '', '', '', '' ],
			[ '', 'Sam', 'Okafor', '', '1988-01-01', '', 'sam@example.com', '', '', '' ],
			[ '', 'Tobi', 'Okafor', '', '2020-01-01', '', 'sam@example.com', '', '', '' ],
		];
		$plan = chkm_import_plan( $rows, $headers, chkm_import_guess_mapping( $headers ), self::TODAY );
		$this->assertSame( [ [ 'row' => 5, 'reason' => 'no_name' ] ], $plan['skipped'] );
		$this->assertCount( 2, $plan['families'] );

		$diaz = $plan['families'][0];
		$this->assertSame( 'Diaz family', $diaz['name'] );
		$this->assertSame( 'maria@example.com', $diaz['email'], "The adult's email wins over a child's." );
		$this->assertSame( [ 2, 3, 4 ], $diaz['rows'] );
		$this->assertCount( 2, $diaz['people'] );
		$this->assertSame( 'adult', $diaz['people'][0]['member_type'] );
		$this->assertSame( 'child', $diaz['people'][1]['member_type'] );
		$this->assertSame( '2019-03-02', $diaz['people'][1]['birthdate'] );
		$this->assertSame( -1, $diaz['people'][1]['grade'] );
		$this->assertSame( 'Peanuts', $diaz['people'][1]['alerts'] );
		$this->assertSame( [ 'Rosa Diaz', 'Tío Juan' ], array_column( $diaz['pickups'], 'name' ) );

		$okafor = $plan['families'][1];
		$this->assertSame( 'Okafor family', $okafor['name'] );
		$this->assertSame( [ 'adult', 'child' ], array_column( $okafor['people'], 'member_type' ) );

		$this->assertSame(
			[
				'families' => 2,
				'children' => 2,
				'adults'   => 2,
				'pickups'  => 2,
				'skipped'  => 1,
			],
			chkm_import_totals( $plan )
		);
	}

	public function test_full_names_are_split_and_households_named_from_their_column() {
		$headers = [ 'Name', 'Family' ];
		$rows    = [ [ 'Jordan Lee', 'The Lees' ], [ 'Lee, Sky', 'The Lees' ], [ 'Prince', '' ] ];
		$plan    = chkm_import_plan( $rows, $headers, chkm_import_guess_mapping( $headers ), self::TODAY );
		$this->assertSame( 'The Lees', $plan['families'][0]['name'] );
		$this->assertSame( [ 'Jordan', 'Sky' ], array_column( $plan['families'][0]['people'], 'first_name' ) );
		$this->assertSame( [ 'Lee', 'Lee' ], array_column( $plan['families'][0]['people'], 'last_name' ) );
		$this->assertSame( 'Prince family', $plan['families'][1]['name'] );
	}

	public function test_imported_households_are_in_the_people_directory_scope() {
		$sql = chkm_household_scope_sql( [ 4 ], 9, 'wp_chkm_' );
		$this->assertStringContainsString( 'household_id FROM wp_chkm_household_workspaces WHERE workspace_id IN (4)', $sql );
		$this->assertContains( 'household_workspaces', chkm_table_names() );
	}
}
