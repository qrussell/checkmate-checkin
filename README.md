# Children's Ministry Check-In

WordPress plugin for checking children in and out of a church children's ministry. Families scan a QR code that opens a check-in page at a secret URL.

* `childrens-ministry-checkin.php`: plugin header, constants, updater, activation
* `includes/`: helpers, roles and capabilities, database tables, the secret URL
* `admin/settings.php`: Kids Check-In → Settings (QR code, secret URL, options)
* `templates/checkin-page.php`: the page the QR code opens
* `tests/`: PHPUnit tests for the pure helpers (`composer test`)

Releasing: see [docs/RELEASING.md](docs/RELEASING.md).
