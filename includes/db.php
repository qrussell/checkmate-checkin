<?php
/**
 * Database tables.
 *
 * organizations      Who runs workspaces: a church, its preschool, a club. A
 *                    site has a main one, named after the site, and more when
 *                    the organization layer is on.
 * organization_people
 *                    Organization admins: who runs each organization.
 * workspaces         One program (Sunday school check-in, VBS registration, a
 *                    volunteer team), with its own type, audience, modules,
 *                    look, secret link, roles and people. Activities and their
 *                    records belong to a workspace; households are shared.
 *                    is_practice marks a practice copy of the workspace named
 *                    in practice_of (includes/practice.php).
 * workspace_roles    A workspace's roles: named bundles of permissions
 *                    (JSON list), editable per workspace.
 * workspace_people   The role each person (WordPress user) holds in a
 *                    workspace: one role per person per workspace.
 * audit_log          Who changed what, when: workspaces, roles, role grants.
 * households         People who check in together. Has a family code for
 *                    check-in/out without logging in, an owner (the member
 *                    account that keeps the member list) and contact details.
 *                    Co-parents (authorized_adults rows with co_parent set)
 *                    keep it with the owner, with the same edit rights.
 *                    practice_ws is set on the sample families of a practice
 *                    workspace: they check in only there.
 * members            People in a household: children and adults. These fill the
 *                    logged-in member's list on the check-in page.
 * authorized_adults  People other than the owner who may check the household's
 *                    children out: a WordPress user (user_id) and/or a named
 *                    person with a phone number. email holds an address typed
 *                    for someone with no account yet: the row is linked when
 *                    an account with that address confirms it. co_parent
 *                    marks a parent who joined by invite and keeps the
 *                    household with the owner. verified_ws lists the
 *                    workspaces whose coordinators verified the person: only
 *                    there does the family's pickup code work for them
 *                    (includes/pickup-people.php).
 * events             An activity in a workspace: something people sign up for
 *                    or check in to, with its own secret URL and QR code. Its
 *                    preset decides how check-out works.
 * attendance         Every check-in and check-out, from members, code holders
 *                    and guests. Names, signature and phone are copied in, so
 *                    it still reads correctly after a member or household is
 *                    edited or removed. A check-out row points at its check-in
 *                    (checkin_id); a check-in with no check-out is "here".
 *                    Children checked in at a secure event carry the pickup
 *                    code needed to check them out, and parent_location
 *                    where the parent said they would be (includes/
 *                    parent-location.php). other_parent is the other parent
 *                    or guardian a guest named, who may pick up too. events.time_limit flags children
 *                    here too long (includes/time-limits.php).
 * slips              Signed permission slips: who signed for which child,
 *                    for which activity, and a hash of the slip's text, so a
 *                    changed slip is signed again. attendance.slip says how
 *                    each check-in stood (signed, on_file, staff).
 * registrations      One sign-up for an event: who to contact, answers to the
 *                    event's form, status (confirmed, waitlisted, cancelled), a
 *                    confirmation code and a secret token for the manage link.
 * registration_people
 *                    The people a registration signs up, which is what counts
 *                    against capacity. Linked to a member when one was chosen.
 * rooms              A workspace's rooms or groups (Nursery, K-2), with
 *                    capacity and age or grade rules. Children are placed in
 *                    the first room that fits and has space.
 * room_staff         Staff who said they are working in a room during an
 *                    activity (joined_at, left_at), so Who's here can show
 *                    each room's adults and warn when a room is short of its
 *                    staff-to-child ratio (rooms.ratio, rooms.min_staff).
 * positions          Volunteer positions an activity needs (Greeter x 3).
 * assignments        A volunteer scheduled to a position on a date, and
 *                    whether they accepted, declined or asked for a swap.
 * blockouts          Dates a volunteer cannot serve; schedulers are warned.
 * household_workspaces
 *                    Households a workspace brought in itself (a CSV import):
 *                    the workspace's People directory shows them, and the
 *                    family claims one when they sign up with its email.
 * alerts             Urgent messages sent to the families of everyone checked
 *                    in to an activity, a room or a workspace (see
 *                    includes/alerts.php), with totals.
 * alert_recipients   Each family an alert went to: names, how many addresses
 *                    and numbers, what happened to its email, text and app
 *                    notification (and on how many devices), and
 *                    when someone in the family tapped "Got it". No contact
 *                    details are copied in.
 * conversations      A workspace's shared thread with one family (household,
 *                    account, registration or guest check-in) or its team
 *                    (kind team); see includes/conversations.php. What it
 *                    was last about (activity, people, rooms), the key of
 *                    its reply link, open or archived, and what is unread.
 * conversation_messages
 *                    The messages of a conversation: from staff or family,
 *                    the kind (message, urgent, received, group, reply), who
 *                    wrote, and the group message it belongs to.
 * broadcasts         Group messages (includes/broadcasts.php): workspace,
 *                    audience, text, sender, how many it reached.
 * headcounts         People counted without names (includes/headcounts.php):
 *                    one count per area per activity session, who saved it.
 * rollcalls          Evacuation roll calls (includes/roll-call.php): activity
 *                    session, who started and ended it, how many were
 *                    expected and accounted for.
 * rollcall_marks     One row per person ticked "here" in a roll call.
 * followups          Follow-up of first-time guests (includes/followups.php):
 *                    a status and a staff note per workspace and person key
 *                    (chkm_person_key()).
 * clearances         Background checks and safety training of a workspace's
 *                    people (includes/clearances.php): done and expiry dates,
 *                    a note, and the last expiry warning sent (notified).
 * lessons            What a room did in an activity's session (includes/
 *                    lessons.php): title and notes, shown to its families.
 * child_notes        Notes about one child's day (meal, nap, toilet, mood,
 *                    note), each shared with the family or kept for staff.
 * sync_links         Households and people brought in from Planning Center or
 *                    Breeze (includes/sync.php): source, kind, the id there,
 *                    ours. attendance.synced marks check-ins sent back.
 * pickup_shares      A pickup code shared with someone by name (includes/
 *                    pickup-shares.php): their own code, which stands for the
 *                    family's code at that activity while it is in use. Kept
 *                    afterwards for the name and email, offered on the next
 *                    share.
 *
 * A weekly activity (repeat_weekly) has a session each week on its start
 * weekday; attendance rows carry the session's date (session_date), so each
 * week's Who's here starts empty. Members carry alerts (allergy, medical:
 * shown at stations and printed on labels) apart from notes (private to
 * staff who may see medical notes, never printed). An authorized_adults row
 * with blocked set is someone who must not pick the children up (block_state
 * confirmed once staff reviewed it; see includes/pickup-restrictions.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Bump when the schema below changes; chkm_maybe_upgrade() then runs dbDelta. */
