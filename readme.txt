=== CheckMate ===
Contributors: qrussell
Tags: check-in, event registration, attendance, qr code, kids check-in
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0-beta.25
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check-in, registration and volunteer workspaces for churches, schools, daycares and any organization that hosts programs, from phones. Each activity has its own secret QR code.

== Description ==

CheckMate gives every program its own workspace, and every activity in it a check-in page that people reach by scanning a QR code at the door. Each page lives at a secret address, so it can't be found by browsing or guessing.

* **A setup wizard and ready-made programs.** Activation opens a six-step wizard: your church's name and look, who can join, a ready-made program (Sunday kids, VBS, youth group, volunteer team or small groups, with rooms, days and times filled in), invites for your team, and the QR code to show on a screen or print.
* **Workspaces.** One per program (Sunday school, VBS, a volunteer team), started from a type or a saved template, with its own color, icon, modules and audience (anyone, signed-in members, or invited people only). Households are shared by all of them.
* **Workspace roles.** Workspace admin, Coordinator, Staff, Volunteer, Member or your own roles, each a bundle of permissions you tick in a grid. Changes are logged, and nobody can hand out a permission they do not hold.
* **Organizations (optional).** When one site serves several groups, each organization gets its own admins, who run only its workspaces. Existing workspaces go into the main organization when you switch it on.
* **Self-serve workspaces (optional).** Signed-in members can start a draft workspace, up to a limit. Drafts are open only to signed-in people, with kids check-in features off, until a manager or organization admin approves them.
* **Activities with their own QR codes.** Add an activity with its time, place and capacity, then download its QR code (PNG or SVG) or print it as a sign. Make a new URL for one event at any time without touching the others.
* **Registration.** Share an event's sign-up link or use the `[checkmate_register event="ID"]` shortcode. Members pick from their household; guests type names. Registration windows, capacity, a waitlist that moves people up automatically, and optional questions.
* **Confirmations** by email, or by text message through Twilio or Telnyx, with a confirmation code and a private link to see or cancel.
* **A front door code.** One site-wide QR code lists every open event, so a permanent sign never needs reprinting.
* **Check-in and check-out from phones.** Members tap their household; anyone can use a family code or registration confirmation code; guests type names.
* **Secure pickup for children.** Kids' check-in hands the adult a pickup code. Check-out needs that code with a verified name, a signed-in parent, or staff who checked a photo ID, and at kids' activities staff complete it.
* **Who's here** for staff, grouped by room, with alerts, notes for staff, who may pick up each child and who may not.
* **Kids' ministry tools.** Weekly activities, rooms with age or grade rules and capacity, a suggested class for each child at check-in that families and staff can change, class rosters (who's coming, not seen lately, aged out), grades that move up each school year, alerts that print on name labels, private notes that never print, and a not-allowed-to-pick-up list.
* **Volunteer shifts.** Positions per activity, scheduling with blockout warnings, accept or decline, swaps and reminders, from the app's My schedule.
* **The CheckMate app** at /checkmate/app/ or `[checkmate_app]`: installable, with My pass, My schedule, Sign up, check-in stations and optional offline check-in.
* **My household** for members, also on any page with `[checkmate_household]`.
* **Presets.** A general event lets anyone check in and out without codes; Kids' check-in uses pickup codes.
* **Private workspaces.** The person who creates a workspace owns it. Site admins see other workspaces by name, owner and status only; looking inside takes logged emergency access with a reason the owner is told, optionally approved by a second admin.
* **Sign-in and sign-up** at /checkmate/account/ or with `[checkmate_account]`: existing WordPress users sign in as usual, new members sign up (open, with approval, or by invite), and Continue with Google links to the same account.
* **QR codes only** (optional): hide the app and sign-in page from people who just browse to them; people get in with the sign-in and sign-up QR codes (`[checkmate_qr]`), an activity's QR code or an invite. Optional Cloudflare Turnstile spam check on sign-ups.
* **Site roles:** Administrator, CheckMate Manager (oversees every workspace, keeps the People directory of their own workspaces), CheckMate Member (parents and members), and Guest (no account). CheckMate access sits beside the WordPress role and never adds WordPress admin rights.
* **People directory** for Administrators and Managers, limited to the households of their own workspaces, with CSV export.
* **Families tab** on every workspace: workspace admins and coordinators see every family tied to their program, with search, CSV and Message, in the app or wp-admin.
* **Households** with a family code, contact details (email or phone), members (children and adults) and authorized adults.
* **Attendance** records every check-in and check-out for each event.
* **One button for parents.** The app's Home shows the step a family needs now: Check in the children, Check out (tick who is going home), or scan the classroom's door QR poster to say they are in class.
* **Quick check-out for staff.** Check out by family with every child ticked, check out a whole room at the end of a service, or by pickup code or card number. USB and Bluetooth barcode scanners work on every Scan screen with nothing to set up.
* **Safety.** Background check and safety training dates for each role, with reminders before they expire; time limits that flag a child still here too long; staff take a child's or pickup adult's photo from Who's here; parents can say where they will be.
* **Lesson notes.** Teachers write today's lesson and short notes per child (meal, nap, mood); parents see Today's report on the app's Home.
* **Headcounts** for gatherings where nobody checks in, per area and session, with the totals on the Dashboard.
* **Follow-up.** First-time guests and people not seen lately, each with a follow-up status and note, and a Message these families button.
* **Add to calendar** links on every registration.
* **Add-ons.** Features only some sites need come as separate plugins. CheckMate Payments takes payment at registration (Stripe, PayPal, Square, Authorize.net, Braintree, Mollie, Razorpay, or a Pay button for Tithe.ly, Pushpay or any giving page).
* **Planning Center and Breeze sync.** Bring families in every day, and send check-ins back to Breeze.
* **Dashboards and reports.** Check-ins per week, first-time guests, busiest sessions against capacity and CSV downloads, per workspace.

