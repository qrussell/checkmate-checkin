# Code map

Where things live in the plugin, for people changing the code. To report a bug or propose a change, see [Reporting issues and contributing](CONTRIBUTING.md).

* `checkmate-checkin.php`: plugin header, constants, license and updates loader, activation
* `includes/`: helpers, site roles and capabilities, database tables, workspaces (types, modules, workspace roles and `chkm_can()` permission checks, organization admins, self-serve drafts, templates, audit log, migration), events and presets, the People directory helpers, registration, check-in/check-out and households, email/text notifications, secret URLs
* `public/registration.php`: the sign-up form, its handlers and the `[checkmate_register]` shortcode
* `cielo-license/`, `cielo-license.json` and `includes/license.php`: the optional free license and updates from Cielo Cloud's license server. `cielo-license/` is the license server's SDK, copied unchanged (never edit it; replace the folder to update it), registered in `checkmate-checkin.php` with `cielo_license_register()` (option `chkm_license`). `cielo-license.json` holds the store's settings for it, from cielocloud.org → Licenses → Integrate. `includes/license.php` adds CheckMate's text around the SDK's License box (Settings → Add-ons and license, `#chkm-license`) and the Plugins row's Get a free license link while no license is active; the SDK draws the Check for updates link
* `includes/accounts.php`: sign-in settings, sign-up modes, Google sign-in (OAuth code flow with PKCE), linked sign-ins, lockouts, account creation, email confirmation, approval and invites
* `includes/page-cache.php`: page caches that store CheckMate's pages: signed-out sign-in screens ask admin-ajax (`chkm_session`) whether the browser is signed in and reload past the cache (`chkm_fresh`); a daily check (`chkm_page_cache_check`) finds a cache that skips `?nocache=1` (GoDaddy) and then a `home_url` filter adds it to CheckMate's page links (option `chkm_cache_skip`, filter `chkm_cache_skip_arg`; never Google's return address); admins are warned on CheckMate's screens and in Site Health
* `public/account.php`: the account page (/checkmate/account/ and `[checkmate_account]`): sign in, sign up, link Google, profile and password; keeps CheckMate-only members out of wp-admin
* `admin/users.php`: CheckMate access on Users → Edit user
* `includes/access.php`: "QR codes only" (the access key, sign-in and sign-up links at /checkmate/go/<key>/, the pass cookie, the gate on the app and account page), the `[checkmate_qr]` shortcode (`assets/access-qr.js`), and the optional Cloudflare Turnstile check on sign-ups
* `public/checkin.php`: the check-in page (account, family code, confirmation code, guest, pickup code), Who's here for coordinators, My household and the `[checkmate_household]` shortcode
* `includes/labels.php` and `assets/labels.js`: name labels at check-in: label sizes, what each label says, the preview drawn on a canvas at 300 dpi, printing through the print dialog (Chrome kiosk printing) or QZ Tray (`assets/vendor/qz-tray.js`, LGPL-2.1), each device's printer kept in localStorage `chkmLabelPrinter`, and the site's QZ Tray certificate and request signing (admin-ajax `chkm_qz_cert`, `chkm_qz_sign`; option `chkm_qz_signing`)
* `public/app.php` and `templates/app-page.php`: the CheckMate app (`[checkmate_app]`, /checkmate/app/), its manifest and service worker (`assets/app-sw.js`), screens by permission, and station mode; `assets/app.js` scans passes and pickup codes with the camera (BarcodeDetector, or `assets/vendor/jsQR.js` where the browser has none) or takes a USB or Bluetooth barcode scanner's fast burst of keys ending in Enter; `includes/photos.php` also lets staff take a missing photo from Who's here (admin-post `chkm_staff_photo`, `assets/take-photo.js`)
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
* `includes/conversations.php`: conversations (module `messaging`), tables conversations + conversation_messages. Kind `family`: one per household (else account, registration, or guest check-in) per workspace, lasting; holds staff messages, urgent and "received" notes, group messages and family replies; reply link `?s=messages&chkm_reply=<key>` works signed out; only a guest's closes (2 hours after check-out). Kind `team`: one per workspace for everyone on its team. Who may read (owner, edit_workspace, message_people within room limits), who is notified of a reply, archive, mute, "Message the organizers" (op organizers), staff starting one (op start, chkm_render_message_button()), delete for everyone (op delete, owner or edit_workspace; chkm_delete_conversation() also replaces message text in the log), and each workspace's Delete old messages (workspaces.message_keep_days, chkm_run_message_cleanup() on the daily chkm_retention_cleanup)
* `includes/broadcasts.php`: group messages (permission send_group_messages, table broadcasts): audiences, sending into each family's conversation (app notification or email, never a text), read/replied results
* `public/app-messages.php`: the app's Messages screen (inbox, team chat, archive, Message the organizers, group message compose and results, one conversation), Home card, and the Who's here reply tag and notice
* `includes/slips.php`: permission slips (events.slip_text, slips table keyed by a hash of the text, attendance.slip signed|on_file|staff), checked like screening in the check-in handlers
* `includes/rosters.php`: class rosters built from attendance (chkm_class_roster(), statuses, CSV, app screen `?s=classes`, workspace tab `classes`), suggested rooms at check-in (chkm_suggest_room(), chkm_room_suggestions(), the Class list), moving a checked-in child (chkm_move_checkin_room()), and the yearly grade rollover (option chkm_grades_year, setting grade_rollover)
* `includes/addons.php`: the add-on API (`CHKM_API_VERSION`, action `chkm_loaded`, chkm_register_addon(), Settings → Add-ons); hooks listed in docs/ADDON-API.md
* `includes/room-checkout.php`: check out a whole room at the end of a service (view `endroom`, chkm_room_checkout_rows() leaves out families with pickup limits, admin-post `chkm_room_checkout`, logged `room_checked_out`)
* `includes/headcounts.php`: headcounts without names (table `headcounts`, view `headcount`, one count per area per session, chkm_get_report_headcounts() for the Dashboard)
* `includes/followups.php`: first-time guests who came back (chkm_person_visits(), chkm_came_back_summary()) and their follow-up status and note (table `followups`, admin-post `chkm_followup`), drawn on the Dashboard by chkm_render_first_time_guests(); people not seen lately (chkm_lapsed_people(), follow-up keys prefixed `lapsed:`, group message audience `lapsed`) drawn by chkm_render_not_seen_lately()
* `includes/time-limits.php`: children here too long, past the activity's time limit (`events.time_limit`) or 15 minutes after the session ended (chkm_overstay(), chkm_event_overstays()), shown on Who's here and the Coordinator screen
* `includes/parent-location.php`: where the parent will be, an optional box at check-in (`events.ask_location`, `attendance.parent_location`)
* `includes/clearances.php`: background check and training dates per person (table `clearances`, option `chkm_clearance_settings`, workspace tab `safety`, daily cron `chkm_clearance_digest`, notice on the staff Today screen)
* `includes/lessons.php`: lesson per room and session and notes per child (tables `lessons`, `child_notes`, view `lesson`), and Today's report on the family's Home (chkm_render_child_day_report())
* `includes/sync.php`: Planning Center / Breeze sync (option `chkm_sync_settings`, table `sync_links`, `attendance.synced`); families in daily through chkm_import_run(), Breeze attendance out hourly; section on the workspace Import tab
* `includes/calendar.php`: add to calendar (.ics from the sign-up link with `?chkm_ics=1`, Google and Outlook.com links)
* `includes/door-room.php`: classroom door QR posters (?s=doorposters) and the parent's door confirm (?s=door, admin-post chkm_parent_door), for activities whose door scan is Optional
* `includes/ratios.php`: staff-to-child ratios (rooms.ratio, rooms.min_staff), "I'm in this room" (room_staff) and room-limited roles (workspace_people.room_ids, chkm_room_limit_allows()) used by Who's here, check-out by scan, door check, offline lists and the Coordinator screen
* `includes/limits.php`: the visitor's real address (chkm_client_ip(), trusted proxy or Cloudflare from Settings → Visitor addresses), the signed known-device cookie `chkm_device` and rate-limit identities (station, signed-in user, known device or network) used by wrong codes, wrong passwords, sign-ups and guest check-ins
* `includes/privacy.php`: WordPress Export/Erase Personal Data hooks, suggested privacy policy text, and the daily "Keep old records" clean-up (cron chkm_retention_cleanup; settings keep_attendance, keep_slips, keep_messages, keep_log in months, 0 = forever)
* `includes/transfer.php` and `admin/transfer.php`: Move to a new site: export file (setup, optional families, logos, photos; never secrets, secret keys, stations, invites or history) and import into an empty site (new secret keys and family codes, people matched by email, CheckMate roles only)
* `includes/pickup-people.php`: the verified names a pickup code works for (parents, shared codes, pickup list people a coordinator verified, a guest's or sign-up's adults, with the other parent or guardian a guest named in attendance.other_parent), matching a typed name, and verifying someone (authorized_adults.verified_ws)
* `includes/pickup-shares.php`: a parent shares a pickup code with someone by name (table pickup_shares): that person's own code, which stands for the family's code while its children are here (24 hours at most), emailing it, Stop sharing, and the saved names and emails offered next time; staff see the name at check-out
* `includes/pickup-pass.php`: staff-completed check-out (`events.checkout_by`, the one-time `OUT-` pickup pass) and the wrong-code limit per activity
* `includes/pickup-restrictions.php`: Not allowed to pick up, owned by staff (requests, confirm, remove, who is told)
* `includes/second-homes.php`: children who live in two households (table `member_homes`, invites, stop sharing)
* `includes/two-factor.php`: two-step sign-in (authenticator codes, backup codes, required for staff, other two-step plugins)
* `includes/text-safety.php`: safe texting (allowed countries, daily limits, STOP/START/HELP replies, consent; table `text_numbers`)
* `includes/email-code.php`: sign up and sign in with an emailed code
* `includes/coparents.php`: parents who share one household, by invite
* `includes/user-picker.php`: pick an existing account as you type
* `includes/door-check.php`: staff verify children at the classroom door
* `includes/handover.php`: hand a staff phone to a parent, with a PIN to get back
* `includes/cards.php`: numbered cards
* `includes/alerts.php` and `public/app-alerts.php`: urgent messages to families of everyone checked in
* `includes/push.php` and `public/app-push.php`: app notifications
* `includes/notify.php`: registration messages and texts through Twilio or Telnyx
* `includes/mail.php`: emails in the app's look
* `includes/branding.php`, `includes/workspace-branding.php` and `includes/app-icon.php`: logo and colors, per workspace too, and the home screen icon
* `includes/posters.php` and `includes/poster-art.php`: printable QR posters
* `includes/workspace-link.php`: each workspace's own link and QR code
* `includes/practice.php`: practice mode with sample families
* `includes/starters.php` and `admin/setup.php`: ready-made programs and the setup wizard
* `includes/users.php` and `public/app-users.php`: the app's Users screen
* `public/app-manage.php`: workspace screens from wp-admin, shown in the app
* `includes/db.php`: the database tables and their upgrades
* `includes/uninstall.php`: what deleting the plugin removes
* `includes/family-codes.php`: family code refresh (setting code_refresh never/weekly/activity, hourly cron chkm_code_refresh, households.code_changed_at; never while checked in or on a session day) and the queued "your new family code" emails (option chkm_code_email_queue, cron chkm_send_code_emails)
* `includes/import.php` and `admin/import.php`: a workspace's Import tab (CSV of families from KidCheck, Planning Center or any spreadsheet: column guessing, grouping into households, matching by email or phone, `household_workspaces`, claiming an imported household on sign-up)
* `admin/households.php`: CheckMate → People (households of one's own workspaces, CSV export, accounts waiting for approval)
* `admin/families.php`: a workspace's Families tab (every household tied to the workspace, search, CSV, Message; needs View reports), in wp-admin and the app
* `templates/`: the page a QR code opens and the sign-up page
* `tests/`: PHPUnit tests for the pure helpers (`composer test`)
