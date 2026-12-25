# CheckMate add-on API

Features that only some sites need ship as separate plugins (add-ons) that extend CheckMate through the hooks below. CheckMate Payments (`checkmate-payments`) is the first.

This page is the contract. `tests/AddonApiTest.php` fails if a hook listed here disappears from CheckMate's code.

## Versions

- `CHKM_API_VERSION` (now **1**) goes up only when a hook below is renamed, removed or gets different arguments. Adding a hook keeps the number. A changed hook keeps working, with a deprecation notice, for at least one release.
- `CHKM_VERSION` is CheckMate's own version.

## Starting an add-on

```php
/*
 * Plugin Name: CheckMate Example
 * Requires Plugins: checkmate-checkin
 */
add_action( 'chkm_loaded', function () {
	if ( ! chkm_register_addon( 'checkmate-example', array(
		'name'     => 'CheckMate Example',
		'version'  => '0.1.0',
		'requires' => '0.1.0-beta.22', // Oldest CheckMate it works with.
		'api'      => 1,               // CHKM_API_VERSION it was built for.
		'file'     => __FILE__,
	) ) ) {
		return; // CheckMate shows a notice asking to update.
	}
	require __DIR__ . '/includes/example.php';
} );
```

- `chkm_loaded` (action, arg: API version) fires on `plugins_loaded` priority 5, after every plugin's main file is loaded.
- `chkm_register_addon( $slug, $args )` returns false when this CheckMate is older than `requires` or its API version differs from `api`. The add-on then stays off and CheckMate shows why (admin notice and Settings → Add-ons and license).
- `chkm_addon_active( $slug )` tells other add-ons whether one is running.
- Tables: name them `{$wpdb->prefix}chkm_<addon>_<name>` and keep your own DB version option (`chkm_<addon>_db_version`). CheckMate's uninstall removes every `wp_chkm_*` table and `chkm_*` option, so a site that deletes CheckMate is left clean.
- Function prefix: `chkm_<addon>_` (e.g. `chkm_pay_`). Text domain: the add-on's slug.

## Hooks

| Hook | Type | Arguments | Where |
|---|---|---|---|
| `chkm_loaded` | action | `$api` | CheckMate is loaded. |
| `chkm_addon_catalog` | filter | `$catalog` | Add-ons listed under Settings → Add-ons and license. |
| `chkm_workspace_modules` | filter | `$modules` | Modules a workspace can switch on. |
| `chkm_workspace_tabs` | filter | `$tabs, $ws` | Tabs of a workspace's screen (wp-admin and app). |
| `chkm_workspace_tab_{key}` | action | `$ws` | Prints an add-on's workspace tab. |
| `chkm_settings_sections` | action | | Add-on sections of CheckMate → Settings, on its Add-ons and license tab, each with its own form. Give the heading an id: a link to `admin.php?page=chkm-settings#that-id` opens the tab. |
| `chkm_activity_registration_fields` | action | `$event, $is_new` | More rows in the Registration part of the activity form. |
| `chkm_activity_registration_hidden_fields` | action | `$event` | The same fields as hidden inputs when registration is off. |
| `chkm_activity_saved` | action | `$event_id, $post, $is_new` | An activity was saved from its form. |
| `chkm_events_notices` | filter | `$messages` | Notices on the Activities screens, by `chkm_notice` flag. |
| `chkm_registrations_summary` | action | `$event, $regs` | Sentences after an activity's registration counts. |
| `chkm_registration_columns` | filter | `$columns, $event` | Extra columns in an activity's Registrations table. |
| `chkm_registration_cell_{key}` | action | `$event, $reg, $manage` | One cell of such a column. |
| `chkm_registration_opened` | filter | `$reg, $event` | A person opened their registration from its link. |
| `chkm_registration_status_extras` | action | `$event, $reg` | More on a person's registration page. |
| `chkm_registration_message_vars` | filter | `$vars, $event, $reg, $kind` | Registration emails and texts; add paragraphs to `$vars['more']`. |
| `chkm_registration_csv_columns` | filter | `$columns` | Extra columns in a registrations CSV. |
| `chkm_registration_csv_value` | filter | `$value, $key, $reg, $tz` | One cell of such a column. |
| `chkm_log_entry_text` | filter | `$text, $row, $details` | Sentence for a workspace Log entry an add-on wrote with `chkm_log()`. |
| `chkm_transfer_tables` | filter | `$tables` | Add-on tables in the site transfer file. |
| `chkm_transfer_option_rules` | filter | `$rules` | Add-on settings in the site transfer file. |
| `chkm_transfer_secret_options` | filter | `$names` | Add-on options that must never be in a transfer file. |
| `chkm_event_deleted` | action | `$event, $history` | An activity was deleted (`$history`: whether its check-ins and registrations went too). |
| `chkm_practice_cleared` | action | `$workspace_id` | Practice data was cleared. |

## License and updates

Each add-on ships the Cielo License Server's SDK, as CheckMate does: the `cielo-license/` folder unchanged, and the `cielo-license.json` that cielocloud.org → Licenses → Integrate gives for the add-on's product (`checkmate-<feature>`, with *Add-on of* `checkmate-checkin`), next to the main file. Register it in the main plugin file with `cielo_license_register( __FILE__, array( 'option' => 'chkm_<addon>_license', 'license_page' => false ) )`, outside `chkm_loaded`, so updates keep working while CheckMate is off; when several plugins ship the SDK, the newest copy runs for all of them. It replaces any GitHub updater and draws the add-on's Check for updates link. Tests can change the addresses with the filter `chkm_<addon>_license_servers`; the store's keys come only from `cielo-license.json` (the e2e site's pretend store adds its own key on `plugins_loaded`). Show its box in the add-on's own Settings section (`chkm_settings_sections`), free the license in `uninstall.php` with `cielo_license_uninstall()`, and list the license server and GitHub under External services in its readme. The e2e site's pretend server (`tests/e2e/site/license-mock.php`) answers for `checkmate-checkin` and `checkmate-payments`; add a new add-on's slug and option there.

## Keeping in step

- Each add-on's CI runs its tests against CheckMate's `main`, so a CheckMate change that breaks an add-on shows before release.
- A CheckMate release that raises `CHKM_API_VERSION` ships in the same release round as the add-on releases that need it, with release notes naming the minimum versions.