== External services ==

**Updates and the optional license: Cielo Cloud's license server.** CheckMate gets its updates through Cielo Cloud's license server at https://cielocloud.org/ (cielocloud.org). It contacts the server when an administrator uses Get license, Activate, Check now or Deactivate under CheckMate → Settings → Add-ons and license, or Check for updates on the Plugins screen, when the plugin is turned off or deleted (to free the license), and about twice a day with WordPress's update check. It sends this site's domain (and, on a multisite network where CheckMate is turned on for the whole network, the main site's domain), the plugin's slug (checkmate-checkin) and its version, and, once a license is saved, the license email and key. With the update check it also sends whether the plugin is active and licensed, the WordPress and PHP versions, and, unless an administrator chooses "Send only the minimum" in the License box, a system report to help reproduce problems: web server, database, memory limits, language, multisite, theme and parent theme, the version of the license code, and the other active plugins with their versions. Cielo Cloud uses it to answer where the update is and to count the sites that use CheckMate. Answers are accepted only when signed with Cielo Cloud's key. Nothing about your site's people, households, check-ins or messages, and no names, email addresses or user accounts, are sent (apart from the license email you type). CheckMate and its updates work the same without a license. Cielo Cloud terms and privacy: https://cielocloud.org/.

**Downloading updates: GitHub.** The new version's zip is downloaded from the GitHub releases of https://github.com/qrussell/checkmate-checkin, as the license server points, and installed only when its SHA-256 matches GitHub's checksum. GitHub receives a plain request with nothing about your site or license. GitHub terms: https://docs.github.com/site-policy/github-terms/github-terms-of-service, privacy: https://docs.github.com/site-policy/privacy-policies/github-general-privacy-statement.

== Installation ==

1. Upload the plugin ZIP under Plugins → Add New → Upload Plugin, then activate it.
2. Under CheckMate → Settings, set your organization's name and print the front door QR code if you want one.
3. Under CheckMate → Workspaces, add a workspace for each program (for example Kids check-in for Sunday school).
4. Under CheckMate → Activities, add an activity to it and print or download its QR code. Tick "People can register ahead of time" to get its sign-up link.
5. Give parents and members the CheckMate Member role under Users, and give leaders and staff a role in each workspace under Workspaces → People.

