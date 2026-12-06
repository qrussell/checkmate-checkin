# CheckMate design overview

CheckMate turns a WordPress site into a phone-first check-in and sign-up app. A site runs several **workspaces**, one per program: Sunday school check-in, a VBS registration, the greeter team, a daycare roster. Each workspace starts from a type, then its admins customize it. People, households and sign-ins are shared by the whole site, so a parent enters a child's allergies once and every workspace sees them.

This document explains the structure. [Who sees what](AUDIENCES.md) shows each audience's view, and the [roadmap](ROADMAP.md) says which parts are built.

## Contents

- [Principles](#principles)
- [How the parts nest](#how-the-parts-nest)
- [Organizations (optional)](#organizations-optional)
- [Workspaces](#workspaces)
- [Draft workspaces and approval](#draft-workspaces-and-approval)
- [Roles and permissions](#roles-and-permissions)
- [People and households](#people-and-households)
- [Sign-in and accounts](#sign-in-and-accounts)
- [The phone app and station mode](#the-phone-app-and-station-mode)
- [Secret links and QR codes](#secret-links-and-qr-codes)
- [Data model](#data-model)
- [Code map](#code-map)

## Principles

- **A workspace is a program, not a single event.** It owns its activities, rooms, questions, links, staff and settings. A workspace type only sets defaults; any module can be switched on or off later.
- **One account, two ways in.** Everyone with an account is a normal WordPress user who signs in with a password or with Google, and can link the two. Guests still check in with no account.
- **Permissions in layers.** A few site roles decide who runs CheckMate as a whole. Inside each workspace, every person has a workspace role, and roles are bundles of permissions that the workspace admin can edit. One person can hold different roles in different workspaces.
- **The server decides.** Every request checks the person's permissions on the server. The app hides what a person cannot use, but hiding is never the protection.
- **One app page.** A single installable page shows each person only the screens their permissions allow. Heavy setup stays in wp-admin.
- **Children are protected by default.** Kids' check-out needs a pickup code, a signed-in parent or authorized adult, or staff. A household code alone never releases a child.

## How the parts nest

```mermaid
flowchart TD
    Site["WordPress site<br/>settings, sign-in options, text and email,<br/>shared People directory"]
    Org["Organization (optional)<br/>its own administrators"]
    WS["Workspace<br/>type, modules, audience, branding,<br/>custom fields, people and their roles"]
    Act["Activity<br/>one-off event, recurring session or volunteer shift<br/>times, capacity, its own QR link"]
    Room["Room or group (optional)<br/>Nursery, K-2, Greeters<br/>capacity, age rules, assigned staff"]
    Rec["Records<br/>registrations, check-ins and check-outs,<br/>volunteer assignments, audit log"]
    People["People directory<br/>households, people, authorized pickup adults"]

    Site --> Org
    Org --> WS
    Site -. "organizations turned off" .-> WS
    WS --> Act
    Act --> Room
    Act --> Rec
    Site --- People
    People -. "used by every workspace" .-> Rec
```

| Level | What it holds | Who manages it |
|---|---|---|
| Site | CheckMate settings, sign-in setup, text and email delivery, the People directory | Site administrators and CheckMate Managers |
| Organization (optional) | A group of workspaces with its own administrators | Organization admins |
| Workspace | One program: its type, modules, audience, branding, fields, roles and people | Workspace admins |
| Activity | Something people sign up for or attend | Workspace admins and coordinators |
| Room or group | A part of an activity with its own capacity and staff | Workspace admins and coordinators |
| Records | Registrations, attendance, assignments and the audit log | Written by CheckMate; read by people with permission |

## Organizations (optional)

Organizations are **off by default**: a small site is just a set of workspaces. A site administrator turns them on with **Organizations** under CheckMate → Settings.

- Turning them on puts every existing workspace into the **main organization**, named by **Main organization name** in the same settings. Nothing else changes for the people in those workspaces.
- Administrators and CheckMate Managers then add organizations under **CheckMate → Organizations** and choose each one's **organization admins**, who create and run only that organization's workspaces. A site admin can move a workspace from one organization to another.
- Data is **strictly scoped**: an organization admin never sees another organization's workspaces, people's workspace records, reports or audit log. The shared People directory is the only thing that spans organizations, and an organization only sees the people who belong to its workspaces.
- Uses: separate admin teams for different ministries in one church, and later a hosted, subscription-based portal where each customer is an organization.

```mermaid
flowchart LR
    subgraph Off["Organizations off (default)"]
        S1["Site"] --> W1["Kids check-in"]
        S1 --> W2["VBS registration"]
        S1 --> W3["Greeter team"]
    end
    subgraph On["Organizations on"]
        S2["Site"] --> O1["Main organization"]
        S2 --> O2["Youth ministry"]
        O1 --> W4["Kids check-in"]
        O1 --> W5["VBS registration"]
        O1 --> W6["Greeter team"]
        O2 --> W7["Youth night"]
        O2 --> W8["Summer camp"]
    end
    Off == "admin turns organizations on" ==> On
```

## Workspaces

A workspace is created from a **type**, a starting template that switches modules on and fills in defaults. The admin can change anything afterwards, or save a customized workspace as a new template.

| Type | Example | Modules on by default | Default audience |
|---|---|---|---|
| Kids check-in | Sunday school, nursery, youth night | Check-in, secure pickup, rooms, labels | Anyone with the link |
| Event registration | VBS, retreat, banquet, class | Registration, check-in | Anyone with the link |
| Volunteer management | Greeters, kitchen, kids team | Check-in, volunteer shifts | Signed-in site members |
| Sign-up sheet | Potluck, carpool, meal train | Registration | Anyone with the link |
| Membership roster | Daycare, school class, club | Check-in, secure pickup, rooms | Invited people only |
| General attendance | Small groups, classes, meetings | Check-in | Anyone with the link |

Each workspace has:

- **Audience:** anyone with the link, signed-in site members, or invited people only.
- **Modules:** registration, check-in, secure pickup, rooms and ratios, volunteer shifts, labels, messaging, and later payments. Modules that a later phase builds can already be switched on but do nothing yet.
- **Custom fields:** person fields (allergies, grade, T-shirt size), registration questions and check-in questions. A field can be required, private to staff, or printed on labels.
- **Rules:** who may check in or out, whether guests are allowed, age limits, capacity, waitlist, registration window, reminder timing.
- **Branding:** a color and an icon on its tile and in the app header, and the text of its messages.
- **Links:** its own secret link and QR code, plus one per activity.
- **Status:** draft, active (live) or archived (see below).

## Draft workspaces and approval

Site admins, CheckMate Managers and organization admins create workspaces that are **active** straight away, under CheckMate → Workspaces.

**Self-serve workspaces** let any signed-in member start one too, for example a youth leader setting up a potluck sign-up sheet without waiting for an administrator. Self-serve is **off by default**: turn on **Self-serve workspaces** under CheckMate → Settings and set how many each person may start (**2 by default**, 1 to 20; archived ones do not count). With it on, members get CheckMate → Workspaces in wp-admin, where they can add a workspace.

A self-serve workspace starts as a **draft**:

- Its creator becomes its Workspace admin and can edit it, add people and test it.
- Only signed-in people can open its links, and it stays off the public front door page.
- Secure pickup, rooms and labels stay off while it is a draft, so an unreviewed workspace never handles children's pickup. If its type uses them, they are switched on when it is approved.
- Its creator, or an admin who oversees it, can delete it while it is unapproved.

An Administrator, a CheckMate Manager, or an admin of the draft's organization approves it, from the workspace's own screen or from CheckMate → Organizations, where drafts waiting for approval are listed. It becomes active for the audience it is set to, the approval is logged, and the creator gets an email.

```mermaid
stateDiagram-v2
    [*] --> Active: site admin, CheckMate Manager<br/>or org admin creates it
    [*] --> Draft: member creates it<br/>(self-serve on, under their limit)
    Draft --> Draft: creator edits and tests,<br/>only signed-in people can open it
    Draft --> Active: Administrator, CheckMate Manager<br/>or org admin approves
    Draft --> [*]: creator or admin deletes it
    Draft --> Archived: admin archives it
    Active --> Archived: admin archives it
    Archived --> Active: restored, if it was approved
    Archived --> Draft: restored, if never approved
```

## Roles and permissions

Permissions have three layers. The first two are WordPress-wide; the third is per workspace, and is where most of the day-to-day access is decided.

```mermaid
flowchart TD
    A["Site roles (WordPress roles)<br/>Administrator, CheckMate Manager, CheckMate Member"]
    B["Organization admins (when organizations are on)<br/>manage every workspace in their organization"]
    C["Workspace roles, one per person per workspace<br/>Workspace admin, Coordinator, Staff, Volunteer, Member, custom"]
    D["Permissions<br/>edit_workspace, run_station, check_out, see_medical, ..."]
    G["Guests: no account<br/>public links, household and confirmation codes only"]

    A --> B --> C --> D
    G -. "no role, only what a public link allows" .-> D
```

### Site roles

| Site role | Can do |
|---|---|
| Administrator | Everything: CheckMate settings, sign-in setup, turning organizations and self-serve on, every workspace |
| CheckMate Manager | Create organizations and choose their admins, create and approve workspaces and templates, manage the People directory, everything in every workspace |
| Organization admin (when organizations are on) | Not a WordPress role: chosen per organization. Creates, approves and runs that organization's workspaces only |
| CheckMate Member | Has an account: own profile and household, joins workspaces they are invited to or that are open, starts draft workspaces when self-serve is on |
| Guest (no account) | Uses public links, household codes and confirmation codes |

### Workspace roles (defaults)

A workspace starts with these roles. Its admins can change which permissions each role has, copy a role, or add custom roles such as "Nursery lead".

| Permission | Workspace admin | Coordinator | Staff | Volunteer | Member |
|---|:-:|:-:|:-:|:-:|:-:|
| Edit workspace settings, roles and templates | ✅ | | | | |
| Assign workspace roles to people | ✅ | | | | |
| Create and edit activities | ✅ | ✅ | | | |
| Manage registrations and waitlist | ✅ | ✅ | | | |
| Schedule volunteers | ✅ | ✅ | | | |
| Run a check-in station, see who's here | ✅ | ✅ | ✅ | | |
| Check people out, override a pickup warning | ✅ | ✅ | ✅ | | |
| See medical, allergy and custody notes | ✅ | ✅ | ✅ | | |
| See contact details (phone, email) | ✅ | ✅ | | | |
| Message people (email, text) | ✅ | ✅ | | | |
| View reports, export CSV | ✅ | ✅ | | | |
| See own shifts, accept, decline, swap | ✅ | ✅ | ✅ | ✅ | |
| Register and check in own household | ✅ | ✅ | ✅ | ✅ | ✅ |

Nobody can hand out a role, or tick a permission, that they do not hold themselves. Every change to a workspace, its roles and who holds them is written to the workspace's **Log** tab.

Planned options for a role: limit it to certain rooms (a nursery volunteer sees only the nursery roster), and require a background check or training date, with a warning when it lapses.

### One person, many roles

Roles belong to a person **in a workspace**, not to the person. The same parent can be a Member of Kids check-in, Staff on the greeter team and the Workspace admin of the potluck sign-up sheet they created.

```mermaid
flowchart LR
    P(["Sam, a CheckMate Member"])
    P -- "Member" --> W1["Kids check-in<br/>registers and checks in own children"]
    P -- "Staff" --> W2["Greeter team<br/>runs the welcome station"]
    P -- "Workspace admin" --> W3["Potluck sign-up (Sam's self-serve draft)<br/>edits everything"]
```

### How a request is checked

```mermaid
flowchart TD
    R["Request: for example, check out a child at an activity"] --> SA{"Site administrator<br/>or CheckMate Manager?"}
    SA -- yes --> OK["Allowed"]
    SA -- no --> OA{"Organizations on, and an admin<br/>of this workspace's organization?"}
    OA -- yes --> OK
    OA -- no --> WR{"Has a role in this workspace<br/>with the permission?"}
    WR -- yes --> OK
    WR -- no --> PUB{"Does a public rule allow it?<br/>guest check-in, pickup code"}
    PUB -- yes --> OK
    PUB -- no --> NO["Refused, and the app hides the action"]
```

In code, `chkm_can( $permission, $workspace_id )` answers the workspace part, and `chkm_can_in_event()` does the same for an activity's workspace.

## People and households

People and households are stored once for the whole site and shared by every workspace.

- A **household** has a household code, contact details (email or phone, and the preferred one), its people (children and adults) and its **authorized pickup adults**. A parent can add another user as someone allowed to pick up their children.
- A person's notes for staff (allergies, medical, custody) are visible only to roles with the "See medical, allergy and custody notes" permission.
- **Guests** type names and a phone number each time, or use a household code. A guest visit can become an account later.

## Sign-in and accounts

| Way in | How it works | Status |
|---|---|---|
| Username or email and password | CheckMate's own sign-in and sign-up forms in the app (no trip to `wp-login.php`), email verification; the admin chooses open sign-up, sign-up with approval, or invite-only | Planned, phase 2 (WordPress sign-in works today) |
| Continue with Google | Built-in Google sign-in with the authorization-code flow; the admin pastes a Client ID and secret. Nextend Social Login can be used instead if it is installed | Planned, phase 2 |
| No account (guest) | Names and phone number, household code, or a registration confirmation code | Built |

Linking is never silent. If someone uses Google with an email that matches an existing account, CheckMate asks for that account's password (or emails a one-time link) before linking, so controlling a matching Google address is not enough to take over an account. A sign-in method can only be unlinked if another way in remains.

```mermaid
sequenceDiagram
    actor U as Person
    participant App as CheckMate app page
    participant G as Google
    participant WP as WordPress
    U->>App: Continue with Google
    App->>G: Authorization request
    G-->>App: Code
    App->>G: Exchange code (server side)
    G-->>App: Verified email and Google account id
    App->>WP: Is this Google account already linked?
    alt Linked
        WP-->>U: Signed in
    else Email matches an existing account
        App->>U: Confirm with that account's password or an emailed link
        U->>App: Confirms
        App->>WP: Link Google account, sign in
    else New person
        App->>WP: Create account if sign-up is open
        WP-->>U: Signed in, can add a password later
    end
```

## The phone app and station mode

One page with the `[checkmate_app]` shortcode is the whole app (planned for phase 3). It installs to the home screen on iPhone, Android and desktop, opens full screen without the theme around it, and shows each person only the screens their permissions allow. [Who sees what](AUDIENCES.md) lists the screens for each audience.

**Station mode** turns a shared tablet into a check-in station for one workspace or room. The device gets its own token instead of a personal sign-in, so nobody's account stays open on it. Self stations can check people in but never out. A PIN leaves station mode, and an admin can revoke any station from wp-admin.

```mermaid
flowchart LR
    C["Coordinator signs in on a tablet"] --> S["Starts station mode<br/>for a workspace or room"]
    S --> T["Tablet holds a station token,<br/>coordinator is signed out"]
    T --> K{"Station kind"}
    K -- "Staffed station" --> SC["Check in and check out,<br/>pickup code check"]
    K -- "Self station" --> SI["Check in only"]
    T -- "PIN" --> X["Leave station mode"]
    A["Admin in wp-admin"] -- "Revoke" --> T
```

What a browser app can and cannot do:

| Capability | Plan | Limits |
|---|---|---|
| Install to home screen | Web app manifest and service worker from the plugin | Needs HTTPS; on iPhone, install is manual (Share, Add to Home Screen) |
| QR scanning | Phone camera in the browser | Needs camera permission |
| Offline | App shell and today's rosters cached; check-ins queued and sent later | Sign-up and registration need a connection |
| Push notifications | Standard web push | On iPhone only after install, iOS 16.4 or later |
| Text messages | Twilio, or the `chkm_send_text` filter | Costs per message |
| Scheduled reminders | WordPress cron | Low-traffic sites need a real server cron |
| Label printing | Browser print to a label printer | One print dialog per job |

## Secret links and QR codes

Check-in and sign-up pages live at secret addresses that cannot be found by browsing or guessing:

- `/checkmate/<32-character key>/` (or `?chkm_key=<key>` without pretty permalinks). The site-wide key opens a **front door** page listing every open activity, for a permanent sign.
- Each activity has its own check-in key, and a separate **registration** key (`/checkmate/register/<key>/`) that never opens check-in.
- Each workspace gets its own key as well.
- Any key can be replaced to retire old printed codes without touching the others.

## Data model

Tables use the `wp_chkm_` prefix (shown without it).

```mermaid
erDiagram
    ORGANIZATIONS ||--o{ WORKSPACES : "groups (when on)"
    ORGANIZATIONS ||--o{ ORGANIZATION_PEOPLE : "has admins"
    WORKSPACES ||--o{ WORKSPACE_ROLES : defines
    WORKSPACES ||--o{ WORKSPACE_PEOPLE : has
    WORKSPACE_ROLES ||--o{ WORKSPACE_PEOPLE : "given to"
    WORKSPACES ||--o{ EVENTS : "runs (activities)"
    WORKSPACES ||--o{ AUDIT_LOG : records
    EVENTS ||--o{ REGISTRATIONS : receives
    REGISTRATIONS ||--o{ REGISTRATION_PEOPLE : lists
    EVENTS ||--o{ ATTENDANCE : records
    HOUSEHOLDS ||--o{ MEMBERS : contains
    HOUSEHOLDS ||--o{ AUTHORIZED_ADULTS : allows
    MEMBERS ||--o{ ATTENDANCE : "checked in or out"
    MEMBERS ||--o{ REGISTRATION_PEOPLE : "signed up"

    WORKSPACES {
        int id
        int organization_id
        string name
        string type
        string audience
        string status "draft, active, archived"
        string modules
        bool self_serve
        string secret_key
        int created_by
        int approved_by
    }
    ORGANIZATION_PEOPLE {
        int organization_id
        int user_id
        string role_key "admin"
    }
    WORKSPACE_PEOPLE {
        int workspace_id
        int user_id
        string role_key
    }
    EVENTS {
        int id
        int workspace_id
        int organization_id
        string preset "general or kids"
        string secret_key
        string registration_key
    }
    HOUSEHOLDS {
        int id
        string household_code
        string contact
        int user_id
    }
    ATTENDANCE {
        int event_id
        int member_id
        string action "in or out"
        string pickup_code
        int by_user
    }
```

The audit log records changes to each workspace, who granted which role, and who approved or moved a workspace. Check-outs made without a pickup code are recorded with the attendance. Field names in the diagram are simplified; `includes/db.php` is the source of truth.

## Code map

| Path | What it does |
|---|---|
| `checkmate-checkin.php` | Plugin header, constants, updater, activation and upgrades |
| `includes/roles.php` | Site roles and capabilities |
| `includes/workspaces.php` | Workspaces, types, modules, workspace roles and `chkm_can()` permission checks, organization admins, self-serve drafts and approval, templates, audit log, migration |
| `includes/people.php` | The shared People directory |
| `includes/db.php` | Database tables and upgrades |
| `includes/events.php` | Activities (events) and presets |
| `includes/registration.php`, `public/registration.php` | Registration, waitlist, confirmations, `[checkmate_register]` |
| `includes/checkin.php`, `public/checkin.php` | Check-in, check-out, secure pickup, Who's here, `[checkmate_household]` |
| `includes/secret-url.php`, `templates/` | Secret links and the pages they open |
| `admin/workspaces.php` | CheckMate → Workspaces: list, add from a type or template, drafts and approval, Settings, People, Roles and Log tabs |
| `admin/organizations.php` | CheckMate → Organizations (only when organizations are on): organizations, their admins, drafts waiting for approval |
| `admin/events.php` | CheckMate → Activities: add and edit activities, their QR codes |
| `admin/households.php` | CheckMate → People: the households directory and CSV export |
| `admin/settings.php` | CheckMate → Settings and the menu |
| `tests/` | PHPUnit tests for the pure helpers (`composer test`) |
