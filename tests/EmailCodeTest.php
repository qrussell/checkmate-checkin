<?php
use PHPUnit\Framework\TestCase;

final class EmailCodeTest extends TestCase {

	public function test_codes_are_six_digits() {
		for ( $i = 0; $i < 50; $i++ ) {
			$this->assertMatchesRegularExpression( '/^\d{6}$/', chkm_email_code_generate() );
		}
	}

	public function test_typed_codes_keep_only_digits() {
		$this->assertSame( '123456', chkm_email_code_clean( ' 123 456 ' ) );
		$this->assertSame( '123456', chkm_email_code_clean( '123-4567' ) );
		$this->assertSame( '', chkm_email_code_clean( 'abc' ) );
	}

	public function test_code_decision() {
		$now  = 1000;
		$flow = [
			'code_hash' => hash( 'sha256', '042137' ),
			'expires'   => $now + 60,
			'tries'     => 0,
		];
		$this->assertSame( 'ok', chkm_email_code_decision( $flow, '042137', $now ) );
		$this->assertSame( 'wrong', chkm_email_code_decision( $flow, '042138', $now ) );
		$this->assertSame( 'wrong', chkm_email_code_decision( $flow, '42137', $now ) );
		$this->assertSame( 'expired', chkm_email_code_decision( $flow, '042137', $now + 61 ) );
		$this->assertSame( 'locked', chkm_email_code_decision( [ 'tries' => CHKM_EMAIL_CODE_TRIES ] + $flow, '042137', $now ) );
		// Nothing was sent (too many codes, or an account that signs in by password only): nothing matches.
		$this->assertSame( 'wrong', chkm_email_code_decision( [ 'code_hash' => '' ] + $flow, '042137', $now ) );
	}

	public function test_outcome_once_the_email_is_confirmed() {
		$this->assertSame( 'signin', chkm_email_code_outcome( true, true, false, 'invite', false ) );
		$this->assertSame( 'password_only', chkm_email_code_outcome( true, false, true, 'open', false ) );
		$this->assertSame( 'create', chkm_email_code_outcome( false, false, true, 'open', false ) );
		$this->assertSame( 'create', chkm_email_code_outcome( false, false, true, 'approval', false ) );
		$this->assertSame( 'need_name', chkm_email_code_outcome( false, false, false, 'open', false ) );
		$this->assertSame( 'closed', chkm_email_code_outcome( false, false, true, 'invite', false ) );
		$this->assertSame( 'create', chkm_email_code_outcome( false, false, true, 'invite', true ) );
	}

	public function test_family_rows_from_the_first_check_in() {
		list( $people, $error ) = chkm_parse_family_rows(
			[
				[ 'first_name' => ' Olivia ', 'last_name' => 'Hart', 'birthdate' => [ 'm' => '5', 'd' => '2', 'y' => '2019' ], 'grade' => '', 'alerts' => 'Peanut allergy' ],
				[ 'first_name' => '', 'last_name' => '' ],
				[ 'first_name' => 'Sam', 'birthdate' => '2099-01-01', 'grade' => '1' ],
				'junk',
			],
			'2026-12-13'
		);
		$this->assertSame( "Check Sam's date of birth: choose the month, day and year.", $error ); // In the future.
		$this->assertCount( 2, $people );
		$this->assertSame( [ 'first_name' => 'Olivia', 'last_name' => 'Hart', 'birthdate' => '2019-05-02', 'grade' => null, 'alerts' => 'Peanut allergy', 'room' => 0 ], $people[0] );
		$this->assertNull( $people[1]['birthdate'] );
		$this->assertSame( 1, $people[1]['grade'] );

		list( , $error ) = chkm_parse_family_rows( [ [ 'last_name' => 'Hart' ] ], '2026-12-13' );
		$this->assertNotSame( '', $error );
	}
}
