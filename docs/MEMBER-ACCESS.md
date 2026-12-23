# Member access: giving members their dashboard

Members (parents, attendees, volunteers) never need wp-admin. Their dashboard is on the public site: the CheckMate account page, their household, and the check-in and sign-up pages. This guide covers how members get accounts, how they sign in, where they go, and what stays private.

## What a member's dashboard is

| On the website | In the app (`/checkmate/app/`, or a `[checkmate_app]` page) |
|---|---|
| **Account page** at `/checkmate/account/` (or any page with `[checkmate_account]`): sign in, create an account, Continue with Google, accept an invite, then contact details, password, linked sign-ins and the workspaces they can open | Home, with their workspaces and what is open for check-in; the Account link opens the account page |
| **My household**, on any page with `[checkmate_household]`: the family code, the parents who keep it (invite another parent by email), the people in it with their date of birth, grade, alerts and private notes for staff, contact details, who else may pick up the children and who may not | **Household**, the same screen, and **My pass**: the family code as a QR code a station scans |
| The **check-in page** an activity's QR code opens, where signed-in members tap their household | The same check-in screens inside the app |
| **Sign-up pages** from activity links or `[checkmate_register event="ID"]` | **Sign up**: what is open for registration in their workspaces |
| | **My schedule**, for volunteers: shifts to accept or decline, swaps, days they cannot serve |

```mermaid
flowchart LR
    S["Member signs in<br/>password or Google"] --> A["Account page<br/>/checkmate/account/"]
    A --> H["My family page<br/>[checkmate_household]"]
    A --> W["Workspaces they belong to"]
    Q["QR code at the door"] --> C["Check-in page<br/>tap household, check in"]
    S -. "CheckMate keeps members out" .-x X["wp-admin"]
```

## 1. Choose how people get accounts

Under **CheckMate → Settings → Accounts**, choose the sign-up mode:

| Mode | What happens | Good for |
|---|---|---|
| **Open** (default) | Anyone can create an account: they type their name and email and confirm it with a 6-digit code, and get the Member role | Churches and open programs |
| **Needs approval** | People confirm their email the same way and can check their own household in to activities open to everyone; the Member role waits until a CheckMate Manager approves them | Sites that want to know everyone first |
| **Invite only** | People need an invite from a workspace | Daycares and schools with enrolled families |

Whatever the mode, a workspace admin can **invite** someone by email with a role. The link lets them create an account (even when sign-up is invite only) or sign in, and puts them in the workspace.

Nobody needs a password to start: every QR code page has **I'm new** and **Sign in** tabs, and both work with a code sent by email. Members can add a password or link Google later. Accounts that can edit the website (`edit_posts`) never sign in by code (filter: `chkm_code_signin_allowed`).

Existing WordPress users sign in on the account page with their usual username or email and password. You do not need WordPress' own **Anyone can register** setting; leave it off unless the website needs it for something else.

## 2. Turn on Continue with Google (optional)

Paste a Google client ID and secret under **CheckMate → Settings → Accounts**. Members then see **Continue with Google** on the account page and on `wp-login.php`. In the Google Cloud console, add `https://your-site/checkmate/google/` as an authorized redirect URI.

When a Google account's email matches an existing account, CheckMate links them so nobody ends up with two accounts. If Google runs that mailbox (a Gmail address, or an address of the Google Workspace domain the Google account belongs to), signing in with Google already proves the person reads it, so CheckMate links straight away and emails the account to say so. For any other address, Google only checked it once when the Google account was made, so the person opens a link CheckMate emails to that address (or types that account's password) once before linking; that keeps someone who now holds an old address from taking over the account. Members can link or unlink Google from the account page, as long as another way in remains. Sites already using Nextend Social Login can keep it.

## 3. Add a My family page

1. **Pages → Add New Page**. Title it **My family** (or "My household") and set the address, for example `my-family`.
2. Add a Shortcode block with `[checkmate_household]`, and publish it.
3. Optional: add links to current sign-up pages, or `[checkmate_register event="ID"]` blocks, below it.

A visitor who is not signed in sees a **Sign in** button that brings them back to this page.

## 4. Make it easy to find

