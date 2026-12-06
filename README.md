# CheckMate

WordPress plugin for event check-in, check-out and registration from mobile devices, for churches, schools, daycares and any organization that hosts events. Each event has a QR code that opens its check-in page at a secret URL.

* `checkmate-checkin.php`: plugin header, constants, updater, activation
* `includes/`: helpers, roles and capabilities, database tables, events and presets, secret URLs
* `admin/settings.php`: CheckMate → Settings (organization, front door QR code, options) and the shared QR panel
* `admin/events.php`: CheckMate → Events (list, add, edit, per-event QR code)
* `templates/checkin-page.php`: the page a QR code opens
* `tests/`: PHPUnit tests for the pure helpers (`composer test`)

Releasing: see [docs/RELEASING.md](docs/RELEASING.md).
