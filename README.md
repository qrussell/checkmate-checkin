# CheckMate

WordPress plugin for check-in, check-out, registration and volunteer workspaces from mobile devices, for churches, schools, daycares and any organization that hosts programs. Each workspace has its own roles; each activity (event) has a QR code that opens its check-in page at a secret URL.

* `checkmate-checkin.php`: plugin header, constants, updater, activation
* `includes/`: helpers, site roles and capabilities, database tables, workspaces (types, modules, workspace roles and `chkm_can()` permission checks, organization admins, self-serve drafts, templates, audit log, migration), events and presets, the People directory helpers, registration, check-in/check-out and households, email/text notifications, secret URLs
* `public/registration.php`: the sign-up form, its handlers and the `[checkmate_register]` shortcode
* `public/checkin.php`: the check-in page (account, household code, confirmation code, guest, pickup code), Who's here for coordinators, My household and the `[checkmate_household]` shortcode
* `admin/settings.php`: CheckMate → Settings (organization, front door QR code, options) and the shared QR panel
* `admin/workspaces.php`: CheckMate → Workspaces (list, add from a type or template, self-serve drafts and approval, Settings, People, Roles and Log tabs)
* `admin/organizations.php`: CheckMate → Organizations, only when the optional organization layer is on (organizations, their admins, drafts waiting for approval)
* `admin/events.php`: CheckMate → Activities (list, add, edit, per-activity QR code), checked against the activity's workspace
* `admin/households.php`: CheckMate → People (households directory, CSV export)
* `templates/`: the page a QR code opens and the sign-up page
* `tests/`: PHPUnit tests for the pure helpers (`composer test`)

Documentation: [installing](docs/INSTALL.md), [member access](docs/MEMBER-ACCESS.md), [design overview](docs/DESIGN.md), [who sees what](docs/AUDIENCES.md), [roadmap](docs/ROADMAP.md), [reporting issues and contributing](docs/CONTRIBUTING.md) and [releasing](docs/RELEASING.md). All of them are listed in [docs/README.md](docs/README.md).
