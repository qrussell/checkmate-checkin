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
}
