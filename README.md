# CheckMate

WordPress plugin for check-in, check-out, registration and volunteer workspaces from mobile devices, for churches, schools, daycares and any organization that hosts programs. Each workspace has its own roles; each activity (event) has a QR code that opens its check-in page at a secret URL.

* `checkmate-checkin.php`: plugin header, constants, updater, activation
* `includes/`: helpers, site roles and capabilities, database tables, workspaces (types, modules, workspace roles and `chkm_can()` permission checks, organization admins, self-serve drafts, templates, audit log, migration), events and presets, the People directory helpers, registration, check-in/check-out and households, email/text notifications, secret URLs
* `public/registration.php`: the sign-up form, its handlers and the `[checkmate_register]` shortcode
* `includes/accounts.php`: sign-in settings, sign-up modes, Google sign-in (OAuth code flow with PKCE), linked sign-ins, lockouts, account creation, email confirmation, approval and invites
* `public/account.php`: the account page (/checkmate/account/ and `[checkmate_account]`): sign in, sign up, link Google, profile and password; keeps CheckMate-only members out of wp-admin
* `admin/users.php`: CheckMate access on Users → Edit user
* `includes/access.php`: "QR codes only" (the access key, sign-in and sign-up links at /checkmate/go/<key>/, the pass cookie, the gate on the app and account page), the `[checkmate_qr]` shortcode (`assets/access-qr.js`), and the optional Cloudflare Turnstile check on sign-ups
* `public/checkin.php`: the check-in page (account, household code, confirmation code, guest, pickup code), Who's here for coordinators, My household and the `[checkmate_household]` shortcode
* `public/app.php` and `templates/app-page.php`: the CheckMate app (`[checkmate_app]`, /checkmate/app/), its manifest and service worker (`assets/app-sw.js`), screens by permission, and station mode
* `includes/stations.php`: check-in stations (device token cookie, PIN, revoke)
* `public/app-member.php`: the app's My pass, My schedule and Sign up screens
* `includes/kids.php`: grades and ages, rooms and room placement, the not-allowed-to-pick-up list
* `includes/volunteers.php` and `admin/volunteers.php`: volunteer positions, shifts, swaps, blockout dates, reminders, and scheduling on an activity's screen
* `includes/offline.php` and `assets/offline.js`: offline check-in (what a device may keep, the list and sync endpoint, the encrypted device store and offline screen)
* `includes/reports.php` and `admin/reports.php`: each workspace's Dashboard, attendance and registration CSV downloads, and CheckMate → Reports
* `admin/settings.php`: CheckMate → Settings (organization, front door QR code, options) and the shared QR panel
* `admin/workspaces.php`: CheckMate → Workspaces (list, add from a type or template, self-serve drafts and approval, Settings, People, Roles and Log tabs for members; Oversight tab with transfer and emergency access for admins)
* `admin/organizations.php`: CheckMate → Organizations, only when the optional organization layer is on (organizations, their admins, drafts waiting for approval)
* `admin/events.php`: CheckMate → Activities (list, add, edit, per-activity QR code), checked against the activity's workspace
* `admin/households.php`: CheckMate → People (households of one's own workspaces, CSV export, accounts waiting for approval)
* `templates/`: the page a QR code opens and the sign-up page
* `tests/`: PHPUnit tests for the pure helpers (`composer test`)

Documentation: the [help guide](docs/guide/README.md) (screen by screen, with screenshots), [installing](docs/INSTALL.md), [member access](docs/MEMBER-ACCESS.md), [design overview](docs/DESIGN.md), [who sees what](docs/AUDIENCES.md), [roadmap](docs/ROADMAP.md), [reporting issues and contributing](docs/CONTRIBUTING.md) and [releasing](docs/RELEASING.md). All of them are listed in [docs/README.md](docs/README.md).
