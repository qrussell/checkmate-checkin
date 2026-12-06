=== CheckMate ===
Contributors: qrussell
Tags: check-in, events, attendance, qr code, kids check-in
Requires at least: 6.4
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Event check-in and check-out from phones, for churches, schools, daycares and any organization that hosts events. Each event has its own secret QR code.

== Description ==

CheckMate gives every event a check-in page that people reach by scanning a QR code at the door. Each page lives at a secret address, so it can't be found by browsing or guessing.

* **Events with their own QR codes.** Add an event with its time, place and capacity, then download its QR code (PNG or SVG) or print it as a sign. Make a new URL for one event at any time without touching the others.
* **A front door code.** One site-wide QR code lists every open event, so a permanent sign never needs reprinting.
* **Presets.** A general event lets anyone check in. Kids' check-in hands the adult a pickup code and requires it, or a signed-in household adult, at check-out.
* **Roles:** Administrator, CheckMate Coordinator, CheckMate Member (parents and members), and Guest (no account).
* **Households** with a household code, contact details (email or phone), members (children and adults) and authorized adults.
* **Attendance** records every check-in and check-out for each event.

This is an early release: the check-in forms, registration and the attendance screens follow in the next versions.

== Installation ==

1. Upload the plugin ZIP under Plugins → Add New → Upload Plugin, then activate it.
2. Under CheckMate → Settings, set your organization's name and print the front door QR code if you want one.
3. Under CheckMate → Events, add an event and print or download its QR code.
4. Give parents and members the CheckMate Member role, and leaders the CheckMate Coordinator role, under Users.

Pretty permalinks ("Post name") are recommended, so URLs read /checkmate/<key>/.

== Frequently Asked Questions ==

= Do guests need an account? =

No. Guests open an event's QR code page and type names and a phone number.

= What if a link gets shared too widely? =

Open the event (or Settings, for the front door code) and use "Make a new secret URL". The old URL and printed QR codes stop working at once; print the new code.

== Changelog ==

= 0.1.0 =
* Feature: events with their own secret check-in URL and QR code (download PNG/SVG, print sign, regenerate).
* Feature: a front door QR code that lists open events.
* Feature: General and Kids' check-in presets; kids' events use pickup codes for secure check-out.
* Feature: CheckMate Coordinator and CheckMate Member roles.
* Feature: database tables for organizations, households, members, authorized adults, events and attendance.
