# Code map

Where things live in the plugin, for people changing the code. To report a bug or propose a change, see [Reporting issues and contributing](CONTRIBUTING.md).

* `checkmate-checkin.php`: plugin header, constants, updater, activation
* `includes/`: helpers, site roles and capabilities, database tables, workspaces (types, modules, workspace roles and `chkm_can()` permission checks, organization admins, self-serve drafts, templates, audit log, migration), events and presets, the People directory helpers, registration, check-in/check-out and households, email/text notifications, secret URLs
* `public/registration.php`: the sign-up form, its handlers and the `[checkmate_register]` shortcode
* `includes/accounts.php`: sign-in settings, sign-up modes, Google sign-in (OAuth code flow with PKCE), linked sign-ins, lockouts, account creation, email confirmation, approval and invites
* `includes/page-cache.php`: page caches that store CheckMate's pages: signed-out sign-in screens ask admin-ajax (`chkm_session`) whether the browser is signed in and reload past the cache (`chkm_fresh`), and admins are warned on CheckMate's screens and in Site Health
* `public/account.php`: the account page (/checkmate/account/ and `[checkmate_account]`): sign in, sign up, link Google, profile and password; keeps CheckMate-only members out of wp-admin
* `admin/users.php`: CheckMate access on Users → Edit user
* `includes/access.php`: "QR codes only" (the access key, sign-in and sign-up links at /checkmate/go/<key>/, the pass cookie, the gate on the app and account page), the `[checkmate_qr]` shortcode (`assets/access-qr.js`), and the optional Cloudflare Turnstile check on sign-ups
* `public/checkin.php`: the check-in page (account, family code, confirmation code, guest, pickup code), Who's here for coordinators, My household and the `[checkmate_household]` shortcode
* `includes/labels.php` and `assets/labels.js`: name labels at check-in: label sizes, what each label says, the preview drawn on a canvas at 300 dpi, printing through the print dialog (Chrome kiosk printing) or QZ Tray (`assets/vendor/qz-tray.js`, LGPL-2.1), each device's printer kept in localStorage `chkmLabelPrinter`, and the site's QZ Tray certificate and request signing (admin-ajax `chkm_qz_cert`, `chkm_qz_sign`; option `chkm_qz_signing`)
* `public/app.php` and `templates/app-page.php`: the CheckMate app (`[checkmate_app]`, /checkmate/app/), its manifest and service worker (`assets/app-sw.js`), screens by permission, and station mode; `assets/app.js` scans passes and pickup codes with the camera (BarcodeDetector, or `assets/vendor/jsQR.js` where the browser has none)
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
* `includes/notify-parent.php`: "Message parent" on Who's here (templates, Urgent checkbox; sends through the family's conversation; logged as parent_messaged against the check-in, with the message id)
* `includes/send-queue.php` and `assets/delivery.js`: staff messages to families are saved, the page answers, and the app notification, text and email go out after it (fastcgi_finish_request / litespeed_finish_request at shutdown, WP-Cron `chkm_send_job` a minute later as a safety net; options `chkm_send_job_<message id>`); per-channel delivery kept in conversation_messages.delivery and shown as badges (`chkm_message_delivery()`, admin-ajax `chkm_delivery`)
* `includes/conversations.php`: conversations (module `messaging`), tables conversations + conversation_messages. Kind `family`: one per household (else account, registration, or guest check-in) per workspace, lasting; holds staff messages, urgent and "received" notes, group messages and family replies; reply link `?s=messages&chkm_reply=<key>` works signed out; only a guest's closes (2 hours after check-out). Kind `team`: one per workspace for everyone on its team. Who may read (owner, edit_workspace, message_people within room limits), who is notified of a reply, archive, mute, "Message the organizers" (op organizers), staff starting one (op start, chkm_render_message_button())
* `includes/broadcasts.php`: group messages (permission send_group_messages, table broadcasts): audiences, sending into each family's conversation (app notification or email, never a text), read/replied results
* `public/app-messages.php`: the app's Messages screen (inbox, team chat, archive, Message the organizers, group message compose and results, one conversation), Home card, and the Who's here reply tag and notice
* `includes/slips.php`: permission slips (events.slip_text, slips table keyed by a hash of the text, attendance.slip signed|on_file|staff), checked like screening in the check-in handlers
* `includes/ratios.php`: staff-to-child ratios (rooms.ratio, rooms.min_staff), "I'm in this room" (room_staff) and room-limited roles (workspace_people.room_ids, chkm_room_limit_allows()) used by Who's here, check-out by scan, door check, offline lists and the Coordinator screen
* `includes/limits.php`: the visitor's real address (chkm_client_ip(), trusted proxy or Cloudflare from Settings → Visitor addresses), the signed known-device cookie `chkm_device` and rate-limit identities (station, signed-in user, known device or network) used by wrong codes, wrong passwords, sign-ups and guest check-ins
* `includes/privacy.php`: WordPress Export/Erase Personal Data hooks, suggested privacy policy text, and the daily "Keep old records" clean-up (cron chkm_retention_cleanup; settings keep_attendance, keep_slips, keep_messages, keep_log in months, 0 = forever)
* `includes/transfer.php` and `admin/transfer.php`: Move to a new site: export file (setup, optional families, logos, photos; never secrets, secret keys, stations, invites or history) and import into an empty site (new secret keys and family codes, people matched by email, CheckMate roles only)
* `includes/family-codes.php`: family code refresh (setting code_refresh never/weekly/activity, hourly cron chkm_code_refresh, households.code_changed_at; never while checked in or on a session day) and the queued "your new family code" emails (option chkm_code_email_queue, cron chkm_send_code_emails)
* `includes/import.php` and `admin/import.php`: a workspace's Import tab (CSV of families from KidCheck, Planning Center or any spreadsheet: column guessing, grouping into households, matching by email or phone, `household_workspaces`, claiming an imported household on sign-up)
* `admin/households.php`: CheckMate → People (households of one's own workspaces, CSV export, accounts waiting for approval)
* `templates/`: the page a QR code opens and the sign-up page
* `tests/`: PHPUnit tests for the pure helpers (`composer test`)