define( 'CHKM_DB_VERSION', '36' );

/** Option that holds the id of the organization new events belong to by default. */
define( 'CHKM_DEFAULT_ORG_OPTION', 'chkm_default_organization_id' );

/**
 * Table name with the site prefix, e.g. chkm_table( 'events' ) is wp_chkm_events.
 *
 * @param string $name One of chkm_table_names().
 * @return string
 */
function chkm_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'chkm_' . $name;
}

/** Table short names, in creation order. */
function chkm_table_names() {
	return array( 'organizations', 'organization_people', 'user_logins', 'invites', 'access_grants', 'stations', 'workspaces', 'workspace_roles', 'workspace_people', 'audit_log', 'households', 'members', 'authorized_adults', 'household_workspaces', 'events', 'attendance', 'slips', 'registrations', 'registration_people', 'rooms', 'room_staff', 'positions', 'assignments', 'blockouts', 'alerts', 'alert_recipients', 'conversations', 'conversation_messages', 'broadcasts', 'headcounts', 'followups', 'clearances', 'lessons', 'child_notes', 'sync_links', 'pickup_shares', 'text_numbers', 'member_homes', 'rollcalls', 'rollcall_marks' );
}

/**
 * CREATE TABLE statements in dbDelta's format (two spaces after PRIMARY KEY,
 * one column per line). Dates are stored in UTC.
 *
 * @param string $prefix  Table prefix, e.g. "wp_".
 * @param string $collate Charset and collation clause.
 * @return string[]
 */
