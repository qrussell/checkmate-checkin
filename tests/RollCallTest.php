<?php
use PHPUnit\Framework\TestCase;

class RollCallTest extends TestCase {
	public function test_missing_are_those_neither_ticked_nor_checked_out() {
		$people = [
			[ 'id' => 1, 'name' => 'Leo', 'room' => 'Nursery', 'out_at' => '' ],
			[ 'id' => 2, 'name' => 'Sofia', 'room' => 'Nursery', 'out_at' => '' ],
			[ 'id' => 3, 'name' => 'Ana', 'room' => 'Elementary', 'out_at' => '2026-12-27 10:02:00' ],
		];
		$tally  = chkm_rollcall_tally( $people, [ 1 => 'Sam' ] );
		$this->assertSame( 3, $tally['expected'] );
		$this->assertSame( 2, $tally['accounted'], 'ticked, or left with their family' );
		$this->assertSame( [ 'Sofia' ], array_column( $tally['missing'], 'name' ) );
		$this->assertSame( 0, chkm_rollcall_tally( [], [] )['expected'] );
	}
}
