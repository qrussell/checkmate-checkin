<?php
use PHPUnit\Framework\TestCase;

final class PrivacyTest extends TestCase {

	public function test_ip_ranges() {
		$this->assertTrue( chkm_ip_in_range( '10.1.2.3', '10.0.0.0/8' ) );
		$this->assertFalse( chkm_ip_in_range( '11.1.2.3', '10.0.0.0/8' ) );
		$this->assertTrue( chkm_ip_in_range( '192.168.1.5', '192.168.1.5' ) );
		$this->assertFalse( chkm_ip_in_range( '192.168.1.6', '192.168.1.5' ) );
		$this->assertTrue( chkm_ip_in_range( '104.23.255.1', '104.16.0.0/13' ) );
		$this->assertFalse( chkm_ip_in_range( '104.24.0.1', '104.16.0.0/13' ) );
		$this->assertTrue( chkm_ip_in_range( '2606:4700:10::1', '2606:4700::/32' ) );
		$this->assertFalse( chkm_ip_in_range( '2606:4701::1', '2606:4700::/32' ) );
		$this->assertFalse( chkm_ip_in_range( '10.0.0.1', '2606:4700::/32' ), 'IPv4 never matches an IPv6 range.' );
		$this->assertFalse( chkm_ip_in_range( 'nonsense', '10.0.0.0/8' ) );
		$this->assertFalse( chkm_ip_in_range( '10.0.0.1', '10.0.0.0/40' ) );
		$this->assertTrue( chkm_ip_in_range( '1.2.3.4', '0.0.0.0/0' ) );
	}

	public function test_proxy_list_keeps_only_valid_entries() {
		$this->assertSame( [ '10.0.0.1', '172.16.0.0/12', '2001:db8::/32' ], chkm_parse_proxy_list( "10.0.0.1, 172.16.0.0/12\nnot-an-ip 10.0.0.0/99\n2001:db8::/32 10.0.0.1" ) );
	}

	public function test_client_ip_without_a_trusted_proxy_is_the_connection() {
		$server = [ 'HTTP_X_FORWARDED_FOR' => '6.6.6.6', 'HTTP_CF_CONNECTING_IP' => '7.7.7.7' ];
		$this->assertSame( '203.0.113.9', chkm_resolve_client_ip( '203.0.113.9', $server, false, [] ), 'Headers are ignored when nothing is trusted.' );
		$this->assertSame( '203.0.113.9', chkm_resolve_client_ip( '203.0.113.9', $server, true, [] ), 'Cloudflare headers count only from Cloudflare addresses.' );
		$this->assertSame( '203.0.113.9', chkm_resolve_client_ip( '203.0.113.9', $server, false, [ '10.0.0.0/8' ] ), 'A visitor not coming from our proxy cannot fake a forwarded address.' );
	}

	public function test_client_ip_behind_cloudflare() {
		$server = [ 'HTTP_CF_CONNECTING_IP' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.7' ];
		$this->assertSame( '198.51.100.7', chkm_resolve_client_ip( '172.70.1.1', $server, true, [] ) );
		$this->assertSame( '172.70.1.1', chkm_resolve_client_ip( '172.70.1.1', [ 'HTTP_CF_CONNECTING_IP' => 'junk' ], true, [] ) );
		// Cloudflare, then the host's own load balancer.
		$server = [ 'HTTP_CF_CONNECTING_IP' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7, 172.70.1.1' ];
		$this->assertSame( '198.51.100.7', chkm_resolve_client_ip( '10.0.0.5', $server, true, [ '10.0.0.0/8' ] ) );
	}

	public function test_client_ip_behind_a_custom_proxy() {
		$server = [ 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.7, 10.0.0.9' ];
		$this->assertSame( '198.51.100.7', chkm_resolve_client_ip( '10.0.0.5', $server, false, [ '10.0.0.0/8' ] ), 'The nearest address that is not ours; a faked one further left is ignored.' );
		$this->assertSame( '10.0.0.5', chkm_resolve_client_ip( '10.0.0.5', [], false, [ '10.0.0.0/8' ] ) );
		$this->assertSame( '10.0.0.5', chkm_resolve_client_ip( '10.0.0.5', [ 'HTTP_X_FORWARDED_FOR' => 'junk' ], false, [ '10.0.0.0/8' ] ) );
		$this->assertSame( '10.0.0.5', chkm_resolve_client_ip( '10.0.0.5', [ 'HTTP_CF_CONNECTING_IP' => '7.7.7.7' ], false, [ '10.0.0.0/8' ] ), 'Cloudflare\'s header is not read unless Cloudflare is on.' );
	}

	public function test_device_tokens() {
		$token = chkm_device_token( 'h', 12, 2000, 'secret' );
		$this->assertSame( 'h12', chkm_device_token_read( $token, 'secret', 1000 ) );
		$this->assertNull( chkm_device_token_read( $token, 'secret', 2001 ), 'Expired.' );
		$this->assertNull( chkm_device_token_read( $token, 'other', 1000 ), 'Signed with another secret.' );
		$this->assertNull( chkm_device_token_read( str_replace( 'h.12.', 'h.13.', $token ), 'secret', 1000 ), 'Changed id.' );
		$this->assertNull( chkm_device_token_read( 'u.5.2000.zz', 'secret', 1000 ) );
		$this->assertNull( chkm_device_token_read( chkm_device_token( 'u', 0, 2000, 'secret' ), 'secret', 1000 ) );
		$this->assertSame( 'u5', chkm_device_token_read( chkm_device_token( 'u', 5, 2000, 'secret' ), 'secret', 1000 ) );
	}

	public function test_station_limits_are_larger() {
		$this->assertSame( 30, chkm_rate_limit_for( 10, 'station' ) );
		$this->assertSame( 10, chkm_rate_limit_for( 10, 'user' ) );
		$this->assertSame( 10, chkm_rate_limit_for( 10, 'network' ) );
	}

	public function test_retention_defaults_to_forever() {
		$this->assertSame( '', chkm_retention_cutoff( 0, 1700000000 ) );
		$this->assertSame( '', chkm_retention_cutoff( 5, 1700000000 ), 'Values not on the list mean forever.' );
		$this->assertSame( 0, chkm_clean_retention( 'x' ) );
		$this->assertSame( 24, chkm_clean_retention( '24' ) );
		$now = gmmktime( 12, 0, 0, 6, 15, 2026 );
		$this->assertSame( '2025-06-15 12:00:00', chkm_retention_cutoff( 12, $now ) );
		$this->assertSame( '2025-12-15 12:00:00', chkm_retention_cutoff( 6, $now ) );
	}

	public function test_policy_text_and_registration() {
		$this->assertStringContainsString( 'pick up', chkm_privacy_policy_text() );
		$this->assertArrayHasKey( 'checkmate-checkin', chkm_register_privacy_exporter( [] ) );
		$this->assertSame( 'chkm_privacy_erase', chkm_register_privacy_eraser( [] )['checkmate-checkin']['callback'] );
		$item = chkm_privacy_item( 'people', 'People', '3', [ 'Name' => 'Ava', 'Notes' => '', 'Grade' => null ] );
		$this->assertSame( 'checkmate-people', $item['group_id'] );
		$this->assertSame( [ [ 'name' => 'Name', 'value' => 'Ava' ] ], $item['data'], 'Empty fields are left out.' );
		$this->assertSame( '(1,2)', chkm_sql_ids( [ 1, '2', 0 ] ) );
		$this->assertSame( '(0)', chkm_sql_ids( [] ) );
	}
}