Pretty permalinks ("Post name") are recommended, so URLs read /checkmate/<key>/.

== Frequently Asked Questions ==

= Do guests need an account? =

No. Guests open an event's QR code page and type names (and, at a Kids' check-in event, their own name and mobile number).

= How does secure pickup work? =

At a Kids' check-in event, the adult who checks children in gets a 6-character pickup code. It works only for a parent, someone a parent shared a code with by name, or someone a coordinator verified. A parent can start check-out on their phone, and staff complete it by scanning the pickup pass it shows (each activity can let families complete it themselves). Without the code, staff check a photo ID.

= Can people sign up for an event from our website? =

Yes. Put `[checkmate_register event="ID"]` on any page (the event's screen shows the exact shortcode), or share its sign-up link. The sign-up link never opens check-in.

= How do text message confirmations work? =

Add your Twilio or Telnyx details and number under CheckMate → Settings → Messages. People can then choose a text instead of an email. Without them, confirmations go by email.

= Does it take payments? =

With the free CheckMate Payments add-on (listed under CheckMate → Settings → Add-ons and license). CheckMate itself never handles money.

= Can it work with Planning Center or Breeze? =

Yes. A workspace's Import tab can bring families in from Planning Center or Breeze every day, and send check-ins back to Breeze attendance every hour. Each part is a setting. Planning Center does not accept check-ins from other systems.

= Which languages does it support? =

English and Spanish (Spain es_ES, and Mexico and Latin America es_MX). CheckMate uses the site language from Settings → General for wp-admin, the app, check-in and sign-up pages, emails and text messages. To add another language, translate `languages/checkmate-checkin.pot` with a plugin such as Loco Translate or with Poedit.

= What if a link gets shared too widely? =

Open the event (or Settings, for the front door code) and use "Make a new secret URL". The old URL and printed QR codes stop working at once; print the new code.

== Changelog ==

= 0.1.0-beta.25 =
* Preview release of 0.1.0 for testing.
* Feature: CheckMate Settings in eight tabs instead of one long page.
* Feature: name who picks up when you share a pickup code; that person gets their own code.
* Security: pickup codes and numbered cards work only for people on record. Without the code, staff check a photo ID.
* Feature: guests can name the other parent or guardian.
* Upgrading: people on Who else may pick up need a coordinator to verify them once, or a shared code.

= 0.1.0-beta.24 =
* Fix: "update now" no longer stops with "The license server did not answer". When the license server or GitHub can't be reached, CheckMate installs the update it was already offered, still checked against its SHA-256.

= 0.1.0-beta.23 =
* Preview release of 0.1.0 for testing.
* Feature: pick existing accounts as you type when adding people.
* Feature: a new family code is logged and emailed to the other parents.
* Security: CheckMate pages can't be shown inside other websites; SECURITY.md.
* Fix: Check for updates is back on the Plugins screen.

= 0.1.0-beta.22 =
* Preview release of 0.1.0 for testing.
* Change: payments moved to the CheckMate Payments add-on.
* Feature: optional free license, and an Add-ons list in Settings.
* Change: updates come through Cielo Cloud's license server.

= 0.1.0-beta.21 =
* Preview release of 0.1.0 for testing.
* Change: new accounts see Start here and set up their household first.

= 0.1.0-beta.20 =
* Preview release of 0.1.0 for testing.
* Feature: USB or Bluetooth barcode scanners work on Scan screens with nothing to set up.
* Feature: time limits for children, with a Too long tag on Who's here.
* Feature: staff take a child's photo from Who's here.
* Feature: follow up with people not seen lately, and message their families.
* Feature: parents can say where they will be during the activity.

= 0.1.0-beta.19 =
* Preview release of 0.1.0 for testing.
* Feature: check out a whole room at once at the end of a service.
* Feature: headcounts for rooms where nobody checks in, shown on the Dashboard.
* Feature: follow up with first-time guests: who came back, follow-up status and notes.
* Feature: background check and safety training dates with expiry reminders.
* Feature: lesson notes and a Today's report for parents.
* Feature: sync families with Planning Center or Breeze, and send attendance to Breeze.
* Feature: payment page link with a staff Paid tick, or pay online with Stripe or PayPal.
* Feature: Add to calendar after registering.

= 0.1.0-beta.18 =
* Preview release of 0.1.0 for testing.
* Feature: parents tick children to check out, and Home shows a Check in or Check out button on the day.
* Feature: parents confirm their children are in class by scanning the room's door QR poster (optional door scan).
* Feature: staff check out by family, ticking names and choosing who picks up.
* Feature: Today and Who's here show only today's activities; the rest are under Coming up.
* Feature: delete a conversation with a family, and delete old messages automatically per workspace.
* Change: simpler check-in screens, clearer status words, fewer taps on Who's here, cleaner header.
* Fix: Archive sits at the top of a conversation.

= 0.1.0-beta.17 =
* Preview release of 0.1.0 for testing.
* Feature: class rosters per room, with a suggested class at check-in and grades that move up each school year.
* Feature: Families tab on each workspace (app and wp-admin) with search, CSV and Message.
* Feature: tick boxes to use the sample screening questions and permission slip.
* Feature: staff can open a weekly activity for today; the check-in page says why it is closed.
* Feature: guests give each child's date of birth instead of an age.
* Fix: QR posters print on one page, with a printing tip.

= 0.1.0-beta.16 =
* Preview release of 0.1.0 for testing.
* Fix: app notifications work on GoDaddy Managed WordPress and similar hosts (service worker no longer at a .js address).

= 0.1.0-beta.15 =
* Preview release of 0.1.0 for testing.
* Feature: Who's here as name rows, and pick who is picking up from a list.
* Feature: delete an activity or a whole workspace with its history; optionally remove CheckMate-only accounts on uninstall.
* Fix: Continue with Google signs you in on hosts that cache pages, such as GoDaddy Managed WordPress.
* Fix: sign-in no longer loops on sites that answer at both www and the bare name.
* Fix: End practice is easy to find; deleting the plugin removes everything; closed activities can be deleted.

= 0.1.0-beta.14 =
* Preview release of 0.1.0 for testing.
* Feature: My family and Serving modes, a Menu tab with Sign out, and the family pass with each child's status on Home.
* Feature: big Scan, Who's here and Check out buttons for staff, one Scan for passes, pickup codes and door codes, and a shorter Who's here with Find a name.
* Feature: hand a staff phone to a parent at the classroom door.
* Feature: door scan Off, Optional or Required per activity; kiosks at a classroom door; check in on your own phone from the kiosk with a one-time door code.
* Feature: guests see where their pickup code was emailed, can fix the address, and download the code with its QR code; pickup emails show the QR code.
* Feature: clearer Messages (cards, As a parent / As staff, You're writing as), urgent messages and delivery badges, and sending no longer waits.
* Fix: app notifications on iPhone and iPad, and email when a parent's phones refuse notifications.
* Fix: sign-in on hosts whose page cache can't skip CheckMate, such as GoDaddy Managed WordPress.

= 0.1.0-beta.13 =
* Preview release of 0.1.0 for testing.
* Feature: messages between families and staff in the app, group messages and team chat.
* Feature: move CheckMate to a new website (export and import), and optional new family codes every week or after each session.
* Feature: "household code" is now "family code" everywhere.
* Feature: label preview and one-tap printing (browser, kiosk or QZ Tray).
* Feature: WordPress privacy export and erase, policy text and a setting to keep old records.
* Feature: themed workspace sign-in and sign-up posters, poster layouts and colors, and workspace branding.
* Feature: the branding logo is the home screen app icon.
* Feature: text a parent from your own phone when texts are not set up.
* Feature: a loading bar and busy buttons show when CheckMate is working.
* Fix: signing in works on sites whose cache stores CheckMate's pages, and Site Health warns about it.
* Fix: a few wrong codes on shared Wi-Fi no longer pause code check-in for everyone.

= 0.1.0-beta.12 =
* Preview release of 0.1.0 for testing.
* Security: an unconfirmed account made with someone else's email can no longer be taken over when the real owner signs in by code or Google.
* Security: room-limited roles now apply to pass scans, door check and offline devices.
* Feature: a volunteer with one room is at that room's door without choosing it.

= 0.1.0-beta.11 =
* Preview release of 0.1.0 for testing.
* Feature: staff verify children at the classroom door, and parents hear that they arrived.
* Feature: import families from a CSV file (KidCheck, Planning Center or any spreadsheet).
* Feature: staff-to-child ratios per room, and roles limited to some rooms.
* Feature: message a parent from Who's here.
* Feature: signed permission slips at check-in.
* Fix: the notification and urgent-message screens look as designed again.

= 0.1.0-beta.10 =
* Preview release of 0.1.0 for testing.
* Change: the plugin's author is now Cielo Cloud Plugins (https://cielocloud.org/).

= 0.1.0-beta.9 =
* Preview release of 0.1.0 for testing.
* Fix: no PHP warning when a guest checks a child in on an activity with rooms.
* Change: the plugin's author is now CieloCloud Plugins (https://cielocloud.org); the plugin site is https://checkmate.cielocloud.org.

= 0.1.0-beta.8 =
* Preview release of 0.1.0 for testing.
* Tested up to WordPress 7.2.
* Change: the plugin's author is now cielocloud plugins (https://checkmate.cielocloud.org).

= 0.1.0-beta.7 =
* Preview release of 0.1.0 for testing. Still not tried on real devices: camera scanning of the family pass and pickup code, printed QR posters, app notifications, offline check-in, label printing.
* Feature: check in and out by scanning the family's pass, with an attendant household screen (photos, alerts, parents, pickups).
* Feature: per-activity choice of who checks people in: families, an attendant, or both.
* Feature: QR scanning on iPhone, iPad and Firefox with a built-in reader.
* Feature: printable themed QR posters for each activity (PDF, PNG, SVG).

= 0.1.0-beta.6 =
* Preview release of 0.1.0 for testing. Still not tried on real devices: app notifications on Android and iPhone, offline check-in, camera QR scanning, label printing, screening on the offline screen.
* Feature: notifications on your phone first, with email (or text) as the fallback.
* Feature: Telnyx as a second text message provider next to Twilio.
* Feature: urgent message to the families of everyone checked in, by notification, email and text.
* Feature: practice mode with sample families for training staff.
* Feature: a setup wizard and five ready-made church programs.
* Change: dates of birth picked from month, day and year lists.
* Change: Continue with Google always shows on the WordPress login page.
* Change: the plugin's author is now cielocloud.org.
* Fix: approving a self-serve draft switches on the kids features it asked for.

= 0.1.0-beta.5 =
* Preview release of 0.1.0 for testing. Still not tried on real devices: offline check-in, camera QR scanning, label printing, screening on the offline screen.
* Feature: today's pickup code in a card at the top of the app while children are checked in.
* Change: a big Open the app to check in button on the account page.
* Change: one Save button for Rooms, volunteer Positions and household People.
* Fix: a stylesheet error that switched off the branded top bar and the Light/Dark icons.

= 0.1.0-beta.4 =
* Preview release of 0.1.0 for testing. Still not tried on real devices: offline check-in, camera QR scanning, label printing, screening on the offline screen.
* Feature: a link and QR code for each workspace.
* Feature: Card numbers module for numbered check-in cards.
* Feature: Users screen in the app for administrators and CheckMate Managers.
* Feature: your logo and colors (Settings → Branding) on screens and in HTML emails.
* Feature: Light, Dark or System appearance.
* Change: shorter first check-in (I'm new / Sign in), sign-in by emailed 6-digit code, pickup codes emailed.
* Change: simpler phone design and an easy-to-find Check out for staff.
* Change: Google sign-in links Gmail and Workspace addresses without a password; Google on wp-login goes to the dashboard.
* Fix: `[checkmate_qr]` QR codes are drawn on the server, so they show with caching plugins.

= 0.1.0-beta.3 =
* Preview release of 0.1.0 for testing. Still not tried on real devices: offline check-in, camera QR scanning, label printing, screening on the offline screen.
* Feature: an Install the app card on the app and on QR code pages.
* Feature: QR codes only mode, `[checkmate_qr]` sign-in and sign-up QR codes, and optional Cloudflare Turnstile spam checks.
* Feature: manage workspaces, activities and approvals from the app, without wp-admin.
* Change: responsive layout for phones, tablets and computers.
* Change: easier Google sign-in setup (copyable redirect URI and a link to the Google Cloud Console).
* Change: creating an account no longer reveals whether an email already has one.

= 0.1.0-beta.2 =
* Preview release of 0.1.0 for testing. Still not tried on real devices: offline check-in, camera QR scanning, label printing, screening on the offline screen.
* Feature: Spanish (es_ES and es_MX), and every screen translatable.
* Feature: share a household with another parent (Household → Parents), with invites by email.
* Fix: a pickup person added before they had an account is linked once they create one with that email.

= 0.1.0-beta.1 =
* Preview release of 0.1.0 for testing. Not yet tried on real devices: offline check-in, scanning QR codes with the camera, label printing, and screening on the offline screen.
* Feature: events with their own secret check-in URL and QR code (download PNG/SVG, print sign, regenerate).
* Feature: a front door QR code that lists open events.
* Feature: event registration from phones, with sign-up link or shortcode, registration windows, capacity, waitlist and optional questions.
* Feature: confirmations by email or text message (Twilio), with a confirmation code and a link to see or cancel.
* Feature: check-in and check-out from phones by account, family code, confirmation code or as a guest.
* Feature: secure pickup for children with pickup codes and authorized adults.
* Feature: Who's here list for coordinators, and My household for members (`[checkmate_household]`).
* Feature: General and Kids' check-in presets; kids' events use pickup codes for secure check-out.
* Feature: workspaces per program, from types or saved templates, with modules and an audience.
* Feature: editable workspace roles (permission grid), people per workspace, and a change log.
* Feature: optional organizations with their own admins, and optional self-serve draft workspaces that go live when approved.
* Feature: CheckMate Manager and CheckMate Member site roles, set beside the WordPress role, and a People directory limited to one's own workspaces, with CSV export.
* Feature: private workspaces with owners; admins oversee them by name and status, with logged view-only emergency access (optional second-admin approval), and can suspend them.
* Feature: the CheckMate app (`[checkmate_app]`), installable on phones, with screens by role, and check-in stations (staff or self check-in kiosk) left with a PIN and revocable from wp-admin.
* Feature: weekly activities, rooms with age and grade rules and capacity, alerts on stations and labels with private notes that never print, a not-allowed-to-pick-up list, and name labels.
* Feature: My pass (household QR code) and Sign up in the app; Scan a pass on stations.
* Feature: volunteer shifts with scheduling, accept or decline, swaps, blockout dates and reminders.
* Feature: optional offline check-in for stations, encrypted on the device and sent when the connection is back.
* Feature: a Dashboard for each workspace (attendance by week, first-time guests, busiest sessions against capacity), attendance and registration CSV downloads, and CheckMate → Reports with totals per workspace.
* Feature: registration reminders by email or text, optional photos of children and pickup adults shown at check-out, and screening questions at check-in that keep only the result.
* Feature: member sign-in and sign-up page, invites, Continue with Google with account linking, and sign-in lockouts.
* Feature: database tables for organizations, households, members, authorized adults, events and attendance.
