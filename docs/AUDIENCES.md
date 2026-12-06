# Who sees what

CheckMate serves five audiences. This page shows what each one sees and can do, and where. The permissions behind it are in the [design overview](DESIGN.md#roles-and-permissions).

| Audience | Who they are | Account | Mostly uses |
|---|---|---|---|
| Site admins | WordPress Administrators and CheckMate Managers | Yes | wp-admin |
| Organization admins | Run one organization's workspaces, when organizations are turned on | Yes | wp-admin |
| Workspace staff | Workspace admins, coordinators, staff and volunteers in a workspace | Yes | App, station tablets, wp-admin for setup |
| Members | Parents, attendees and anyone with an account | Yes | App on their phone |
| Guests | Visitors with no account | No | QR codes and public links |

The **app** is the `[checkmate_app]` page planned for phase 3. Until it ships, members and staff use the check-in pages that the QR codes open, the `[checkmate_household]` and `[checkmate_register]` shortcodes, and wp-admin. See [Member access](MEMBER-ACCESS.md) for how to set that up today.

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
        APP_Q["Approve draft workspaces"]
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

    SA --> SET & APP_Q & WSA & ACT & REP
    OA --> APP_Q & WSA & ACT & REP
    ST --> WSA & ACT & REP
    ST --> STA & HERE & TILES
    ME --> TILES & HH & SIGN & NEW
    ME --> QR & REG
    GU --> QR & REG
```

What a person reaches in wp-admin and in the app depends on their role in each workspace, so the staff arrows above apply only where they hold a role with that permission.

## Site admins

WordPress Administrators control everything. CheckMate Managers do the same except the plugin settings and sign-in setup.

```mermaid
flowchart LR
    SA(["Site admin"]) --> S1["CheckMate → Settings<br/>organization details, front door QR code,<br/>text and email delivery, sign-in options"]
    SA --> S2["Turn organizations and self-serve on,<br/>add organizations and choose their admins"]
    SA --> S3["Approve, archive or delete<br/>any draft workspace"]
    SA --> S4["Create workspaces and templates<br/>from any type"]
    SA --> S5["People directory<br/>households, merge duplicates"]
    SA --> S6["Every workspace's activities,<br/>reports and audit log"]
    SA --> S7["Revoke station tablets"]
```

| Task | Where |
|---|---|
| Configure the plugin and texts | CheckMate → Settings |
| Turn organizations or self-serve workspaces on, set the draft limit | CheckMate → Settings (Administrators only) |
| Add organizations and choose their admins | CheckMate → Organizations |
| Approve draft workspaces | The draft's own screen under CheckMate → Workspaces, or the waiting list under CheckMate → Organizations |
| Find, add or edit any household, export contacts | CheckMate → People |
| Give someone a role in any workspace | The workspace's People tab |
| See everything that happened | Each workspace's Log tab; reports (phase 5) |

## Organization admins

Only when organizations are turned on. They have site-admin powers **inside their organization** and nothing outside it.

```mermaid
flowchart LR
    OA(["Organization admin"]) --> O1["Create workspaces in their<br/>organization, active at once"]
    OA --> O2["Approve drafts created<br/>in their organization"]
    OA --> O3["Assign workspace admins<br/>and other roles"]
    OA --> O4["Reports across their<br/>organization's workspaces"]
    OA -. "cannot see" .-> X["Other organizations,<br/>site settings, sign-in setup"]
```

## Workspace staff

Staff roles are per workspace. The defaults are Workspace admin, Coordinator, Staff and Volunteer, and a workspace admin can edit them or add custom roles.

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
    P->>T: Scans household pass or types household code
    T->>P: Children checked in, pickup code shown and texted
    T->>S: Allergy alert for one child
    Note over S: Later, at pickup
    P->>S: Gives pickup code
    S->>T: Enters code
    T->>S: Matches, shows who may collect, any restriction
    S->>T: Checks the children out
```

## Members

Anyone with an account. A member's role can differ in each workspace. When an Administrator has turned on **self-serve workspaces**, any member can also **start a workspace**, up to a limit (2 by default), and it starts as a draft. They do this under CheckMate → Workspaces in wp-admin until the phone app (phase 3) adds a New workspace button.

```mermaid
flowchart LR
    ME(["Member"]) --> M1["My workspaces<br/>one tile per workspace they belong to"]
    ME --> M2["My household<br/>people, allergies and notes for staff,<br/>authorized pickup adults, household code"]
    ME --> M3["My pass<br/>a QR code a station scans"]
    ME --> M4["Sign up for activities,<br/>see or cancel registrations"]
    ME --> M5["Check in their own household<br/>by scanning an activity's QR code"]
    ME --> M6["Start a workspace<br/>(self-serve on, under the limit)"]
    M6 --> D1["Draft: they are its Workspace admin,<br/>only signed-in people can open it,<br/>no secure pickup until approved"]
    D1 --> D2["An admin approves it"]
    D2 --> D3["Active for its audience,<br/>creator gets an email"]
```

What members **cannot** do: see other households, see anyone's notes or contact details, or check a child out with only a household code.

## Guests

No account, nothing to install. Everything starts from a QR code or a link.

```mermaid
flowchart LR
    GU(["Guest"]) --> Q["Scans a QR code or opens a sign-up link"]
    Q --> G1["Types names and a phone number"]
    Q --> G2["Or enters a household code<br/>or a registration confirmation code"]
    G1 & G2 --> G3["Checked in or registered,<br/>confirmation by email or text"]
    G3 --> G4["Kids' check-in: gets a pickup code"]
    G3 -. "optional" .-> G5["Create an account later"]
```

Guests cannot open workspaces whose audience is "signed-in members" or "invited people", or any draft workspace.

## Screens by audience

| Screen | Site admin | Org admin | Staff | Member | Guest |
|---|:-:|:-:|:-:|:-:|:-:|
| CheckMate settings (wp-admin) | ✅ | | | | |
| Organizations (wp-admin) | ✅ | own | | | |
| People directory (wp-admin) | ✅ | | | | |
| Approve drafts (wp-admin) | ✅ | own org | | | |
| Settings, self-serve, organizations on or off | Administrator | | | | |
| Workspace setup (wp-admin) | ✅ | own org | workspace admin | own drafts | |
| Activities and QR codes (wp-admin) | ✅ | own org | coordinator | | |
| Reports and CSV | ✅ | own org | coordinator | | |
| Station and Who's here | ✅ | own org | staff | | |
| My schedule (shifts) | | | volunteer | | |
| My workspaces, My household, My pass | ✅ | ✅ | ✅ | ✅ | |
| Sign up for activities | ✅ | ✅ | ✅ | ✅ | public links |
| Check in at a QR code | ✅ | ✅ | ✅ | ✅ | ✅ |
| Create a workspace | ✅ active | ✅ active | draft, if self-serve is on | draft, if self-serve is on | |
