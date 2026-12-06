# CheckMate

WordPress plugin for event check-in, check-out and registration from mobile devices, for churches, schools, daycares and any organization that hosts events. Each event has a QR code that opens its check-in page at a secret URL.

* `checkmate-checkin.php`: plugin header, constants, updater, activation
* `includes/`: helpers, roles and capabilities, database tables, events and presets, registration, check-in/check-out and households, email/text notifications, secret URLs
* `public/registration.php`: the sign-up form, its handlers and the `[checkmate_register]` shortcode
* `public/checkin.php`: the check-in page (account, household code, confirmation code, guest, pickup code), Who's here for coordinators, My household and the `[checkmate_household]` shortcode
* `admin/settings.php`: CheckMate → Settings (organization, front door QR code, options) and the shared QR panel
* `admin/events.php`: CheckMate → Events (list, add, edit, per-event QR code)
* `templates/`: the page a QR code opens and the sign-up page
* `tests/`: PHPUnit tests for the pure helpers (`composer test`)

Documentation: [installing](docs/INSTALL.md), [member access](docs/MEMBER-ACCESS.md), [design overview](docs/DESIGN.md), [who sees what](docs/AUDIENCES.md), [roadmap](docs/ROADMAP.md), [reporting issues and contributing](docs/CONTRIBUTING.md) and [releasing](docs/RELEASING.md). All of them are listed in [docs/README.md](docs/README.md).
