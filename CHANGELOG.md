# Changelog

All notable changes to CheckMate. Each version's section is published word for word as the release notes on GitLab and GitHub.

## 0.1.0 (2026-12-06)

The first CheckMate release: events with their own secret check-in QR codes, sign-up ahead of time from any phone, roles, and the records the check-in screens will use.

### New
* **Events with their own QR codes.** CheckMate → Events adds an event with its time, place, capacity and status, and shows its private check-in address and QR code. Download it as PNG or SVG, print it as a sign, or make a new URL for that event to retire its old codes.
* **Front door QR code.** CheckMate → Settings has one site-wide code that lists every open event, for a sign that never needs reprinting.
* **Event registration.** Turn on sign-up for an event and share its sign-up link, or put the form on any page with the `[checkmate_register event="ID"]` shortcode. People register from their phones: signed-in members pick from their household, guests type names. Set when registration opens and closes, cap places with the event's capacity, and keep a waitlist that moves people up automatically when someone cancels.
* **Questions on the sign-up form.** Ask for a T-shirt size, allergies, photo permission or anything else: text, long text, email, phone, number, choice list or checkbox, each optional or required. Answers show in the event's registration list.
* **Confirmations by email or text.** Each registration gets a confirmation code and a private link to see or cancel it, sent by email, or by text message when Twilio is set up under CheckMate → Settings. People hear when they move off the waitlist or are cancelled.
* **Event presets.** General events let anyone check in. Kids' check-in gives the adult a pickup code and requires it, or a signed-in household adult, at check-out.
* **Roles.** CheckMate Coordinator (run events, manage households, see attendance) and CheckMate Member (parents and members: their own household, check in and out). Guests need no account.
* **Household records.** Organizations, households with a household code and email or phone contact, their members (children and adults), authorized adults, and attendance for every check-in and check-out.
