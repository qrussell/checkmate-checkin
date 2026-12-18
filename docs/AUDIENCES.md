# Who sees what

CheckMate serves five audiences. This page shows what each one sees and can do, and where. The permissions behind it are in the [design overview](DESIGN.md#roles-and-permissions).

Two rules shape everything below:

- **CheckMate admin is not WordPress admin.** No CheckMate role gives anyone rights over the website itself. WordPress Administrators can act as CheckMate site admins, but other CheckMate admins need no WordPress admin rights.
- **Workspaces are private to their members.** Whoever creates a workspace owns it. Site and organization admins see a workspace's name, owner and status and can approve, archive or transfer it, but they see what is inside only if they are members, or through logged emergency access that notifies the owner.

| Audience | Who they are | Account | Mostly uses |
|---|---|---|---|
| Site admins | WordPress Administrators and CheckMate Managers (a CheckMate-only role with no WordPress admin rights) | Yes | wp-admin |
| Organization admins | Oversee one organization's workspaces, when organizations are turned on | Yes | wp-admin |
| Workspace staff | Workspace owners and admins, coordinators, staff and volunteers in a workspace | Yes | App, station tablets, wp-admin for setup |
| Members | Parents, attendees and anyone with an account | Yes | App on their phone |
| Guests | Visitors with no account | No | QR codes and public links |

The **app** is `/checkmate/app/`, or the page holding the `[checkmate_app]` shortcode. Members and staff can also use the check-in pages that the QR codes open, the `[checkmate_household]` and `[checkmate_register]` shortcodes, and wp-admin for setup. See [Member access](MEMBER-ACCESS.md).

## The whole picture

```mermaid
flowchart TB
    subgraph Audiences
        SA(["Site admin"])
        OA(["Organization admin"])
        ST(["Workspace staff"])
        ME(["Member"])
        GU(["Guest"])
    end

    subgraph Admin["wp-admin"]
        SET["CheckMate settings<br/>sign-in, texts, organizations"]
        APP_Q["Workspace oversight<br/>name, owner, status; approve,<br/>archive, transfer"]
        EMG["Emergency access<br/>reason, logged, owner notified"]
        WSA["Workspace setup<br/>type, modules, fields, roles, people"]
        ACT["Activities, rooms, QR codes"]
        REP["Reports and CSV"]
    end

    subgraph App["Phone app and check-in pages"]
        TILES["My workspaces"]
        HH["My household and pass"]
        SIGN["Sign up for activities and shifts"]
        STA["Station: check in and out"]
        HERE["Who's here"]
        NEW["Create a draft workspace<br/>(when self-serve is on)"]
    end

    subgraph Public["Public links"]
        QR["QR check-in page"]
        REG["Sign-up link"]
    end

    SA --> SET & APP_Q & EMG
    OA --> APP_Q & EMG
    ST --> WSA & ACT & REP
    ST --> STA & HERE & TILES
    ME --> TILES & HH & SIGN & NEW
    ME --> QR & REG
    GU --> QR & REG
```

What a person reaches inside a workspace depends only on their role in it, so the staff arrows above apply only where they hold a role with that permission. A site or organization admin who is also a member of a workspace gets that workspace's screens like any other member.

## Site admins

WordPress Administrators and CheckMate Managers. A CheckMate Manager has no WordPress admin rights: they cannot change the website, its plugins or its users. Only WordPress Administrators change CheckMate's settings.

```mermaid
flowchart LR
    SA(["Site admin"]) --> S1["CheckMate → Settings (Administrators)<br/>organization details, front door QR code,<br/>texts, sign-in, organizations, self-serve"]
    SA --> S2["Add organizations<br/>and choose their admins"]
    SA --> S3["Workspace list: name, type,<br/>organization, owner, status, dates"]
    S3 --> S4["Approve drafts, move, archive<br/>or restore, transfer, delete"]
    SA --> S5["Templates and workspace types"]
    SA --> S7["Revoke station tablets"]
    SA -. "only as a member, or by<br/>emergency access" .-> S6["Inside a workspace: people,<br/>registrations, check-ins, notes, reports, log"]
```

| Task | Where |
|---|---|
| Configure the plugin and texts | CheckMate → Settings (Administrators only) |
| Turn organizations or self-serve workspaces on, set the draft limit | CheckMate → Settings (Administrators only) |
| Add organizations and choose their admins | CheckMate → Organizations |
| Approve draft workspaces | The draft's entry under CheckMate → Workspaces, or the waiting list under CheckMate → Organizations |
| Archive or restore a workspace, transfer its ownership | CheckMate → Workspaces |
| Look inside a workspace they are not a member of | Emergency access on the workspace's Oversight tab: give a reason, get one hour; the owner and workspace admins are emailed and it is logged; a second admin approves it first if that setting is on |
| Find a household | CheckMate → People, limited to workspaces they belong to and households they added |
| Set someone's CheckMate access (None, Member, Manager) | Users → Edit user, beside their WordPress role |
| Approve new accounts (when sign-up needs approval) | CheckMate Managers |

An optional setting (off by default) makes emergency access wait for a second admin's approval. Changing that setting emails every Administrator and CheckMate Manager.

## Organization admins

Only when organizations are turned on. They oversee the workspaces **in their organization** the way site admins oversee the whole site, and see nothing outside it. Being an organization admin gives no WordPress rights.

```mermaid
flowchart LR
    OA(["Organization admin"]) --> O1["Create workspaces in their<br/>organization; they own them"]
    OA --> O2["Approve drafts created<br/>in their organization"]
    OA --> O3["Archive, restore, transfer<br/>their organization's workspaces"]
    OA -. "only as a member, or by<br/>emergency access" .-> O4["Inside those workspaces"]
    OA -. "cannot see" .-> X["Other organizations,<br/>site settings, sign-in setup"]
```

## Workspace staff

Staff roles are per workspace. The defaults are Workspace admin, Coordinator, Staff and Volunteer, and a workspace admin can edit them or add custom roles. Every workspace also has one **owner**, the person who created it, who is always one of its Workspace admins and does not need to be a WordPress admin. Workspace staff never get WordPress admin rights from their role.

```mermaid
flowchart TB
    subgraph WA["Workspace admin"]
        A1["Edit settings, modules, fields, branding"]
        A2["Edit roles and assign them to people"]
        A3["Save the workspace as a template"]
    end
    subgraph CO["Coordinator"]
        C1["Create activities, rooms and shifts"]
        C2["Manage registrations and the waitlist"]
        C3["Schedule volunteers"]
        C4["Message people, see contact details"]
        C5["Reports and CSV"]
    end
    subgraph SF["Staff"]
        F1["Run a check-in station"]
        F2["Check children out with the pickup code"]
        F3["See allergy, medical and custody notes"]
        F4["Who's here by room"]
    end
    subgraph VO["Volunteer"]
        V1["See own shifts"]
        V2["Accept, decline, swap"]
    end
    WA -- "also has everything in" --> CO
    CO -- "also has everything in" --> SF
    SF -- "also has everything in" --> VO
```

A typical Sunday for staff:

```mermaid
sequenceDiagram
    actor P as Parent
    participant T as Station tablet
    actor S as Staff
    P->>T: Scans family pass or types family code
    T->>P: Children checked in, pickup code shown and texted
    T->>S: Allergy alert for one child
    Note over S: Later, at pickup
    P->>S: Gives pickup code
    S->>T: Enters code
    T->>S: Matches, shows who may collect, any restriction
    S->>T: Checks the children out
```

## Members

Anyone with an account. A member's role can differ in each workspace. When an Administrator has turned on **self-serve workspaces**, any member can also **start a workspace**, up to a limit (2 by default), and it starts as a draft. They do this under CheckMate → Workspaces in wp-admin.

```mermaid
flowchart LR
    ME(["Member"]) --> M1["My workspaces<br/>one tile per workspace they belong to"]
    ME --> M2["My household<br/>people, allergies and notes for staff,<br/>authorized pickup adults, family code"]
    ME --> M3["My pass<br/>a QR code a station scans"]
    ME --> M4["Sign up for activities,<br/>see or cancel registrations"]
    ME --> M5["Check in their own household<br/>by scanning an activity's QR code"]
    ME --> M6["Start a workspace<br/>(self-serve on, under the limit)"]
    M6 --> D1["Draft: they are its Workspace admin,<br/>only signed-in people can open it,<br/>no secure pickup until approved"]
    D1 --> D2["An admin approves it"]
    D2 --> D3["Active for its audience,<br/>creator gets an email"]
```

Members also add or remove **photos** of their children and pickup adults in My household when photos are turned on, and answer an activity's **screening questions** when they check in. An answer that needs attention sends them to a staff member: only staff can let them in.

What members **cannot** do: see other households, see anyone's notes or contact details, or check a child out with only a family code.

## Guests

No account, nothing to install. Everything starts from a QR code or a link.

```mermaid
flowchart LR
    GU(["Guest"]) --> Q["Scans a QR code or opens a sign-up link"]
    Q --> G1["Types names and a phone number"]
    Q --> G2["Or enters a family code<br/>or a registration confirmation code"]
    G1 & G2 --> G3["Checked in or registered,<br/>confirmation by email or text"]
    G3 --> G4["Kids' check-in: gets a pickup code"]
    G3 -. "optional" .-> G5["Create an account later"]
```

Guests cannot open workspaces whose audience is "signed-in members" or "invited people", or any draft workspace.

## Screens by audience

"Member of it" means the person sees that screen only for workspaces where they hold a role with the permission.

| Screen | Site admin | Org admin | Staff | Member | Guest |
|---|:-:|:-:|:-:|:-:|:-:|
| CheckMate settings, self-serve, organizations on or off (wp-admin) | Administrator | | | | |
| Organizations (wp-admin) | ✅ | own | | | |
| Workspace list: name, owner, status (wp-admin) | ✅ | own org | own workspaces | own drafts | |
| Approve, archive, transfer workspaces | ✅ | own org | | | |
| Account page: sign-in, details, linked sign-ins | ✅ | ✅ | ✅ | ✅ | sign up, unless invite-only |
| Emergency access (logged, owner notified) | ✅ | own org | | | |
| Workspace setup: settings, roles, people | member of it | member of it | workspace admin | own drafts | |
| Activities and QR codes | member of it | member of it | coordinator | | |
| Dashboard tab, attendance and registration CSV (with names) | member of it | member of it | coordinator | | |
| CheckMate → Reports: totals per workspace, no names | ✅ | own org | own workspaces with reports | | |
| Station and Who's here | member of it | member of it | staff | | |
| My schedule (shifts, swaps, blockout dates) | member of it | member of it | volunteer | | |
| Schedule volunteers (positions, who serves when) | member of it | member of it | coordinator | | |
| Rooms tab (age and grade rules, capacity) | member of it | member of it | workspace admin | | |
| Families tab (every family tied to the workspace, CSV; contacts and alerts by permission) | member of it | member of it | coordinator (View reports) | | |
| Class rosters (each room's children, Not seen lately, Aged out, CSV) | member of it | member of it | coordinator; staff for the rooms they serve | | |
| Print labels | member of it | member of it | staff, stations | | |
| Check out a whole room | member of it | member of it | staff, signed in (not stations); room-limited staff for their rooms | | |
| Headcount, lesson and notes per child | member of it | member of it | staff, stations | | |
| Today's report (the lesson and notes about their own child) | | | | own children, on the day | |
| Background checks tab (dates and notes per person) | member of it | member of it | roles that can assign roles | own reminder only | |
| First-time guest and Not seen lately follow-up (Dashboard) | member of it | member of it | coordinator (View reports) | | |
| Paid tick on registrations (Payments add-on) | member of it | member of it | coordinator (manage registrations) | sees Payment received | sees Payment received |
| Payment provider keys (Payments add-on) | Administrator | | | | |
| Planning Center or Breeze sync (Import tab) | member of it | member of it | workspace admin (Import tab) | | |
| Offline check-in list on the device (when turned on) | member of it | member of it | staff, stations | never | never |
| My workspaces, My household, My pass | ✅ | ✅ | ✅ | ✅ | |
| Sign up for activities | ✅ | ✅ | ✅ | ✅ | public links |
| Check in at a QR code | ✅ | ✅ | ✅ | ✅ | ✅ |
| Create a workspace (they own it) | ✅ active | ✅ active | draft, if self-serve is on | draft, if self-serve is on | |
| WordPress admin screens (posts, plugins, users) | Administrator only | from their WordPress role | from their WordPress role | from their WordPress role | |
