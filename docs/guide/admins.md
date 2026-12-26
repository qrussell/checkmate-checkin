# Setting up and running CheckMate

For site administrators, CheckMate Managers and workspace admins. Everything here is in wp-admin, under the **CheckMate** menu. If CheckMate is not installed yet, start with [Installing CheckMate](../INSTALL.md).

**On this page:** [The setup wizard](#start-here-the-setup-wizard) · [Settings](#1-settings) · [Workspaces](#2-workspaces) · [People and roles](#3-people-and-roles) · [Rooms](#4-rooms-kids-check-in) · [Activities and QR codes](#5-activities-and-qr-codes) · [Registration](#6-registration) · [Volunteer schedules](#7-volunteer-schedules) · [The People directory](#8-the-people-directory) · [Dashboard and reports](#9-dashboard-and-reports) · [The log](#10-the-log) · [Oversight](#11-oversight-site-admins) · [Who can open wp-admin](#12-who-can-open-wp-admin)

## Start here: the setup wizard

Right after you activate CheckMate on a new site, WordPress opens **CheckMate → Setup**: six short steps from nothing to a QR code families can scan. Each step saves as you go, so you can stop and come back. You can also run it from the app: on a new site, the app's **Home** shows **Set up CheckMate** with a **Start setup** button.

![The setup wizard on a phone: who can join, the first program, and inviting the team](images/setup-wizard-phone.png)

1. **Organization**: your church's name and kind. If the website's time zone is still UTC, it says so, with a link to fix it (weekly activities open at the site's local time).
2. **Look**: CheckMate blue, **your website's logo and colors** (picked up from the theme), or a logo and colors you choose. Check in stays green and check out yellow whatever you choose.
3. **Who can join**: Open, Needs approval or Invite only (see [Settings](#1-settings)), and **Only through your QR codes and links**, which is ticked the first time and keeps the app hidden from people who just browse your website.
4. **First program**: pick a ready-made program (see [Add a workspace](#add-a-workspace)) and it is created with its rooms, activity, day and times, ready to use. Or skip and set one up yourself.
5. **Team**: type the email addresses of the people who will run it and choose their role. Each gets an invite link to join; nobody needs the WordPress dashboard.
6. **Share**: the program's QR codes, each with **Copy link**, **Show full screen** (for a tablet or TV at the welcome desk; tap to close) and **Print**. No printer is needed: put the code on a screen or in the slides, or the link in your church email. **Finish** takes you to the new workspace.

![The Share step: check-in and app QR codes with Copy link, Show full screen and Print](images/admin-setup-share.png)

Afterwards, **Getting ready** on the app's Home and at the top of **CheckMate → Workspaces** lists what is left: name and look, first program, invite the team, share the QR code, and try a check-in with your own family. Each open item links to where it is done. **Hide this list** removes it for good.

## 1. Settings

Go to **CheckMate → Settings**. Only WordPress Administrators and CheckMate Managers see it.

![CheckMate Settings, with its tabs across the top and the General tab open](images/admin-settings.png)

The settings are in eight tabs. Click one to open it; on a phone, swipe the row of tabs sideways to see the rest. **Save Changes** saves what you changed on every tab, so you can go through several tabs and save once. Payment settings and the license have their own buttons.

| Tab | What is there |
|---|---|
| **General** | Organization name and kind, several organizations, self-serve workspaces, the app's address |
| **QR codes** | The front door QR code, and the sign-in and sign-up QR codes |
| **Accounts** | Who can create an account, QR codes only, spam check, Continue with Google, what each site role can do |
| **Check-in** | Offline check-in, new family codes, photos, new school year |
| **Messages** | App notifications and text messages |
| **Branding** | Your logo and colors, and whether workspaces can have their own |
| **Privacy and data** | Emergency access, how long to keep records, visitor addresses, what deleting the plugin removes |
| **Add-ons and license** | Add-ons and their settings (such as Payments), license and updates |

### General

![The General tab: organization name, kind, organizations, self-serve workspaces and the app's address](images/admin-settings-options.png)

- **Main organization name** and **Kind of organization** appear on check-in pages and printed signs.
- **Organizations**: leave off unless separate groups need separate admins.
- **Self-serve workspaces**: lets any signed-in member start their own workspace (a potluck sheet, for example) as a draft that an admin approves, with **New workspace** on the app's Home. Off by default.
- **App** shows the address of the CheckMate app. Share it with your members.

### QR codes

The **front door QR code**. It opens a page listing every open activity, so one printed sign at the entrance works for all of them. Use **Download PNG**, **Download SVG** or **Print poster**, which makes a themed "Check in here" poster in your colors and logo (see [Print a QR poster](#print-a-qr-poster)). The address contains a secret key: keep it off public web pages, and use **Make a new secret URL** if it was shared too widely (old printed codes then stop working).

Below it are the [sign-in and sign-up QR codes](#sign-in-and-sign-up-qr-codes-and-qr-codes-only).

### Accounts

- **Sign-in page** shows the address of the account page. Share it with your members.
- **New accounts** decides who can create an account: **Open** (anyone, after confirming their email with a 6-digit code), **Needs approval** (people confirm their email and can check their own household in to activities open to everyone; a CheckMate Manager approves the rest) or **Invite only**.
- **QR codes only** hides the app and the sign-in page from people who just browse to them (see below). Off by default.
- **Spam check on sign-ups** is optional: paste a Cloudflare Turnstile site key and secret key (free, from dash.cloudflare.com under Turnstile) and new accounts and guest sign-ups for activities ask for an "I am human" check. Sign-ups always have a hidden bot trap, a limit on tries per visitor and an email confirmation; choose **Needs approval** under New accounts to approve every new account yourself.
- **Continue with Google** is optional: paste a Google client ID and secret to let people sign in with Google. CheckMate shows the **authorized redirect URI** with a **Copy** button and the steps for Google Cloud Console. Paste it into Google exactly as shown: if Google says **redirect_uri_mismatch**, the address there differs (often http instead of https, www, or the slash at the end).
- **Two-step sign-in**: after their password, Google or an emailed code, people who turned it on also type a 6-digit code from an authenticator app on their phone (Google Authenticator, Microsoft Authenticator, 1Password and the like), or one of their backup codes. It covers WordPress's own login page too. Anyone can turn it on under **Account** → **Ways to sign in**. Choose **Required for staff** to ask it of everyone who can edit the website, CheckMate Managers and anyone with a workspace role beyond their own household and shifts: they set it up, once, at their next sign-in. Families are never asked. Someone who lost their phone signs in with a backup code; with none left, a site admin ticks **Turn it off** under **CheckMate two-step sign-in** on that person's WordPress profile (Users → the person), and they get an email saying so. If you are locked out yourself, add `define( 'CHKM_TWO_STEP_OFF', true );` to `wp-config.php`, sign in, fix it and remove the line.
- **Continue with Google and other two-step plugins.** If the site uses another two-step plugin (Wordfence Login Security, WP 2FA, Solid Security and others), accounts that can edit the website don't sign in with Google, so Google can't skip that plugin: they use their password, or turn on CheckMate's own two-step sign-in to keep using Google. The **Two Factor** plugin still asks for its code after Google. Families and staff who can't edit the website keep using Google either way.
- **Site roles** at the bottom is a reminder of what each kind of admin can do.

### Check-in

![More settings: offline check-in, new family codes and photos](images/admin-settings-more.png)

- **Offline check-in**: lets stations keep working when the internet drops. Read the yellow warning first: the day's check-in list is then kept, encrypted, on stations and on the phones of people who run check-in. Members' phones never get it. Family and pickup codes are in the list only as a slow, shortened hash that fits many codes, so even a stolen, unlocked device can't be made to give up the families' codes. Children's medical and allergy alerts are left out unless you tick **Include children's medical and allergy alerts**.
- **A device was lost?** Sign it out (for a station, remove it under **Stations**), then tap **A device was lost: new family codes** below the offline settings. Every family on a check-in list downloaded in the last days gets a new family code, and an email with it; their old codes and printed passes stop working. It is in the **Log**.
- **New family codes**: give every family a new family code **Every week** or **After each session of their activities**, so an old code someone saw or kept stops working. **Never** is the default. A code never changes while someone in the family is checked in, or on a day one of their activities meets, so station check-in lists and pickups keep working. The app always shows the current code under **My pass**; a printed or saved pass stops working when its code changes. Leave **Email families their new code** ticked to email each family its new code.
- **New school year**: the day every child's school grade moves up by one (August 1 unless you change it), so suggested classes and class rosters stay right. After Grade 12 the grade is cleared. Families can change a grade at any time.

![New school year: move every child's school grade up on August 1](images/admin-settings-school-year.png)

### Messages

- **App notifications** need nothing from you: the site makes its own key, with no account at Google or Apple. Pickup codes, check-in confirmations, volunteer reminders and registration messages go first to the phones where people turned notifications on in the app, and by email to everyone else. The row says **Not available** if your server's PHP lacks OpenSSL; ask your host to enable it.
- **Text messages** are optional: leave Off to use app notifications and email only, or choose **Twilio** or **Telnyx** and enter its details. People without app notifications who chose texts then get their pickup codes and confirmations by text. Telnyx usually costs about half what Twilio does per text. In the US either one needs carrier registration (10DLC) or a toll-free number before texts are delivered.
- **Safe texting** (under Text messages): **Text only these country codes** limits texts to numbers in those countries (empty means the country of your sending number; type `1, 52` for the US, Canada and Mexico), so nobody can run up your bill by typing numbers abroad. **Most texts a day to guests** (200 unless you change it) caps texts, in all, to numbers that belong to no household or account, and any one number gets at most 10 texts a day. A message that can't be texted goes by email. Copy **Address for replies** into your number's incoming-message webhook (Twilio: **A message comes in**, HTTP POST; Telnyx: the messaging profile's webhook): then a person who replies **STOP** gets no more texts from CheckMate, **START** turns texts back on, and **HELP** gets a short answer. Phone boxes say that we may text the number and how to stop, the first text to a number ends with **Reply STOP to stop texts.**, and the time a number was typed into a form is saved as its consent.

### Privacy and data

- **Emergency access second approval**: makes an admin's emergency look inside a workspace wait for a second admin.
- **Screening answers**: how many days to keep the result of an activity's screening questions.
- **Keep old records**: how long to keep names on attendance, signed permission slips, urgent messages and the change log. Every choice is **Forever** until you change it. Once a day, older records go: attendance keeps its counts for reports with names, signatures, phone numbers, pickup codes and notes removed; the other three are deleted. Households and accounts are never removed this way. Check what your organization, insurer or local law asks you to keep first, especially for children's attendance.
- **Visitor addresses**: if your site is behind Cloudflare or another proxy (your host will know), say so here. Otherwise every visitor seems to come from the proxy's address and a few wrong codes can make many people wait. The page warns you when it sees Cloudflare and the setting is off.
- **When the plugin is deleted**: leave unticked so your records survive a reinstall. To take CheckMate off the site completely, tick it and **Also delete the accounts that only have CheckMate roles**, then delete the plugin: every CheckMate table, setting, file and logo goes, and so do the accounts whose only roles are CheckMate Member or CheckMate Manager. Anyone with another role, Subscriber included, is kept and loses only their CheckMate role and data.

![When the plugin is deleted: Delete all CheckMate data, and Also delete the 5 accounts that only have CheckMate roles](images/admin-settings-uninstall.png)

### Move CheckMate to a new website

To move to a different website, go to **CheckMate → Move to a new site** on the old site.

![Move CheckMate to a new site: Include families, Download export file, and Import into this site](images/admin-site-transfer.png)

1. Tick **Include families** if families should come along (households, children, parents, authorized pickups, allergies and notes, and photos), then click **Download export file**. The file holds personal data about children when families are included: keep it private and delete it once the move is done.
2. Install CheckMate on the new site. In the setup wizard click **Import your CheckMate export file instead** (or go to **CheckMate → Move to a new site**), upload the file and check the preview, then click **Import**. Import only works on a site with no CheckMate workspaces or families yet.
3. Print the new posters and QR codes from the list CheckMate shows next, and set up again what belongs to each site: check-in stations, Google sign-in, text messages, Turnstile and label printing.

What moves: organizations, workspaces, roles and who holds them, rooms, activities and their schedules, volunteer positions, card and check-in settings, branding (with the logo), poster choices and workspace templates. People are matched by email: anyone without an account on the new site gets one with no password and signs in with an emailed code or Google. Only CheckMate roles come over, never WordPress roles such as Administrator.

What never moves: secret links and QR codes (every activity, workspace and registration gets a new one, so old posters stop working), app notification and label printer keys, Google, text message and Turnstile settings, stations, invites and passwords. Check-in history, registrations, signed permission slips and messages stay on the old site: download the reports you want to keep first. Practice workspaces stay behind too.

Every family gets a new family code and an email with the code and a link to the app, sent a few dozen at a time. Families turn app notifications on again in the app.

### Privacy: a family's data, your privacy policy and wrong-code limits

![Keep old records, for how long names stay on attendance, slips, messages and the log, and Visitor addresses for sites behind Cloudflare or a proxy](images/admin-settings-privacy.png)

- **Copy or erase one person's data.** WordPress's own **Tools → Export Personal Data** and **Tools → Erase Personal Data** include CheckMate. Enter the person's email: the export lists their account details, households they keep and the people in them, pickup lists that name them, registrations, permission slips, volunteer shifts, urgent messages to their family, their changes in the log and their family's attendance. Erasing deletes a household they keep alone, with its people and photos. A household they share with another parent stays with that parent and they are taken off it. Attendance, slips and registrations keep their counts with names, signatures, phone numbers and codes removed. An entry saying someone must **not** pick a child up, and the change log, are kept for the children's safety and accountability; the tool tells you when it keeps something.
- **Privacy policy text.** **Settings → Privacy → Policy Guide** has suggested CheckMate text for your privacy policy: what is collected, why, who sees it, messages, cookies and people's rights. Copy it into your policy and fill in how long you keep records.
- **Wrong codes on shared Wi-Fi.** To stop guessing, CheckMate pauses check-in by code after 20 wrong codes in 10 minutes from one network address, and password sign-in after 20 wrong passwords in 15 minutes. Everyone on the building's Wi-Fi shares one address, so check-in stations, signed-in people and phones that have used their family's code here before are counted on their own (10 wrong codes each) and keep working when strangers on the same Wi-Fi make mistakes.

### Branding: your logo and colors

**CheckMate → Settings → Branding** sets the logo and colors of the app, the check-in and sign-up pages, the account page and stations:

![Branding: CheckMate blue, the website's logo and colors, or a logo and colors you choose](images/admin-settings-branding.png)

* **CheckMate blue, no logo**: the standard look.
* **Use this website's logo and colors**: your site's logo (or its site icon) and the main color of your theme. The setting shows what it found.
* **Use this website's logo, with colors I choose**: your site's logo (or its site icon), with the colors you set below.
* **Choose a logo and colors**: pick a logo from the media library, a main color for buttons and headings, and a color for the app's top bar.

Each color has a color picker and a box where you can type a hex code (#2f6fde) or an rgb value (rgb(47, 111, 222)).

The branding logo is also the app's icon when people add CheckMate to their home screen: the logo you chose, or with the website choices the site icon or website logo. CheckMate centers it on a square (on the logo's own background color, on white, or on your top bar color for a light logo) and makes the sizes phones ask for. With **CheckMate blue, no logo**, the app icon is the site icon, or CheckMate's own icon. Phones keep the icon they saw when the app was added: to see a new logo, remove the app from the home screen and add it again.

Check in stays green, check out yellow and remove red whatever you choose, and CheckMate darkens a light color or switches text to dark so everything stays readable. With organizations on, each organization can have its own branding (CheckMate → Organizations → an organization), or follow the site's. Pages for its activities and its stations use it. CheckMate's emails carry the same logo and colors, and a sign-in or pickup code shows as a large boxed code that is easy to read.

![CheckMate emails: a sign-in code and a pickup code in the site's colors](images/email-examples.png)

#### Workspace branding

Below the site's branding, **Workspace branding** decides whether a workspace can have its own logo and colors, for example a youth group or a school with its own logo:

* **Not allowed**: every workspace uses the site's branding (or its organization's).
* **Ask first** (the standard choice): a workspace owner chooses a logo and colors under the workspace's **Settings → Branding** and presses **Ask for approval**. Site admins, and the organization's admins when organizations are on, get an email, and the request waits under **Branding waiting for approval** on the **Workspaces** screen (in wp-admin and in the app) with **Approve** and **Decline**. The workspace keeps its current look until then, and the owner is emailed the answer. Site and organization admins save their own changes at once.
* **Allowed**: workspace owners save their branding at once.

![A branding request waiting for approval on the Workspaces screen](images/admin-ws-branding-pending.png)

An approved look is used for that workspace's activities, check-in and sign-up pages, stations, emails and QR posters, and for the workspace's page in the app. Choosing **Same as the site** (or the organization) goes back at once without approval. Switching the setting to **Not allowed** hides every workspace's own branding without deleting it.

### Sign-in and sign-up QR codes, and "QR codes only"

![Sign-in and sign-up QR codes on the QR codes tab of Settings, with their shortcodes](images/admin-settings-access.png)

**CheckMate → Settings → QR codes** has two more under the front door QR code: **Sign in** (opens the app) and **Create an account**. Print them, or put them on a page of your website with the shortcodes `[checkmate_qr link="signin"]` and `[checkmate_qr link="signup"]`. The shortcode shows the QR code with a tap-here link under it, for people who are reading the page on their phone.

![The sign-up QR code on a website page, with a link to tap on a phone](images/website-qr-shortcode.png)

To keep the app off your public website, tick **QR codes only** under **Settings → Accounts**:

- The plain addresses of the app (`/checkmate/app/`) and the sign-in page (`/checkmate/account/`) show your site's normal "page not found", and the `[checkmate_app]` and `[checkmate_account]` shortcodes show nothing.
- People get in by scanning the sign-in or sign-up QR code, an activity's check-in or sign-up QR code, or by opening a workspace or co-parent invite or a link in an email from CheckMate. Their phone then keeps a pass for a year, so they don't need to scan again. People who are signed in, apps added to the home screen, and check-in stations keep working.
- With it on, the sign-in and sign-up QR codes carry a secret key. Anyone who can see a page with `[checkmate_qr]` can use it, so put the shortcode on a members-only or password-protected page, or print the codes, if they should stay with your own people. **Make new sign-in and sign-up links** retires the old codes (and phones' passes) at once; people who are signed in stay signed in.
- A sign-up form on an ordinary website page (`[checkmate_register]`) still works for guests. Instead of a "Sign in" link it asks people with an account to sign in with the QR code or link first.
- WordPress's own login page (`wp-login.php`) is not hidden: existing WordPress users can still sign in there, with a password or with **Continue with Google**. Google there only signs in to accounts that already exist; making a new account still needs a sign-up QR code, a link or an invite.

## 2. Workspaces

A workspace is one program. Go to **CheckMate → Workspaces** to see yours. Each card shows the workspace's color, type, who can use its links, how many activities and people it has, and your role in it.

![The Workspaces list with three workspace cards](images/admin-workspaces.png)

**Workspace owners and admins never need wp-admin: everything in sections 2 to 10 for their own workspaces is in the app.** On the app's **Home**, tap **Manage workspaces** (or **New workspace**, when self-serve workspaces are on) for the Dashboard, Settings, People, Families, Roles, Rooms and Log; open **Activities** from there, or **Manage activities** on the Coordinator screen, for activities, QR codes, registrations, volunteer schedules and CSV downloads. The screens are the same, laid out for a phone, with the same permission checks, and every change is logged. Site admins also approve new workspaces there: Home says how many are waiting, and **Waiting for approval** has an **Approve** button. Suspending, transferring, emergency access, saved templates and the site-wide Reports stay in wp-admin.

![The app's Workspaces screen on a phone: the People tab](images/app-manage-people.png)

![Waiting for approval in the app, with an Approve button](images/app-approve.png)

### Add a workspace

Click **Add workspace**.

![Add workspace: name, owner and type](images/admin-workspace-new.png)

1. Type a **Name**, such as "Kids Church".
2. **Owner**: leave empty to own it yourself, or start typing the name, username or email of the person who will run it and pick them from the list. The owner is always its Workspace admin. They do not need to be a WordPress admin.
3. Under **Start from**, pick a **ready-made program** (below) to get a workspace that works straight away, or a type under **Start empty, by kind**. Leave the name empty to use the ready-made program's name. Either way you can change everything later.

   #### Ready-made programs

   Each comes with its rooms (children go to the first room their age or grade fits), its activity with the day and times, and sign-up questions or volunteer positions where they fit. Times use the website's time zone, and a weekly activity starts on its next day.

   | Program | What you get |
   |---|---|
   | Sunday kids | Check-in with pickup codes, every Sunday 9:00 to 12:00. Rooms: Nursery (0 to 1), Toddlers (2 to 3), Preschool (4, or Preschool and Pre-K), Kindergarten to 2nd grade (5 to 7), 3rd to 5th grade (8 to 10) |
   | Vacation Bible School (VBS) | Sign-up with a waitlist and questions for T-shirt size, photo permission and a friend to be grouped with; pickup codes; rooms by grade from preschool to 5th. Starts as a Monday-to-Friday week in late June, 9:00 to 12:00: set the real dates. Check-in is off until you switch it on for VBS week |
   | Youth group | Students check themselves in (no pickup code), every Wednesday 6:30 to 8:30 pm. Rooms: Middle school (grades 6 to 8), High school (9 to 12) |
   | Volunteer team | For signed-in members. Sunday serving, 8:30 to 12:30, with positions: Greeters (2), Kids check-in desk (2), Nursery (2), Kids teachers (4), Hallway safety (1), Coffee and hospitality (2) |
   | Small groups | For signed-in members. One-tap check-in, every Thursday 7:00 to 8:30 pm. Add one activity per group |

   A ready-made program started by a member through self-serve is a draft like any other: its pickup codes and rooms switch on when it is approved.

   The types under **Start empty, by kind** only set the starting modules and roles:

   | Type | Good for | Starts with |
   |---|---|---|
   | Kids check-in | Sunday school, nursery, youth night | Check-in, secure pickup, rooms, labels |
   | Event registration | VBS, retreat, banquet, class | Registration, check-in |
   | Volunteer management | Greeters, kitchen, kids team | Check-in, volunteer shifts |
   | Sign-up sheet | Potluck, carpool, meal train | Registration |
   | Membership roster | Daycare, school class, club | Check-in, secure pickup, rooms |
   | General attendance | Small groups, classes, meetings | Check-in |

4. Click **Create workspace**.

### Workspace settings

Open a workspace to see its tabs: **Dashboard**, **Settings**, **People**, **Families**, **Roles**, **Rooms** (when the rooms module is on), **Log**, and **Oversight** for site admins.

![A workspace's Settings tab: name, color, icon, audience and modules](images/admin-ws-settings.png)

- **Color** and **Icon** show on the workspace's tile in the app and on its activities.
- **Who can use its links**: **Anyone with the link** (guests can check in and sign up), **Signed-in site members**, or **Invited people only** (only people with a role in this workspace).
- **Modules** switch features on and off: Registration, Check-in, Secure pickup, Rooms and ratios, Card numbers, Volunteer shifts, Labels and Messages with families (conversations with families, registrants and volunteers, group messages and a team chat, all in the app; on for every type that checks people in, see [the staff guide](staff.md#messages)). Switching Registration, Check-in or Secure pickup off turns it off on every activity in the workspace.
- **Card numbers**, for when the check-in table hands out numbered cards: choose whether a card number is **optional** or **required** for every child checked in, whether card numbers are **numbers only** or **letters and numbers**, how long they can be, and whether **staff can check a child out with their card** in place of the pickup code (the person picking up must still be on record for the child). Siblings can share a card by entering the same number; CheckMate never lets two families hold the same card at once.
- **Delete old messages**: keep messages with families, team chat and group messages, or delete them for everyone once they are 30 days, 90 days, 6 months, 1 year or 2 years old. It runs once a day and also takes their text out of the workspace log. It works alongside **Keep old records** under CheckMate → Settings, which covers the whole site; whichever is shorter wins. Workspace owners and admins can also delete one conversation at a time from the app (see [the staff guide](staff.md#messages)).
- **Save as a template** keeps this workspace's modules, audience and roles, so new workspaces can start from it.
- **Workspace link and QR code** opens this workspace in the app. Share it with the people who belong, or put it on a page of your website with the shortcode shown, such as `[checkmate_qr link="workspace" id="1"]`. People who are not signed in sign in or create their account first, then land in the workspace. Who can use it follows **Who can use its links**. **Make a new link** retires the old link and printed codes.
- **Sign-in poster** and **Sign-up poster** make a printable poster of this QR code in your colors and logo, with the same looks as the activity posters (see [Print a QR poster](#print-a-qr-poster) for printing and saving as PDF, PNG or SVG). The sign-in poster's code opens the workspace, signing in first if needed. The sign-up poster's code opens **I'm new** for people without an account, then lands in the workspace. Workspaces for invited people only have no sign-up poster.

  ![The workspace link and QR code with its shortcode and Make a new link](images/admin-ws-link.png)

- **Branding** (when the site allows it, see [Workspace branding](#workspace-branding)) gives this workspace its own logo and colors: the same choices as the site's branding, with **Same as the site** to follow the site. In the app, upload the logo with **Upload a logo**. With **Ask first**, the button reads **Ask for approval** and the workspace keeps its current look until a site or organization admin approves; **Withdraw the request** takes it back.

  ![A workspace's Branding section in the app, asking for approval](images/app-ws-branding.png)

- **Check-in stations** lists the tablets set up as stations for this workspace. Click **Revoke** to end one at once, for example when a tablet is lost.
- **Archive workspace** stops its links but keeps everything. **Delete workspace** works only when it has no activities and no check-in history left from deleted ones.
- **Delete everything** (the owner, workspace admins and site overseers) deletes the workspace with all its activities, check-ins, registrations, permission slips, rooms, stations, team, messages and alerts, even while people are checked in. Type the workspace's name to confirm. Families keep their household and their place in other workspaces. The deletion, with who did it and the reason, is kept in the site log.

## 3. People and roles

### Add people to a workspace

Open the workspace's **People** tab.

![The People tab: add a person, invite by email, and the people in this workspace](images/admin-ws-people.png)

- **Add a person**: start typing the name, username or email of someone who already has an account and pick them from the list (at least two letters; at most 8 matches show), choose a role and click **Add**. Only site Administrators and CheckMate Managers see whole emails in the list; others see them partly hidden. People already in the workspace show their role.
- **Invite by email**: for someone without an account. They get a link to create one (even when new accounts are invite only), and land in the workspace with the role you chose. Invites expire after 14 days.
- **People in this workspace**: change a role with the drop-down and **Change**, or **Remove** someone. The owner cannot be removed.

You can only give out roles and permissions that you hold yourself.

### See every family in a workspace

The **Families** tab lists every family tied to the workspace: they signed up or checked in at one of its activities, registered, were imported, or a parent has a role there. Parents who join from a QR code don't get a role, so they show here and not under **People**. Each family shows its parents and the others on its pickup list (with **Verify for pickup** or **Remove verification** for coordinators: only a verified person can use the family's pickup code, others need one a parent shares), its **Not allowed to pick up** names with the family's reason (with **Confirm** and **Remove** for coordinators: a parent's request works at once, but only a coordinator confirms it or takes it off, every change is in the **Log**, and the family's parents and the workspace's coordinators are told), its children with their age (or grade, including children who also live in another household), contact details, alerts and the date of its last check-in here, with a **Message** button when messaging is on. Search by family name, a person's name, family code, email or phone, and **Download CSV** for a spreadsheet (one family per row, recorded in the **Log**).

![The Families tab in the app: each family with its parents, pickup people with Verify for pickup, children, contact and last check-in](images/app-families.png)

Anyone whose role has **View reports** (Workspace admin and Coordinator by default) sees the tab, in the app under **Menu**, next to the workspace's **Settings** and **People**, or in wp-admin. Contact details need **See contact details**, and alerts **See medical, allergy and custody notes**. The list is read only: families change their own details under **My household**, and site admins can edit any household in **CheckMate → People** (see [The People directory](#8-the-people-directory)).

### Roles and what they allow

The **Roles** tab shows each role's permissions. Tick or untick boxes and click **Save roles**.

![The Roles tab: permissions for Workspace admin, Coordinator, Staff, Volunteer and Member](images/admin-ws-roles.png)

The default roles:

| Role | Typical person | Can |
|---|---|---|
| **Workspace admin** | The ministry or program leader | Everything, including settings, roles and who has them |
| **Coordinator** | Sunday school coordinator | Activities, registrations, volunteer schedules, contact details, reports, and everything Staff can |
| **Staff** | Classroom teacher, check-in desk | Run a check-in station, see Who's here, check children out, see medical and custody notes |
| **Volunteer** | Greeter, kitchen helper | See and answer their own shifts |
| **Member** | Parent, attendee | Register and check in their own household |

To add a role such as "Nursery lead", use **Add a role** at the bottom: give it a name and start from an existing role's permissions.

A person's role belongs to the workspace, so the same parent can be a Member in Kids Church and a Coordinator on the Greeter Team.

### Background checks and safety training

The **Background checks** tab (anyone whose role can **Assign roles**, in the app or in wp-admin) keeps, for each person, when their background check and safety training were done, when they expire and a short note such as the provider's reference. Tap a status to change it; clearing both dates and the note removes the record.

- **Who needs them**: tick the roles that need a current background check (by default every role that can run a station or check children out) and whether they need safety training too, and how many days ahead to warn (30 by default).
- People whose role needs them are listed first, with **Missing**, **Expired**, **Expiring soon** or **Current**. A yellow box at the top lists who needs attention.
- The person sees a reminder on **Today** in the app, coordinators see a mark next to their name on **Who's here**, and whoever assigns roles gets one email a day when someone's check starts to expire or has expired (once per change).

![The Background checks tab: 2 people need attention, then each person with their role, background check and safety training status (Current, Expiring soon, Expired) and Who needs them](images/admin-ws-background-checks.png)

CheckMate keeps dates, not the reports themselves: keep those with your background-check provider.

## 4. Rooms (kids check-in)

With the rooms module on, the **Rooms** tab lists the rooms children are placed in at check-in.

![The Rooms tab: Nursery, Preschool and Elementary with capacity, ages and grades, and one Save rooms button](images/admin-ws-rooms.png)

1. Add rooms from youngest to oldest. For each, set a **Capacity** (or leave it empty for no limit) and an age range in years and/or a grade range. "2 to 3" years means until the 4th birthday.
2. Use **Order** to set which room is tried first.
3. Type a new room in the empty row at the bottom (**+ Add another room** gives you more rows), and click **Remove** on a room to take it away (**Undo** brings it back). Then click **Save rooms** once: it saves every row together. If you try to leave with changes not saved, you are asked first.

**Suggested class.** At check-in, a **Class** list beside each child shows the room the app suggests: the room they went to last time if they still fit it and it has space, otherwise the first room, from the top, that fits and has space. Families and staff may pick any other room from the list (each with its ages or grades); nobody is forced, and a full room they pick falls back to the suggestion. Guests are asked each child's date of birth, or grade when your rooms go by grade, and the suggestion follows as they choose it. A household child whose age and grade are unknown, a child no room fits, or one whose rooms are all full is still checked in, and the screen tells the family to see a staff member. Families add a child's date of birth and grade under **My household**; you can also do it in the People directory. Grades move up by one each school year on the date under **Settings → New school year** (August 1 unless you change it).

Staff can move a checked-in child to another room on **Who's here**: open the child's row, tap **Move to another room**, pick the room and tap **Move**. With door check on, the new room's staff receive the child at their door. Each move is in the **Log**.

### Class rosters

Each room keeps a roster of every child who has been checked in to it. Open the workspace's **Class rosters** tab (in the app: **Menu → Class rosters**, or **Class rosters** under the rooms on **Who's here**). Each room shows how many children are **coming**, **not seen lately** and **aged out**; tap a room for its list.

<img src="images/staff-class-rosters.png" alt="Class rosters: Nursery with 1 moved on, Preschool with 9 coming and 3 not seen lately, Elementary with 9 coming, and the Not seen lately after 6 weeks setting" width="300">

For each child you see their age and grade today, when they were last here and how many times they came, with:

- **Not seen lately**: no visit in the last 6 weeks. Workspace admins change the number of weeks under the list of rooms.
- **Aged out**: their age or grade is now past the room's, with the room they fit now (**Fits Elementary now**). **Younger than the room** is the other way round.
- **Moved on**: they now go to another room (**Now in Preschool**).
- **Guest**: checked in with the guest form; their date of birth is the one typed at their last check-in, and a guest is the same child when the name and phone number match.

Tap **Everyone**, **Coming**, **Not seen lately** or **Aged out** to narrow the list, and **Download as spreadsheet (CSV)** for the room's whole list (the download is recorded in the **Log**). Workspace admins and people who see reports see every room; staff who run check-in see the rooms they serve in (only their own rooms when their role is limited to some).

<img src="images/staff-class-roster.png" alt="The Preschool roster: children who are coming, guests, Not seen lately tags, and Download as spreadsheet" width="300">

### Staff-to-child ratios and room-limited roles

- **Children per adult** and **Adults at least** on the Rooms tab set a room's ratio. For a nursery with one adult for every 4 babies and a two-adult rule, type **4** and **2**. Leave both empty for no rule.
- Staff tap **I'm in this room** on **Who's here** (and **Leave room** when they go). Each room shows its adults, and a room with children and fewer adults than it needs turns red with **Needs 1 more adult**. The **Coordinator** screen lists the rooms that are short, such as "Preschool needs 2 more adults (5 children, 0 adults)".
- To keep a volunteer to their own rooms, open the **People** tab, tap **Rooms: All rooms** under their role, tick their rooms and tap **Save rooms**. On **Who's here** they then see, check out and join only those rooms' children. The same holds when they scan a family's pass or pickup code, at the classroom door (they can stand only at their own rooms' doors, and with one room it is chosen for them) and on an offline device. They can still pick up their own children. Tick none for every room. People who can edit the workspace, and check-in stations, always see every room. The change is recorded in the **Log**.

## 5. Activities and QR codes

Go to **CheckMate → Activities**, or click **Activities** on a workspace.

![The Activities list](images/admin-activities.png)

Click **Add activity**, or an activity's name to edit it.

### The activity's QR code

The top of an activity's screen is its own **Check-in QR code**. Print it for the classroom door or the welcome desk, or show it on a screen. Scanning it opens the check-in page for this activity only.

![An activity's check-in QR code with Open, Download PNG, Download SVG and Print poster](images/admin-activity-qr.png)

### Print a QR poster

**Print poster** (in wp-admin and in the app) opens a ready-to-print sign for the door: your logo and organization name at the top, the activity's name in big letters, a large QR code, four short steps (open the camera, scan, enter info, all set) and your name and website at the foot. Its colors come from your branding and from the colors in your logo, so every poster looks like yours.

![QR posters: kids at church, VBS, an event, and the simple poster](images/qr-posters.png)

- **Look** is picked from the activity: **Kids at church**, **VBS or summer camp**, **Classroom or daycare** (kids' activities at a school or daycare), **Youth group**, **Serving team**, **Small group or class** or **Event or party**, each with its own pictures. An activity that is none of these gets the **Simple** poster: name, organization and QR code only. Choose another look from the list; the choice is kept for that activity.
- **Paper**: Letter or A4.
- **Logo**: **From the branding** (your CheckMate branding logo, or the website's own logo from Appearance → Customize → Site Identity when the branding has none), **This website's logo**, **No logo**, or upload **a different logo for this poster**, such as an event's own logo.
- **Layout**: **Playful** (pictures and a ribbon), **Clean** (a color band at the top and plain type) or **Bold** (white type on a dark background).
- **Colors**: **From the logo and branding** (the colors in your logo and your CheckMate branding), **this website's theme colors** (from Appearance → Editor → Styles → Colors in a block theme, or the Customizer colors of a classic theme), or **colors I pick** (three color pickers, each with a box for a hex code like #2f6fde or an rgb value). Each poster keeps its layout and colors. Site admins can press **Use this layout and these colors for every poster** to make it the starting point for posters nobody has styled yet.
- **Change the words** lets you change any text on the poster (the title, the ribbon, the welcome line, the steps, the note at the bottom) before you print. Those changes are not saved.
- **Print**, or save it as **PDF**, **PNG** (300 dpi, for a print shop or slides) or **SVG**. Everything is made in your browser.

![The poster page: look, paper, change the words, print and download](images/admin-qr-poster.png)

The poster holds the activity's secret check-in address. A poster keeps working until you use **Make a new secret URL**; then print a new one.

Below the code you can see how many people are here now, and links to **Who's here**, the attendance CSV and the workspace dashboard.

### Details

![Activity details: name, type, times, weekly repeat, location, capacity, status and check-in rules](images/admin-activity-details.png)

- **Type**: **General event** (check-out is optional and needs no code) or **Kids' check-in** (children are checked in by an adult, who gets a pickup code that is needed to check them out).
- **Starts** and **Ends**, in the site's time zone.
- **Repeats: Every week** makes a weekly activity, such as Sunday school, with one QR code for every week. Check-in is open all day on that weekday only (the start and end times are shown to families but don't open or close it), and Who's here and the counts show only today. To test it or run an extra session on another day, open its check-in page signed in and tap **Open check-in today**: it stays open until midnight or until you tap **Close it again**.
- **Capacity**: leave empty for no limit.
- **Status**: only **Open** activities take check-ins.
- **Check-in rules**: whether people can check in and out with the QR code, whether guests can check in and register without an account, whether check-out needs the pickup code (or a signed-in household adult) with **Secure check-out**, and **Who checks people in**: **Families on their phones, or an attendant** (the default), **An attendant: families show their pass** (families' phones show their pass; only staff and staff stations check people in and out), or **Families on their phones (no attendant)**. **Scan at the classroom door** (Off, Optional or Required; Required for kids' activities) says whether children a family checked in themselves must be scanned by staff at the classroom door before they count as in class; see [Verifying children at the door](staff.md#verifying-children-at-the-door). **Who completes check-out**: **Staff complete it** (the default with Secure check-out) means a parent can still tick the children on their phone, but gets a pickup pass that staff scan as they hand the children over, so every pickup is seen by staff; **Families check out on their own phone** (the default otherwise) checks them out right away. Staff and stations check out as always. **Time limit for children (minutes)** (optional, such as 120 for childcare) flags children checked in longer than that on Who's here and the Coordinator screen; children still here 15 minutes after the end time are flagged too. **Ask parents where they will be** adds an optional box at check-in whose answer staff see on Who's here.

- **Screening questions** (optional): yes or no questions asked at every check-in, one per line, such as "Has anyone had a fever in the last 24 hours?". A Yes answer stops the check-in; add `| no` after a question when a No answer should stop it. The family is asked to see a staff member, and staff can let them in.
- **Permission slip** (optional): the text a parent signs on their phone, by typing their name, the first time each child checks in to this activity, and again if you change the text.
- Tick **Use the sample questions** or **Use the sample permission slip** to fill the box with ready-made text you can edit or keep as it is. Untick it to put back what was there. On a Spanish site the samples are in Spanish.

![Screening questions and Permission slip filled from the samples, with Use the sample questions and Use the sample permission slip ticked](images/admin-activity-sample-text.png)

Click **Save activity**.

### Delete an activity

At the bottom of the activity, **Delete activity** works once everyone is checked out and **Status** is **Closed** (a checklist shows what's left). Its check-in history, registrations and signed permission slips stay in **Reports**, where it is named "(deleted)".

Workspace owners and admins also see **Delete everything**. It deletes the activity right away, even when it is open or people are still checked in, together with its check-ins, registrations, permission slips and volunteer schedule. Type the activity's name to confirm, and add a reason if you like. Who did it, the reason and how much was deleted are kept in the workspace's **Log**. Messages and urgent alerts already sent stay with the families.

## 6. Registration

In a workspace with the registration module, an activity's screen has a **Registration** section.

![Registration settings: sign-up, opening and closing dates, questions and confirmation note](images/admin-activity-registration.png)

- **Sign-up**: tick to let people register ahead of time, and tick the waitlist box so that people can join a waitlist when it is full. When a place frees up, people on the waitlist move up, oldest first.
- **Registration opens** and **Registration closes**: leave empty to open now and close when the activity ends.
- **Questions**: one per line, written as `Question | type | required | choices`. Types are text, textarea, email, phone, number, select and checkbox. For example:

  ```
  T-shirt size | select | required | S, M, L, XL
  Dietary needs | textarea
  Bringing a dessert? | checkbox
  ```

  A question is asked once for the whole registration. To ask it for every person on it, write `each person` next to `required` (or `optional`), so a parent signing up two children gives each child's size:

  ```
  T-shirt size | select | required, each person | S, M, L, XL
  Allergies | text | optional, each person
  ```

- **Confirmation note**: added to the confirmation email and page, such as "Doors open at 5:15 PM."
- **Payment**: comes with the [CheckMate Payments](https://github.com/qrussell/checkmate-payments) add-on. Install it and this part of the form gets a **Payment** choice: a link to your own payment or giving page (Kindrid, Tithe.ly, Pushpay or any other) with a staff **Paid** tick, or checkout with Stripe, PayPal, Square, Authorize.net, Braintree, Mollie or Razorpay, marked paid on its own. [Taking payments with CheckMate Payments](payments.md) explains each one, step by step.

After saving, the **Registrations** section shows the sign-up link and everyone who registered.

![Registrations: the sign-up link, Not paid yet: 0 registrations, and Grace Turner's registration with its confirmation code and the Paid tick with the date](images/admin-activity-registrations.png)

- Share the **Sign-up link** by email, in a bulletin or on social media. It never opens check-in. Or put the form on any page of your site with the shortcode shown, such as `[checkmate_register event="2"]`.
- Each registration shows the people, contact, status (Confirmed or Waitlist), the confirmation code and the answers. **Cancel** cancels one, and the first person on the waitlist moves up.
- With the CheckMate Payments add-on, a **Paid** column shows here and in the registrations CSV.
- People who registered can check in at the event with their confirmation code.

## 7. Volunteer schedules

In a workspace with the volunteer shifts module, an activity's screen has a **Volunteers** section. You need a role with "Schedule volunteers".

![Volunteers: positions and the schedule for a date](images/admin-activity-volunteers.png)

1. Under **Positions**, add each job and how many people it needs, such as "Front door greeter, 2", in the empty row at the bottom (**+ Add another position** gives you more rows). **Delete** marks a position, and its shifts, to go (**Undo** brings it back). Then click **Save positions** once to save them all.
2. Under **Schedule**, pick a **Date**. Each position shows who is scheduled and whether they accepted.
3. Choose a person in **Add someone** and click **Schedule**. The list shows anyone in the workspace whose role has "See own shifts", and warns you about days they said they cannot serve and other shifts the same day.

The volunteer gets an email, answers in **My schedule** in their app, and gets a reminder the day before. If they ask for a swap, the shift stays theirs until someone else takes it. Reminders rely on WordPress' scheduler; on a quiet site set up a real server cron so they go out on time.

## 8. The People directory

**CheckMate → People** lists households, for Administrators and CheckMate Managers. You see the households of the workspaces you belong to, and the ones you added yourself. Workspace admins and coordinators see their own workspace's families in its **Families** tab instead.

![CheckMate → People: households with their code, people, owner and contact](images/admin-people.png)

- **Search** by household or person name, code, email or phone.
- Click a household to edit its people, alerts, private notes and pickup lists. Its **People** table works like Rooms: change any rows, add people in the empty rows at the bottom, **Remove** (and **Undo**) as needed, then one **Save** saves them all.
- **Add a household** at the bottom adds a family ahead of time.
- **Export CSV** downloads the contact details.

Families normally keep their own details up to date under My household in the app.

### Bring families in from another system (CSV import)

Moving from KidCheck, Planning Center or a spreadsheet? A workspace's **Import** tab (Workspace admins, in the app or in wp-admin) brings everyone in at once.

1. Export a CSV with one person per row. KidCheck: **Reports → Database Export**. Planning Center: **People → gear menu → Export** (include Household ID, Household Name, Child, Birthdate, Grade, Medical Notes, email and mobile phone). Another CheckMate site: **People → Export CSV**.
2. Open the workspace, tap **Import**, choose the file and tap **Upload and preview**.
3. CheckMate guesses what each column holds from its header and shows an example from the file. Fix any that are wrong and tap **Update preview**.
4. Check the preview: each household with its people, child or adult, date of birth, grade and allergies. **Already here** means a household with the same email or phone exists; only the people and details it lacks are added, nothing it has is changed. Rows without a name are listed and skipped.
5. Tap **Import**.

![The Import tab on a phone: column choices, then the households that will be added](images/admin-import-preview.png)

- People are grouped into households by the family or household ID column. Without one, by household name, then email, then phone, then last name.
- Someone is a child when a Child column says yes (or an IsGuardian column says no), when a type column says child or student, or else when they are under 18 or have a school grade.
- Imported households show in the workspace's People directory. When a family signs up with their household's email, the household becomes theirs, with their children already listed. If that email already has an account with no household, it is linked right away.
- The uploaded file waits on the site for an hour at most while you check it, and is deleted when you import or cancel. The import is recorded in the workspace's **Log**.

### Sync with Planning Center or Breeze

Under the CSV import, the **Import** tab has **Sync with Planning Center or Breeze**, so a church that keeps its people there doesn't import by hand every month. Each part is a setting:

- **Bring families in every day** (Planning Center and Breeze): active people come in once a day, or now with **Sync now**, grouped by their household there. New families and people are added and blank details filled in, as with the CSV import; nothing a family changed in CheckMate is overwritten, and a household brought in once is updated, never copied.
- **Send check-ins back** (Breeze only), every hour: pair each activity with a Breeze event, and each check-in of someone who came from Breeze is added to that event's attendance on the day. Planning Center does not accept check-ins from other systems; use the attendance download there.

To connect Planning Center, make a personal access token at api.planningcenteronline.com/oauth/applications while signed in as someone who may see People, and paste its **Application ID** and **Secret**. For Breeze, type your Breeze address and the **API key** the account owner finds under **Manage Account → API Key**. Keys are never shown again after saving. The last sync's result or error shows under the settings, and saving is recorded in the **Log**.

![Sync with Planning Center or Breeze on the Import tab: Off, Planning Center or Breeze, the keys for each, Bring families in every day and Send check-ins back (Breeze)](images/admin-ws-sync.png)

### Accounts: the Users screen in the app

Administrators and CheckMate Managers manage every account from a phone, without wp-admin. On the app's **Home**, tap **Manage users**. Home also says how many new accounts are waiting for approval, and the "waiting for approval" email links straight there.

![The Users screen: search, filters and every account with its access and workspaces](images/app-users.png)

- **Search** by name, username or email, and filter: **Waiting for approval**, **Email not confirmed**, **Locked**, **Managers and admins**, **Members**.
- Tap a person to see their email, phone, CheckMate access, how they sign in, their household, the **workspaces** they belong to with their role in each, and the account's **history**. You see which workspaces someone is in, never what is inside them.
- **Approve account** or **Decline and delete** a new account, or **Send the confirmation email again** when someone never got it.
- **Email a password reset link** when someone is stuck.
- **Lock account** (with a reason) stops someone signing in any way, password, Google or email link, and signs them out on every device. Their household and history stay. **Unlock account** undoes it.
- **CheckMate access** (Administrators only) makes someone a CheckMate Manager or a Member. It sits beside their WordPress role and never changes it.

![One account: details, workspaces and roles, actions and history](images/app-user-detail.png)

Nobody can change their own account here or a WordPress Administrator's. A CheckMate Manager acts only on accounts that hold nothing but CheckMate access, so a Manager can never lock out or reset someone with WordPress rights such as an Editor. Every action is kept in the account's history.

## 9. Dashboard and reports

A workspace's **Dashboard** tab (for roles with "View reports") shows how the program is doing.

![A workspace dashboard: check-ins, people, first-time guests, average per session, and check-ins per week](images/admin-ws-dashboard.png)

- Pick the **Dates** (last 4 or 12 weeks, or your own range) and click **Show**.
- The top shows check-ins, people (each counted once), first-time guests and the average per session, then a chart of check-ins per week.
- Below: each activity's and each room's busiest session against its capacity, first-time guests by name, registrations, and how people checked in (family code, signed in, guest form).
- **First-time guests** says how many came back (checked in again on a later day) and, for each guest, when they first came and how often they came back since. Filter by **Came back**, **Not yet back** or **Follow-up to do**. Roles with "View reports" set each guest's **Follow-up** (To do, Contacted, Connected, No follow-up) with a short note, so the team shares who has been welcomed. Notes are removed with **Keep old records** (attendance) and when a family is erased, and are never shown with emergency access.
- **Not seen lately** lists people who came on at least two days in the last year but not in the last few weeks (the number of weeks set for class rosters, 6 by default), longest gone first, with when they last came. Each gets its own **Follow-up** status and note, like first-time guests, and **Message these families** opens a group message to their families (leaving out anyone marked **No follow-up**) for roles that may send group messages.
- **Headcounts** lists the people counted without names on the activity screen's **Headcount** (see the staff guide), per session and area, with the total next to the session's check-ins.
- **Download** gives the attendance as a CSV file. Phone and email columns are included only for roles with "See contact details". Each download is recorded in the Log.

![First-time guests on the Dashboard: 4 of 8 came back, filters, and a Follow-up status and note for each guest](images/admin-ws-followup.png)

![Not seen lately on the Dashboard: Message these families, then Hana Kim and Mateo Lopez with when they last came and their follow-up; Headcounts below](images/admin-ws-not-seen.png)

**CheckMate → Reports** shows totals for every workspace you oversee or report on: activities, sessions, check-ins, people, first-time guests and registrations. It shows numbers only, never names, and links to each workspace's dashboard.

![CheckMate → Reports: totals per workspace](images/admin-reports.png)

## 10. The log

The **Log** tab records every change to the workspace: settings, roles and who holds them, stations set up or revoked, offline lists downloaded, CSV downloads, and emergency access.

![A workspace's Log tab](images/admin-ws-log.png)

## 11. Oversight (site admins)

Workspaces are private to their members. A WordPress Administrator or CheckMate Manager who is not a member of a workspace sees only its name, owner and status. The **Oversight** tab is where they manage it from the outside.

![The Oversight tab: owner, status, transfer, suspend, stations, archive and emergency access](images/admin-ws-oversight.png)

- **Transfer ownership**, for example when the owner leaves. The new owner becomes a Workspace admin and everyone else keeps their role.
- **Suspend** closes the workspace's links and screens to everyone, the owner included, until a site admin lifts it. The reason is emailed to the owner.
- **Check-in stations**: revoke any station.
- **Archive** or **Delete** the workspace.
- **Emergency access** is for a safeguarding concern or when the owner cannot be reached. Type the reason and click **Open emergency access**. You get one hour of view-only access, the owner and the workspace's admins are emailed your reason at once, and every page you open is kept in the Log.

## 12. Who can open wp-admin

Members never need wp-admin: CheckMate sends people whose only roles are CheckMate roles to their account page and hides the admin bar. People with setup permissions in a workspace (Coordinator, Workspace admin) see the CheckMate menu, for their own workspaces only, and can manage their workspaces from the app instead. Self-serve workspaces don't open wp-admin: members start them from the app.

To make someone a CheckMate Manager (they oversee CheckMate across the site without any power over the website), open them on the app's **Users** screen and set **CheckMate access**, or in wp-admin go to **Users**, edit the person, and set **CheckMate access** at the bottom of the page.

![Users → Edit user: the CheckMate access field](images/admin-user-access.png)

This field sits beside the WordPress role and never changes it. Don't make people WordPress Administrators just so they can run CheckMate.

---

Next: [Running check-in](staff.md) · [Check-in stations and kiosks](stations.md) · [For families and members](families.md) · [Back to the guide](README.md)