function chkm_schema( $prefix, $collate ) {
	$t = $prefix . 'chkm_';
	return array(
		"CREATE TABLE {$t}organizations (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL,
  org_type varchar(20) NOT NULL DEFAULT 'other',
  email varchar(191) NOT NULL DEFAULT '',
  phone varchar(32) NOT NULL DEFAULT '',
  status varchar(10) NOT NULL DEFAULT 'active',
  plan varchar(30) NOT NULL DEFAULT '',
  settings longtext NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id)
) {$collate};",
		"CREATE TABLE {$t}workspaces (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  organization_id bigint(20) unsigned NOT NULL,
  name varchar(191) NOT NULL,
  ws_type varchar(20) NOT NULL DEFAULT 'attendance',
  color varchar(7) NOT NULL DEFAULT '#546e7a',
  icon varchar(40) NOT NULL DEFAULT 'yes-alt',
  audience varchar(10) NOT NULL DEFAULT 'public',
  modules text NULL,
  card_settings text NULL,
  message_keep_days smallint(5) unsigned NOT NULL DEFAULT 0,
  status varchar(10) NOT NULL DEFAULT 'active',
  self_serve tinyint(1) NOT NULL DEFAULT 0,
  is_practice tinyint(1) NOT NULL DEFAULT 0,
  practice_of bigint(20) unsigned DEFAULT NULL,
  owner_id bigint(20) unsigned DEFAULT NULL,
  secret_key char(32) NOT NULL,
  created_by bigint(20) unsigned DEFAULT NULL,
  approved_by bigint(20) unsigned DEFAULT NULL,
  approved_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY secret_key (secret_key),
  KEY organization_id (organization_id),
  KEY created_by (created_by),
  KEY practice_of (practice_of)
) {$collate};",
		"CREATE TABLE {$t}organization_people (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  organization_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  role_key varchar(20) NOT NULL DEFAULT 'admin',
  added_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY organization_user (organization_id,user_id),
  KEY user_id (user_id)
) {$collate};",
		"CREATE TABLE {$t}workspace_roles (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  role_key varchar(40) NOT NULL,
  label varchar(100) NOT NULL,
  permissions text NULL,
  sort_order int(10) NOT NULL DEFAULT 100,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY workspace_role (workspace_id,role_key)
) {$collate};",
		"CREATE TABLE {$t}workspace_people (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  role_key varchar(40) NOT NULL,
  room_ids varchar(255) NOT NULL DEFAULT '',
  added_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY workspace_user (workspace_id,user_id),
  KEY user_id (user_id)
) {$collate};",
		"CREATE TABLE {$t}audit_log (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned DEFAULT NULL,
  user_id bigint(20) unsigned DEFAULT NULL,
  action varchar(40) NOT NULL,
  object_type varchar(20) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  details text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY workspace_id (workspace_id),
  KEY created_at (created_at)
) {$collate};",
		"CREATE TABLE {$t}user_logins (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  provider varchar(20) NOT NULL,
  provider_uid varchar(191) NOT NULL,
  email varchar(191) NOT NULL DEFAULT '',
  linked_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY provider_account (provider,provider_uid),
  KEY user_id (user_id)
) {$collate};",
		"CREATE TABLE {$t}access_grants (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  reason text NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'active',
  approved_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  ended_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id),
  KEY workspace_id (workspace_id)
) {$collate};",
		"CREATE TABLE {$t}stations (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned DEFAULT NULL,
  label varchar(100) NOT NULL DEFAULT '',
  mode varchar(10) NOT NULL DEFAULT 'self',
  permissions text NOT NULL,
  token_hash char(64) NOT NULL,
  pin_hash varchar(255) NOT NULL,
  door_room_id bigint(20) unsigned DEFAULT NULL,
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  last_seen_at datetime NOT NULL,
  revoked_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY workspace_id (workspace_id)
) {$collate};",
		"CREATE TABLE {$t}invites (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  token_hash char(64) NOT NULL,
  email varchar(191) NOT NULL,
  workspace_id bigint(20) unsigned NOT NULL,
  household_id bigint(20) unsigned DEFAULT NULL,
  role_key varchar(40) NOT NULL,
  member_ids varchar(255) NOT NULL DEFAULT '',
  invited_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  accepted_by bigint(20) unsigned DEFAULT NULL,
  accepted_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY workspace_id (workspace_id),
  KEY household_id (household_id)
) {$collate};",
		"CREATE TABLE {$t}households (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  household_name varchar(191) NOT NULL DEFAULT '',
  household_code varchar(12) NOT NULL,
  owner_user_id bigint(20) unsigned DEFAULT NULL,
  email varchar(191) NOT NULL DEFAULT '',
  phone varchar(32) NOT NULL DEFAULT '',
  contact_method varchar(10) NOT NULL DEFAULT 'email',
  practice_ws bigint(20) unsigned NOT NULL DEFAULT 0,
  code_changed_at datetime DEFAULT NULL,
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY household_code (household_code),
  KEY owner_user_id (owner_user_id),
  KEY practice_ws (practice_ws)
) {$collate};",
		"CREATE TABLE {$t}members (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  household_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned DEFAULT NULL,
  member_type varchar(10) NOT NULL DEFAULT 'child',
  first_name varchar(100) NOT NULL,
  last_name varchar(100) NOT NULL DEFAULT '',
  birthdate date DEFAULT NULL,
  grade tinyint(4) DEFAULT NULL,
  alerts varchar(255) NOT NULL DEFAULT '',
  notes text NULL,
  photo varchar(64) NOT NULL DEFAULT '',
  active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY household_id (household_id),
  KEY user_id (user_id)
) {$collate};",
		"CREATE TABLE {$t}authorized_adults (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  household_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned DEFAULT NULL,
  email varchar(191) NOT NULL DEFAULT '',
  name varchar(191) NOT NULL DEFAULT '',
  phone varchar(32) NOT NULL DEFAULT '',
  relationship varchar(100) NOT NULL DEFAULT '',
  co_parent tinyint(1) NOT NULL DEFAULT 0,
  blocked tinyint(1) NOT NULL DEFAULT 0,
  block_state varchar(10) NOT NULL DEFAULT '',
  block_note varchar(255) NOT NULL DEFAULT '',
  block_reviewed_by bigint(20) unsigned DEFAULT NULL,
  block_reviewed_at datetime DEFAULT NULL,
  photo varchar(64) NOT NULL DEFAULT '',
  verified_ws text DEFAULT NULL,
  added_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY household_id (household_id),
  KEY user_id (user_id)
) {$collate};",
		"CREATE TABLE {$t}household_workspaces (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  household_id bigint(20) unsigned NOT NULL,
  workspace_id bigint(20) unsigned NOT NULL,
  added_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY household_workspace (household_id,workspace_id),
  KEY workspace_id (workspace_id)
) {$collate};",
		"CREATE TABLE {$t}events (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  organization_id bigint(20) unsigned NOT NULL,
  workspace_id bigint(20) unsigned NOT NULL DEFAULT 0,
  title varchar(191) NOT NULL,
  preset varchar(20) NOT NULL DEFAULT 'general',
  status varchar(10) NOT NULL DEFAULT 'open',
  starts_at datetime DEFAULT NULL,
  ends_at datetime DEFAULT NULL,
  repeat_weekly tinyint(1) NOT NULL DEFAULT 0,
  location varchar(191) NOT NULL DEFAULT '',
  capacity int(10) unsigned DEFAULT NULL,
  allow_guests tinyint(1) NOT NULL DEFAULT 1,
  checkin_enabled tinyint(1) NOT NULL DEFAULT 1,
  secure_checkout tinyint(1) NOT NULL DEFAULT 0,
  checkin_mode varchar(10) NOT NULL DEFAULT 'both',
  door_check tinyint(1) NOT NULL DEFAULT 0,
  checkout_by varchar(10) NOT NULL DEFAULT '',
  secret_key char(32) NOT NULL,
  registration_enabled tinyint(1) NOT NULL DEFAULT 0,
  registration_key char(32) DEFAULT NULL,
  registration_opens_at datetime DEFAULT NULL,
  registration_closes_at datetime DEFAULT NULL,
  waitlist_enabled tinyint(1) NOT NULL DEFAULT 1,
  form_fields longtext NULL,
  confirmation_message text NULL,
  reminder_hours smallint(5) unsigned NOT NULL DEFAULT 0,
  screening_questions text NULL,
  slip_text text NULL,
  time_limit smallint(5) unsigned NOT NULL DEFAULT 0,
  ask_location tinyint(1) NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY secret_key (secret_key),
  UNIQUE KEY registration_key (registration_key),
  KEY organization_id (organization_id),
  KEY workspace_id (workspace_id),
  KEY starts_at (starts_at)
) {$collate};",
		"CREATE TABLE {$t}attendance (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  workspace_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(10) NOT NULL,
  method varchar(20) NOT NULL,
  member_id bigint(20) unsigned DEFAULT NULL,
  member_name varchar(201) NOT NULL,
  member_type varchar(10) NOT NULL DEFAULT 'adult',
  registration_person_id bigint(20) unsigned DEFAULT NULL,
  household_id bigint(20) unsigned DEFAULT NULL,
  user_id bigint(20) unsigned DEFAULT NULL,
  signature varchar(191) NOT NULL DEFAULT '',
  guest_phone varchar(32) NOT NULL DEFAULT '',
  pickup_code varchar(8) NOT NULL DEFAULT '',
  card_number varchar(10) NOT NULL DEFAULT '',
  checkin_id bigint(20) unsigned DEFAULT NULL,
  session_date date DEFAULT NULL,
  room_id bigint(20) unsigned DEFAULT NULL,
  client_ref varchar(40) DEFAULT NULL,
  screening varchar(10) NOT NULL DEFAULT '',
  screening_note varchar(255) NOT NULL DEFAULT '',
  synced varchar(10) NOT NULL DEFAULT '',
  door_status varchar(10) NOT NULL DEFAULT '',
  verified_at datetime DEFAULT NULL,
  verified_by bigint(20) unsigned DEFAULT NULL,
  verified_by_name varchar(191) NOT NULL DEFAULT '',
  verified_room_id bigint(20) unsigned DEFAULT NULL,
  slip varchar(10) NOT NULL DEFAULT '',
  birthdate date DEFAULT NULL,
  grade tinyint(4) DEFAULT NULL,
  parent_location varchar(100) NOT NULL DEFAULT '',
  other_parent varchar(191) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY client_ref (client_ref),
  KEY event_session (event_id,session_date),
  KEY event_id (event_id),
  KEY workspace_id (workspace_id),
  KEY created_at (created_at),
  KEY member_id (member_id),
  KEY household_id (household_id),
  KEY checkin_id (checkin_id),
  KEY registration_person_id (registration_person_id),
  KEY workspace_room (workspace_id,room_id)
) {$collate};",
		"CREATE TABLE {$t}slips (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  workspace_id bigint(20) unsigned NOT NULL DEFAULT 0,
  member_id bigint(20) unsigned DEFAULT NULL,
  household_id bigint(20) unsigned DEFAULT NULL,
  member_name varchar(201) NOT NULL,
  signer_name varchar(191) NOT NULL,
  signer_user_id bigint(20) unsigned DEFAULT NULL,
  text_hash char(40) NOT NULL,
  ip varchar(45) NOT NULL DEFAULT '',
  signed_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY event_member (event_id,member_id),
  KEY household_id (household_id)
) {$collate};",
		"CREATE TABLE {$t}registrations (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  workspace_id bigint(20) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned DEFAULT NULL,
  household_id bigint(20) unsigned DEFAULT NULL,
  contact_name varchar(191) NOT NULL,
  email varchar(191) NOT NULL DEFAULT '',
  phone varchar(32) NOT NULL DEFAULT '',
  contact_method varchar(10) NOT NULL DEFAULT 'email',
  status varchar(12) NOT NULL DEFAULT 'confirmed',
  confirmation_code varchar(12) NOT NULL,
  manage_token char(32) NOT NULL,
  answers longtext NULL,
  reminded_for varchar(10) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY manage_token (manage_token),
  KEY event_status (event_id,status),
  KEY workspace_id (workspace_id),
  KEY user_id (user_id),
  KEY household_id (household_id)
) {$collate};",
		"CREATE TABLE {$t}registration_people (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  registration_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  member_id bigint(20) unsigned DEFAULT NULL,
  first_name varchar(100) NOT NULL,
  last_name varchar(100) NOT NULL DEFAULT '',
  member_type varchar(10) NOT NULL DEFAULT 'adult',
  answers longtext NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY registration_id (registration_id),
  KEY event_id (event_id),
  KEY member_id (member_id)
) {$collate};",
		"CREATE TABLE {$t}rooms (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  name varchar(100) NOT NULL,
  capacity int(10) unsigned DEFAULT NULL,
  min_age_months int(10) unsigned DEFAULT NULL,
  max_age_months int(10) unsigned DEFAULT NULL,
  min_grade tinyint(4) DEFAULT NULL,
  max_grade tinyint(4) DEFAULT NULL,
  ratio smallint(5) unsigned DEFAULT NULL,
  min_staff tinyint(3) unsigned DEFAULT NULL,
  sort_order int(10) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY workspace_id (workspace_id)
) {$collate};",
		"CREATE TABLE {$t}room_staff (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  session_date date DEFAULT NULL,
  room_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  joined_at datetime NOT NULL,
  left_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY event_room (event_id,room_id),
  KEY user_id (user_id)
) {$collate};",
		"CREATE TABLE {$t}positions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  workspace_id bigint(20) unsigned NOT NULL,
  name varchar(100) NOT NULL,
  needed int(10) unsigned NOT NULL DEFAULT 1,
  sort_order int(10) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY event_id (event_id)
) {$collate};",
		"CREATE TABLE {$t}assignments (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  position_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  workspace_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  session_date date NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'pending',
  assigned_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  responded_at datetime DEFAULT NULL,
  reminded_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY position_session (position_id,session_date),
  KEY user_session (user_id,session_date),
  KEY workspace_id (workspace_id)
) {$collate};",
		"CREATE TABLE {$t}blockouts (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  starts_on date NOT NULL,
  ends_on date NOT NULL,
  note varchar(191) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id)
) {$collate};",
		"CREATE TABLE {$t}alerts (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL DEFAULT 0,
  room_id bigint(20) unsigned DEFAULT NULL,
  scope varchar(10) NOT NULL DEFAULT 'event',
  place varchar(191) NOT NULL DEFAULT '',
  template varchar(20) NOT NULL DEFAULT 'custom',
  message text NOT NULL,
  sent_by bigint(20) unsigned DEFAULT NULL,
  practice tinyint(1) NOT NULL DEFAULT 0,
  families int(10) unsigned NOT NULL DEFAULT 0,
  emails_sent int(10) unsigned NOT NULL DEFAULT 0,
  texts_sent int(10) unsigned NOT NULL DEFAULT 0,
  pushes_sent int(10) unsigned NOT NULL DEFAULT 0,
  failed int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY workspace_id (workspace_id),
  KEY expires_at (expires_at)
) {$collate};",
		"CREATE TABLE {$t}alert_recipients (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  alert_id bigint(20) unsigned NOT NULL,
  household_id bigint(20) unsigned DEFAULT NULL,
  label varchar(191) NOT NULL DEFAULT '',
  people varchar(255) NOT NULL DEFAULT '',
  user_ids varchar(255) NOT NULL DEFAULT '',
  emails smallint(5) unsigned NOT NULL DEFAULT 0,
  phones smallint(5) unsigned NOT NULL DEFAULT 0,
  email_status varchar(10) NOT NULL DEFAULT 'none',
  text_status varchar(10) NOT NULL DEFAULT 'none',
  push_status varchar(10) NOT NULL DEFAULT 'none',
  push_devices smallint(5) unsigned NOT NULL DEFAULT 0,
  seen_at datetime DEFAULT NULL,
  seen_by bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY alert_id (alert_id),
  KEY household_id (household_id)
) {$collate};",
		"CREATE TABLE {$t}conversations (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  kind varchar(10) NOT NULL DEFAULT 'family',
  household_id bigint(20) unsigned DEFAULT NULL,
  user_id bigint(20) unsigned DEFAULT NULL,
  registration_id bigint(20) unsigned DEFAULT NULL,
  checkin_id bigint(20) unsigned NOT NULL DEFAULT 0,
  event_id bigint(20) unsigned NOT NULL DEFAULT 0,
  label varchar(191) NOT NULL DEFAULT '',
  people varchar(255) NOT NULL DEFAULT '',
  room_ids varchar(191) NOT NULL DEFAULT '',
  reply_key char(32) NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'open',
  practice tinyint(1) NOT NULL DEFAULT 0,
  last_from varchar(10) NOT NULL DEFAULT '',
  staff_unread tinyint(1) NOT NULL DEFAULT 0,
  staff_seen_by bigint(20) unsigned DEFAULT NULL,
  staff_seen_at datetime DEFAULT NULL,
  family_unread tinyint(1) NOT NULL DEFAULT 0,
  family_seen_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  last_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY reply_key (reply_key),
  KEY workspace_last (workspace_id,last_at),
  KEY household_id (household_id),
  KEY user_id (user_id),
  KEY registration_id (registration_id),
  KEY checkin_id (checkin_id)
) {$collate};",
		"CREATE TABLE {$t}conversation_messages (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  conversation_id bigint(20) unsigned NOT NULL,
  broadcast_id bigint(20) unsigned DEFAULT NULL,
  sender varchar(10) NOT NULL,
  kind varchar(10) NOT NULL DEFAULT 'message',
  user_id bigint(20) unsigned DEFAULT NULL,
  sender_name varchar(191) NOT NULL DEFAULT '',
  body text NOT NULL,
  delivery varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY conversation_id (conversation_id),
  KEY broadcast_id (broadcast_id)
) {$collate};",
		"CREATE TABLE {$t}broadcasts (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned DEFAULT NULL,
  audience varchar(20) NOT NULL,
  label varchar(191) NOT NULL DEFAULT '',
  body text NOT NULL,
  sent_by bigint(20) unsigned DEFAULT NULL,
  practice tinyint(1) NOT NULL DEFAULT 0,
  recipients int(10) unsigned NOT NULL DEFAULT 0,
  delivered int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY workspace_id (workspace_id)
) {$collate};",
		"CREATE TABLE {$t}headcounts (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  session_date date NOT NULL,
  area varchar(100) NOT NULL,
  head_count int(10) unsigned NOT NULL DEFAULT 0,
  counted_by bigint(20) unsigned DEFAULT NULL,
  counted_name varchar(191) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY event_session (event_id,session_date),
  KEY workspace_date (workspace_id,session_date)
) {$collate};",
		"CREATE TABLE {$t}followups (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  person_key varchar(191) NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'todo',
  note text NOT NULL,
  updated_by bigint(20) unsigned DEFAULT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY workspace_person (workspace_id,person_key)
) {$collate};",
		"CREATE TABLE {$t}clearances (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  kind varchar(20) NOT NULL,
  completed_on date DEFAULT NULL,
  expires_on date DEFAULT NULL,
  note varchar(191) NOT NULL DEFAULT '',
  notified varchar(20) NOT NULL DEFAULT '',
  updated_by bigint(20) unsigned DEFAULT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY workspace_user_kind (workspace_id,user_id,kind),
  KEY user_id (user_id)
) {$collate};",
		"CREATE TABLE {$t}lessons (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  session_date date NOT NULL,
  room_id bigint(20) unsigned NOT NULL DEFAULT 0,
  title varchar(191) NOT NULL DEFAULT '',
  body text NOT NULL,
  written_by bigint(20) unsigned DEFAULT NULL,
  written_name varchar(191) NOT NULL DEFAULT '',
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY event_session_room (event_id,session_date,room_id),
  KEY workspace_id (workspace_id)
) {$collate};",
		"CREATE TABLE {$t}child_notes (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  attendance_id bigint(20) unsigned NOT NULL,
  household_id bigint(20) unsigned DEFAULT NULL,
  kind varchar(20) NOT NULL DEFAULT 'note',
  body varchar(500) NOT NULL DEFAULT '',
  shared tinyint(1) NOT NULL DEFAULT 1,
  written_by bigint(20) unsigned DEFAULT NULL,
  written_name varchar(191) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY attendance_id (attendance_id),
  KEY household_id (household_id),
  KEY workspace_id (workspace_id)
) {$collate};",
		"CREATE TABLE {$t}sync_links (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  source varchar(20) NOT NULL,
  kind varchar(10) NOT NULL DEFAULT 'household',
  external_id varchar(64) NOT NULL,
  household_id bigint(20) unsigned NOT NULL,
  member_id bigint(20) unsigned DEFAULT NULL,
  synced_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY workspace_source_ext (workspace_id,source,kind,external_id),
  KEY household_id (household_id),
  KEY member_id (member_id)
) {$collate};",
		"CREATE TABLE {$t}pickup_shares (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  household_id bigint(20) unsigned NOT NULL,
  pickup_code varchar(12) NOT NULL,
  code varchar(12) NOT NULL,
  name varchar(191) NOT NULL,
  email varchar(191) NOT NULL DEFAULT '',
  shared_by bigint(20) unsigned DEFAULT NULL,
  shared_name varchar(191) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  revoked_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY event_created (event_id,created_at),
  KEY household_id (household_id),
  KEY workspace_id (workspace_id)
) {$collate};",
		"CREATE TABLE {$t}text_numbers (
  phone varchar(20) NOT NULL,
  consent_at datetime DEFAULT NULL,
  consent_source varchar(40) NOT NULL DEFAULT '',
  opted_out_at datetime DEFAULT NULL,
  first_text_at datetime DEFAULT NULL,
  day date DEFAULT NULL,
  day_count smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (phone)
) {$collate};",
		"CREATE TABLE {$t}member_homes (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  member_id bigint(20) unsigned NOT NULL,
  household_id bigint(20) unsigned NOT NULL,
  added_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY member_household (member_id,household_id),
  KEY household_id (household_id)
) {$collate};",
		"CREATE TABLE {$t}rollcalls (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) unsigned NOT NULL DEFAULT 0,
  event_id bigint(20) unsigned NOT NULL,
  session_date date NOT NULL,
  started_by bigint(20) unsigned DEFAULT NULL,
  started_name varchar(191) NOT NULL DEFAULT '',
  started_at datetime NOT NULL,
  ended_at datetime DEFAULT NULL,
  ended_name varchar(191) NOT NULL DEFAULT '',
  expected int(11) NOT NULL DEFAULT 0,
  accounted int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY event_session (event_id,session_date)
) {$collate};",
		"CREATE TABLE {$t}rollcall_marks (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  rollcall_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  checkin_id bigint(20) unsigned NOT NULL,
  marked_by bigint(20) unsigned DEFAULT NULL,
  marked_name varchar(191) NOT NULL DEFAULT '',
  marked_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY rollcall_checkin (rollcall_id,checkin_id),
  KEY event_id (event_id)
) {$collate};",
	);
}

