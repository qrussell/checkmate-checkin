<?php
use PHPUnit\Framework\TestCase;

final class SlipsTest extends TestCase {

	public function test_use_sample_fills_only_an_empty_field() {
		$this->assertSame( 'Sample', chkm_text_or_sample( [ 'slip_text' => '  ', 'slip_use_sample' => '1' ], 'slip_text', 'slip_use_sample', 'Sample' ) );
		$this->assertSame( 'Mine', chkm_text_or_sample( [ 'slip_text' => 'Mine', 'slip_use_sample' => '1' ], 'slip_text', 'slip_use_sample', 'Sample' ) );
		$this->assertSame( '', chkm_text_or_sample( [ 'slip_text' => '' ], 'slip_text', 'slip_use_sample', 'Sample' ) );
		$this->assertSame( chkm_normalize_sample( "A?\nB? | no" ), chkm_normalize_sample( " A?  \r\n  B? | no\n" ) );
	}

	public function test_slip_text_and_hash_ignore_spacing() {
		$this->assertSame( '', chkm_event_slip( (object) [ 'slip_text' => "  \n " ] ) );
		$this->assertSame( '', chkm_event_slip( (object) [] ) );
		$this->assertSame( 'I agree.', chkm_event_slip( (object) [ 'slip_text' => " I agree.\n" ] ) );
		$this->assertSame( chkm_slip_hash( "I agree to\nthe trip." ), chkm_slip_hash( '  I agree to   the trip. ' ) );
		$this->assertNotSame( chkm_slip_hash( 'I agree to the trip.' ), chkm_slip_hash( 'I agree to the trip and the pool.' ) );
		$this->assertSame( 40, strlen( chkm_slip_hash( 'x' ) ) );
	}

	public function test_only_children_without_a_slip_on_file_need_one() {
		$people = [
			[ 'member_type' => 'adult', 'member_id' => 1 ],
			[ 'member_type' => 'child', 'member_id' => 2 ],
			[ 'member_type' => 'child', 'member_id' => 3 ],
			[ 'member_type' => 'child' ], // A guest child: no record, asked every time.
		];
		$this->assertSame( [ 1, 2, 3 ], chkm_slip_needed_for( $people, [] ) );
		$this->assertSame( [ 2, 3 ], chkm_slip_needed_for( $people, [ 2 ] ) );
		$this->assertSame( [ 3 ], chkm_slip_needed_for( $people, [ 2, 3 ] ) );
		$this->assertSame( [], chkm_slip_needed_for( [ [ 'member_type' => 'adult' ] ], [] ) );
	}

	public function test_household_list_children_for_the_form() {
		$people = [
			5 => [ 'first_name' => 'Ava', 'last_name' => 'Lee', 'member_type' => 'child', 'member_id' => 5 ],
			6 => [ 'first_name' => 'Ben', 'last_name' => 'Lee', 'member_type' => 'child', 'member_id' => 6 ],
			7 => [ 'first_name' => 'Kim', 'last_name' => 'Lee', 'member_type' => 'adult', 'member_id' => 7 ],
		];
		$this->assertSame( [ 5 => 'Ava Lee', 6 => 'Ben Lee' ], chkm_slip_children( $people, [] ) );
		$this->assertSame( [ 6 => 'Ben Lee' ], chkm_slip_children( $people, [ 5 => (object) [] ] ), 'Children already here are left out.' );
		$people[8] = [ 'first_name' => 'Cy', 'last_name' => 'Lee', 'member_type' => 'child', 'member_id' => 0 ];
		$this->assertNull( chkm_slip_children( $people, [] ), 'A child without a record is asked every time.' );
	}

	public function test_who_s_here_label() {
		$sig = (object) [
			'signer_name' => 'Kim Lee',
			'signed_at'   => '2026-12-13 15:00:00',
		];
		$this->assertStringStartsWith( 'Permission slip signed by Kim Lee', chkm_slip_label( (object) [ 'slip' => 'on_file' ], $sig )['text'] );
		$this->assertFalse( chkm_slip_label( (object) [ 'slip' => 'signed' ] )['missing'] );
		$this->assertFalse( chkm_slip_label( (object) [ 'slip' => 'staff' ] )['missing'] );
		$this->assertTrue( chkm_slip_label( (object) [ 'slip' => '' ] )['missing'] );
	}

	public function test_event_keeps_slip_text_without_tags_and_capped() {
		$tz    = new DateTimeZone( 'UTC' );
		$event = chkm_sanitize_event( [ 'title' => 'Trip', 'slip_text' => " <b>I agree</b> to the trip.\nSigned below. " ], $tz );
		$this->assertSame( "I agree to the trip.\nSigned below.", $event['slip_text'] );
		$long = chkm_sanitize_event( [ 'title' => 'Trip', 'slip_text' => str_repeat( 'é', 5000 ) ], $tz );
		$this->assertSame( 4000, mb_strlen( $long['slip_text'] ) );
	}
}
