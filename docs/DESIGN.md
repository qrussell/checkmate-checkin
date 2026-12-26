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
- [Kids and volunteers](#kids-and-volunteers)
- [Offline check-in](#offline-check-in)
- [Dashboard and reports](#dashboard-and-reports)
- [Reminders, photos and screening](#reminders-photos-and-screening)
- [Sunday tools added after the first previews](#sunday-tools-added-after-the-first-previews)
- [Secret links and QR codes](#secret-links-and-qr-codes)
- [Data model](#data-model)
- [Code map](#code-map)

## Principles

- **A workspace is a program, not a single event.** It owns its activities, rooms, questions, links, staff and settings. A workspace type only sets defaults; any module can be switched on or off later.
- **One account, two ways in.** Everyone with an account is a normal WordPress user who signs in with a password or with Google, and can link the two. Guests still check in with no account.
- **WordPress rights and CheckMate rights are separate.** Being an admin in CheckMate never makes someone an admin of the WordPress site. A WordPress Administrator can run CheckMate's settings, but that does not let them into anyone's workspace.
- **Workspaces belong to their owners.** Whoever creates a workspace owns it. Inside it, every person has a workspace role, a bundle of permissions the workspace admin can edit. One person can hold different roles in different workspaces.
- **Private by membership.** A workspace's people, registrations, check-ins and notes are visible only to its members, as their roles allow, and that includes site administrators. Oversight sees a workspace's name, owner and status, and looking inside takes a logged, owner-notified emergency step.
- **The server decides.** Every request checks the person's permissions on the server. The app hides what a person cannot use, but hiding is never the protection.
- **One app page.** A single installable page shows each person only the screens their permissions allow. Workspace owners and admins never need wp-admin: the app shows the same screens and checks for their workspaces (Dashboard, Settings, People, Roles, Rooms, Log) and activities (setup, QR codes, registrations, volunteer schedule, CSV downloads), and overseers approve drafts there. Administrators and CheckMate Managers manage accounts on the app's Users screen (approve, lock, password reset; access levels for Administrators only), which shows which workspaces a person belongs to but never what is inside them. Only site-level oversight (suspend, transfer, emergency access, templates, the site-wide Reports) stays in wp-admin.
- **Children are protected by default.** Kids' check-out needs a pickup code with a verified name, a signed-in parent, or staff who checked a photo ID, and by default staff complete it. A family code alone never releases a child.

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
- Administrators and CheckMate Managers then add organizations under **CheckMate → Organizations** and choose each one's **organization admins**, who create and oversee only that organization's workspaces. A site admin can move a workspace from one organization to another.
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
- **Modules:** registration, check-in, secure pickup, rooms and ratios, volunteer shifts, labels, messaging, and later payments. All of them work.
- **Custom fields:** person fields (allergies, grade, T-shirt size), registration questions and check-in questions. A field can be required, private to staff, or printed on labels.
- **Rules:** who may check in or out, whether guests are allowed, age limits, capacity, waitlist, registration window, reminder timing.
- **Branding:** a color and an icon on its tile and in the app header, and the text of its messages.
- **Links:** its own secret link and QR code, plus one per activity.
- **Status:** draft, active (live) or archived (see below).

## Draft workspaces and approval

Site admins, CheckMate Managers and organization admins create workspaces that are **active** straight away, under CheckMate → Workspaces.

**Self-serve workspaces** let any signed-in member start one too, for example a youth leader setting up a potluck sign-up sheet without waiting for an administrator. Self-serve is **off by default**: turn on **Self-serve workspaces** under CheckMate → Settings and set how many each person may start (**2 by default**, 1 to 20; archived ones do not count). With it on, members get a **New workspace** button on the app's Home; starting one does not open wp-admin to them.

A self-serve workspace starts as a **draft**:

- Its creator becomes its Workspace admin and can edit it, add people and test it.
- Only signed-in people can open its links, and it stays off the public front door page.
- Secure pickup, rooms and labels stay off while it is a draft, so an unreviewed workspace never handles children's pickup. If its type uses them, they are switched on when it is approved.
- Its creator, or an admin who oversees it, can delete it while it is unapproved.

An Administrator, a CheckMate Manager, or an admin of the draft's organization approves it, from the workspace's own screen, from CheckMate → Organizations, where drafts waiting for approval are listed, or on a phone from **Waiting for approval** in the app's Workspaces screen (Home shows how many are waiting). It becomes active for the audience it is set to, the approval is logged, and the creator gets an email.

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

> **Status:** decided on 2026-12-06 and built in phase 2. Suspending a workspace, view-only emergency access and logging each page viewed were added in phase 3.

### Two separate layers

Access has two layers that never grant each other's rights.

```mermaid
flowchart LR
    subgraph WP["Layer 1: WordPress roles<br/>what someone can do to the website"]
        WA["Administrator<br/>plugins, themes, users, settings"]
        WE["Editor, Author, Contributor<br/>posts and pages"]
        WS["Subscriber or no WordPress role<br/>own profile only"]
    end
    subgraph CM["Layer 2: CheckMate access<br/>what someone can do in CheckMate"]
        CS["Site oversight<br/>CheckMate Manager role, or WordPress Administrator"]
        CO["Organization admin<br/>chosen per organization"]
        CW["Workspace roles, by membership<br/>owner, Workspace admin, Coordinator,<br/>Staff, Volunteer, Member, custom"]
        CG["Guests: no account<br/>public links and codes only"]
    end
    WA -- "also gets site oversight" --> CS
    CS -. "never grants" .-x WA
    CO -. "never grants" .-x WA
    CW -. "never grants" .-x WA
    CS -. "oversight does not include<br/>membership" .-x CW
```

- **CheckMate roles never grant WordPress rights.** The CheckMate Manager and CheckMate Member roles carry only CheckMate capabilities and WordPress' basic `read`. Organization admins and workspace roles are CheckMate records, not WordPress roles. None of them can install plugins, edit pages, change themes or manage WordPress users.
- **WordPress Administrators can act as CheckMate site admins.** They get CheckMate settings and site oversight. That still does not make them members of any workspace.
- **Limited WordPress access is a separate choice.** Someone who should edit the website's pages and also run a workspace gets a WordPress role for the first (Editor, for example) and CheckMate access for the second. **Users → Edit user** has a **CheckMate access** field (None, Member or Manager) beside the WordPress role, and CheckMate never changes the WordPress role.

| Person | WordPress role | CheckMate access |
|---|---|---|
| Website owner or IT | Administrator | Site oversight and settings; members of workspaces only where added |
| Ministry director who runs CheckMate but must not change the website | CheckMate Manager only | Site oversight: organizations, approvals, suspensions, transfers |
| Communications staff who edit the website and run kids' check-in | Editor plus CheckMate Member | Workspace admin of Kids check-in |
| Parent who started a potluck sign-up sheet | CheckMate Member | Owner and Workspace admin of that workspace |
| Nursery volunteer | CheckMate Member | Staff in Kids check-in |
| Visitor | none | Guest |

### Ownership, oversight and privacy

- **Every workspace has one owner:** whoever created it, so the owner does not need to be a WordPress admin. The owner is always a Workspace admin of it and cannot be removed; ownership changes only by transfer. Workspaces from before phase 2 are owned by their Workspace admin, or else by the first site Administrator.
- **The app is membership-based for everyone.** A person sees a workspace in the app only if they have a role in it. A WordPress Administrator who is not a member of someone's workspace does not see it in their dashboard.
- **Oversight sees the outside, not the inside.** In wp-admin, site overseers (WordPress Administrators and CheckMate Managers), and organization admins for their own organization, see each workspace's name, type, organization, owner, status and dates. They can approve a draft, move a workspace to another organization, archive or restore it, transfer its ownership (for example when the owner leaves), or delete it. They cannot browse its people, registrations, check-ins, notes, reports or log. The one exception is CheckMate → Reports, which gives them each workspace's totals (activities, sessions, check-ins, people, first-time guests, registrations) as plain numbers, never names, so a site or an organization can see how its programs are doing.
- **Archiving** stops a workspace's links for everyone but keeps its data, until an overseer restores it.
- **Suspending** also closes a workspace's links and screens to everyone, its owner included, and keeps its data. An overseer suspends it from the Oversight tab with an optional reason, which is emailed to the owner. Unlike archiving, only a site admin can lift it.
- **Emergency access** is the only way for an overseer to look inside a workspace they are not a member of, for example in a safeguarding concern or when the owner can't be reached. They must give a reason of at least a few words and get **one hour** of access, which they can end early. The owner and the workspace's admins are emailed the reason at once, and the request, its approval or refusal, the access and any early end are kept in the workspace's Log. During that hour the access is view-only: they can read what a Workspace admin can, but nothing can be changed, and every page they open is kept in the Log.
- **Second approval (optional).** A setting under CheckMate → Settings, off by default, makes emergency access wait until a different person who oversees the workspace approves it; they are asked by email, and a request not approved within a day lapses. Turning the setting on or off emails every Administrator and CheckMate Manager and is logged, so it cannot be quietly switched off before an access.
- **The People directory follows membership too.** CheckMate → People shows an admin only the households of workspaces they belong to, and the ones they added themselves, not every household on the site.

```mermaid
sequenceDiagram
    actor A as Site overseer
    participant CM as CheckMate (wp-admin)
    participant L as Workspace log
    actor O as Workspace owner
    A->>CM: Emergency access to a workspace
    CM->>A: Reason required
    A->>CM: Gives the reason
    CM->>L: Records who, when and why
    opt Second approval setting is on
        CM->>CM: Waits for a second admin to approve
    end
    CM->>O: Emails the owner and workspace admins the reason
    CM-->>A: Access for one hour
    A->>CM: Ends it, or the hour runs out
    CM->>L: Records the end
```

**The limit:** whoever controls the web server or database, which includes a WordPress Administrator who can install plugins, can read the data directly, so CheckMate cannot hide it from them completely. It keeps personal data out of their normal screens and makes looking inside a deliberate, visible act. The same applies to a future hosted portal, where the host runs the server.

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
| Send urgent messages to families of everyone checked in | ✅ | ✅ | | | |
| Send group messages to families, registrants, volunteers and the team | ✅ | ✅ | | | |
| View reports, export CSV | ✅ | ✅ | | | |
| See own shifts, accept, decline, swap | ✅ | ✅ | ✅ | ✅ | |
| Register and check in own household | ✅ | ✅ | ✅ | ✅ | ✅ |

Nobody can hand out a role, or tick a permission, that they do not hold themselves. Every change to a workspace, its roles and who holds them is written to the workspace's **Log** tab.

A role can be limited to certain rooms (a nursery volunteer sees only the nursery's children and roster). Planned: require a background check or training date, with a warning when it lapses.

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
    R["Request about a workspace,<br/>for example check out a child"] --> WR{"Member of this workspace<br/>with a role that has the permission?"}
    WR -- yes --> OK["Allowed"]
    WR -- no --> PUB{"Does a public rule allow it?<br/>guest check-in, pickup code"}
    PUB -- yes --> OK
    PUB -- no --> OV{"An oversight action, such as approve, archive,<br/>transfer or view name and status, by someone<br/>who oversees this workspace?"}
    OV -- yes --> META["Allowed, outside only"]
    OV -- no --> EA{"Open emergency access<br/>for this person?"}
    EA -- yes --> RO["Allowed for the hour,<br/>logged, owner notified"]
    EA -- no --> NO["Refused, and the app hides the action"]
```

In code, `chkm_can( $permission, $workspace_id )` answers the workspace part, and `chkm_can_in_event()` does the same for an activity's workspace. Oversight actions check `chkm_oversees_workspace()` instead, and emergency access is an `access_grants` row that expires after an hour.

## People and households

People and households are stored once for the whole site and shared by every workspace. Staff and admins see a household only through a workspace they belong to; the People directory in wp-admin follows the same rule.

Each workspace's **Families** tab (wp-admin and the app) lists the households tied to that workspace: families who signed up or checked in at one of its activities, registered, were imported, or have a parent with a role there. It needs **View reports**; contact details follow **See contact details**, alerts **See medical, allergy and custody notes**. It is read only, with search, a logged CSV download and a Message button.

- A **household** has a family code, contact details (email or phone, and the preferred one), its people (children and adults) and its **authorized pickup adults**. A parent can add another user as someone allowed to pick up their children; an email typed for someone with no account yet is linked once an account confirms that address.
- **Co-parents** keep a household with its owner. The owner or a co-parent invites one by email; the invite works only for an account with that address, for 14 days. Co-parents have the owner's rights in the household except removing other parents, which only the owner can do. Anyone may leave; when the owner leaves or is deleted, the longest-standing co-parent becomes owner. Invites, joins, removals, leaving and ownership changes are logged, and the people affected are emailed.
- A person's notes for staff (allergies, medical, custody) are visible only to roles with the "See medical, allergy and custody notes" permission.
- **Guests** type names and a phone number each time, or use a family code. A guest visit can become an account later.

## Sign-in and accounts

| Way in | How it works | Status |
|---|---|---|
| Username or email and password | The account page at `/checkmate/account/` (or `[checkmate_account]`): sign in, sign up with email confirmation, password, contact details and linked sign-ins. The admin chooses open sign-up (default), sign-up that needs approval, or invite-only | Built |
| Continue with Google | Built-in Google sign-in with the authorization-code flow, on the account page and `wp-login.php`; the admin pastes a client ID and secret. Nextend Social Login can be used instead if it is installed | Built |
| Invite | A workspace admin invites someone by email with a role; the link creates an account (even when sign-up is invite-only) or signs them in, and adds them to the workspace | Built |
| No account (guest) | Names and phone number, family code, or a registration confirmation code | Built |

Linking only happens with proof that the person reads the account's mailbox. If someone uses Google with an email that matches an existing account and Google runs that mailbox (Gmail, or the Google Workspace domain in Google's `hd` claim), the Google sign-in is that proof: CheckMate links, signs them in and emails the account. For any other address CheckMate emails a one-time link (or accepts that account's password) first, because Google's check of a non-Google address may be years old. A sign-in method can only be unlinked if another way in remains.

Safeguards: five wrong passwords lock an account for 15 minutes on every sign-in form (twenty lock a network address), and the account's owner is emailed. Sign-up is limited per network address and has a spam trap. People whose only roles are CheckMate roles are kept out of wp-admin and do not see the admin bar, unless they run something in CheckMate.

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

One page with the `[checkmate_app]` shortcode (or `/checkmate/app/`) is the whole app. It installs to the home screen on iPhone, Android and desktop, opens full screen without the theme around it, and shows each person only the screens their permissions allow. [Who sees what](AUDIENCES.md) lists the screens for each audience.

**Station mode** turns a shared tablet into a check-in station for one activity, or for every open activity of a workspace. [Check-in stations](STATIONS.md) is the setup guide. The device gets its own token instead of a personal sign-in, so nobody's account stays open on it. Self stations can check people in but never out. A PIN leaves station mode, and an admin can revoke any station from wp-admin.

```mermaid
flowchart LR
    C["Coordinator signs in on a tablet"] --> S["Starts station mode<br/>for an activity or a workspace"]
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
| Install to home screen | Web app manifest and service worker from the plugin | Needs HTTPS. An install card (`templates/install-banner.php`, `assets/install.js`) uses the browser's install prompt on Android and shows the Share, Add to Home Screen steps on iPhone; QR code pages link to the app to install it. Hidden when installed, on stations, and for 30 days after it is closed |
| QR scanning | Phone camera in the browser | Needs camera permission |
| Offline | Optional (off by default): stations and staff phones keep today's check-in list, encrypted, and queue check-ins to send later. See [Offline check-in](#offline-check-in) | Sign-up, registration and new families need a connection |
| Push notifications | Standard web push | On iPhone only after install, iOS 16.4 or later |
| Text messages | Twilio, or the `chkm_send_text` filter | Costs per message |
| Scheduled reminders | WordPress cron | Low-traffic sites need a real server cron |
| QR scanning at a station | The browser's barcode reader (Chrome on Android) fills the code box from a member's pass | Where the browser has none (Safari), the code is typed |
| Label printing | Browser print to a label printer, 2.25 x 1.25 inch labels | One print dialog per job |

## Kids and volunteers

Built in phase 4.

**Recurring activities.** An activity can repeat every week on the weekday it starts (every Sunday). Each check-in is recorded with its session date, so Who's here, the counts and the station show only today's session, and a weekly activity takes check-ins only on its day.

**Rooms and groups** (the rooms module). A workspace's **Rooms** tab lists rooms in order, each with an optional capacity, an age range (2 to 3 means until the 4th birthday) and a grade range. At check-in each child gets a suggested room in a **Class** list: the room they went to last time if they still fit it and it has space, else the first room that fits and has space. Families and staff may pick another room; nothing is forced. A room with both rules takes a child who fits either. A guest's form asks each child's date of birth when some room has an age rule, and their school grade when some room has a grade rule (either one will do when rooms use both); both are kept with the guest's check-in for the class roster and cleared by Keep old records. A child who fits no room, or whose rooms are all full, is still checked in, and the screen says so. Who's here groups people by room, with each room's count out of its capacity, and staff can move a checked-in child to another room (logged; with the door scan on, the new room receives them).

**Class rosters** are built from attendance: each room lists every child checked in to it, with age and grade today, first and last visit and number of visits, and a status (Coming, Not seen lately after 6 weeks by default per workspace, Aged out with the room they fit now, Younger than the room, Moved on). Rosters have filters and a CSV download (logged). School grades move up by one each year on the date in **Settings → New school year** (August 1 by default); Grade 12 is cleared.

**Alerts and private notes.** Each person in a household has a date of birth, a school grade, **alerts** (a short line such as "Peanut allergy") and **private notes**. Alerts show to people who run check-in and print on name labels. Private notes show only to roles with "See medical, allergy and custody notes" and never print.

**Not allowed to pick up.** A household lists people who must never collect its children (for example under a custody order). Staff see the names on Who's here. A staff check-out is refused when the name typed for the person picking up matches one of them, and for those children staff must type who is picking up and tick that they checked it is not someone on the list.

**Labels** (the labels module). After a check-in on a station, or by someone who runs check-in, **Print labels** prints a name label for each child, with their room, alerts and pickup code, and a parent stub with the pickup code. Members and guests never get labels.

**My pass.** A member's app shows their family code as a QR code. A station's check-in screen has **Scan a pass** where the browser can read QR codes; elsewhere the code is typed.

**Volunteer shifts** (the volunteers module).

```mermaid
flowchart LR
    S["Scheduler<br/>(schedule volunteers)"] --> P["Positions on an activity<br/>Greeter x 2"]
    P --> A["Schedules a person for a date<br/>warned about blockout days<br/>and double bookings"]
    A --> E["Volunteer emailed"]
    E --> M["My schedule in the app"]
    M --> Y["Accept"]
    M --> N["Decline"]
    M --> W["Ask for a swap"]
    W --> T["Another volunteer<br/>takes it"]
    Y --> R["Reminder email<br/>the day before"]
```

- Positions are set on the activity's screen in wp-admin by people with "Schedule volunteers", who pick a date and a person for each position. Anyone in the workspace whose role has "See own shifts" can be scheduled.
- Volunteers answer in **My schedule** in the app, and keep the days they cannot serve there (blockout dates). Schedulers see those days, and other shifts the same day, next to each name.
- A swap stays the first volunteer's shift until someone else in the workspace takes it from their own My schedule; the first volunteer is then emailed.
- A daily WordPress task emails a reminder the day before each accepted or unanswered shift, once.

## Offline check-in

Built in phase 4, from the rules decided on 2026-12-07. Off by default: an Administrator turns it on under **CheckMate → Settings**, where a warning says personal details will be kept on devices.

```mermaid
flowchart TD
    ON["Online: the app on a station<br/>or a staff phone"] --> ASK{"May this device<br/>keep a list?"}
    ASK -- "station for the activity,<br/>or runs check-in in the workspace" --> L["Downloads today's list<br/>for that activity, encrypted"]
    ASK -- "member, or anyone else" --> NONE["Keeps nothing,<br/>and deletes any list it had"]
    L --> OFF["Site unreachable:<br/>offline check-in screen"]
    OFF --> Q["Check-ins and check-outs<br/>queued, encrypted"]
    Q --> SYNC["Back online: sent to the site"]
    SYNC --> DEL["Deleted from the device<br/>once the site confirms"]
    L --> END["End of the day, sign-out,<br/>or after the set number of days:<br/>list deleted"]
```

- **The site decides** what a device may download, with the same permission checks as every page. A station gets its own activity (or its workspace's open activities). A person gets lists only for activities of workspaces where they run check-in. A member's phone gets nothing: never a list, never another family.
- **The list holds only what check-in needs**: the households that came to the workspace's activities in the last year or registered for the activity, with a salted hash of their family codes (never the codes), first and last names, and child or adult. Staff lists also hold alerts, grade, age and who may not pick up, and who is here now with a hash of their pickup codes. A self check-in kiosk gets names only. Private notes, phone numbers and email addresses are never sent.
- **Encrypted on the device**: kept in the browser's IndexedDB, encrypted with AES-GCM under a key the browser makes and will not export.
- **Kept for the session**: the list stays all day so check-in is fast, and is deleted when the day ends (site time), when the device signs out, and after the set number of days (7 by default).
- **Sent later, once**: each offline check-in carries its own reference, so sending it twice records it once. The site records it at the time it happened, keeps the pickup code the device gave when it is still free (and says so when it had to give another), and refuses a check-out whose pickup code is wrong, or that a kiosk made. What is sent is deleted from the device once the site confirms it. Check-ins not yet sent are deleted after the set number of days.
- Every list downloaded, and every batch sent, is written to the workspace's Log.
- What still needs a connection: new families and guests, sign-up and registration, labels, rooms (children get their room when the check-in reaches the site).

## Dashboard and reports

Built in phase 5.

- **Dashboard tab.** Each workspace's Dashboard, for roles with "View reports", covers a date range (last 4 or 12 weeks by default, up to two years): check-ins, people counted once, first-time guests (their first check-in in this workspace falls in the range), the average per session, check-ins per week, each activity's and each room's busiest session against its capacity, registrations and waitlist, and how people checked in. A person is their household member record, or else the name they typed, so a guest who comes back under the same name counts once.
- **Downloads.** Attendance (one row per check-in, with the check-out, the room and a first-time mark) and registrations (one row per registered person, with the answers to the questions) as CSV, for the Dashboard's dates or one activity. Phone and email columns need "See contact details". Cells that a spreadsheet would run as a formula are made plain text. Emergency access never downloads, and each download is written to the Log with what it covered and how many rows.
- **CheckMate → Reports.** Totals per workspace, never names. Overseers see the workspaces they oversee; members see the ones they report on, with a link to each Dashboard.

## Reminders, photos and screening

Built in phase 6. Photos and health answers are sensitive, so they follow the offline rule: a device gets only what its user needs.

**Reminders.** An activity with registration has a reminder time (`reminder_hours`: 0, 2, 24, 48 or 168). The hourly `chkm_registration_reminders` task finds the next session of each open activity (this week's session for a weekly one) that starts within that time, and sends each confirmed registration one reminder by text or email. Each registration records the session date it was reminded for (`reminded_for`), set by an update that only one run can win before the message is sent, so two overlapping runs never send twice.

**Photos.** Off by default (setting `photos`).

```mermaid
flowchart LR
    U["Family uploads in My household"] --> R["Checked as an image, resized to 480 px,<br/>saved as a new JPEG (no EXIF)"]
    R --> F["uploads/checkmate-private/&lt;random&gt;.jpg<br/>deny-all .htaccess, not in the media library"]
    F --> G{"admin-post.php?action=chkm_photo"}
    G -- "the household's own account" --> OK["Image, no-store"]
    G -- "staff or staff station with check-out,<br/>household checked in today in that workspace" --> OK
    G -- "anyone else, kiosk, emergency access,<br/>photos off" --> NO["404"]
```

- Photos are shown on Who's here (the child, who may pick up, who may not) to people who can check out, and in My household to the family. They are not in People (wp-admin), downloads, the offline list, labels or emails.
- Removing a photo, a person or an authorized adult deletes the file. Deleting the plugin with its data deletes the folder.

**Screening.** An activity's `screening_questions` holds up to 10 questions, each with the answer that needs attention (`stop`: yes by default). The check-in forms ask them (account, guest, family code and station screens).

- No answers are stored. The check-in keeps `screening` (`passed`, or `override` when staff let someone in) and, for an override, `screening_note` with the questions that needed attention.
- A self check-in kiosk, a member or a guest whose answer needs attention is not checked in. Only someone who runs check-in and is not a kiosk (a signed-in staff member or a staff station) can let them in, by ticking a box; the site checks this, so a forged field from a member does nothing.
- Results show on Who's here to roles that see medical notes. They are not in downloads, and the daily `chkm_screening_cleanup` task clears them after `screening_days` (14 by default, 1 to 90).
- Offline, the list carries the questions (not results). The device works out the result the same way and sends it with the check-in; the site accepts an override only from a staff station or staff member.

## Sunday tools added after the first previews

Built for 0.1.0-beta.18 to 0.1.0-beta.20, after comparing CheckMate with KidCheck, Safehold, Planning Center, Breeze and Brightwheel. Each is part of an existing module and follows the same permission checks.

- **One button for parents.** The family card on Home shows the next step only: Check in (the activity opens with the children ticked), Check out while they are here, and, where the door scan is Optional, **At the door? Scan the classroom QR**. A room's door QR holds the room id and a key made from the site's salts, so it can't be made up; only a signed-in adult of the family can mark their own children who are checked in to that room as in class. Where the door scan is Required, only staff can.
- **Check-out by staff.** The Check out list groups everyone here by family with each child ticked. **Check out a whole room** needs a signed-in person (never a station), a confirming tick, and leaves out children whose family has someone who must not pick them up. Each check-out is signed "Room check-out by" the person and written to the Log.
- **Headcounts** (table `headcounts`): one count per area and session, saved again to replace it, no names.
- **Lessons and notes** (tables `lessons`, `child_notes`): one lesson per room and session, and short notes per child (note, meal, nap, toilet, mood), some for staff only. The family sees **Today's report** on Home on that day only.
- **Background checks** (table `clearances`): dates and a short note per person and kind (background, training), never the reports. Who needs them is set per role; a daily task emails whoever assigns roles once per change.
- **Follow-up** (table `followups`): a status and note per first-time guest, and per person **not seen lately** (keys prefixed `lapsed:`), for roles with "View reports". Removed with Keep old records and when a family is erased; never shown with emergency access.
- **Time limits.** `events.time_limit` minutes; a child still here past it, or 15 minutes after the session ends, is flagged on Who's here and the Coordinator screen. Nothing is sent to families.
- **Where the parent will be** (`attendance.parent_location`): optional, per activity (`events.ask_location`), shown on Who's here, cleared by Keep old records and erasure.
- **Staff photos.** With photos on, staff who can check out may take a photo of a checked-in child or a pickup adult who has none, with the same resizing and private folder as family photos. A family's own photo is never replaced, and each one taken is logged.
- **Barcode scanners.** A USB or Bluetooth scanner types like a keyboard: a fast burst of characters ending in Enter on a Scan screen is read as a scanned code.
- **Payments** live in the CheckMate Payments add-on (`checkmate-payments`), which keeps its own tables and plugs in through the hooks in [ADDON-API.md](ADDON-API.md).
- **Add-ons.** Features only some sites need ship as separate plugins built on the add-on API (`includes/addons.php`, [ADDON-API.md](ADDON-API.md)). Core fires `chkm_loaded`; an add-on calls `chkm_register_addon()` with the CheckMate and API versions it needs and stays off, with a notice, when they don't match.
- **Planning Center and Breeze sync** (option `chkm_sync_settings`, table `sync_links`): a daily task brings active people in, grouped by household, adding new people and filling blanks without overwriting what families changed. Breeze can also receive check-ins hourly for paired activities; Planning Center's Check-Ins API does not accept them.
- **Add to calendar.** A registration's link serves an `.ics` file, with Google Calendar and Outlook.com links beside it.

## Pickup, custody and sign-in

Named pickup codes and verified names are in 0.1.0-beta.25; the rest arrives with the next preview.

- **Verified names.** A pickup code works only with the name of a parent or household adult, someone a parent shared a code with, or someone on the pickup list whom a coordinator verified. Without the code, staff check a photo ID and the check-out records it.
- **Shared codes** (table `pickup_shares`): a parent gives a person their own code by name. It stops working at check-out, at the end of the day or on **Stop sharing**.
- **Staff complete check-out** (`events.checkout_by`, the default with secure check-out). The parent's phone gets a one-time `OUT-` pass, valid for 30 minutes; the staff scan checks the children out under both names.
- **Wrong codes** are counted per visitor and per activity, so many phones can't share the guessing.
- **Not allowed to pick up** belongs to staff. A parent's request is enforced at once, a coordinator confirms or removes it, and each change is logged and told to the parents and coordinators.
- **Two households** (table `member_homes`): children stay with the household that added them and are shared with a second one by invite. Both homes' parents may pick up, and everyone on either home's not-allowed list is refused.
- **Two-step sign-in**: an authenticator app code or a backup code after the password, Google or emailed code, optional or required for staff. A new session isn't usable until the code is right.
- **Safe texting** (table `text_numbers`): allowed country codes, a daily limit per number and for numbers on no household or account, STOP, START and HELP replies, and the time consent was given.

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
    WORKSPACES ||--o{ ACCESS_GRANTS : "emergency access"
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
        int created_by "the owner"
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
| `checkmate-checkin.php` | Plugin header, constants, license and updates loader, activation and upgrades |
| `includes/roles.php` | Site roles and capabilities |
| `includes/workspaces.php` | Workspaces, types, modules, workspace roles and `chkm_can()` permission checks, organization admins, self-serve drafts and approval, templates, audit log, migration |
| `includes/people.php` | The shared People directory |
| `includes/accounts.php`, `public/account.php`, `templates/account-page.php` | Sign-in, sign-up, Google, linked sign-ins, invites, lockouts, the account page and `[checkmate_account]`, keeping members out of wp-admin |
| `admin/users.php` | The CheckMate access field on Users → Edit user |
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
| `public/app.php`, `public/app-member.php`, `templates/app-page.php`, `assets/app.js`, `assets/app-sw.js` | The app: manifest, service worker, screens by permission (Home, My pass, My schedule, Sign up, Household, Station, Coordinator) |
| `includes/stations.php` | Check-in stations: device token, PIN, revoke |
| `includes/kids.php` | Grades and ages, rooms and room placement, the not-allowed-to-pick-up list |
| `includes/volunteers.php`, `admin/volunteers.php` | Positions, shifts, swaps, blockout dates, shift emails and reminders, and scheduling on the activity's screen |
| `includes/offline.php`, `assets/offline.js` | Offline check-in: what a device may keep, the list and sync endpoint, and the encrypted store and offline screen on the device |
| `includes/reports.php`, `admin/reports.php` | The Dashboard tab, attendance and registration CSV downloads, and CheckMate → Reports |
| `includes/reminders.php` | Registration reminders: when each is due, and the hourly task that sends them |
| `includes/photos.php` | Photos: storing, the permission check, serving them, and the My household forms |
| `includes/screening.php` | Screening questions: parsing, the check at check-in, staff let-in, and clearing old results |
| `tests/` | PHPUnit tests for the pure helpers (`composer test`) |