/** Values allowed in attendance.action. */
function chkm_attendance_actions() {
	return array( 'check_in', 'check_out' );
}

/**
 * How an entry was made: signed-in account, family code, a registration's
 * confirmation code, a pickup code (check-out), the guest form, or by staff.
 */
function chkm_attendance_methods() {
	return array( 'account', 'household_code', 'registration', 'pickup_code', 'guest', 'staff', 'offline' );
}

/** Create or update the tables. */
function chkm_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( chkm_schema( $wpdb->prefix, $wpdb->get_charset_collate() ) );
}

/**
 * Create an organization.
 *
 * @param array $data name, org_type, email, phone.
 * @return int|false New organization id, or false on failure.
 */
function chkm_create_organization( array $data ) {
	global $wpdb;
	$name = sanitize_text_field( $data['name'] ?? '' );
	if ( '' === $name ) {
		return false;
	}
	$type = array_key_exists( $data['org_type'] ?? '', chkm_organization_types() ) ? $data['org_type'] : 'other';
	$now  = current_time( 'mysql', true );
	$ok   = $wpdb->insert(
		chkm_table( 'organizations' ),
		array(
			'name'       => $name,
			'org_type'   => $type,
			'email'      => sanitize_email( $data['email'] ?? '' ),
			'phone'      => chkm_normalize_phone( $data['phone'] ?? '' ),
			'created_at' => $now,
			'updated_at' => $now,
		)
	);
	return $ok ? (int) $wpdb->insert_id : false;
}

