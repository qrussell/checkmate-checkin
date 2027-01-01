# CheckMate roadmap

Last updated 2026-12-31. Twenty-five previews, 0.1.0-beta.1 to 0.1.0-beta.25, were released from 2026-12-07 to 2026-12-24. Everything under [Done](#done-released-in-the-previews) is in them. Work that is finished but not in a release yet is under [Coming in the next preview](#coming-in-the-next-preview). The [changelog](../CHANGELOG.md) lists each preview's changes, and its Unreleased section what the next one brings. Each step ends with a merge request reviewed before merge. 0.1.0 follows once the [remaining review findings](#review-findings-2026-12-21-ranked) are done and it has been tried on real devices.

Gaps were found by comparing CheckMate with KidCheck, Safehold, Planning Center, Breeze and Brightwheel, and by the full review of 2026-12-21.

Want something on this list sooner, or something that is missing? See [Reporting issues](CONTRIBUTING.md#asking-for-a-feature).

## At a glance

```mermaid
flowchart LR
    F["Foundation<br/>events, households,<br/>secret QR links"]:::done
    R["Registration<br/>waitlist, confirmations"]:::done
    C["Check-in and out<br/>secure pickup"]:::done
    P1["Phase 1<br/>workspaces, roles,<br/>organizations, drafts"]:::done
    P2["Phase 2<br/>sign-in, Google,<br/>ownership and privacy"]:::done
    P3["Phase 3<br/>phone app and<br/>station mode"]:::done
    P4["Phase 4<br/>kids, volunteers,<br/>offline check-in"]:::done
    P5["Phase 5<br/>dashboard and reports"]:::done
    P6["Phase 6<br/>reminders, photos,<br/>screening"]:::done
    E["Easy start<br/>setup wizard, templates,<br/>practice mode, urgent message"]:::done
    T["Toward 0.1.0<br/>real-device field test,<br/>load test, guides"]:::next
    N["Next<br/>import, permission slips,<br/>notify a parent, ratios"]:::done
    PR["Privacy tools,<br/>fair limits on shared Wi-Fi"]:::done
    M["Messages with families,<br/>move to a new site, labels"]:::done
    Q["Quicker on a phone<br/>modes, family pass,<br/>one Scan button"]:::done
    U["Rosters, simpler Sunday,<br/>safety, lessons,<br/>payments and sync"]:::done
    B["Quicker welcome desk<br/>scanner, time limits,<br/>photos, follow-up"]:::done
    A["Add-ons and updates<br/>Payments add-on, license,<br/>named pickup codes"]:::done
    NP["Next preview<br/>staff-completed pickup,<br/>two households, two-step sign-in"]:::now
    RV["Remaining review fixes<br/>offline lists, roll call,<br/>incident reports"]:::next
    L["Later<br/>one at a time"]:::later
    F --> R --> C --> P1 --> P2 --> P3 --> P4 --> P5 --> P6 --> E --> N --> PR --> M --> Q --> U --> B --> A --> NP --> RV --> T --> L

    classDef done fill:#c8e6c9,stroke:#2e7d32,color:#1b5e20
    classDef now fill:#fff3c4,stroke:#f9a825,color:#5d4037
    classDef next fill:#e3f2fd,stroke:#1565c0,color:#0d47a1
    classDef later fill:#eceff1,stroke:#78909c,color:#37474f
```

Green is done and released in a preview, yellow is finished and waiting for the next preview, blue is planned, grey is later.

## Done (released in the previews)

| Step | What it added |
|---|---|
| Foundation | Events with their own secret QR links, the front door code, households and authorized adults, CheckMate Coordinator and Member roles |
| Registration | Sign-up links and `[checkmate_register]`, custom questions, capacity and waitlist, confirmations by email or Twilio text |
| Check-in and check-out | Check-in by account, family code, confirmation code or as a guest; pickup codes for children; Who's here; `[checkmate_household]` |
| Phase 1: workspaces and permissions (!5) | See below |
| Phase 2: sign-in, ownership and privacy (!8) | See below |
| Phase 3: phone app and station mode (!10) | See below |
| Phase 4: kids, volunteers and offline check-in (!11) | See below |
| Phase 5: dashboard and reports (!12) | See below |
| Phase 6: reminders, photos and screening (!14) | See below |
| Guest children's age at check-in (!15) | See below |
| Spanish, and households shared by two parents (0.1.0-beta.2) | Spanish for Spain and for Mexico and Latin America; invite a co-parent to the household |
| Run workspaces from the app (0.1.0-beta.3) | Workspace owners never need wp-admin; Install the app card; QR codes only mode; a layout for every screen |
| A shorter first check-in (0.1.0-beta.4) | Sign in with an emailed code, pickup codes by email, branding on screens and emails, a simpler phone design, Light and Dark, card numbers, a Users screen, a QR code per workspace |
| Pickup code in the app (0.1.0-beta.5) | Today's pickup code on Home, an Open the app to check in button, one Save button per table |
| Easy start (0.1.0-beta.6) | See [Direction: an easy first Sunday](#direction-an-easy-first-sunday): setup wizard, ready-made programs, practice mode, urgent message to families, phone notifications first (Telnyx as a text option), quicker dates of birth |
| Check in with the family's pass (0.1.0-beta.7) | Scan the family pass to check in and the pickup code QR to check out, a per-activity choice of who checks people in, QR scanning on iPhone, iPad and Firefox, printable QR posters |
| Upkeep (0.1.0-beta.8 to 0.1.0-beta.10) | Tested with WordPress 7.2, a guest check-in warning fixed, the plugin's author shown as Cielo Cloud Plugins |
| Door check, import and more (0.1.0-beta.11) | Verify children at the classroom door, import families from a spreadsheet, staff-to-child ratios, message a parent from Who's here, signed permission slips, limit a role to some rooms, the Playground demo |
| Security update (0.1.0-beta.12) | Accounts made in advance with someone else's email can't be taken over; room-limited roles hold everywhere |
| Messages, moving and labels (0.1.0-beta.13) | Conversations with families, registrants and volunteers, group messages and a team chat; text a parent from your own phone; move CheckMate to a new site; new family codes every week or session; label preview and one-tap printing; WordPress privacy tools and Keep old records; fair limits on shared Wi-Fi; posters and branding per workspace; your logo as the app icon; loading feedback; a fix for sign-in on cached sites |
| Quicker on a phone (0.1.0-beta.14) | **My family** / **Serving** modes, a Menu tab with Sign out, the family pass and each child's status on Home, one staff **Scan** button, a shorter Who's here, clearer Messages, hand a staff phone to a parent, door scan Off / Optional / Required, kiosks at a classroom door, urgent messages to a parent and delivery badges, iPhone notification fixes |
| Sign-in, delete and uninstall (0.1.0-beta.15) | Continue with Google on caching hosts, one site address, Who's here as name rows, **Picked up by** chosen from a list, delete an activity or a whole workspace, ending practice from anywhere, a complete uninstall that can also remove CheckMate-only accounts |
| Notifications on GoDaddy (0.1.0-beta.16) | The app's service worker moved to `/checkmate/app/sw/`, so phones get notifications on hosts that answer `.js` addresses themselves |
| Class rosters and the Families tab (0.1.0-beta.17) | [Class rosters and a suggested class](#class-rosters-and-suggested-classes-010-beta17), moving a child to another room, grades that move up each school year, a date of birth on the guest form, a **Families** tab for each workspace, sample questions and permission slip, one-page posters, why check-in is closed and **Open check-in today** |
| A simpler Sunday (0.1.0-beta.18) | One button on the parent's Home (**Check in**, **Check out**, **At the door? Scan the classroom QR**), parents tick children to check out, door QR posters for parents, staff check-out by family with every child ticked, **Today** shows only today, and deleting old messages per workspace |
| Gaps closed (0.1.0-beta.19) | Check out a whole room, headcounts, first-time guest follow-up, background check and safety training dates, lesson notes and **Today's report**, Planning Center and Breeze sync, payments (a payment page link with a **Paid** tick, or Stripe or PayPal checkout) and **Add to calendar** |
| A quicker welcome desk (0.1.0-beta.20) | USB and Bluetooth barcode scanners on every Scan screen, time limits that flag a child here too long, staff **Take photo**, **Not seen lately** follow-up with **Message these families**, and where the parent will be |
| Start here (0.1.0-beta.21) | New accounts set up their household before anything else |
| Add-ons and a leaner core (0.1.0-beta.22) | Payments moved to the [CheckMate Payments](https://payments.checkmate.cielocloud.org/) add-on, an [add-on API](ADDON-API.md), an optional free license, and updates through Cielo Cloud's license server |
| Account picker and safer pages (0.1.0-beta.23) | Pick people who already have an account as you type, family code changes logged and emailed to the other parents, CheckMate's pages can't be shown inside another website, a [security policy](../SECURITY.md), **Check for updates** back on the Plugins screen |
| Updates that don't wait (0.1.0-beta.24) | Updates install even when the license server doesn't answer |
| Named pickup codes and Settings in tabs (0.1.0-beta.25) | A parent shares a pickup code with a person by name; codes and card numbers work only for verified names; staff check a photo ID when there is no code; guests can name the other parent; wp-admin Settings in eight tabs |

CheckMate Payments has its own releases: 0.1.0-beta.1 (seven online providers, Tithe.ly and Pushpay buttons, payment links), 0.1.0-beta.2 (refunds and chargebacks noticed by themselves) and 0.1.0-beta.3 (updates that don't wait), from 2026-12-19 to 2026-12-23.

## Coming in the next preview

Built and merged, but **not in 0.1.0-beta.25**. No release date is set. Numbers are the [review findings](#review-findings-2026-12-21-ranked) each one closes.

| Item | What changes |
|---|---|
| **Staff complete check-out** at kids' activities (1) | The parent's phone shows a pickup pass, and the children are checked out only when staff scan it at the door. Each activity can still let families check out on their own phone |
| **6-character pickup codes** (1) | Instead of 4, and wrong codes are also counted per activity |
| **Children who live in two households** (14) | Separated parents keep their own households, contacts and pickup lists, and share the children |
| **Not allowed to pick up belongs to staff** (2) | Parents ask, coordinators confirm or remove, and every change is logged and told to the parents and coordinators |
| **Two-step sign-in** (5) | A code from an authenticator app and backup codes, optional or required for staff; Continue with Google no longer skips another two-step plugin |
| **Safer texting** (6) | Allowed countries, daily limits, STOP and HELP replies, consent saved with the number |
| **Check-in session out of the address bar** (32) | It can't be reopened from browser history on a shared tablet |
| **Sign-up questions for each person** | A parent signing up two children gives each child's T-shirt size |
| **Cielo Cloud's license SDK** | One shared, tested copy of the license and update code, ready for signed release zips (3) |

The next CheckMate Payments preview brings a shorter settings page, the same license SDK and a wider price box.

## Phase 1: Workspaces and permissions (merged)

Merge request !5.

- Workspaces built from six types or a saved template, with modules, audience, color and icon (CheckMate → Workspaces)
- Workspace roles with an editable permission grid and custom roles; one person can hold different roles in different workspaces; nobody can grant a permission they do not hold
- Workspace templates and a Log tab for every change
- Activities (CheckMate → Activities) checked against their workspace's permissions; the People directory (CheckMate → People) with CSV export
- Migration: existing events move into default workspaces, CheckMate Coordinators become Coordinators in them
- Optional organizations (off by default): CheckMate → Organizations, each with its own admins; existing workspaces go into the main organization
- Optional self-serve workspaces (off by default): members start drafts, up to 2 each by default, approved by an Administrator, CheckMate Manager or organization admin

## Phase 2: Sign-in, ownership and privacy (merged)

Merge request !8.

Ownership and privacy (decided 2026-12-06):

- WordPress roles and CheckMate access kept apart: no CheckMate role grants WordPress admin rights; a CheckMate access field (None, Member, Manager) on Users → Edit user never changes a person's WordPress role
- Workspace owners: the creator owns the workspace, is always one of its Workspace admins, and ownership moves only by transfer; existing workspaces are owned by their Workspace admin, or else the first Administrator
- Membership-based access for everyone, including WordPress Administrators and CheckMate Managers
- Oversight in wp-admin limited to name, type, organization, owner, status and dates, with approve, move, archive, restore, transfer and delete
- Emergency access: reason required, one hour, owner and workspace admins emailed at once, logged
- Optional setting: emergency access also needs a second admin's approval (off by default); turning the setting on or off emails every Administrator and CheckMate Manager
- The People directory (CheckMate → People) shows an admin only the households in workspaces they belong to

Sign-in:

- CheckMate's own sign-in and sign-up screens, email verification
- Built-in "Continue with Google", with Nextend Social Login as an alternative
- Linked accounts page; safe linking when a Google email matches an existing account
- Sign-up mode: open (default), approval required, or invite-only; workspace invites by email
- Rate limits and lockout notices; members kept out of wp-admin

## Phase 3: Phone app and station mode (merged)

Merge request !10.

- A "suspended" workspace status that closes its links and screens, its owner's included, and keeps its data; only a site admin lifts it
- Emergency access is view-only, and every page opened during it is logged
- The CheckMate app at `/checkmate/app/` or a `[checkmate_app]` page: installable on iPhone, Android and desktop, full screen, with screens by permission (Home, Household, Station, Coordinator)
- Check-in stations for shared tablets: staff stations and self check-in kiosks that never check out, left with a PIN, revoked from wp-admin, logged
- Stations keep the screen on, and the app shows how to lock the tablet in it (Guided Access, app pinning); see [Check-in stations](STATIONS.md)

## Phase 4: Kids, volunteers and offline check-in (merged)

Merge request !11.

- Activities that repeat every week, with check-ins counted per session
- Rooms and groups with age or grade rules and capacity; children placed at check-in; Who's here by room
- Alerts on the station and on printed labels; private notes that never print
- A not-allowed-to-pick-up list, with a warning and a refusal at check-out
- Name labels with a parent stub (browser print)
- My pass (the household QR code) in the app, and Scan a pass on stations whose browser can read QR codes
- Volunteer shifts: positions per activity, scheduling with blockout and double-booking warnings, accept or decline, swaps, reminders the day before; My schedule in the app
- Sign up in the app
- Offline check-in that syncs later, following the rules decided on 2026-12-07:
  - A setting, off by default. Turning it on warns that people's personal details will be stored on phones and tablets.
  - A device never holds more than its user needs. A member's phone gets no list at all (the family code it needs is on My pass). Lists go only to stations and to people who run check-in, only for the workspace and the day's session in use, and a kiosk's list has names only.
  - The website decides what each device may download, by the same permission checks as every page.
  - Everything kept is encrypted (AES-GCM, with a key the browser will not export).
  - Check-ins made offline are queued and deleted from the device once the website confirms them.
  - The list stays on the device for the whole session for speed, and is deleted when the session's day ends, on sign-out, and after a set number of days (7 by default).
  - See [Offline check-in](DESIGN.md#offline-check-in).

## Phase 5: Dashboard and reports (merged)

Merge request !12.

This replaces the earlier admin dashboard work (merge request !4), rebuilt on top of workspaces.

- A Dashboard tab on each workspace, for roles with "View reports": check-ins, people, first-time guests and the average per session for a date range (last 4 or 12 weeks, 6 or 12 months, or chosen dates), check-ins per week as a chart (with a table view), each activity's sessions and busiest session against its capacity, registrations and waitlist, each room's busiest session against its capacity, the first-time guests by name, and how people checked in
- CSV downloads of attendance and registrations, for the date range on the Dashboard or for one activity from its screen. Phone and email columns only for roles that may see contact details; not with emergency access; every download is written to the workspace's Log
- CheckMate → Reports: totals per workspace (activities, sessions, check-ins, people, first-time, registered) with a CSV. Overseers (site admins, CheckMate Managers, organization admins) see these numbers for the workspaces they oversee, and never names; members see them for the workspaces they report on, with a link to each Dashboard

## Phase 6, first items: reminders, photos and screening (merged)

Merge request !14.

Started 2026-12-07 with the first three items of the list below. Photos and health answers are sensitive: they follow the same rule as offline check-in, that a device holds only what its user needs.

- **Reminders by email and text.** Each activity with registration has a Reminder setting (off, 2 hours, 1 day, 2 days or 1 week before; new activities default to 1 day). An hourly WordPress task sends one reminder to each confirmed registration, by text when that is how they asked to hear and texts are set up, otherwise by email, with the session's date and time, the confirmation code and the link to see or cancel. A weekly activity reminds before each week's session. A registration is marked before its reminder goes out, so it is never sent twice.
- **Photos of children and pickup adults.** Off by default (CheckMate → Settings → Photos). Families add, change and remove photos in My household. Photos are shrunk to 480 pixels and saved as new JPEGs (which drops location and camera details) under random names in a private uploads folder that cannot be opened directly, outside the media library. They are shown only through a check that lets in the household itself, and staff or staff stations who can check people out in a workspace where that household has someone checked in today. Who's here shows the child's photo and the photos of who may and may not pick up. Photos are never in downloads, offline lists or labels, and are deleted with the person or when removed.
- **Screening questions at check-in.** An activity can ask up to 10 yes or no questions (one per line; add `| no` when No is the answer that needs attention). Everyone checking in answers them. A self check-in kiosk, a member or a guest whose answer needs attention is asked to see a staff member and is not checked in; staff (on a staff station or signed in) may let them in by ticking that they spoke with them. Only the result is kept with the check-in: passed, or let in by staff with the questions that needed attention. Answers are never stored. Results show to staff with the medical notes permission on Who's here, are never in downloads, and are cleared after 14 days (CheckMate → Settings, 1 to 90). Offline stations ask the same questions; a kiosk cannot record a staff let-in.

## Guest children's age at check-in (released)

Asked for on 2026-12-07: a first-time guest's child used to get "No room" because their age was not known.

- At a kids' activity whose workspace has rooms, the guest form asks each child's age (Under 1 to 18) when some room has an age rule, and their school grade when some room has a grade rule. When rooms use both, either one will do; otherwise the one asked is required.
- The age is turned into a stand-in date of birth halfway through that year of age (so 3 fits rooms for 2 to 3 and for 3 to 5), used to choose the room and then dropped: it is not stored.
- A child no room fits is still checked in with the warning, as before.
- Replaced in 0.1.0-beta.17: guests now give a date of birth, kept with their check-in for the class roster; see Class rosters below.

## Class rosters and suggested classes (0.1.0-beta.17)

Asked for on 2026-12-14: each class should keep a list of the children who come, their ages, whether they still come and whether they have aged out; and the app should suggest a class by age or grade without forcing it.

- Each room's roster is built from attendance: every child checked in to it, with age and grade today, first and last visit, visits, and **Not seen lately** (6 weeks by default, per workspace), **Aged out** (with the room they fit now), **Younger than the room** or **Moved on**. Filters and a CSV download. Workspace tab **Class rosters**, app **Menu → Class rosters**, link on Who's here. Room-limited staff see their rooms.
- At check-in each child gets a **Class** list with the suggested room: the one they went to last time if they still fit it and it has space, else the first room that fits. Families and staff may choose another room (a full one falls back to the suggestion). Staff can move a checked-in child from Who's here; with door check on the new room receives them.
- School grades move up once a year on **Settings → New school year** (August 1 by default); grade 12 is cleared. Guests give a date of birth; it and their grade are kept with the guest's check-in and cleared by Keep old records and erasure.

## Urgent message to families (released)

Asked for on 2026-12-08 (KidCheck includes it on its cheapest plan). Merge request !52.

- A new role permission, **Send urgent messages to families of everyone checked in**, given to Coordinators and Workspace admins, and on upgrade to every existing role that may message people. Never from a shared station.
- From the Coordinator screen or Who's here: choose one activity, one of its rooms, or everyone checked in across the workspace; start from a template (lockdown, severe weather, please come now, all clear) or write one; review the number of families, emails and texts; then send.
- Each family of a person checked in gets a branded email (household address, the owner's and co-parents' accounts, whoever checked them in), a text to the household or guest phone when texts are set up, and a red banner at the top of the app until they tap Got it or 12 hours pass.
- The sender sees each family's delivery result and who has seen it in the app, never contact details. Every message is kept (tables alerts and alert_recipients) and written to the workspace Log. Practice workspaces only record it.

## Direction: an easy first Sunday

Decided 2026-12-08, after comparing CheckMate with two hosted check-in services, KidCheck and Safehold:

- **CheckMate is paperless on purpose.** The pickup code lives on the parent's phone (and in their email), and staff match children by photo on Who's here. Label printing stays an option for churches that want it, never a requirement, and printers are no longer on the list of things to test before 0.1.0.
- **The value is a church managing its own events, safely, on its own WordPress site,** with no per-device or per-room fees.
- **Installing is free and quick, so the real cost is the learning curve** for staff and families. Work that shortens it comes first.

Activating CheckMate used to create no workspace, activity or rooms, so a new admin started on empty screens. The setup wizard, ready-made programs, practice mode and the urgent message, all released in 0.1.0-beta.6, started there.

## Done: an easy start (0.1.0-beta.6)

| Item | Why |
|---|---|
| First-run setup wizard: church name and logo, who can join, a ready-made program, invite staff by email, then share or print the QR code; ends on a "Getting ready" checklist on the app's Home | A working check-in in minutes, without reading the guide |
| Ready-made church programs: Sunday kids, VBS, youth group, volunteer team, small groups, each with rooms, days and times | Nobody has to design a workspace from scratch |
| Practice mode: a practice workspace with sample families and a live session; nothing there emails or texts anyone; one tap removes it | Staff rehearse on Saturday instead of learning on Sunday |
| Urgent message to families of everyone checked in (merge request !52, see above) | Expected by churches; KidCheck includes it on its cheapest plan |

"Rooms from age presets" as a separate editor was not built: the ready-made programs bring their rooms with them.

## Now: toward 0.1.0

What is left, in this order. 0.1.0 waits for all of it.

| Order | Item | Why |
|---|---|---|
| 1 | Release the [next preview](#coming-in-the-next-preview) | Its pickup, custody and sign-in changes need trying on real sites |
| 2 | Harder-to-crack offline lists (7), evacuation roll call (9), paper fallback (21), incident reports (10) | The rest of the child safety findings |
| 3 | Signed release zips (3): the plugin is ready for them; signing with an offline key is not switched on yet | A stolen token can't ship code to every site |
| 4 | Two-adult rule (13), load test (16), Site Health checks (17), Copy diagnostics (22), and the children's data and safeguarding guides (19, 20) | Ready for busy Sundays and for insurers' questions |
| 5 | Field test on real phones and tablets (8): the installed app on iPhone and Android, app notifications on both, offline check-in on a tablet, scanning the family pass and pickup code with the camera (iPhone and iPad especially), screening questions offline, printing the QR posters | The browser tests run in Chromium and in WebKit, Safari's engine, but not on real devices |

The other planned add-ons (Labels, Volunteers, Classroom, Sync) wait until these are done, so core changes don't force add-on changes. Closer WordPress coding standards continue a little at a time.

## Review findings (2026-12-21), ranked

A full review of security, check-in practice, supported platforms and blind spots, at core `main` 42e442f and the Payments add-on. The code itself is careful (prepared SQL, escaped output, random codes, signed license answers, verified Stripe webhooks); most findings are design choices about who can release a child, who controls custody restrictions and how updates reach every site. Ranked by severity first, then by importance to churches. "Why" describes CheckMate as it was on the day of the review; **Status** is where each finding stands on 2026-12-26.

### Priority 1: security and child safety, before 0.1.0

| Order | Item | Why | Status |
|---|---|---|---|
| 1 | **Pickup request instead of phone check-out** for activities with secure check-out: a parent's phone says "I'm at the door", staff finish the check-out by scanning the parent's pickup code at the room. Pickup codes typed on a phone get 6 characters, and wrong codes are also counted per activity. Today's phone check-out stays as an option for adult and youth activities | Today a signed-in parent, an authorized adult, or anyone with the activity link and a 4-character pickup code can check a child out from anywhere, so "checked out" can be recorded without a staff handover | Next preview |
| 2 | **Custody restrictions owned by staff**: parents ask to add someone to "Not allowed to pick up" (with a note or a copy of the order); only coordinators add or remove; every change is logged and the other parent and coordinator are told; the restricted person's photo shows at staff check-out | Any co-parent can add or remove a restriction today, unlogged, and in a custody dispute the restricted person may be that co-parent | Next preview. A copy of the court order can't be attached; staff see the parent's reason |
| 3 | **Signed updates**: sign each release zip with a key kept offline (not in CI) and refuse an update whose signature doesn't verify; hardware security keys and protected tags on GitHub and GitLab | One stolen GitHub or GitLab token could ship code to every site holding children's details | Partly: signed answers and SHA-256 checks since beta.22; signed zips to do |
| 4 | **Pages can't be framed by other sites** (`frame-ancestors 'self'`, `X-Frame-Options: SAMEORIGIN` on CheckMate pages, the app and the account page) | Stops a hostile page tricking signed-in staff into tapping Check out or Urgent message | Done (beta.23) |
| 5 | **Two-factor that holds**: Continue with Google goes through the site's two-factor plugin when one is active, or is off for accounts that can edit the site; staff roles can turn on passkeys or a code app | Google sign-in skips two-factor plugins today, WordPress admins included, and staff who see every child's alerts sign in with their email alone | Next preview (authenticator app); passkeys later |
| 6 | **Safe texting**: texts only to allowed country codes (default the site's country), a daily cap on texts to numbers without an account, STOP and HELP handled from the provider's replies, consent saved with the number | Anyone with an activity link can make the site text any number (SMS pumping runs up Twilio and Telnyx bills), and carriers expect opt-out and consent | Next preview |
| 7 | **Harder-to-crack offline lists**: family codes hashed slowly (PBKDF2), medical alerts left out unless the coordinator turns them on, and new family codes when a staff device is reported lost | A lost staff phone's list gives up every family code in seconds today | To do |
| 8 | **Safari in CI and the real-device field test**: run the browser tests in WebKit as well as Chromium, then the field test under [Now](#now-toward-010) | Every iPhone and iPad browser is Safari underneath, and none of it is tested yet | Partly: tests run in WebKit since 2026-12-24; field test to do |
| 9 | **Evacuation roll call**: staff tick each child of their room at the meeting point, the coordinator sees who is missing, and it works offline | Fire drills and real emergencies; insurers and inspectors ask for it | To do |
| 10 | **Incident and injury reports**: what happened, first aid, witness and time, acknowledged by the parent at pickup or in the app, kept under Keep old records | Bumps, bites and allergic reactions need a record; insurers ask for it | To do |

### Priority 2: important for churches, daycares and camps

| Order | Item | Why | Status |
|---|---|---|---|
| 11 | **Payments: refunds and disputes** mark a registration unpaid again; one real sandbox payment per provider | A refunded registration stays "Paid" today, and providers were only tested with faked answers | Partly: refunds and chargebacks done (Payments beta.2); no provider tried against its real service yet |
| 12 | **More schedules**: Monday to Friday, daily for a week, every other week, monthly, and sessions that cross midnight | Weekly activities meet on one weekday only, so daycare, school, VBS, camps and lock-ins don't fit | To do |
| 13 | **Two-adult rule** per room (no child checked in until two screened adults are in the room) and a minimum age for volunteers | Most church safety policies require it; ratios count adults but don't enforce it | To do |
| 14 | **Two-household families**: separated parents with their own homes, contacts and pickup lists, sharing the children | Today the only model is co-parents sharing one household | Next preview |
| 15 | **ID check at pickup**: when the person isn't on the list, staff record "ID checked" and the parent is told at once | A clear record for an unusual pickup | Partly: photo ID check recorded (beta.25); telling the parent at once to do |
| 16 | **Sunday-rush load test** (for example 300 families in 10 minutes on a low-cost shared host) and published hosting advice; sessions and rate-limit counters kept out of `wp_options` when the host has no object cache | Every check-in writes rows and temporary options, and counters read then write, so a burst can slip past a limit | To do |
| 17 | **Site Health checks**: security plugins or hosts blocking signed-out `admin-post.php` or the REST API, WP-Cron not running, and the private photo folder reachable on nginx hosts | Each silently breaks guest check-in, stations, payment webhooks, retention, digests or photo privacy | To do |
| 18 | **SECURITY.md** with a private reporting address, and a written way for a second person to ship a security fix | Researchers and churches need somewhere to report, and one maintainer is a single point of failure | Partly: SECURITY.md done (beta.23); a second person for security fixes to do |
| 19 | **Children's data and consent**: guidance on COPPA (under-13 accounts), FERPA (schools) and GDPR (churches in Europe), and photo and text consent recorded rather than assumed | Legal basis for holding children's data | To do |
| 20 | **Safeguarding with CheckMate**: a one-page sheet for leaders on who has wp-admin, encrypted backups, lost phones and laptops, and reporting a breach | Backups hold children's alerts; leaders and insurers want the plan | To do |
| 21 | **Paper fallback**: a printable roster and blank sign-in sheet to print the day before | When the internet is down and offline wasn't prepared | To do |
| 22 | **Copy diagnostics** button (versions, host, cache, cron, notifications) | Cuts a Sunday-morning support call to a minute | To do |

### Priority 3: more platforms and reach

| Order | Item | Why | Status |
|---|---|---|---|
| 23 | **Label printing from iPads and Android tablets** (PrintNode cloud printing, or a network printer's web print) | QZ Tray runs on Windows, Mac and Linux only | Later |
| 24 | **Wider testing**: PHP 8.4 and 8.5, the minimum WordPress 6.4, and multisite; consider requiring PHP 8.1 | Tests run on PHP 8.3 and the latest WordPress only; PHP 7.4 has been out of support since 2022 | Later |
| 25 | **Medication given log** with the parent's permission | Daycare and camps | Later |
| 26 | **Background checks by integration** (Protect My Ministry, MinistrySafe, Sterling Volunteers) | Dates are typed by hand today | Later |
| 27 | **Accessibility audit** (WCAG 2.2 AA, reduced motion, screen-reader announcements of check-in results) | Families and staff of every ability | Later |
| 28 | **More languages** (Korean, Portuguese, Chinese, French, Haitian Creole) and right-to-left layouts | English and Spanish only today | Later |
| 29 | **REST API and webhooks** | Lets other tools and Zapier connect | Later |
| 30 | **More church systems**: Rock RMS, CCB/Pushpay, Elvanto, ChurchSuite, Tithely ChMS | Sync covers Planning Center and Breeze only | Later |
| 31 | **Measure app installs on iPhone** (notifications only reach installed apps) | Shows whether families need email or texts as a fallback | Later |
| 32 | **Check-in session out of the address bar** on shared tablets without station mode | Short-lived (15 minutes), so low | Next preview |

Parked: app-store apps (a thin wrapper would add native notifications, Bluetooth printing and NFC, but CheckMate stays a web app by choice).

## Gaps closed in 0.1.0-beta.19 and 0.1.0-beta.20

Gaps found on 2026-12-15 by comparing CheckMate with KidCheck, Safehold, Planning Center, Breeze and Brightwheel, in the order they were built. All seven shipped in 0.1.0-beta.19, with Stripe and PayPal checkout and add to calendar. Since 0.1.0-beta.22 payments are in the CheckMate Payments add-on.

| Order | Item | Why | Seen in |
|---|---|---|---|
| 1 (0.1.0-beta.19) | **Check out a whole room** at the end of a service, with a confirmation and a record of who did it | The last children of a session can be closed in one step instead of one family at a time | KidCheck roster check-out, Safehold |
| 2 (0.1.0-beta.19) | **Headcounts**: count people without names (a sanctuary, an adult service, an overflow room), per area and session, with the totals on the Dashboard | Attendance for gatherings where nobody checks in | Planning Center Headcounts (free plan) |
| 3 (0.1.0-beta.19) | **First-time guest follow-up**: who came back, a follow-up status and note per guest, and a "came back" rate on the Dashboard | A first visit is the start of a relationship; leaders want to know who returned | Planning Center Workflows, Safehold new vs returning |
| 4 (0.1.0-beta.19) | **Background check and training dates** for staff, with who needs them per role, warnings on Home and Who's here before they expire, and a daily email to whoever assigns roles | Child safety for volunteers | KidCheck, Planning Center |
| 5 (0.1.0-beta.19) | **Lesson notes** per room and session, short notes per child (note, meal, nap, toilet, mood), and a **Today's report** for parents on the app's Home. Photos later | Kids, rosters, daycares | Safehold, Brightwheel |
| 6 (0.1.0-beta.19) | **Planning Center and Breeze sync**, each part a setting: bring families in daily (both), and send check-ins to Breeze attendance hourly. Planning Center's Check-Ins API is read-only, so attendance goes back to Breeze only | Churches that keep their people elsewhere | KidCheck |
| 7 (0.1.0-beta.19) | **Payments**: each activity chooses a link to any payment or giving page (Kindrid and others) with a staff **Paid** tick, or **Stripe** or **PayPal** checkout with a price per person, marked paid automatically. Card numbers never reach the site | Paid events: camps, VBS fees, dinners | Breeze, Planning Center, Eventbrite |

Walkthrough videos for churches, schools and VBS are on the [website](https://checkmate.cielocloud.org/#videos) since 2026-12-24. Still open: short how-to videos (about 30 seconds per job) and an in-app quick card for volunteers.

Smaller gaps: **add to calendar** for registrations shipped in 0.1.0-beta.19; an API or webhooks for other tools is not ranked yet. Daycare billing, immunization records and meal logs are out of scope unless daycares become a main audience.

### Quick items found on 2026-12-16

A second comparison with KidCheck, Safehold, Planning Center, Tithely (Breeze) and Brightwheel, after the seven items above, ranked by value for effort. Items 1, 2, 3, 5 and 6 were released in 0.1.0-beta.20; the rest are not started.

| Order | Item | Why | Seen in |
|---|---|---|---|
| 1 (0.1.0-beta.20) | **Barcode scanner at stations**: a USB or Bluetooth scanner reads the family pass, with no camera needed | Faster at a busy welcome desk, on any tablet | Planning Center self stations (December 2026) |
| 2 (0.1.0-beta.20) | **Time limits**: warn staff when a child is still checked in a set time after the session ends, or past a limit such as 2 hours of childcare | Nobody is forgotten in a room | KidCheck Premier |
| 3 (0.1.0-beta.20) | **Take photo** for staff: someone with the right permission takes a child's or pickup adult's photo with the station or phone camera, for a first-time guest or a family that never added one | Photos at pickup for every family, not only those who added them; storage and privacy rules already exist | KidCheck, Planning Center |
| 4 | **Volunteer attendance**: "I'm in this room" counts as showing up for a shift, with no-shows and hours served in a report | Leaders see who served | KidCheck Plus, Planning Center |
| 5 (0.1.0-beta.20) | **Follow up on "Not seen lately"**: a list and a "message these families" button, like first-time guest follow-up | Notice families drifting away | Planning Center lists and workflows |
| 6 (0.1.0-beta.20) | **Where the parent will be**: an optional note at check-in ("Sanctuary, left side") shown on Who's here | Reach a parent whose notifications are off | KidCheck Parent Location Tracking |
| 7 | **Teens check themselves out** when their household allows it | Youth groups without a parent at pickup | KidCheck Plus |
| 8 | **Attendance trends and a leader summary** (see Leader reports under Later) | Leadership insight | Safehold |
| 9 | **Photos in Today's report** | Daycares and nurseries | Brightwheel |

Already covered, not gaps: paging (app notifications), room load balancing (suggested class with space), check-in surveys (screening questions), several campuses (workspaces) and required forms (permission slips at check-in). Parked: an "Ask AI" helper like Planning Center's.

The items started on 2026-12-09 (Playground demo, permission slips, import, notify a parent, ratios, rooms per role) shipped in 0.1.0-beta.11. Privacy tools, fair limits on shared Wi-Fi and the end-to-end checks in CI shipped by 0.1.0-beta.13, and the quicker phone app in 0.1.0-beta.14.

## Later, one at a time

Ranked roughly by value. Order can change with feedback.

| Item | Helps |
|---|---|
| More add-ons, so the core stays small: Labels, Volunteers, Classroom and Sync, after 0.1.0's remaining items | Sites that need only some features |
| Leader reports: a PDF summary and a view-only link for a pastor or board | Attendance |
| Automatic scheduling (fill a month of shifts from availability) | Volunteers |
| Sign-up sheets with item slots (potluck, carpool) | Sign-up sheets |
| Room and resource booking with clash warnings | All |
| **WordPress.org listing** (planned, no date set): CheckMate itself goes to the WordPress.org plugin directory, free and complete. Paid features stay in separate add-ons from Cielo Cloud, such as CheckMate Payments. Still to do: a directory build without the license files and CheckMate's own updater (the directory does not allow one), fixes for what WordPress.org's Plugin Check reports, screenshots and FAQ. Copies from GitHub keep getting updates through Cielo Cloud's license server | Found from Plugins → Add New |
| Hosted, subscription-based portal where each customer is an organization | Organizations that do not run WordPress |

## Open questions

- Sign-up default: open, approval required, or invite-only?
- Which other label printers should be supported? 0.1.0-beta.13 prints DYMO 30334 and 30252, 4 × 2 inch Zebra and Rollo, and Brother QL 62 mm and 29 mm rolls, through the browser or QZ Tray. (Labels stay optional: see the direction above.)
