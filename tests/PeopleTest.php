<?php
use PHPUnit\Framework\TestCase;

final class PeopleTest extends TestCase {

	public function test_csv_cells_are_quoted_and_cannot_run_formulas() {
		$this->assertSame( 'plain', chkm_csv_cell( 'plain' ) );
		$this->assertSame( '"a,b"', chkm_csv_cell( 'a,b' ) );
		$this->assertSame( '"say ""hi"""', chkm_csv_cell( 'say "hi"' ) );
		$this->assertSame( "\"two\nlines\"", chkm_csv_cell( "two\nlines" ) );
		$this->assertSame( "'=HYPERLINK(1)", chkm_csv_cell( '=HYPERLINK(1)' ) );
		$this->assertSame( "'+1", chkm_csv_cell( '+1' ) );
		$this->assertSame( "'@SUM", chkm_csv_cell( '@SUM' ) );
		$this->assertSame( "\"'=1,2\"", chkm_csv_cell( '=1,2' ) );
		$this->assertSame( '7', chkm_csv_cell( 7 ) );
		$this->assertSame( "a,\"b,c\",\r\n", chkm_csv_line( [ 'a', 'b,c', '' ] ) );
	}

	public function test_people_directory_is_scoped_to_ones_workspaces() {
		$sql = chkm_household_scope_sql( [ 4, '7', 0 ], 9, 'wp_chkm_' );
		$this->assertStringStartsWith( 'h.practice_ws = 0 AND (h.created_by = 9 OR ', $sql );
		$this->assertSame( 6, substr_count( $sql, 'workspace_id IN (4,7)' ) );
		$this->assertStringContainsString( 'wp_chkm_authorized_adults WHERE co_parent = 1', $sql );
		$this->assertStringContainsString( 'h.owner_user_id IN (SELECT user_id FROM wp_chkm_workspace_people WHERE workspace_id IN (4,7))', $sql );
		$this->assertStringContainsString( 'wp_chkm_registrations', $sql );
		$this->assertStringContainsString( 'wp_chkm_attendance', $sql );
		$none = chkm_household_scope_sql( [], 9, 'wp_chkm_; DROP' );
		$this->assertStringContainsString( 'workspace_id IN (0)', $none );
		$this->assertStringNotContainsString( ';', $none );
		$this->assertStringContainsString( 'created_by bigint(20) unsigned DEFAULT NULL,', implode( "
", chkm_schema( 'wp_', '' ) ) );
	}

	public function test_workspace_ties_cover_one_workspace_without_creator_clause() {
		$sql = chkm_household_ties_sql( [ 5 ], 'wp_chkm_' );
		$this->assertSame( 6, substr_count( $sql, 'workspace_id IN (5)' ) );
		$this->assertStringNotContainsString( 'created_by', $sql );
		$this->assertStringStartsWith( '(', $sql );
		$this->assertStringEndsWith( ')', $sql );
	}
}
