# Changelog

All notable changes to CheckMate. Each version's section is published word for word as the release notes on GitLab and GitHub.

## 0.1.0 (2026-12-06)

The first CheckMate release: events with their own secret check-in QR codes, sign-up ahead of time from any phone, check-in and check-out from phones, and secure pickup for children.

### New
* **Events with their own QR codes.** CheckMate → Events adds an event with its time, place, capacity and status, and shows its private check-in address and QR code. Download it as PNG or SVG, print it as a sign, or make a new URL for that event to retire its old codes.
* **Front door QR code.** CheckMate → Settings has one site-wide code that lists every open event, for a sign that never needs reprinting.
* **Event registration.** Turn on sign-up for an event and share its sign-up link, or put the form on any page with the `[checkmate_register event="ID"]` shortcode. People register from their phones: signed-in members pick from their household, guests type names. Set when registration opens and closes, cap places with the event's capacity, and keep a waitlist that moves people up automatically when someone cancels.
* **Questions on the sign-up form.** Ask for a T-shirt size, allergies, photo permission or anything else: text, long text, email, phone, number, choice list or checkbox, each optional or required. Answers show in the event's registration list.
* **Confirmations by email or text.** Each registration gets a confirmation code and a private link to see or cancel it, sent by email, or by text message when Twilio is set up under CheckMate → Settings. People hear when they move off the waitlist or are cancelled.
* **Check in and out from a phone.** Scanning an event's QR code opens its check-in page. Signed-in members tap the people in their household. Anyone can type a household code, or the confirmation code from their registration. Guests type names. The page marks who is already here and checks people out the same way.
* **Secure pickup for children.** At a Kids' check-in event, children checked in together get one pickup code, shown on screen and texted when text messages are set up. A child can only be checked out with that code, by the household's parent or an authorized adult signed in to their own account, or by a coordinator. A household or confirmation code alone never checks a child out, and repeated wrong codes are blocked for a few minutes.
* **Who's here.** Coordinators open a list of everyone checked in from the check-in page or the event's screen, with who dropped each child off, a phone number, allergy and medical notes, and who may pick up. They check children out with the pickup code, or after checking who is collecting them another way, which is recorded.
* **My household.** Members keep their own household from the check-in page or any page with the `[checkmate_household]` shortcode: the people in it with notes for staff, who else may pick up the children, contact details, and the household code (which they can replace at any time).
* **Event presets.** General events let anyone check in and out with no codes. Kids' check-in hands out pickup codes as above.
* **Roles.** CheckMate Coordinator (run events, manage households, see attendance) and CheckMate Member (parents and members: their own household, check in and out). Guests need no account.
* **Household records.** Organizations, households with a household code and email or phone contact, their members (children and adults), authorized adults, and attendance for every check-in and check-out, recording how and by whom.
