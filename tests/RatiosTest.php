<?php
use PHPUnit\Framework\TestCase;

final class RatiosTest extends TestCase {

	private static function room( $ratio, $least ) {
		return (object) [
			'ratio'     => $ratio,
			'min_staff' => $least,
		];
	}

	public function test_room_ids_are_read_from_their_stored_list() {
		$this->assertSame( [ 3, 7 ], chkm_parse_room_ids( '3,7,3,0,x' ) );
		$this->assertSame( [], chkm_parse_room_ids( '' ) );
	}

	public function test_room_limit_allows_own_rooms_and_own_family_only() {
		$this->assertTrue( chkm_room_limit_allows( [], 5 ), 'No limit: every room.' );
		$this->assertTrue( chkm_room_limit_allows( [ 3, 7 ], 7 ) );
		$this->assertTrue( chkm_room_limit_allows( [ 3, 7 ], '3' ) );
		$this->assertFalse( chkm_room_limit_allows( [ 3, 7 ], 5 ), 'Another room is out.' );
		$this->assertFalse( chkm_room_limit_allows( [ 3, 7 ], 0 ), 'A child with no room is out too.' );
		$this->assertTrue( chkm_room_limit_allows( [ 3, 7 ], 5, true ), 'A volunteer still picks up their own child.' );
	}

	public function test_adults_needed_follow_ratio_and_minimum() {
		$this->assertSame( 0, chkm_room_staff_needed( self::room( 4, 2 ), 0 ), 'No children, no adults needed.' );
		$this->assertSame( 2, chkm_room_staff_needed( self::room( 4, 2 ), 1 ), 'Two-adult rule.' );
		$this->assertSame( 2, chkm_room_staff_needed( self::room( 4, 2 ), 8 ) );
		$this->assertSame( 3, chkm_room_staff_needed( self::room( 4, 2 ), 9 ) );
		$this->assertSame( 3, chkm_room_staff_needed( self::room( 4, null ), 9 ) );
		$this->assertSame( 0, chkm_room_staff_needed( self::room( null, null ), 9 ) );
		$this->assertSame( '1 adult for every 4 children, at least 2 adults', chkm_room_ratio_text( self::room( 4, 2 ) ) );
		$this->assertSame( '', chkm_room_ratio_text( self::room( null, null ) ) );
	}

	public function test_ratio_status_counts_children_and_adults_per_room() {
		$rooms = [
			1 => self::room( 4, 2 ),
			2 => self::room( null, null ),
		];
		$open  = [
			(object) [ 'room_id' => 1, 'member_type' => 'child' ],
			(object) [ 'room_id' => 1, 'member_type' => 'child' ],
			(object) [ 'room_id' => 1, 'member_type' => 'adult' ],
			(object) [ 'room_id' => 2, 'member_type' => 'child' ],
			(object) [ 'room_id' => null, 'member_type' => 'child' ],
		];
		$out   = chkm_room_ratio_status( $rooms, $open, [ 1 => [ 9 => 'Jordan Lee' ] ] );
		$this->assertSame( 2, $out[1]['children'] );
		$this->assertSame( 3, $out[1]['here'] );
		$this->assertSame( [ 'Jordan Lee' ], $out[1]['staff'] );
		$this->assertSame( 2, $out[1]['needed'] );
		$this->assertSame( 1, $out[1]['short'] );
		$this->assertSame( 0, $out[2]['short'] );
		$this->assertSame( 'Nursery needs 1 more adult (2 children, 1 adults).', chkm_short_room_text( [ 'name' => 'Nursery', 'short' => 1, 'children' => 2, 'adults' => 1 ] ) );
	}

	public function test_rooms_keep_ratio_and_minimum() {
		$room = chkm_sanitize_room( [ 'name' => 'Nursery', 'ratio' => '4', 'min_staff' => '2' ] );
		$this->assertSame( 4, $room['ratio'] );
		$this->assertSame( 2, $room['min_staff'] );
		$room = chkm_sanitize_room( [ 'name' => 'Nursery', 'ratio' => '', 'min_staff' => '0' ] );
		$this->assertNull( $room['ratio'] );
		$this->assertNull( $room['min_staff'] );
		$this->assertContains( 'room_staff', chkm_table_names() );
		$sql = implode( "\n", chkm_schema( 'wp_', '' ) );
		$this->assertStringContainsString( "room_ids varchar(255) NOT NULL DEFAULT ''", $sql );
	}
}
