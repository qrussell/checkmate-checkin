# CheckMate help guide

This guide shows how to use CheckMate day to day, screen by screen. Pick the part that fits what you do:

| You are... | Read | It covers |
|---|---|---|
| Deciding how to set CheckMate up for your program | [Set up CheckMate for your program](scenarios.md) | Step-by-step setups for Sunday kids check-in, guest families, VBS and event registration, one-off events, volunteer teams, youth group, small groups, daycare and school rosters, several organizations, self-serve workspaces, stations and kiosks, card numbers, offline check-in, QR codes only, Google sign-in, notifications and texts (Twilio or Telnyx), urgent messages, messages with families and the team, name labels, branding, moving to a new website, practice mode, reports and Spanish |
| The person who sets CheckMate up (site admin, CheckMate Manager, workspace admin) | [Setting up and running CheckMate](admins.md) | The setup wizard, settings, branding, moving to a new site, privacy tools, workspaces, people and roles, rooms and ratios, activities, QR codes and posters, registration, volunteer schedules, the People directory and CSV import, the Users screen, dashboards and reports, oversight, background checks, Planning Center and Breeze sync, follow-up |
| A coordinator, staff member or check-in volunteer | [Running check-in](staff.md) | The app for staff, Who's here, messaging a parent, Messages (family conversations, group messages, team chat), verifying children at the door, checking children out, alerts and pickup warnings, practice, urgent messages, your own volunteer shifts, time limits and taking photos, checking out a whole room, headcounts, lesson notes for families |
| Taking payment for registrations | [Taking payments with CheckMate Payments](payments.md) | The CheckMate Payments add-on and the CheckMate settings it depends on: installing it, the currency, Tithe.ly and Pushpay giving buttons, Stripe, PayPal, Square, Authorize.net, Braintree, Mollie and Razorpay keys, a price per person, what people see, the Paid tick, testing with sandbox keys, refunds and troubleshooting |
| Setting up a tablet at the door | [Check-in stations and kiosks](stations.md) | Staff stations and self check-in kiosks, locking the tablet in the app with Guided Access (iPad) or app pinning (Android), printing name labels, leaving station mode |
| A parent, member or visitor | [For families and members](families.md) | Signing in, adding the app to your phone, notifications, your household and co-parents, My pass and your family code, checking in and picking up, messages with staff, registering for events, your volunteer schedule, privacy, Today's report, paying and adding events to your calendar |

New to CheckMate? Install it first with [Installing CheckMate](../INSTALL.md), then pick your program in [Set up CheckMate for your program](scenarios.md).

## Coming in the next preview

CheckMate is in public beta, and this guide follows the newest code. These parts arrive with the next preview and are not in 0.1.0-beta.25 yet: staff completing check-out with a pickup pass, 6-character pickup codes (beta.25 gives 4), children who live in two households, coordinators confirming names on **Not allowed to pick up**, two-step sign-in, the text message limits and STOP replies, and sign-up questions for each person. The [roadmap](../ROADMAP.md#coming-in-the-next-preview) lists them.

## The words CheckMate uses

| Word | What it means |
|---|---|
| **Workspace** | One program, such as Kids Church, a Christmas dinner or the greeter team. It has its own people, roles, activities and settings. |
| **Activity** | Something people check in to or sign up for: a weekly Sunday school, a one-off dinner, a volunteer shift. Each has its own QR code. |
| **Household** | A family: its people (children and adults), contact details, who may pick the children up and who may not. |
| **Family code** | A 6-character code (like `CGWXJS`) that checks a household in without signing in. |
| **Pickup code** | A 6-character code (like `NFKR7M`) given at a kids' check-in. It is needed to check the children out. |
| **Station** | A shared tablet at the door that runs check-in without anyone's account staying signed in. |
| **The app** | CheckMate's phone page at `/checkmate/app/`. It adds to the home screen and shows each person only what their role allows. |

## About the screenshots

The screenshots come from a test site for a church called "Grace Fellowship", with made-up families, taken on a Sunday morning during Sunday school. Your site shows your own organization's name, colors and activities. CheckMate's screens follow your site's language settings, so the words may differ slightly if your site is not in English.
