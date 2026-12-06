<?php
use PHPUnit\Framework\TestCase;

final class SecretUrlTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['chkm_test_options'] = [];
		$GLOBALS['wpdb']->rows        = [];
	}

	public function test_site_key_is_created_once_and_kept() {
		$key = chkm_get_secret_key();
		$this->assertTrue( chkm_is_well_formed_key( $key ) );
		$this->assertSame( $key, chkm_get_secret_key() );
	}

	public function test_only_the_current_site_key_matches() {
		$old = chkm_get_secret_key();
		$this->assertTrue( chkm_key_matches( $old ) );
		$new = chkm_regenerate_secret_key();
		$this->assertNotSame( $old, $new );
		$this->assertFalse( chkm_key_matches( $old ) );
		$this->assertTrue( chkm_key_matches( $new ) );
		$this->assertFalse( chkm_key_matches( '' ) );
	}

	public function test_urls_with_and_without_pretty_permalinks() {
		$key   = chkm_get_secret_key();
		$event = (object) [ 'secret_key' => str_repeat( 'E', CHKM_KEY_LENGTH ) ];
		update_option( 'permalink_structure', '/%postname%/' );
		$this->assertSame( 'https://example.org/checkmate/' . $key . '/', chkm_checkin_url() );
		$this->assertSame( 'https://example.org/checkmate/' . $event->secret_key . '/', chkm_event_url( $event ) );
		update_option( 'permalink_structure', '' );
		$this->assertSame( 'https://example.org/?chkm_key=' . $key, chkm_checkin_url() );
	}

	public function test_event_lookup_by_key_is_case_sensitive() {
		$key = 'Ab' . str_repeat( 'c', CHKM_KEY_LENGTH - 2 );
		$row = (object) [
			'id'         => 7,
			'secret_key' => $key,
		];

		$GLOBALS['wpdb']->rows = [ $row ];
		$this->assertSame( $row, chkm_get_event_by_key( $key ) );
		$this->assertStringContainsString( 'wp_chkm_events', $GLOBALS['wpdb']->last_query );

		// MySQL may return the row for a key that differs only in case.
		$GLOBALS['wpdb']->rows = [ $row ];
		$this->assertNull( chkm_get_event_by_key( strtoupper( $key ) ) );

		// Malformed keys never reach the database.
		$GLOBALS['wpdb']->last_query = null;
		$this->assertNull( chkm_get_event_by_key( 'short' ) );
		$this->assertNull( $GLOBALS['wpdb']->last_query );
	}

	public function test_schema_has_all_tables() {
		$sql = implode( "\n", chkm_schema( 'wp_', '' ) );
		foreach ( chkm_table_names() as $name ) {
			$this->assertStringContainsString( 'CREATE TABLE wp_chkm_' . $name . ' (', $sql );
		}
		$this->assertStringContainsString( 'UNIQUE KEY household_code', $sql );
		$this->assertStringContainsString( 'UNIQUE KEY secret_key', $sql );
		$this->assertCount( count( chkm_table_names() ), chkm_schema( 'wp_', '' ) );
	}
}
