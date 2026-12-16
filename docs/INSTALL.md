# Installing CheckMate

This guide takes a WordPress site from no CheckMate to a working check-in QR code. It takes about 15 minutes. To give members their own page afterwards, continue with [Member access](MEMBER-ACCESS.md).

## Before you start

| You need | Why |
|---|---|
| WordPress 6.4 or later | Minimum supported version |
| PHP 7.4 or later (8.x recommended) | Minimum supported version |
| An administrator account | To install and set up the plugin |
| HTTPS on the site | Phones need it to use the camera, install the app and keep sign-ins safe |
| Pretty permalinks (anything but "Plain") | For short check-in addresses like `/checkmate/<key>/`. With Plain, CheckMate falls back to `?chkm_key=<key>` |
| Working email from the site | Registration confirmations and, later, sign-up verification. An SMTP plugin is recommended on most hosts |
| Optional: a Twilio or Telnyx account | To send confirmations and pickup codes by text message to people without app notifications |
| Optional: a Stripe or PayPal business account | To take payments for paid events at registration. Without one, an activity can link to any payment or giving page and staff tick **Paid** |
| Optional: Planning Center or Breeze | To bring families in every day (and, for Breeze, send check-ins back) instead of importing a spreadsheet |

Take a backup of the site first, as with any plugin.

## Steps

```mermaid
flowchart TD
    A["1. Download checkmate-checkin.zip"] --> B["2. Upload and activate in Plugins"]
    B --> C["3. Check permalinks"]
    C --> D["4. CheckMate → Settings:<br/>organization name, texts"]
    D --> E["5. Set up workspaces and people"]
    E --> F["6. Add an activity and print its QR code"]
    F --> G["7. Test with a phone"]
    G --> H["8. Give members their page<br/>(Member access guide)"]
```

### 1. Download the plugin

