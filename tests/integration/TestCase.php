<?php
/**
 * Shared set-up for the integration tests: small helpers that make a
 * workspace, rooms, an activity, a household and staff the way the plugin
 * itself does, so each test reads as the story it checks.
 */
abstract class CHKM_Integration_TestCase extends WP_UnitTestCase {

	/** Forget what the plugin keeps in memory between requests' worth of work. */
	public function set_up() {
		parent::set_up();
		unset( $GLOBALS['chkm_permission_cache'], $GLOBALS['chkm_emergency_views'] );
		reset_phpmailer_instance();
	}

	/**
	 * A workspace with the modules a children's check-in uses.
	 *
	 * @param array $modules Module keys.
	 * @return int Workspace id.
	 */
	protected function make_workspace( array $modules = array( 'checkin', 'secure_pickup', 'rooms' ) ) {
		$id = chkm_create_workspace(
			array(
				'name'    => 'Kids Ministry',
				'status'  => 'active',
				'modules' => wp_json_encode( $modules ),
			)
		);
		$this->assertIsInt( $id, 'workspace created' );
		return $id;
	}

	/**
	 * An open activity in a workspace that takes check-ins today.
	 *
	 * @param int   $workspace_id Workspace id.
	 * @param array $data         Columns to override.
	 * @return object Event row.
	 */
	protected function make_event( $workspace_id, array $data = array() ) {
		$id = chkm_create_event(
			$data + array(
				'title'           => 'Sunday School',
				'workspace_id'    => $workspace_id,
				'preset'          => 'kids',
				'status'          => 'open',
				'secure_checkout' => 1,
				'allow_guests'    => 1,
				'checkin_enabled' => 1,
			)
		);
		$this->assertIsInt( $id, 'event created' );
		return chkm_get_event( $id );
	}

	/**
	 * A room for every age.
	 *
	 * @param int      $workspace_id Workspace id.
	 * @param string   $name         Room name.
	 * @param int|null $capacity     Children it holds; null for no limit.
	 * @return int Room id.
	 */
	protected function make_room( $workspace_id, $name, $capacity = null ) {
		$id = chkm_save_room(
			$workspace_id,
			array(
				'name'     => $name,
				'capacity' => $capacity,
			)
		);
		$this->assertIsInt( $id, 'room created' );
		return $id;
	}

	/**
	 * A household with children.
	 *
	 * @param string[] $children First names.
	 * @param int      $owner    Owner user id, or 0.
	 * @return array{id: int, members: int[]}
	 */
	protected function make_household( array $children, $owner = 0 ) {
		$id = chkm_create_household(
			array(
				'household_name' => 'Diaz',
				'owner_user_id'  => $owner ? $owner : null,
				'email'          => 'diaz@example.org',
			)
		);
		$this->assertIsInt( $id, 'household created' );
		$members = array();
		foreach ( $children as $first ) {
			$members[] = chkm_add_household_member(
				$id,
				array(
					'first_name'  => $first,
					'last_name'   => 'Diaz',
					'member_type' => 'child',
				)
			);
		}
		return array(
			'id'      => $id,
			'members' => $members,
		);
	}

	/**
	 * Check a household's children in, as their signed-in parent would.
	 *
	 * @param object $event     Event row.
	 * @param array  $household From make_household().
	 * @param array  $names     First names, in the order of make_household().
	 * @return array chkm_check_in() result.
	 */
	protected function check_in_household( $event, array $household, array $names ) {
		$people = array();
		foreach ( $household['members'] as $i => $member_id ) {
			$people[] = array(
				'first_name'   => $names[ $i ],
				'last_name'    => 'Diaz',
				'member_type'  => 'child',
				'member_id'    => $member_id,
				'household_id' => $household['id'],
			);
		}
		return chkm_check_in(
			$event,
			$people,
			array(
				'method'       => 'account',
				'household_id' => $household['id'],
				'signature'    => 'Maria Diaz',
				'staff'        => false,
			)
		);
	}

	/**
	 * Mail sent during this test, newest last.
	 *
	 * @return array[]
	 */
	protected function sent_mail() {
		return tests_retrieve_phpmailer_instance()->mock_sent;
	}
}
