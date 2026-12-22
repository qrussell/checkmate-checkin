<?php
/**
 * A new family code made by hand: logged, and the family's other parents
 * get the new code by email.
 */
final class FamilyCodeChangeTest extends CHKM_Integration_TestCase {

	/**
	 * Addresses of every mail sent so far.
	 *
	 * @return string[]
	 */
	private function mailed_to() {
		$to = array();
		foreach ( $this->sent_mail() as $mail ) {
			foreach ( (array) $mail['to'] as $address ) {
				$to[] = strtolower( is_array( $address ) ? $address[0] : $address );
			}
		}
		sort( $to );
		return $to;
	}

	/**
	 * A family with an owner and a co-parent, both with accounts.
	 *
	 * @return array{id: int, owner: int, coparent: int}
	 */
	private function two_parent_family() {
		global $wpdb;
		$owner    = self::factory()->user->create(
			array(
				'user_email'   => 'maria@example.org',
				'display_name' => 'Maria Diaz',
			)
		);
		$coparent = self::factory()->user->create( array( 'user_email' => 'jose@example.org' ) );
		$family   = $this->make_household( array( 'Leo' ), $owner );
		$wpdb->insert(
			chkm_table( 'authorized_adults' ),
			array(
				'household_id' => $family['id'],
				'user_id'      => $coparent,
				'co_parent'    => 1,
				'created_at'   => current_time( 'mysql', true ),
			)
		);
		return array(
			'id'       => $family['id'],
			'owner'    => $owner,
			'coparent' => $coparent,
		);
	}

	public function test_parent_change_is_logged_and_other_parents_are_emailed() {
		$family = $this->two_parent_family();
		wp_set_current_user( $family['owner'] );
		$old = chkm_get_household( $family['id'] )->household_code;

		$new = chkm_regenerate_household_code( $family['id'] );
		$this->assertNotSame( $old, $new );
		$this->assertTrue( chkm_family_code_changed( $family['id'], 'family' ) );

		// The family email and the co-parent, never the parent who made it.
		$this->assertSame( array( 'diaz@example.org', 'jose@example.org' ), $this->mailed_to() );
		$mail = $this->sent_mail()[0];
		$this->assertStringContainsString( $new, $mail['body'] );
		$this->assertStringContainsString( 'Maria Diaz made a new family code', $mail['body'] );
		$this->assertStringNotContainsString( $old, $mail['body'] );

		$history = chkm_family_code_history( $family['id'] );
		$this->assertCount( 1, $history );
		$this->assertSame( (string) $family['owner'], (string) $history[0]->user_id );
		$this->assertSame( array( 'by' => 'family' ), json_decode( $history[0]->details, true ) );
		$this->assertNull( $history[0]->workspace_id );
	}

	public function test_admin_change_emails_every_parent() {
		$family = $this->two_parent_family();
		$admin  = self::factory()->user->create( array( 'user_email' => 'office@example.org' ) );
		wp_set_current_user( $admin );

		chkm_regenerate_household_code( $family['id'] );
		chkm_family_code_changed( $family['id'], 'admin' );

		$this->assertSame( array( 'diaz@example.org', 'jose@example.org', 'maria@example.org' ), $this->mailed_to() );
		$this->assertStringContainsString( 'An organizer at', $this->sent_mail()[0]['body'] );
		$this->assertSame( array( 'by' => 'admin' ), json_decode( chkm_family_code_history( $family['id'] )[0]->details, true ) );
	}

	public function test_no_mail_when_nobody_else_to_tell() {
		global $wpdb;
		$owner  = self::factory()->user->create( array( 'user_email' => 'solo@example.org' ) );
		$family = $this->make_household( array( 'Mia' ), $owner );
		$wpdb->update( chkm_table( 'households' ), array( 'email' => 'solo@example.org' ), array( 'id' => $family['id'] ) );
		wp_set_current_user( $owner );

		chkm_regenerate_household_code( $family['id'] );
		$this->assertFalse( chkm_family_code_changed( $family['id'], 'family' ) );
		$this->assertSame( array(), $this->mailed_to() );
		$this->assertCount( 1, chkm_family_code_history( $family['id'] ), 'still logged' );
	}
}
