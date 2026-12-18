<?php
/**
 * The hooks add-ons use (docs/ADDON-API.md), driven the way an add-on would:
 * registering, a module, a message paragraph, a CSV column, a Log sentence
 * and a transfer table.
 *
 * @package CheckMate
 */

final class AddonHooksTest extends CHKM_Integration_TestCase {

	public function tear_down() {
		foreach ( array( 'chkm_workspace_modules', 'chkm_registration_message_vars', 'chkm_registration_csv_columns', 'chkm_registration_csv_value', 'chkm_log_entry_text', 'chkm_transfer_tables', 'chkm_transfer_secret_options', 'chkm_registration_opened' ) as $hook ) {
			remove_all_filters( $hook );
		}
		parent::tear_down();
	}

	public function test_register_checks_the_versions() {
		$this->assertTrue( chkm_register_addon( 'checkmate-sample', array( 'name' => 'Sample', 'requires' => CHKM_VERSION, 'api' => CHKM_API_VERSION ) ) );
		$this->assertTrue( chkm_addon_active( 'checkmate-sample' ) );
		$this->assertFalse( chkm_register_addon( 'checkmate-future', array( 'name' => 'Future', 'requires' => '99.0.0', 'api' => CHKM_API_VERSION ) ) );
		$this->assertFalse( chkm_addon_active( 'checkmate-future' ) );
		$this->assertGreaterThan( 0, did_action( 'chkm_loaded' ), 'chkm_loaded fired' );
	}

	public function test_a_module_a_paragraph_a_column_and_a_log_sentence() {
		add_filter(
			'chkm_workspace_modules',
			function ( $modules ) {
				$modules['sample'] = array(
					'label'       => 'Sample',
					'description' => 'An add-on module.',
					'available'   => true,
				);
				return $modules;
			}
		);
		$this->assertArrayHasKey( 'sample', chkm_workspace_modules() );
		$this->assertSame( array( 'checkin', 'sample' ), chkm_sanitize_modules( array( 'checkin', 'sample', 'nope' ) ) );

		$ws    = $this->make_workspace();
		$event = $this->make_event( $ws, array( 'registration_enabled' => 1 ) );
		$made  = chkm_create_registration(
			$event,
			array(
				'contact' => array(
					'contact_name'   => 'Maria Lopez',
					'email'          => 'maria@example.org',
					'phone'          => '',
					'contact_method' => 'email',
				),
				'people'  => array(
					array(
						'first_name'  => 'Leo',
						'last_name'   => 'Lopez',
						'member_type' => 'child',
					),
				),
				'answers' => array(),
			)
		);
		$reg   = chkm_get_registration( $made['id'] );

		add_filter(
			'chkm_registration_message_vars',
			function ( $vars, $ev, $r, $kind ) use ( $reg ) {
				if ( (int) $r->id === (int) $reg->id && 'confirmed' === $kind ) {
					$vars['more'][] = 'Bring a towel.';
				}
				return $vars;
			},
			10,
			4
		);
		reset_phpmailer_instance();
		chkm_notify_registration( $reg, $event, 'confirmed' );
		$mail = $this->sent_mail();
		$this->assertNotEmpty( $mail );
		$this->assertStringContainsString( 'Bring a towel.', end( $mail )['body'] );

		add_filter(
			'chkm_registration_csv_columns',
			function ( $cols ) {
				return $cols + array( 'towel' => 'Towel' );
			}
		);
		add_filter(
			'chkm_registration_csv_value',
			function ( $value, $key, $r ) {
				return 'towel' === $key ? 'Yes ' . $r->confirmation_code : $value;
			},
			10,
			3
		);
		$rows = chkm_registrations_csv_rows( array( (object) array_merge( (array) $reg, array( 'people' => chkm_get_registration_people( $reg->id ), 'event_title' => 'Camp' ) ) ), array(), false, new DateTimeZone( 'UTC' ) );
		$this->assertSame( 'Towel', end( $rows[0] ) );
		$this->assertSame( 'Yes ' . $reg->confirmation_code, end( $rows[1] ) );

		add_filter(
			'chkm_log_entry_text',
			function ( $text, $row, $d ) {
				return 'towel_given' === $row->action ? 'Gave ' . ( $d['who'] ?? '' ) . ' a towel.' : $text;
			},
			10,
			3
		);
		$row = (object) array(
			'action'      => 'towel_given',
			'details'     => wp_json_encode( array( 'who' => 'Leo' ) ),
			'object_type' => '',
			'object_id'   => 0,
		);
		$this->assertSame( 'Gave Leo a towel.', chkm_describe_log_entry( $row, array() ) );
	}

	public function test_transfer_takes_add_on_tables_but_never_drops_secrets() {
		add_filter(
			'chkm_transfer_tables',
			function ( $tables ) {
				$tables['sample_things'] = array(
					'group' => 'setup',
					'refs'  => array( 'event_id' => 'events' ),
				);
				$tables['events']        = array( 'group' => 'families' ); // Can't replace CheckMate's own.
				return $tables;
			}
		);
		$tables = chkm_transfer_tables();
		$this->assertSame( 'sample_things', array_key_last( $tables ) );
		$this->assertSame( 'setup', $tables['events']['group'] );

		add_filter(
			'chkm_transfer_secret_options',
			function () {
				return array( 'chkm_sample_keys' );
			}
		);
		$secret = chkm_transfer_secret_options();
		$this->assertContains( 'chkm_sample_keys', $secret );
		$this->assertContains( 'chkm_text_settings', $secret );
	}
}