Download `checkmate-checkin.zip` from the newest release on [GitHub](https://github.com/qrussell/checkmate-checkin/releases). Until 0.1.0 is out, that is a preview (marked Pre-release), best tried on a test or staging site first. Use the asset named `checkmate-checkin.zip`, not the "Source code" archives.

CheckMate has not had its first public release yet. Until it does, ask the maintainer for a preview zip.

### 2. Install and activate

1. In wp-admin, go to **Plugins → Add New Plugin → Upload Plugin**.
2. Choose `checkmate-checkin.zip`, then **Install Now**, then **Activate**.

Without upload rights (some managed hosts), unzip the file and copy the `checkmate-checkin` folder into `wp-content/plugins/` over SFTP, then activate it on the Plugins screen.

Activation creates the CheckMate database tables, the CheckMate Manager and CheckMate Member roles, and the site's secret front door key. A **CheckMate** menu appears in wp-admin.

On a new site, WordPress then opens the **setup wizard** (CheckMate → Setup): your church's name and look, who can join, a ready-made program such as Sunday kids with its rooms and times, invites for your team, and the QR code to share. It covers steps 4 to 6 below in a few minutes; see [The setup wizard](guide/admins.md#start-here-the-setup-wizard). The steps below are there for everything else, and for sites set up by hand.

### 3. Check permalinks

Go to **Settings → Permalinks**. If the structure is Plain, consider choosing Post name. Either way, click **Save Changes** once: it refreshes WordPress' address rules, which fixes a "Page not found" on a QR code address.

### 4. Basic settings

Go to **CheckMate → Settings**:

- **Main organization name** and **kind of organization**: shown on check-in pages and printed signs.
- **Organizations**: leave off unless separate groups need separate admins (see [Organizations](DESIGN.md#organizations-optional)). Turning it on adds CheckMate → Organizations and puts every existing workspace into the main organization.
- **Self-serve workspaces**: leave off unless members should be able to start their own workspaces. When on, each member may start up to the limit you set (2 by default), and each one stays a draft until an Administrator, a CheckMate Manager or an organization admin approves it (see [Draft workspaces](DESIGN.md#draft-workspaces-and-approval)).
- **Sign-up**: Open (default; people confirm their email with a 6-digit code), Needs approval, or Invite only. The account page is at `/checkmate/account/`.
- **Google sign-in** (optional): in Google Cloud Console, under **APIs & Services → [Credentials](https://console.cloud.google.com/apis/credentials)** (the settings box links there), create an OAuth client ID of type **Web application**. Copy the redirect URI shown under **Continue with Google** (with the **Copy** button) into **Authorized redirect URIs** exactly as shown, including https, www or no www, and the slash at the end, then paste the client ID and secret into CheckMate. Google only accepts https addresses on a public domain, and CheckMate warns you when the site's address won't work. If Google shows **Error 400: redirect_uri_mismatch**, the two addresses differ; Google can also take a few minutes to apply a change.
- **Emergency access second approval** (optional, off by default): makes an admin's emergency access to a workspace wait for a second admin. Changing it emails every Administrator and CheckMate Manager.
- **Text messages**: leave Off to use app notifications and email only, or choose Twilio (Account SID, Auth Token and number) or Telnyx (API key and number) to send from.
- **Online payments** (optional): choose the currency, then paste a Stripe secret key (and its webhook signing secret, for the address shown) and/or a PayPal client ID and secret. Try Stripe's `sk_test_` key or PayPal's **Sandbox** first. People pay on Stripe's or PayPal's own page; card numbers never reach your site. See [Online payments](guide/admins.md#online-payments-stripe-and-paypal).
- **When the plugin is deleted**: leave unticked so records survive a reinstall. Tick it and **Also delete the accounts that only have CheckMate roles** to remove CheckMate completely (see below).
- **Front door QR code**: one code that lists every open activity. Print it for a permanent sign. Keep the address off public web pages, since it contains a secret key.

### 5. Workspaces and people

Each program gets a workspace (see the [design overview](DESIGN.md#workspaces)).

1. Go to **CheckMate → Workspaces** and add one, choosing the type closest to the program (Kids check-in, Event registration, Volunteer management...). Sites upgraded from an earlier preview already have workspaces made from their events: review their names and colors.
2. In the workspace's **People** tab, add the people who run it and give each a role: Workspace admin, Coordinator, Staff or Volunteer.
3. Give anyone who should oversee CheckMate across the whole site **CheckMate access: Manager** under **Users → Edit user** (the field sits beside the WordPress role and never changes it). It carries no WordPress admin rights, so a ministry director or office manager can run CheckMate without being able to change the website. Do **not** make people WordPress Administrators just so they can run CheckMate. If someone also needs to edit the website, give them the WordPress role for that (Editor, for example) and their CheckMate access separately; see [Two separate layers](DESIGN.md#two-separate-layers).

Workspaces are private to their members: the person who creates a workspace owns it, and a WordPress Administrator sees what is inside only if they are a member of it. If you create workspaces for others while setting up, transfer each one to the person who will run it. Workspaces from an earlier preview are owned by their Workspace admin, or else by the first Administrator.
4. Members create their own accounts on CheckMate's account page, so leave WordPress' **Anyone can register** setting off. Choose the sign-up mode under CheckMate → Settings instead (step 4 above and [Member access](MEMBER-ACCESS.md)).

Households live in **CheckMate → People**, shared by every workspace. Administrators and CheckMate Managers can add families there ahead of time, and export contact details as CSV. It shows each admin only the households of workspaces they belong to, and the ones they added.

Workspace admins and coordinators don't need that screen: each workspace's **Families** tab, in the app and in wp-admin, lists every family tied to it (they signed up, checked in, registered, were imported or a parent has a role there), with search, **Download CSV** and **Message**.

### 6. Add an activity and its QR code

Go to **CheckMate → Activities** and add an activity (an event) to the workspace: its time, place, capacity and status. Its screen shows the private check-in address and QR code: download it as PNG or SVG, or print a sign. Turn on registration to get a separate sign-up link, or put the form on any page with `[checkmate_register event="ID"]`.

### 7. Kids and volunteers (optional)

Switch modules on or off in the workspace's **Settings** tab.

- **Weekly activities:** tick **Repeats: Every week** on an activity, so Sunday school is one activity with one QR code. Check-ins are counted per Sunday.
- **Rooms:** in the workspace's **Rooms** tab, add rooms from youngest to oldest with their ages or grades and capacity. Families add each child's date of birth or grade under My household (or you do it in CheckMate → People); guests give a date of birth on the guest form. At check-in each child gets a suggested class (last week's room if they still fit it, else the first that fits), which families and staff can change. Each room keeps a **Class roster** of the children who come, who hasn't been seen lately and who has aged out. Grades move up once a year on the date under **CheckMate → Settings → New school year** (August 1 by default).
- **Alerts and pickup:** families add alerts such as allergies, and the people who must not pick their children up, under My household. Staff see both on Who's here.
- **Labels:** with the labels module on, stations print a name label and parent stub after each check-in. Set the printer to 2.25 x 1.25 inch labels.
- **Volunteers:** open an activity under **CheckMate → Activities**, add its positions under **Volunteers**, then pick a date and schedule people. Give volunteers a role that includes "See own shifts". WordPress sends reminders with its own scheduler, which on a quiet site only runs when someone visits: set up a real server cron if reminders must go out on time.
- **Offline check-in:** under **CheckMate → Settings**, tick **Offline check-in** only if stations must keep working when the site cannot be reached, and read the warning first: the day's check-in list is then kept, encrypted, on stations and on the phones of people who run check-in.

### 8. Test with a phone

1. Scan the activity's QR code with a phone that is **not** signed in, and check in as a guest.
2. Sign in as a test member, scan again, and check in their household.
3. For a Kids check-in activity, check a child out with the pickup code, and confirm a wrong code is refused.
4. As a coordinator, open **Who's here** from the check-in page.

### 9. Give members a home page

Members sign in at `/checkmate/account/`. Add it and a My family page (`[checkmate_household]`) to the site menu, or, to keep CheckMate off the public site, turn on **QR codes only** and hand out the sign-in and sign-up QR codes instead (`[checkmate_qr]`). Follow [Member access](MEMBER-ACCESS.md).

## Updates

CheckMate updates itself like any plugin: when a new release is published, it appears on the **Plugins** and **Dashboard → Updates** screens, and can be updated with one click or set to auto-update. Database changes run automatically after an update. WordPress checks for updates up to every 12 hours.

## Troubleshooting

| Problem | Fix |
|---|---|
| QR code opens "Page not found" | Settings → Permalinks → Save Changes. Check a security plugin is not blocking `/checkmate/` addresses |
| Camera or install prompts do not appear on phones | The site must use HTTPS |
| Phones can't turn on app notifications, or never get them | The site must use HTTPS, and on iPhone the app must be added to the Home Screen and opened from there. Open `https://<your site>/checkmate/app/sw/` in a browser: it should show JavaScript, not "Page not found" (if it doesn't, Settings → Permalinks → Save Changes, and check a security or caching plugin isn't blocking it). Hosts that answer every `.js` address themselves, such as GoDaddy Managed WordPress, need 0.1.0-beta.16 or later; after updating, phones turn notifications on again under **Notifications**. **Notifications → My devices** shows why the last one failed |
| Confirmation emails never arrive | Install an SMTP plugin and send a test email; check spam folders |
| Texts are not sent | Check the Twilio or Telnyx details and account balance, and that your number is registered (10DLC or toll-free in the US); numbers must include the country code |
| A page shows another person's data, or stale data | Exclude `/checkmate/` and pages with CheckMate shortcodes from page caching |
| Staff cannot see the CheckMate menu | Give them a workspace role that includes setup permissions (Coordinator or Workspace admin) |
| Shift reminders arrive late or not at all | WordPress' scheduler runs on visits: set up a real server cron that calls `wp-cron.php` |
| A station shows "no check-in list saved" when offline | Offline check-in must be on in Settings, and the station must have opened the app online that day |

Still stuck? See [Reporting issues](CONTRIBUTING.md#reporting-a-bug).

## Uninstalling

Deactivating keeps everything. What deleting the plugin (Plugins → Delete) removes depends on two boxes under CheckMate → Settings → **When the plugin is deleted**:

| | Removed |
|---|---|
| Always | The CheckMate roles and capabilities, the secret keys and stored credentials (Google, texts, Turnstile, app notifications, QZ Tray), phones registered for notifications, and every scheduled job. People left with no role become Subscribers. |
| **Delete all CheckMate data** ticked | Also every CheckMate table (organizations, workspaces, activities, registrations, households, members, attendance, messages, the change log), every CheckMate setting and saved value on the site and on user accounts, member photos, home screen icons, and the logos CheckMate uploaded or points to, unless the rest of the site uses them (site logo or icon, a featured image, an image in a page). |
| **Also delete the accounts that only have CheckMate roles** ticked too | Also the WordPress accounts whose only roles are CheckMate Member or CheckMate Manager, and sign-ups still waiting for approval. Anyone with another role (Administrator, Editor, Subscriber, a role from another plugin) is kept and loses only their CheckMate role and data. Posts written by a deleted account go to the administrator who deletes the plugin. On multisite, people are only removed from that site. |

Pages you made that hold CheckMate shortcodes are your content and stay. Accounts that an earlier CheckMate version already turned into Subscribers can't be told apart from other Subscribers, so they stay. Nothing here can be undone: to keep your setup and families, download them first under CheckMate → Move to a new site.