- Add **My account** (`/checkmate/account/`) and **My family** to the site's menu.
- Print or share the account address with your QR code signs: "Sign in or create your family's account at your-site/checkmate/account".
- Or keep CheckMate off the public site: turn on **QR codes only** under CheckMate → Settings, and hand out the sign-in and sign-up QR codes (printed, or with `[checkmate_qr link="signin"]` / `[checkmate_qr link="signup"]` on a members' page) instead of the plain addresses. See the [admin guide](guide/admins.md).
- Point members to the app (`/checkmate/app/`): an **Install the app** card in the app and on the QR code pages installs it on Android with one tap and shows iPhone users the Share → Add to Home Screen steps; it then opens full screen like an app.

## 5. wp-admin stays closed to members

CheckMate does this itself: people whose only roles are CheckMate roles are sent to the account page if they open wp-admin, and they do not see the admin bar. Nothing to install.

They reach wp-admin only when they need it for CheckMate: a role with setup permissions in some workspace (Coordinator, Workspace admin) or organization admin. Starting or managing their own workspace does not need it: that is in the app. Even then they see only the CheckMate screens for what they run, and get no WordPress admin rights.

Someone who also needs to edit the website gets a WordPress role for that, such as Editor, set as usual under **Users → Edit user**. The **CheckMate access** field on the same screen (None, Member or Manager) is separate, and CheckMate never changes the WordPress role. See [Two separate layers](DESIGN.md#two-separate-layers).

## 6. Members who are also staff

Roles are per workspace, so one person can be a Member in Kids check-in and a Coordinator on the greeter team.

- Staff and volunteers use the same account and My family pages for their own household, and the check-in page (after phase 3, the Station screen) for their workspace.
- People with setup permissions in a workspace also get the **CheckMate** menu in wp-admin for that workspace only. Workspace admins can do the workspace part in the app instead (**Manage workspaces** on Home).
- On a shared tablet, use station mode (phase 3) instead of leaving a staff member signed in.

## 7. Members creating workspaces

Members can start their own workspaces, for example a potluck sign-up sheet, only if an Administrator turns on **Self-serve workspaces** under CheckMate → Settings. It is off by default. The same setting caps how many each member may start (2 by default; archived ones do not count).

With self-serve on:

- Every signed-in member sees **New workspace** on the app's **Home** and starts one there, without wp-admin.
- The member **owns** the new workspace and is its Workspace admin. It starts as a **draft**: only signed-in people can open its links, it stays off the front door page, and secure pickup, rooms and labels stay off.
- An Administrator, a CheckMate Manager or an admin of its organization approves it. They see its name, owner and status, not its people. The owner gets an email, and it goes live for its audience.

Owners and Workspace admins then run it from **Manage workspaces** on the app's Home: Dashboard, Settings, People (add, invite, change roles), Roles, Rooms, the Log and its activities (QR codes, registrations, volunteer schedules, CSV downloads), with the same screens and checks as wp-admin. Approvers approve it from the phone too, under **Waiting for approval**. With self-serve off, a site admin can create the workspace and then transfer it to the member, who manages it the same way.

## 8. Privacy checklist

- Members see only their own household, never other families, staff notes about other children, or other people's contact details.
- Workspace contents are seen only by the people their owner adds. Site admins see a workspace's name, owner and status; looking inside takes emergency access, which needs a reason, lasts one hour, emails the owner and is logged.
- Five wrong passwords lock an account for 15 minutes and email its owner; sign-up is rate-limited and has a spam trap.
- Keep the front door and activity QR addresses off public web pages; they contain secret keys. Replace a key from the activity screen if a code leaks.
- Exclude `/checkmate/` addresses and the My family page from page caching, or members may see someone else's cached page.
- Photos (if turned on under Settings) are seen only by the family and by staff who can check people out, while that family has someone checked in today. They are never in downloads or on offline devices, and a family can remove them at any time.
- Screening questions keep only the result (passed, or let in by staff), never the answers, and clear it after 14 days or the days you set.
- Use HTTPS everywhere.
- Set **CheckMate access** to None (or delete the account) when a family leaves; their check-in history stays in the records.
