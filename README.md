# CheckMate

**Paperless check-in, check-out and registration from phones, on your own WordPress site.**

CheckMate is a free WordPress plugin for churches, schools, daycares, clubs and any organization that runs programs. Families scan a QR code at the door and check their children in from their own phone. Staff see who is here, room by room, with allergies and pickup rules. Children go home only with the pickup code. No clipboards, no paper unless you want labels, no app store, and no monthly fee: everything stays on your website.

[Website](https://checkmate.cielocloud.org) · [Try it in your browser](https://playground.wordpress.net/?blueprint-url=https://checkmate.cielocloud.org/playground/blueprint.json) · [Help guide](docs/guide/README.md) · [Setups by program](docs/guide/scenarios.md) · [Download the latest release](https://github.com/qrussell/checkmate-checkin/releases) · [Install](docs/INSTALL.md) · [Report an issue](https://github.com/qrussell/checkmate-checkin/issues)

![CheckMate on phones: a check-in page, a family checked in with its pickup code, the Coordinator screen and My household](docs/assets/readme-phones.png)

> CheckMate is in public beta (0.1.0-beta). This page follows the newest code: staff-completed check-out, 6-character pickup codes and a few more items [arrive with the next preview](docs/ROADMAP.md#coming-in-the-next-preview). Some parts (offline check-in, label printing, camera scanning) still need more testing on real phones, tablets and printers. Please [tell us what you find](https://github.com/qrussell/checkmate-checkin/issues).

## Why CheckMate

- **Mobile first, paperless.** Every activity has its own QR code. Scanning it opens the check-in page on the family's own phone. Add the app to the home screen and it opens like any other app, with notifications.
- **Runs on your own WordPress site.** Your families' details live in your own database, not in someone else's cloud. No per-child or per-check-in pricing, and no account to create with anyone.
- **Safe pickup for children.** Each kids' check-in hands out a 6-character pickup code. Check-out needs that code with a verified name, a parent who is signed in, or staff who checked the person's ID, and at kids' activities staff complete every check-out by scanning the parent's pickup pass. Families list who may pick up and who must never.
- **One tool for every program.** Sunday school, VBS, youth group, volunteer teams, small groups, dinners, daycare rosters: each gets its own workspace, roles and settings.
- **Easy to learn.** A six-step setup wizard, ready-made programs, buttons colored by what they do (green checks in, yellow checks out, red removes), short "How this works" hints, and a practice mode with sample families for training your team.
- **Private by design.** Check-in pages live at secret addresses. Workspaces are private to their members, even from site admins. An optional "QR codes only" mode keeps the app off your public website.

## Features

| | |
|---|---|
| **Check-in and check-out** | Families tap their names, type a family code, or check in as guests. Parents get one button on Home: check the children in, check them out, or scan the classroom's door QR. Staff check out by family with every child ticked, by pickup code or card number, or a whole room at the end of a service, and USB or Bluetooth barcode scanners work with nothing to set up. A site-wide front door QR code lists everything open now. |
| **Kids' ministry** | Rooms by age or grade with capacity, a suggested class for each child at check-in (never forced) and class rosters that show who's coming, who hasn't been seen lately and who has aged out, allergies and medical alerts in red, private notes for staff, authorized and not-allowed pickup lists, optional photos and screening questions, staff verify each child at the classroom door, staff-to-child ratios, time limits that flag a child here too long, photos staff can take at the door, where the parent will be, lesson notes and a Today's report for parents, signed permission slips, and optional name labels with a preview and one-tap printing (DYMO, Brother QL, Zebra, Rollo). |
| **Email-first accounts** | No passwords needed: people sign up and sign in with a 6-digit code by email, or with Google. Open sign-up, approval first, or invite only. Co-parents share one household. |
| **Registration and payments** | Sign-up links and website forms with questions, capacity, a waitlist that moves people up, confirmation codes, reminders and Add to calendar. Paid events take payment with the [CheckMate Payments](https://github.com/qrussell/checkmate-payments) add-on. |
| **Add-ons** | Features only some sites need come as separate plugins, so CheckMate stays small: [CheckMate Payments](https://github.com/qrussell/checkmate-payments) takes payment at registration with Stripe, PayPal, Square, Authorize.net, Braintree, Mollie or Razorpay, or a Pay button for Tithe.ly, Pushpay or any giving page. Build your own with the [add-on API](docs/ADDON-API.md). |
| **Volunteer schedules** | Positions per activity, scheduling with warnings for days people cannot serve, accept, decline, swaps and reminders in the app, and background check and safety training dates per role with reminders before they expire. |
| **Stations and kiosks** | Turn any tablet into a staff station or a self check-in kiosk, locked with a PIN, with step-by-step Guided Access and app pinning instructions. Optional offline check-in. |
| **Messages with families** | One lasting conversation per family in each program, shared by its staff: message a parent from Who's here, families reply in the app (even from a text or email link, signed out), group messages to everyone checked in, registered, volunteering or in the program with private replies and read counts, and a team chat for staff and volunteers. |
| **Notifications and texts** | App notifications first (no push service account needed), email as a fallback, optional texts through Twilio or Telnyx, or from a staff member's own phone. Urgent messages reach every checked-in family in a few taps. |
| **Workspaces and roles** | One workspace per program, with Workspace admin, Coordinator, Staff, Volunteer, Member or your own roles. Optional organizations with their own admins, and self-serve workspaces that members start and admins approve. |
| **Run it from your phone** | Workspace owners manage people, roles, rooms, activities, registrations, schedules, dashboards and accounts in the app, and organizers see every family in their program on its Families tab. Nobody needs wp-admin for day-to-day work. |
| **Dashboards and follow-up** | Check-ins, first-time guests and who came back, people not seen lately with a follow-up status and Message these families, headcounts for gatherings without names, busiest sessions against capacity, attendance per week, and CSV downloads, with every download logged. |
| **QR posters** | Printable posters for every activity, the front door and each workspace's sign-in and sign-up codes, in three layouts with your logo and colors, as PDF, PNG or SVG. |
| **Your look, your language** | Your logo and colors (or your website's), per-workspace branding with approval, your logo as the home screen app icon, light and dark mode, and English or Spanish (Spain and Latin America). |
| **Privacy and moving** | WordPress's Export and Erase Personal Data cover CheckMate, suggested privacy policy text, an optional Keep old records clean-up, fair wrong-code limits on shared Wi-Fi, CSV import from other systems, daily sync with Planning Center or Breeze, and one file to move CheckMate to a new site. |

## A look around

### For families

<p>
<img src="docs/guide/images/member-account-signin.png" alt="I'm new and Sign in: name and email, then Email me a code" width="200">
<img src="docs/guide/images/member-checkin-select.png" alt="A signed-in parent ticks Leo and Sofia, sees the suggested class for each, then Check in" width="200">
<img src="docs/guide/images/member-app-home.png" alt="The app's home screen with today's pickup code, each child's room and a Check out button" width="200">
<img src="docs/guide/images/member-household-pickup.png" alt="Who else may pick up the children, and Not allowed to pick up" width="200">
</p>

Sign up with just a name and an email code, check in and out with one button on Home, read Today's report from the teachers, share today's pickup code with whoever is collecting the children, and keep the household up to date: birthdays, grades, allergies and who may pick up. Guests can check in without an account.

### For staff and coordinators

<p>
<img src="docs/guide/images/staff-coordinator.png" alt="The Coordinator screen: counts for each activity, Check out, Who's here and Urgent message to families" width="200">
<img src="docs/guide/images/staff-practice-guide.png" alt="The practice guide with sample families" width="200">
<img src="docs/guide/images/member-schedule.png" alt="My schedule: shifts to accept or decline, and days I cannot serve" width="200">
<img src="docs/guide/images/staff-messages-inbox.png" alt="Messages: conversations with families, group messages and the team chat" width="200">
</p>

<p>
<img src="docs/guide/images/staff-checkout-family.png" alt="Check out by family: the Garcia children ticked, Picked up by and the pickup code" width="200">
<img src="docs/guide/images/staff-room-checkout.png" alt="Check out a whole room at the end of a service" width="200">
<img src="docs/guide/images/staff-whos-here-time-limit.png" alt="Who's here: over the time limit, where the parent will be, and Take photo" width="200">
<img src="docs/guide/images/staff-lesson-notes.png" alt="Lesson and notes for a room, with notes about one child" width="200">
</p>

![Who's here on a tablet: a child's allergy alert, a not-allowed pickup warning and a custody note](docs/guide/images/staff-whos-here-alerts.png)

### At the welcome desk

![A staff station on a tablet: Check out, Who's here, the code box, Scan a pass and the guest form](docs/guide/images/station-checkin.png)

### For admins

![The setup wizard on a phone](docs/guide/images/setup-wizard-phone.png)

![A workspace dashboard with check-ins per week](docs/guide/images/admin-ws-dashboard.png)

![Branding: the same screens with the website's logo and colors, and with a chosen logo and color](docs/guide/images/branding-examples.png)

More screens, step by step, in the [help guide](docs/guide/README.md).

## Supported setups

[Set up CheckMate for your program](docs/guide/scenarios.md) walks through each of these with the exact settings to choose:

- Sunday kids check-in with rooms and secure pickup, and first-time guest families
- Event registration: VBS, camp, retreats, dinners and classes, free or paid
- Volunteer teams and schedules
- Youth group, small groups, classes and members-only attendance
- Daycare, preschool, school class or club rosters
- Several organizations with their own admins, and member-run self-serve workspaces
- Check-in stations, self check-in kiosks, numbered cards, offline check-in, screening questions and photos
- QR codes only, Google sign-in, app notifications, texts through Twilio or Telnyx, urgent messages, messages with families and the team
- Branding, QR posters, name labels, practice mode, dashboards and reports, follow-up, background checks, Planning Center and Breeze sync, Spanish, moving to a new site

## Install

You need WordPress 6.4 or later, PHP 7.4 or later (8.x recommended), HTTPS, and email that your site can send.

1. Download `checkmate-checkin.zip` from the [latest release](https://github.com/qrussell/checkmate-checkin/releases).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, choose the zip and click **Activate**.
3. The setup wizard opens. Six short steps later, you have a QR code families can scan.

Updates arrive in **Dashboard → Updates** like any other plugin. The full steps, with troubleshooting, are in [Installing CheckMate](docs/INSTALL.md).

## Documentation

| | |
|---|---|
| [Help guide](docs/guide/README.md) | Screen by screen, with screenshots: [setups by program](docs/guide/scenarios.md), [setting up and running CheckMate](docs/guide/admins.md), [running check-in](docs/guide/staff.md), [stations and kiosks](docs/guide/stations.md), [for families and members](docs/guide/families.md). Also on the [website](https://checkmate.cielocloud.org/guide/). |
| [Installing CheckMate](docs/INSTALL.md) | Requirements, installation and first setup |
| [Member access](docs/MEMBER-ACCESS.md) | Accounts, sign-in and the member's own page |
| [Who sees what](docs/AUDIENCES.md) | What site admins, organization admins, staff, members and guests can see and do |
| [Design overview](docs/DESIGN.md) | How CheckMate is organized, for people who want the details |
| [Roadmap](docs/ROADMAP.md) | What is built and what comes next |
| [Changelog](CHANGELOG.md) | What changed in each release |
| [Code map](docs/CODE-MAP.md) and [Contributing](docs/CONTRIBUTING.md) | Where things live in the code, how to report issues and propose changes |

## License

GPLv2 or later. Made by [Cielo Cloud Plugins](https://cielocloud.org/).
