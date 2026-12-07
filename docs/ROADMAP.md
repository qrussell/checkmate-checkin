# CheckMate roadmap

Last updated 2026-12-07. Each phase ends with a merge request reviewed before merge. Nothing has been released yet: everything below ships first as part of 0.1.0 or a later version, decided at release time.

Want something on this list sooner, or something that is missing? See [Reporting issues](CONTRIBUTING.md#asking-for-a-feature).

## At a glance

```mermaid
flowchart LR
    F["Foundation<br/>events, households,<br/>secret QR links"]:::done
    R["Registration<br/>waitlist, confirmations"]:::done
    C["Check-in and out<br/>secure pickup"]:::done
    P1["Phase 1<br/>workspaces, roles,<br/>organizations, drafts"]:::done
    P2["Phase 2<br/>sign-in, Google,<br/>ownership and privacy"]:::done
    P3["Phase 3<br/>phone app and<br/>station mode"]:::next
    P4["Phase 4<br/>kids and volunteer depth"]:::next
    P5["Phase 5<br/>dashboard and reports"]:::next
    P6["Phase 6<br/>later items"]:::later
    F --> R --> C --> P1 --> P2 --> P3 --> P4 --> P5 --> P6

    classDef done fill:#c8e6c9,stroke:#2e7d32,color:#1b5e20
    classDef now fill:#fff3c4,stroke:#f9a825,color:#5d4037
    classDef next fill:#e3f2fd,stroke:#1565c0,color:#0d47a1
    classDef later fill:#eceff1,stroke:#78909c,color:#37474f
```

Green is merged, yellow is in progress, blue is planned, grey is later.

## Done (merged, unreleased)

| Step | What it added |
|---|---|
| Foundation | Events with their own secret QR links, the front door code, households and authorized adults, CheckMate Coordinator and Member roles |
| Registration | Sign-up links and `[checkmate_register]`, custom questions, capacity and waitlist, confirmations by email or Twilio text |
| Check-in and check-out | Check-in by account, household code, confirmation code or as a guest; pickup codes for children; Who's here; `[checkmate_household]` |
| Phase 1: workspaces and permissions (!5) | See below |
| Phase 2: sign-in, ownership and privacy (!8) | See below |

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

## Phase 3: Phone app (next)

First, the privacy pieces designed but not built in phase 2 (decided 2026-12-07):

- A "suspended" workspace status that stops its links and screens but keeps its data (archiving does the job today)
- View-only emergency access (today it is as wide as a Workspace admin's for the hour)
- Logging each record viewed during emergency access

Then the app:

- The `[checkmate_app]` page: installable on iPhone, Android and desktop, full screen
- Screens by permission: My workspaces, My household, My pass, Sign up, Station, Who's here, Coordinator
- Station mode for shared tablets, with self stations that cannot check out
- Today's check-in pages move into the app

## Phase 4: Kids and volunteer depth

- Recurring sessions (every Sunday) instead of one event a week
- Rooms and groups with age or grade rules and capacity
- Allergy and medical alerts on the station and labels; private notes that never print
- Not-authorized-for-pickup list with a station warning
- Personal household QR pass
- Volunteer shifts: positions needed, accept or decline, reminders, blockout dates, swaps
- Offline check-in that syncs later (decided 2026-12-07):
  - A setting, off by default. Turning it on warns that people's personal details may be stored on phones and tablets.
  - The rule: a device never holds more than its user needs (decided 2026-12-07).
    - A member's phone (only member permissions in a workspace) keeps at most their own household: its people, its household code and their own check-ins. Never a roster, and never another family.
    - Rosters are kept only on the devices of people who run check-in (staff, coordinators) and on stations, and only for the workspace and the check-in session in use. A station keeps only its own activity, or its own workspace's open activities.
    - The website decides what each device may download, by the same permission check as every page. Asking for more returns nothing.
    - Everything kept is encrypted.
  - Check-ins made offline are queued on the device and sent to the website when the network is back. Each one is deleted from the device as soon as the website confirms it received it.
  - The roster stays on the device for the whole check-in session, so check-in stays fast. Once the device has synced, the website holds everything and the device is no longer the only copy, so its cache can be cleared when the session ends. The next session syncs with the website and downloads the roster again.
  - Everything stored is also cleared on sign-out, and after a set number of days.
  - Today (phase 3) the installed app stores only its own files (styles, scripts, icons) and an offline notice. Every page with people's details is sent with no-store, so the browser does not keep it either. The only other things kept are a station's device cookie and whether the install hint was closed. There is no data API yet: members get pages that show only their own household, and Who's here needs the run-station permission.

## Phase 5: Dashboard and reports

- Per-workspace dashboard: attendance trends, first-time guests, capacity
- CSV export of attendance and registrations
- Organization-wide and site-wide reports for their admins

This restarts the earlier admin dashboard work (merge request !4) on top of workspaces.

## Phase 6: Later, one at a time

Ranked roughly by value. Order can change with feedback.

| Item | Helps |
|---|---|
| Automatic reminders by email and text | Registration, volunteers, sign-up sheets |
| Photos of children and pickup adults at check-out | Kids, rosters |
| Health or screening questions at check-in | Rosters, kids |
| Name tags and pickup labels (browser print) | Kids, registration |
| Text a parent from the station | Kids |
| Live room ratios with an out-of-ratio alert | Rosters, kids |
| Push notifications for pickup and shift reminders | All |
| Sign-up sheets with item slots (potluck, carpool) | Sign-up sheets |
| Follow-up steps for first-time guests | Attendance |
| Payments for registrations (Stripe) | Registration |
| Room and resource booking with clash warnings | All |
| Daily activity notes and photos for parents | Rosters |
| Background check and training dates on roles | Volunteers, kids |
| Emergency message to everyone checked in | Kids, attendance |
| Hosted, subscription-based portal where each customer is an organization | Organizations that do not run WordPress |

## Open questions



- Sign-up default: open, approval required, or invite-only?
- Which label printers should be supported, if any?
- Are payments needed for registrations, or out of scope?
