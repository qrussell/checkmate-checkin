# Set up CheckMate for your program

Every program is set up the same way underneath: a **workspace** for the program, **activities** in it with their own QR codes, and **people** with a role in the workspace. What changes from one program to the next is which features you switch on. This page walks through each kind of program CheckMate supports, with the exact settings to choose, and links to the screen-by-screen guide for the details.

If CheckMate is not installed yet, start with [Installing CheckMate](../INSTALL.md). It takes about 15 minutes.

**Programs:** [Sunday kids check-in](#sunday-kids-check-in-with-rooms-and-secure-pickup) · [First-time guest families](#welcoming-first-time-guest-families) · [Event or VBS registration](#event-registration-vacation-bible-school-camp-or-retreat) · [One-off events](#a-one-off-event-dinner-banquet-or-class) · [Volunteer schedules](#volunteer-teams-and-schedules) · [Youth group](#youth-group-students-check-themselves-in) · [Small groups and classes](#small-groups-classes-and-members-only-attendance) · [Daycare, school or club roster](#daycare-preschool-school-class-or-club) · [Several organizations](#several-organizations-with-their-own-admins) · [Self-serve workspaces](#members-start-their-own-workspaces)

**At the door:** [Stations and kiosks](#a-tablet-at-the-welcome-desk-or-a-self-check-in-kiosk) · [Card numbers](#numbered-cards-at-the-check-in-table) · [Offline check-in](#when-the-internet-is-unreliable) · [Screening questions and photos](#screening-questions-and-photos) · [Name labels](#name-labels-for-children-who-want-stickers)

**Accounts and messages:** [Email-first sign-up](#how-families-get-an-account) · [QR codes only](#keep-the-app-off-your-public-website-qr-codes-only) · [Google sign-in](#continue-with-google) · [Notifications and texts](#notifications-email-and-text-messages-twilio-or-telnyx) · [Urgent messages](#urgent-messages-in-an-emergency) · [Messages with families and the team](#messages-with-families-and-the-team)

**Running it well:** [Branding](#your-logo-and-colors) · [Moving to a new website](#moving-to-a-new-website) · [Practice mode](#train-your-team-with-practice-mode) · [Reports](#dashboards-reports-and-downloads) · [Spanish](#spanish-and-other-languages) · [A checklist for every program](#a-checklist-for-every-program)

## The fastest start: the setup wizard

On a new site, activating CheckMate opens **CheckMate → Setup**. Its six steps (name, look, who can join, first program, team, share) build one working program from a ready-made template. The programs below say which template to pick. You can run the wizard once and add every other program afterwards from **CheckMate → Workspaces → Add workspace**, or in the app under **Manage workspaces**. See [The setup wizard](admins.md#start-here-the-setup-wizard).

![The setup wizard on a phone](images/setup-wizard-phone.png)

The ready-made programs are **Sunday kids**, **Vacation Bible School (VBS)**, **Youth group**, **Volunteer team** and **Small groups**. Each comes with its rooms, its activity, its day and times, and questions or positions where they fit. You can change everything afterwards.

---

## Sunday kids check-in with rooms and secure pickup

**Good for:** Sunday school, nursery, children's church, midweek kids' club. Parents check children in from their phone or at a tablet, children are placed in rooms by age or grade, and only someone with the pickup code (or a signed-in parent) can take them home.

**Set it up**

1. Add a workspace from the **Sunday kids** ready-made program (or the **Kids check-in** type). It turns on **Check-in**, **Secure pickup**, **Rooms and ratios** and **Messages with families**, and makes a weekly activity on Sundays. Name labels are optional: the **Kids check-in** type also turns on **Labels**, and you can turn it on later on the workspace's **Settings** tab.
2. Open the workspace's **Rooms** tab. Check the rooms, ages, grades and capacities, then **Save rooms**. At check-in each child gets a suggested class: last week's room if they still fit it, otherwise the first room that fits and has space. Families and staff can pick another. See [Rooms](admins.md#4-rooms-kids-check-in).
3. Open the activity (**Activities** → **Sunday School**, or the name you gave it). Check the day and times under **Details**, that **Repeats: Every week** is ticked and **Status** is **Open**. Under **Check-in rules**, keep **Secure check-out** ticked. See [Details](admins.md#details).
4. Invite your team on the workspace's **People** tab: your kids' pastor or coordinator as **Coordinator**, classroom teachers and the check-in desk as **Staff**. See [People and roles](admins.md#3-people-and-roles).
5. Print or show the activity's **Check-in QR code** at the entrance and classroom doors. See [The activity's QR code](admins.md#the-activitys-qr-code).

**On Sunday**

- Families scan the code and tick their children. The first time, they type their name and email, get a 6-digit code, and add each child once (date of birth, grade and allergies). See [Checking in and picking up](families.md#checking-in-and-picking-up).
- Every check-in hands out a 6-character **pickup code**, shown on the phone and sent as a notification or email.
- Staff watch **Who's here** by room, with allergies in red and who may and may not pick up each child, and can move a child to another room. See [Who's here](staff.md#whos-here).
- Parents see one button on the app's **Home**: **Check in** their children before, **Check out** while they are here.
- At pickup, staff type the parent's pickup code (or the parent shows it), or tap the family on the yellow **Check out** list: the children are ticked, staff choose who is picking up and tap **Check out**. When the last families have gone, **Check out a whole room** closes the room in one step. See [Checking children out](staff.md#checking-children-out).

<img src="images/member-checkin-done.png" alt="Checked in: Leo to Elementary, Sofia to Preschool, and the pickup code" width="260"> <img src="images/staff-coordinator.png" alt="The Coordinator screen with Here now, Check-ins and Registered counts" width="260">

**Good to know**

- Parents add other adults who may pick up (grandparents, a nanny) and anyone who must never pick up, under **My household**. A second parent can share the household with **Invite another parent**. See [Your household](families.md#your-household).
- Signed-in parents can start check-out on their own phone without typing the code. At kids' activities they get a pickup pass that staff scan as they hand the children over, unless the activity's **Who completes check-out** is set to **Families check out on their own phone**. Other adults need a code a parent shared with them, or a coordinator who verified them.
- Turn on the **Labels** module to print name labels with room, allergies and pickup code, and a parent stub. See [Labels and passes](../STATIONS.md#labels-and-passes).
- With **Scan at the classroom door** set to **Optional**, print a **door QR poster** for each room (**Door QR posters** on the activity's screen): parents scan it to say their children are in class when no teacher is free. See [Verifying children at the door](staff.md#verifying-children-at-the-door).
- Teachers can write **Lesson and notes** for their room (the lesson, and a meal, nap or mood note per child), which parents read as **Today's report** on Home. See [Lesson and notes for families](staff.md#lesson-and-notes-for-families).
- Count the adults in the sanctuary with **Headcount** on the same activity, without names. See [Counting heads](staff.md#counting-heads).
- Ask staff to keep their background check and safety training current on the workspace's **Background checks** tab. See [Background checks and safety training](admins.md#background-checks-and-safety-training).
- Each room's **Class roster** lists every child who has come, who hasn't been seen lately and who has aged out, and the workspace's **Families** tab lists every family, with contact details for coordinators. Grades move up each year on **Settings → Check-in → New school year**. See [Class rosters](admins.md#class-rosters) and [See every family in a workspace](admins.md#see-every-family-in-a-workspace).

## Welcoming first-time guest families

**Good for:** any kids' or general activity where visitors arrive without an account.

**Set it up**

1. On the workspace's **Settings** tab, set **Who can use its links** to **Anyone with the link**.
2. On the activity, under **Check-in rules**, tick **Guests can check in and register without an account**.

**What guests see**

The check-in page offers **I'm new** (name and email, then a 6-digit code to create a household, which is best for families who will come back) and **Check in as a guest, without an account** (names, each child's date of birth or grade, their own name and mobile phone; nothing is saved for next time). Guests get a pickup code like everyone else, and a suggested class from the date of birth or grade. The date of birth stays with that check-in, so the class roster shows the right age; **Keep old records** removes it with the rest of the check-in.

<img src="images/guest-checkin-start.png" alt="A check-in page for someone not signed in: I'm new, Sign in, Have a code? and Check in as a guest" width="260"> <img src="images/guest-checkin-form.png" alt="The guest form: each child's name, date of birth and grade, then your name, the optional other parent or guardian and your mobile phone" width="260"> <img src="images/guest-checkin-done.png" alt="A guest is checked in to Preschool with a pickup code" width="260">

First-time guests are listed on the workspace **Dashboard**, with when they first came and whether they came back. Give each a **Follow-up** status (To do, Contacted, Connected) and a note, so the team shares who has been welcomed. **Not seen lately** below lists regular families who stopped coming, with **Message these families**. See [Dashboard and reports](admins.md#9-dashboard-and-reports).

## How families get an account

CheckMate is email-first: nobody needs to make up a password. A family types their name and email, gets a 6-digit code (or taps the link in the email) and is signed in. Next time they tap **Sign in** and get a new code, or stay signed in in the app.

Choose who can create an account under **CheckMate → Settings → Accounts → New accounts**:

| Choice | Use it when |
|---|---|
| **Open** | Anyone may join after confirming their email. Best for most churches. |
| **Needs approval** | People confirm their email and can check their own household in to activities open to everyone, while a CheckMate Manager approves the rest on the app's **Users** screen. |
| **Invite only** | Only people you invite (from a workspace's **People** tab, or by the wizard) can create an account. |

<img src="images/member-account-signin.png" alt="I'm new and Sign in: name and email, then Email me a code" width="260"> <img src="images/member-email-code.png" alt="Type the 6-digit code from the email" width="260">

Families then keep their own details under **My household**: children, birthdays and grades, allergies, notes for staff, who may pick up and who may not. See [Sign in or create an account](families.md#sign-in-or-create-an-account) and [Member access](../MEMBER-ACCESS.md). Ask families to add the app to their home screen: see [Add the app to your phone](families.md#add-the-app-to-your-phone).

## Event registration: Vacation Bible School, camp or retreat

**Good for:** anything people sign up for ahead of time, with a limit on places, questions and a waitlist.

**Set it up**

1. Add a workspace from the **Vacation Bible School (VBS)** ready-made program, or the **Event registration** type. VBS comes with grade rooms, pickup codes and the questions T-shirt size, photo permission and a friend to be grouped with, asked for each child.
2. Open the activity. Set the real **Starts** and **Ends** dates and the **Capacity**.
3. Under **Registration**, tick **People can register ahead of time**, and tick the waitlist box if people may wait for a place. Set when **Registration opens** and **closes**, write your **Questions** (one per line, like `T-shirt size | select | required, each person | S, M, L, XL`) and a **Confirmation note**. See [Registration](admins.md#6-registration).
4. For a paid event, install the [CheckMate Payments](https://github.com/qrussell/checkmate-payments) add-on and choose the **Payment**: a link to your own payment or giving page (staff tick **Paid** on each registration), or online checkout with a **Price per person**, marked paid on its own. See [Taking payments with CheckMate Payments](payments.md).
5. Save. Under **Registrations**, copy the **Sign-up link** for your email, bulletin or social media, or put the form on a page of your website with the shortcode shown, such as `[checkmate_register event="2"]`.
6. For VBS week, switch check-in on: in the ready-made VBS program it is off until then.

**What happens**

- Signed-in families tick people from their household; guests type names. Everyone gets a **confirmation code**, a private link to see or cancel their registration, and **Add to your calendar** links.
- For a paid event (with the add-on), the confirmation shows the amount and a Pay button, and says **Payment received** once it is paid.
- When the event is full, people join the waitlist and move up, oldest first, when a place frees up.
- A reminder goes out before the event (choose how long before on the activity).
- At the door, people check in with their confirmation code, their household, or as a guest.

<img src="images/member-register-form.png" alt="The registration form: who is registering, contact details and the event's questions" width="260"> <img src="images/member-register-done.png" alt="You're registered: confirmation code, the event's note, the payment with Pay by card, Add to your calendar and Cancel registration" width="260">

Download registrations with their answers as a CSV from the activity or the workspace **Dashboard**.

## A one-off event: dinner, banquet or class

**Good for:** a Christmas dinner, a parenting class, a community meal, where people just check in and nobody needs a pickup code.

1. Add a workspace with the **Event registration** or **General attendance** type, or add the activity to an existing workspace.
2. Add an activity with **Type: General event**. Check-out is optional and needs no code.
3. Add registration if you want numbers ahead of time (see above), or leave it off and just check people in at the door.
4. Show the QR code on the screen or the table. Members tap their household, registered people type their confirmation code, and guests type their names.

**Tip:** the site-wide **front door QR code** (**CheckMate → Settings → QR codes**) lists every activity open right now, so one permanent sign at the entrance covers every event without reprinting.

## Volunteer teams and schedules

**Good for:** greeters, the kids' check-in desk, nursery helpers, coffee and hospitality, sound and media.

**Set it up**

1. Add a workspace from the **Volunteer team** ready-made program (or the **Volunteer management** type). It is for signed-in members and comes with positions such as Greeters, Kids check-in desk and Nursery.
2. Add your volunteers on the **People** tab with the **Volunteer** role, and your team leader as **Coordinator**.
3. Open the activity. Under **Volunteers**, check the **Positions** and how many people each needs, then **Save positions**.
4. Under **Schedule**, pick a date, choose someone under **Add someone** and click **Schedule**. CheckMate warns you about days they said they cannot serve and other shifts the same day. See [Volunteer schedules](admins.md#7-volunteer-schedules).

**What volunteers see**

Each volunteer gets a notification or email, answers in **My schedule** in the app (**Accept**, **Decline** or ask for a swap), adds days they cannot serve, and gets a reminder the day before. See [Your volunteer schedule](families.md#your-volunteer-schedule).

<img src="images/member-schedule.png" alt="My schedule: shifts with Accept and Decline, and days I cannot serve" width="260">

Reminders use WordPress' scheduler. On a quiet site, ask your host for a real server cron so they go out on time.

For teams who work with children, tick the roles that need a current background check and safety training on the workspace's **Background checks** tab, and keep each person's dates there. People see a reminder before theirs expires, and whoever assigns roles gets a daily email. See [Background checks and safety training](admins.md#background-checks-and-safety-training).

## Youth group: students check themselves in

**Good for:** middle school and high school nights, where students check in on their own phone and leave on their own.

1. Add a workspace from the **Youth group** ready-made program. Students check themselves in without a pickup code, every Wednesday evening, with rooms for middle school and high school.
2. Change the day and time on the activity, and the rooms if you meet together.
3. Show the QR code on the screen. Students who have an account tap their name; new students use **I'm new** or the guest form.

If parents must sign younger students out, switch on **Secure pickup** on the workspace's **Settings** tab and set the activity's **Type** to **Kids' check-in**.

## Small groups, classes and members-only attendance

**Good for:** home groups, Bible studies, choir, classes, staff meetings: people who belong, checking in with one tap.

1. Add a workspace from the **Small groups** ready-made program, or the **General attendance** type.
2. On the workspace's **Settings** tab, choose **Who can use its links**: **Signed-in site members**, or **Invited people only** so only people with a role in this workspace can check in.
3. Add one activity per group, each weekly on its own day, with its own QR code.
4. Add the group's members on the **People** tab, or share the **Workspace link and QR code** (on the workspace's **Settings** tab, or `[checkmate_qr link="workspace" id="3"]` on a page). It opens the workspace in the app; people who are not signed in sign in or create their account first.

The **Dashboard** shows attendance per week and per group, and who came for the first time.

## Daycare, preschool, school class or club

**Good for:** a known list of children who come most days, with parents dropping off and picking up.

1. Add a workspace with the **Membership roster** type. It starts with **Check-in**, **Secure pickup** and **Rooms**.
2. Set **Who can use its links** to **Invited people only**.
3. Add each family ahead of time in **CheckMate → People → Add a household**, or invite parents on the workspace's **People** tab with the **Member** role so they add their own children.
4. Add a weekly activity for each day you meet (for example Monday to Friday, each repeating weekly), or one activity per class.
5. Put a [staff station](#a-tablet-at-the-welcome-desk-or-a-self-check-in-kiosk) at the door, and consider [card numbers](#numbered-cards-at-the-check-in-table) if you hand out tags.

Parents check in with their family code or from their phone, and the pickup list (and **Not allowed to pick up**) protects every pickup. Set a **Time limit for children** on the activity (for example 120 minutes) and Who's here flags any child still here too long; teachers can send a **Today's report** with notes on meals, naps and mood. Each room's [class roster](admins.md#class-rosters) shows who is enrolled and coming, who hasn't been seen lately and who has aged out, and grades move up each school year on their own.

## Several organizations with their own admins

**Good for:** one website that serves a church, its preschool and its youth ministry, or a network of campuses, where each group should run its own programs without seeing the others'.

1. In **CheckMate → Settings → General**, tick **Organizations: This site hosts more than one organization**. Existing workspaces go into the main organization.
2. Go to **CheckMate → Organizations**. Add each organization and its **admins**. Organization admins create and run their own organization's workspaces, approve its drafts and can have their own [branding](#your-logo-and-colors).
3. Each organization's admins add workspaces under it as usual.

![Settings, General tab: Organizations and Self-serve workspaces](images/admin-settings-options.png)

**Privacy between groups.** Workspaces are private to their members. A WordPress Administrator or CheckMate Manager who is not a member sees only a workspace's name, owner and status. Looking inside takes **emergency access** with a reason that the owner is told about, view-only for one hour and fully logged; tick **A second admin must approve emergency access** to need two admins. See [Oversight](admins.md#11-oversight-site-admins) and [Who sees what](../AUDIENCES.md).

## Members start their own workspaces

**Good for:** letting a member run a potluck sign-up, a meal train or a carpool without asking the office.

1. In **CheckMate → Settings → General**, tick **Self-serve workspaces: Any signed-in user can start a workspace as a draft**, and set the most workspaces per person.
2. Members then see **New workspace** on the app's Home and pick a type, such as **Sign-up sheet**.
3. Drafts can be opened only by signed-in people, with secure pickup, rooms and labels off, until an Administrator, CheckMate Manager or organization admin approves them. The app's Home says how many are waiting, and **Waiting for approval** has an **Approve** button.

The member owns their workspace and runs it from the app; they never need wp-admin. See [Workspaces](admins.md#2-workspaces).

---

## A tablet at the welcome desk, or a self-check-in kiosk

A **station** is a shared tablet that runs check-in without anyone's own account staying signed in on it.

| Kind | Use it for | Can check out? |
|---|---|---|
| **Staff station** | A welcome desk run by your team | Yes: by pickup code, from Who's here, or by card number |
| **Self check-in kiosk** | A tablet families use on their own | No: children leave through staff |

**Set it up**

1. On the tablet, sign in to the app as a Coordinator or Staff member and open **Station** → **Make this device a station**.
2. Choose the workspace and activity (or all of them), the kind of station, a name such as "Front door tablet", and a PIN to leave station mode.
3. Follow **Lock this tablet in the app (kiosk mode)**: **Guided Access** on iPad, **app pinning** on Android.
4. Tap **Make this device a station**. Your account is signed out of the tablet; the station keeps working on its own.

![A staff station's check-in screen: Check out, Who's here, a code box, Scan a pass and the guest form](images/station-checkin.png)

If a tablet is lost, **Revoke** it on the workspace's **Settings** tab and it stops at once. Labels print from the station after each check-in when the **Labels** module is on. See [Check-in stations and kiosks](stations.md) and [Stations: labels, passes, offline](../STATIONS.md).

## Numbered cards at the check-in table

**Good for:** churches that hand each family a numbered tag or card at drop-off and take it back at pickup.

1. On the workspace's **Settings** tab, tick the **Card numbers** module and save.
2. Choose whether a card number is **optional** or **required**, **numbers only** or **letters and numbers**, how long it can be, and whether **staff can check a child out with their card** instead of the pickup code.
3. At check-in, type the card number for each child (siblings can share a card). At pickup, staff type the number in **Check out by card** at the top of Who's here and tap **Find**.

<img src="images/member-card-checkin.png" alt="Checking in with a card number for each child" width="260">

Families can never check out with a card from their own phone, because card numbers are easy to guess. See [Checking children out](staff.md#checking-children-out).

## When the internet is unreliable

1. In **CheckMate → Settings → Check-in**, tick **Offline check-in: Stations keep checking people in when the site cannot be reached**, and read the yellow warning: the day's check-in list is then kept, encrypted, on stations and on the phones of people who run check-in. Members' phones never get it.
2. Set **Delete check-ins not yet sent after this many days**.
3. Open the app on each station while online at the start of the day, so it says **Ready for offline check-in**.

Offline, a station checks people in by family code and (on a staff station) out by pickup code. New families and guests wait for the connection. When it is back, what was done offline is sent and then deleted from the tablet. See [When the internet goes down](../STATIONS.md#when-the-internet-goes-down).

![Settings: Offline check-in with its warning, and Photos](images/admin-settings-offline.png)

## Name labels for children who want stickers

CheckMate is paperless by default, but a church that wants stickers turns on the **Labels** module on the workspace's **Settings** tab. After each check-in, **Print labels** shows each child's label (name, room, allergies, pickup code) and the parent's pickup stub, with a **Print** button. Each station picks its label size (DYMO 30334 or 30252, 4 × 2 inch Zebra or Rollo, Brother QL 62 mm or 29 mm) and can print after every check-in. With the free QZ Tray app on the station computer, labels go straight to the printer with no print dialog. See [Print name labels](stations.md#print-name-labels).

## Screening questions and photos

All three are optional, and all are off until you switch them on.

- **Screening questions** (on the activity): up to 10 yes or no questions, such as "Has anyone had a fever in the last 24 hours?". If an answer needs attention, the family is asked to see a staff member, and staff decide whether to let them in. Only the result is kept, never the answers, and it is cleared after the number of days set in **Settings → Privacy and data → Screening answers**. Tick **Use the sample questions** under the box to start from two common health questions and edit them.
- **Permission slip** (on the activity): the text parents agree to, such as "I give permission for my child to join the trip to the park". The first time each child checks in to that activity, the parent reads it on their phone, ticks that they agree and types their name to sign. One signature covers the child for as long as the text stays the same; change the text and parents sign again. Who's here shows who signed each child, and **No permission slip** in red for a child checked in without one. Staff at a station can check a child in without it (a paper slip, or a call to the parent), which the workspace **Log** records. Tick **Use the sample permission slip** under the box to start from a ready-made slip and edit it.
- **Photos** (in **Settings**): families add photos of their children and of the people who may, or may not, pick them up, in **My household**. Staff see them on Who's here only while that family has someone checked in, to match a child with the adult collecting them. Photos are kept outside the media library and never appear in downloads, labels or emails.

---

## Keep the app off your public website: QR codes only

**Good for:** churches whose website is public but whose check-in should be reachable only by people who were at church, got an invite or scanned a code.

1. In **CheckMate → Settings → Accounts**, tick **QR codes only**. (The setup wizard ticks it for you the first time.)
2. Print the **Sign in** and **Create an account** QR codes from the top of Settings, or put them on a members-only page with `[checkmate_qr link="signin"]` and `[checkmate_qr link="signup"]`.

The plain addresses of the app and the sign-in page then show "page not found". People get in through a sign-in or sign-up QR code, an activity's QR code, a workspace link or invite, or a link in an email from CheckMate, and their phone keeps a pass for a year. **Make new sign-in and sign-up links** retires old codes at once. For more protection on sign-ups, add a free Cloudflare Turnstile key under **Spam check on sign-ups**. See [Sign-in and sign-up QR codes](admins.md#sign-in-and-sign-up-qr-codes-and-qr-codes-only).

## Continue with Google

Let people sign in with their Google account instead of an emailed code.

1. In Google Cloud Console, open **APIs & Services → Credentials** and create an **OAuth client ID** of type **Web application**.
2. Under **Authorized redirect URIs**, paste the address CheckMate shows next to **Continue with Google** (use **Copy**). It must match exactly: https, www or no www, and the slash at the end.
3. Paste the **client ID** and **client secret** into **CheckMate → Settings → Accounts** and save.

![Settings: Continue with Google, with the redirect URI, Copy and the steps](images/admin-settings-google.png)

A Google account whose email matches an existing account is linked to it. If Google says **Error 400: redirect_uri_mismatch**, the address in Google Cloud Console differs from the one CheckMate shows.

## Notifications, email and text messages (Twilio or Telnyx)

CheckMate sends pickup codes, check-in confirmations, registration messages and volunteer reminders in this order:

1. **App notifications**, on every phone where the person turned them on in the app (a card on **Home**, or **Account → Notifications**). They need nothing from you: your site makes its own key, with no account at Google or Apple. On iPhone and iPad, notifications work only once the app is added to the Home Screen. See [Notifications on your phone](families.md#notifications-on-your-phone).
2. **Email**, for people without notifications. Use an SMTP plugin so your site's email is delivered reliably.
3. **Text messages**, optional, for people who chose texts.

To send texts, choose **Twilio** or **Telnyx** under **CheckMate → Settings → Messages** and enter its details (Twilio: Account SID, Auth Token and number; Telnyx: API key and number with a messaging profile). Telnyx usually costs about half what Twilio does per text. In the US, either needs carrier registration (10DLC) or a toll-free number before texts are delivered.

![Settings: App notifications on, and Text messages with Telnyx chosen](images/admin-settings-messages.png)

## Urgent messages in an emergency

Coordinators and workspace admins can reach the families of everyone checked in, in a few taps: **Urgent message to families** on the Coordinator screen or Who's here, choose an activity, one room or the whole workspace, start from **Lockdown**, **Severe weather**, **Please come now** or **All clear**, review and **Send now**. It goes by app notification, email and text (when texts are set up), and as a red banner in the app; you then see who it reached. See [Urgent message to families](staff.md#urgent-message-to-families).

To let another role send them, tick **Send urgent messages to families of everyone checked in** for that role on the workspace's **Roles** tab.

## Messages with families and the team

For everyday notes that aren't emergencies, keep the **Messages with families** module on (it is on for every type that checks people in). Each family has one lasting conversation with the program, shared by its staff and leaders:

1. Staff tap **Message parent** on Who's here, or **Message** on People, Registrations or the volunteer schedule. Families get it by app notification, email or text, and reply in the app, even signed out, from the **Reply in the app** link.
2. Families, registrants and volunteers can write first with **Message the organizers**.
3. Coordinators send a **group message** to the families of everyone checked in, everyone registered, the volunteers on the schedule, every family of the workspace, or the team. Each family gets it privately, and the sender sees who read it and who replied.
4. The **team chat** is one conversation per workspace for its owner, coordinators, staff and volunteers. Families never see it.

To let a role send group messages, tick **Send group messages** for it on the **Roles** tab. When texts aren't set up, staff who may see contact details can **Text from my phone**. See [Messages](staff.md#messages) and, for families, [Messages](families.md#messages).

---

## Your logo and colors

Under **CheckMate → Settings → Branding**, choose **CheckMate blue**, **Use this website's logo and colors**, or **Choose a logo and colors**. The app, check-in and sign-up pages, the account page, stations and CheckMate's emails all follow it. Check in always stays green and check out yellow, and CheckMate keeps text readable on any color. With organizations on, each organization can have its own. See [Branding](admins.md#branding-your-logo-and-colors).

![The same screens with the website's logo and color, and with a chosen logo and color](images/branding-examples.png)

Each person can also pick **Light**, **Dark** or **System** under **Appearance** at the bottom of the app's **Menu**.

## Moving to a new website

Coming from Planning Center or Breeze? A workspace's **Import** tab can bring your families in once a day, and send check-ins back to Breeze. See [Sync with Planning Center or Breeze](admins.md#sync-with-planning-center-or-breeze).

When CheckMate moves to another WordPress site, use **CheckMate → Move to a new site** on the old site to download one file (with families, if you tick **Include families**), then import it from the new site's setup wizard. Secret links, stations, Google, text and printer settings don't move, so print new posters and set those up again; every family gets a new family code by email. See [Move CheckMate to a new website](admins.md#move-checkmate-to-a-new-website).

## Train your team with practice mode

Before your first real Sunday, a workspace admin or coordinator opens **Home → Practice check-in** and presses **Start practice for** the workspace. The team gets a private copy of the workspace with six sample families and an activity open every day, and a guide of things to try: family codes, an allergy, a pickup code, a not-allowed pickup, guests, and a practice station. Nothing is emailed or texted, and nothing shows in real reports. **End practice and delete it** removes it all. See [Practice before a real Sunday](staff.md#practice-before-a-real-sunday).

<img src="images/staff-practice-guide.png" alt="The practice guide in the app" width="260">

## Dashboards, reports and downloads

- Each workspace's **Dashboard** (in the app and in wp-admin) shows check-ins, people, first-time guests and the average per session, a chart per week, each room's busiest session against its capacity, and how people checked in.
- It also lists first-time guests with who came back, people **not seen lately**, each with a follow-up status and note, and the **headcounts** taken without names.
- **Download** gives attendance as a CSV. Phone and email columns are included only for roles with **See contact details**, and each download is logged.
- **CheckMate → Reports** totals every workspace you oversee, with numbers only.
- **CheckMate → People → Export CSV** downloads households' contact details.

See [Dashboard and reports](admins.md#9-dashboard-and-reports).

## Spanish and other languages

CheckMate follows the site language in **Settings → General → Site Language**: English, Spanish (Spain, **es_ES**) or Spanish (Mexico and Latin America, **es_MX**). The app, check-in and sign-up pages, emails, texts and wp-admin screens all switch. To add another language, translate `languages/checkmate-checkin.pot` with a plugin such as Loco Translate, or with Poedit.

<img src="images/staff-coordinator-es.png" alt="The Coordinator screen in Spanish" width="260"> <img src="images/member-household-es.png" alt="Mi familia: the household screen in Spanish" width="260">

---

## A checklist for every program

Before the first real day:

- [ ] The site uses **HTTPS** and its time zone (**Settings → General**) is your own, not UTC: weekly activities open at the site's local time.
- [ ] Email from the site arrives (try **I'm new** with your own email). Add an SMTP plugin if it does not.
- [ ] The workspace's **Who can use its links** and **Modules** fit the program.
- [ ] Each activity is **Open**, on the right day and times, with the check-in rules you want.
- [ ] Your team has their roles, and has tried [practice mode](#train-your-team-with-practice-mode).
- [ ] QR codes are printed or ready on a screen, and stations are set up and locked.
- [ ] You checked in your own family once, start to finish, and checked them out.

---

Next: [Setting up and running CheckMate](admins.md) · [Running check-in](staff.md) · [Check-in stations and kiosks](stations.md) · [For families and members](families.md) · [Back to the guide](README.md)