/**
 * Update an organization's name and type.
 *
 * @param int   $id   Organization id.
 * @param array $data name and/or org_type.
 * @return bool
 */
function chkm_update_organization( $id, array $data ) {
	global $wpdb;
	$row = array( 'updated_at' => current_time( 'mysql', true ) );
	if ( isset( $data['name'] ) && '' !== sanitize_text_field( $data['name'] ) ) {
		$row['name'] = sanitize_text_field( $data['name'] );
	}
	if ( isset( $data['org_type'] ) && array_key_exists( $data['org_type'], chkm_organization_types() ) ) {
		$row['org_type'] = $data['org_type'];
	}
	return false !== $wpdb->update( chkm_table( 'organizations' ), $row, array( 'id' => absint( $id ) ) );
}

/**
 * One organization.
 *
 * @param int $id Organization id.
 * @return object|null
 */
function chkm_get_organization( $id ) {
	global $wpdb;
	$table = chkm_table( 'organizations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) );
}

/**
 * All organizations, by name.
 *
 * @return object[]
 */
function chkm_get_organizations() {
	global $wpdb;
	$table = chkm_table( 'organizations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( "SELECT * FROM {$table} ORDER BY name ASC" );
}

/**
 * The default organization's id, created from the site name the first time.
 *
 * @return int 0 if it could not be created.
 */
function chkm_default_organization_id() {
	$id = absint( get_option( CHKM_DEFAULT_ORG_OPTION, 0 ) );
	if ( $id && chkm_get_organization( $id ) ) {
		return $id;
	}
	$name = get_bloginfo( 'name' );
	$id   = chkm_create_organization(
		array(
			'name'     => '' !== $name ? $name : __( 'My organization', 'checkmate-checkin' ),
			'org_type' => 'other',
		)
	);
	if ( ! $id ) {
		return 0;
	}
	update_option( CHKM_DEFAULT_ORG_OPTION, $id, false );
	return $id;
}

/**
 * Create a household with a unique family code.
 *
 * @param array $data household_name, owner_user_id, email, phone, contact_method.
 * @return int|false New household id, or false on failure.
 */
function chkm_create_household( array $data ) {
	global $wpdb;
	$now    = current_time( 'mysql', true );
	$method = in_array( $data['contact_method'] ?? '', chkm_contact_methods(), true ) ? $data['contact_method'] : 'email';
	for ( $try = 0; $try < 10; $try++ ) {
		$ok = $wpdb->insert(
			chkm_table( 'households' ),
			array(
				'household_name' => sanitize_text_field( $data['household_name'] ?? '' ),
				'household_code' => chkm_generate_household_code(),
				'owner_user_id'  => isset( $data['owner_user_id'] ) ? absint( $data['owner_user_id'] ) : null,
				'email'          => sanitize_email( $data['email'] ?? '' ),
				'phone'          => chkm_normalize_phone( $data['phone'] ?? '' ),
				'contact_method' => $method,
				'created_by'     => get_current_user_id() ? get_current_user_id() : null,
				'created_at'     => $now,
				'updated_at'     => $now,
			)
		);
		if ( $ok ) {
			return (int) $wpdb->insert_id;
		}
		// A duplicate code fails the unique key; try another.
	}
	return false;
}

/**
 * Find a household by its code, as typed by a person.
 *
 * @param string $code Typed family code.
 * @return object|null
 */
function chkm_get_household_by_code( $code ) {
	global $wpdb;
	$code = chkm_normalize_household_code( $code );
	if ( '' === $code ) {
		return null;
	}
	$table = chkm_table( 'households' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE household_code = %s", $code ) );
}

/**
 * Add a row to attendance. For a check-in at an event with secure check-out,
 * the caller passes the pickup code it handed out (chkm_generate_pickup_code()).
 *
 * @param array $entry event_id, action, method, member_name and optional
 *                     workspace_id, member_id, member_type, registration_person_id,
 *                     household_id, user_id, signature, guest_phone,
 *                     pickup_code, card_number, checkin_id, session_date (Y-m-d), room_id,
 *                     door_status, verified_at, verified_by, verified_by_name,
 *                     verified_room_id (see includes/door-check.php),
 *                     client_ref (an offline check-in's own id, so a resent
 *                     one is not recorded twice) and created_at (UTC, for
 *                     check-ins made offline).
 * @return int|false New attendance id, or false on failure or invalid input.
 */
function chkm_record_attendance( array $entry ) {
	global $wpdb;
	if ( empty( $entry['event_id'] )
		|| ! in_array( $entry['action'] ?? '', chkm_attendance_actions(), true )
		|| ! in_array( $entry['method'] ?? '', chkm_attendance_methods(), true )
		|| '' === trim( (string) ( $entry['member_name'] ?? '' ) ) ) {
		return false;
	}
	$ok = $wpdb->insert(
		chkm_table( 'attendance' ),
		array(
			'event_id'               => absint( $entry['event_id'] ),
			'workspace_id'           => absint( $entry['workspace_id'] ?? 0 ),
			'action'                 => $entry['action'],
			'method'                 => $entry['method'],
			'member_id'              => isset( $entry['member_id'] ) ? absint( $entry['member_id'] ) : null,
			'member_name'            => mb_substr( sanitize_text_field( $entry['member_name'] ), 0, 201 ),
			'member_type'            => in_array( $entry['member_type'] ?? '', chkm_member_types(), true ) ? $entry['member_type'] : 'adult',
			'registration_person_id' => isset( $entry['registration_person_id'] ) ? absint( $entry['registration_person_id'] ) : null,
			'household_id'           => isset( $entry['household_id'] ) ? absint( $entry['household_id'] ) : null,
			'user_id'                => isset( $entry['user_id'] ) ? absint( $entry['user_id'] ) : null,
			'signature'              => sanitize_text_field( $entry['signature'] ?? '' ),
			'guest_phone'            => chkm_normalize_phone( $entry['guest_phone'] ?? '' ),
			'pickup_code'            => chkm_normalize_pickup_code( $entry['pickup_code'] ?? '' ),
			'card_number'            => substr( preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) ( $entry['card_number'] ?? '' ) ) ), 0, CHKM_CARD_MAX_LENGTH ),
			'checkin_id'             => isset( $entry['checkin_id'] ) ? absint( $entry['checkin_id'] ) : null,
			'session_date'           => isset( $entry['session_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $entry['session_date'] ) ? $entry['session_date'] : null,
			'room_id'                => ! empty( $entry['room_id'] ) ? absint( $entry['room_id'] ) : null,
			'client_ref'             => ! empty( $entry['client_ref'] ) ? substr( preg_replace( '/[^A-Za-z0-9-]/', '', (string) $entry['client_ref'] ), 0, 40 ) : null,
			'screening'              => in_array( $entry['screening'] ?? '', array( 'passed', 'override' ), true ) ? $entry['screening'] : '',
			'screening_note'         => mb_substr( sanitize_text_field( (string) ( $entry['screening_note'] ?? '' ) ), 0, 255 ),
			'door_status'            => in_array( $entry['door_status'] ?? '', array( 'waiting', 'verified' ), true ) ? $entry['door_status'] : '',
			'verified_at'            => ! empty( $entry['verified_at'] ) ? $entry['verified_at'] : null,
			'verified_by'            => ! empty( $entry['verified_by'] ) ? absint( $entry['verified_by'] ) : null,
			'verified_by_name'       => mb_substr( sanitize_text_field( (string) ( $entry['verified_by_name'] ?? '' ) ), 0, 191 ),
			'verified_room_id'       => ! empty( $entry['verified_room_id'] ) ? absint( $entry['verified_room_id'] ) : null,
			'slip'                   => in_array( $entry['slip'] ?? '', array( 'signed', 'on_file', 'staff' ), true ) ? $entry['slip'] : '',
			'birthdate'              => isset( $entry['birthdate'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $entry['birthdate'] ) ? $entry['birthdate'] : null,
			'grade'                  => isset( $entry['grade'] ) && '' !== $entry['grade'] ? chkm_sanitize_grade( $entry['grade'] ) : null,
			'parent_location'        => chkm_clean_parent_location( $entry['parent_location'] ?? '' ),
			'other_parent'           => mb_substr( trim( sanitize_text_field( (string) ( $entry['other_parent'] ?? '' ) ) ), 0, 191 ),
			'created_at'             => ! empty( $entry['created_at'] ) ? $entry['created_at'] : current_time( 'mysql', true ),
		)
	);
	return $ok ? (int) $wpdb->insert_id : false;
}
