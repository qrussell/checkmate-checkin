# Member access: giving members their dashboard

Members (parents, attendees, volunteers) should never need wp-admin. Their "dashboard" is a page on the public site where they see their household, check in, and sign up. This guide sets that page up and covers how members get accounts, how they sign in, and what to keep away from them.

## What a member's dashboard is

| Today | After phase 3 (the phone app) |
|---|---|
| A page with the `[checkmate_household]` shortcode: the household code, the people in the household with notes for staff, contact details, and who else may pick up the children | One page with the `[checkmate_app]` shortcode, installable on the phone's home screen: My workspaces, My household, My pass, Sign up and My schedule |
| The check-in page an activity's QR code opens, where signed-in members tap their household to check in | The same screens inside the app, plus scanning from the app |
| Sign-up pages from activity links or `[checkmate_register event="ID"]` | Sign up inside the app |

Set up the page now with `[checkmate_household]`; when the app ships, swap in `[checkmate_app]` on the same page so bookmarks and home-screen icons keep working.

```mermaid
flowchart LR
    S["Member signs in"] --> P["My CheckMate page<br/>(your-site/my-checkmate/)"]
    P --> H["My household<br/>people, notes, pickup adults, code"]
    P --> L["Links to sign-up pages"]
    Q["QR code at the door"] --> C["Check-in page<br/>tap household, check in"]
    S -. "not wp-admin" .-x W["wp-admin"]
```

## 1. Create the page

1. **Pages → Add New Page**. Title it **My CheckMate** (or "My Family", "My Account"), and set the address to `my-checkmate`.
2. Add a Shortcode block with `[checkmate_household]`.
3. Optional: below it, add links to current sign-up pages, or `[checkmate_register event="ID"]` blocks.
4. Publish it.

A visitor who is not signed in sees a **Sign in** button that brings them back to this page afterwards.

## 2. Make it easy to find

- Add the page to the site's main menu. To show it only to signed-in people, use a menu visibility plugin, or add a separate **Sign in** link for everyone else.
- Print or share its address with your QR code signs: "Manage your family at your-site/my-checkmate".
- On phones, members can add it to the home screen now (Share, Add to Home Screen on iPhone; menu, Add to Home screen on Android). After phase 3 it becomes a full installable app.

## 3. How members get accounts

Choose one way and tell staff which it is.

| Way | Set up | Good for |
|---|---|---|
| **Self sign-up** | Settings → General: tick **Anyone can register**, set **New User Default Role** to **CheckMate Member** | Churches and open programs; pair it with a spam-protection plugin |
| **Staff create accounts** | Users → Add New User, role **CheckMate Member**, tick "Send the new user an email" | Daycares and schools with enrolled families |
| **Guest first, account later** | Nothing: guests check in with names and a phone number, and staff invite regulars to create an account | Visitors and first-time guests |

Never make **New User Default Role** anything above CheckMate Member (and never Administrator).

In phase 2, CheckMate adds its own sign-up screen with email verification, a choice of open, approval-required or invite-only sign-up, and **Continue with Google**. These settings will move into CheckMate → Settings then.

## 4. Send members to their page after sign-in, not to wp-admin

By default, WordPress sends a member who signs in to the wp-admin profile screen and shows them the black admin bar. Neither is useful to a parent. Until CheckMate's own sign-in screen ships in phase 2, either use a login-redirect plugin (send the CheckMate Member role to `/my-checkmate/`) or add this small must-use plugin as `wp-content/mu-plugins/checkmate-member-access.php`:

```php
<?php
/**
 * Plugin Name: CheckMate member access
 * Description: Sends members to the My CheckMate page after sign-in and hides the admin bar for them.
 */

/** True for people who only use CheckMate as members: no editing rights, and no setup role in any workspace. */
function my_chkm_is_member_only( $user ) {
	if ( ! $user instanceof WP_User || ! $user->exists() || user_can( $user, 'edit_posts' ) ) {
		return false;
	}
	// Site-wide CheckMate rights, organization admins, and workspace roles that open the CheckMate screens.
	// (Not chkm_admin_area: with self-serve on, every member has it.)
	foreach ( [ 'chkm_manage_workspaces', 'chkm_org_area', 'chkm_any_edit_workspace', 'chkm_any_assign_roles', 'chkm_any_manage_activities', 'chkm_any_manage_registrations', 'chkm_any_view_reports' ] as $cap ) {
		if ( user_can( $user, $cap ) ) {
			return false;
		}
	}
	return true;
}

add_filter(
	'login_redirect',
	function ( $redirect_to, $requested, $user ) {
		// Keep a specific page the person was heading to, such as a check-in page.
		if ( my_chkm_is_member_only( $user ) && ( '' === $requested || admin_url() === $redirect_to ) ) {
			return home_url( '/my-checkmate/' );
		}
		return $redirect_to;
	},
	10,
	3
);

add_filter(
	'show_admin_bar',
	function ( $show ) {
		return my_chkm_is_member_only( wp_get_current_user() ) ? false : $show;
	}
);
```

Members can still reach their WordPress profile (to change their password) at `/wp-admin/profile.php`; link it from the My CheckMate page if you like, or use **Lost your password?** on the sign-in screen.

## 5. Members who are also staff

Roles are per workspace, so one person can be a Member in Kids check-in and a Coordinator on the greeter team. CheckMate shows each person what their roles allow:

- Staff and volunteers use the same My CheckMate page for their own household, and the check-in page (or, after phase 3, the Station screen) for their workspace.
- People with setup permissions in a workspace (Coordinator, Workspace admin) also get the **CheckMate** menu in wp-admin for that workspace only. The snippet above leaves wp-admin and the admin bar alone for them, including members who have started a self-serve workspace (they are its Workspace admin).
- On a shared tablet, use station mode (phase 3) instead of leaving a staff member signed in.

## 6. Members creating workspaces

Members can start their own workspaces, for example a potluck sign-up sheet, only if an Administrator turns on **Self-serve workspaces** under CheckMate → Settings. It is off by default. The same setting caps how many each member may start (2 by default; archived ones do not count).

With self-serve on:

- Every signed-in member gets **CheckMate → Workspaces** in wp-admin, where they add a workspace. Link to `/wp-admin/admin.php?page=chkm-workspaces` from the My CheckMate page so they can find it, since the snippet above hides their admin bar until they have a workspace.
- The new workspace is a **draft**: its creator becomes its Workspace admin, only signed-in people can open its links, it stays off the front door page, and secure pickup, rooms and labels stay off.
- An Administrator, a CheckMate Manager or an admin of its organization approves it, from the workspace's screen or from CheckMate → Organizations. The creator gets an email, and it goes live for its audience.

Tell members who approves workspaces, and check for drafts waiting. In the app (phase 3) this becomes a **New workspace** button. With self-serve off, a site admin can create the workspace and make the member its Workspace admin instead.

## 7. Privacy checklist

- Members see only their own household. They never see other families, staff notes about other children, or contact details.
- Keep the front door and activity QR addresses off public web pages; they contain secret keys. Replace a key from the activity screen if a code leaks.
- Exclude `/checkmate/` addresses and the My CheckMate page from page caching, or members may see someone else's cached page.
- Use HTTPS everywhere.
- Remove the CheckMate Member role (or delete the account) when a family leaves; their check-in history stays in the records.
