# Check-in stations and kiosks

A station is a shared tablet (or phone) at the door that runs check-in without anyone's account. People who run check-in set one up in the CheckMate app.

## Two kinds of station

| Kind | What it does | Use it for |
|---|---|---|
| Staff station | Checks people in and out, shows Who's here and, if the person who set it up may see them, notes for staff | A volunteer at the welcome desk |
| Self check-in kiosk | Families check themselves in with their household code or as guests. It never checks anyone out | A tablet on a stand that families use on their own |

A station can be for one activity, or for every open activity of its workspace (it then asks which one).

## Set one up

1. On the tablet, open the app (`/checkmate/app/`, or your `[checkmate_app]` page) and sign in as someone who may run a check-in station.
2. Add the app to the home screen, so it opens full screen: the **Install the app** card shows how (on Android tap **Install**; on iPad, in Safari, tap **Share**, then **Add to Home Screen**). Once the tablet is a station the card no longer shows.
3. Open **Station**, then **Make this device a station**. Choose the workspace, the activity (or any open activity), the kind of station, a name such as "Front door tablet", and a PIN of 4 to 8 digits.
4. You are signed out on that tablet, and it shows the station's check-in screen.

To end a station, tap its name at the top of the screen and type the PIN. Five wrong PINs lock it for 15 minutes. A workspace admin, or a site admin, can also revoke it at any time from the workspace's **Settings** or **Oversight** tab in wp-admin, for example when a tablet is lost. Stations, and ending or revoking them, are kept in the workspace's Log.

## Labels and passes

With the workspace's labels module on, a station shows **Print labels** after each check-in: a preview of a name label for each child, with their room, alerts and pickup code, and a parent stub with the pickup code, drawn exactly as they will print. Private notes never print. Each station chooses its label size (DYMO, Brother QL, Zebra and Rollo sizes) and how it prints: the browser's print dialog, which Chrome's kiosk printing skips, or QZ Tray, which prints silently to a printer chosen in CheckMate. A station can also print labels right after each check-in. Setup steps: [Print name labels](guide/stations.md#print-name-labels).

Members can show **My pass** from their app. On tablets whose browser can read QR codes (Chrome on Android), the check-in screen shows **Scan a pass**, which opens the camera and fills in the household code. On iPad, type the code shown under the QR code.

## When the internet goes down

If an Administrator has turned on **Offline check-in** under CheckMate → Settings, a station keeps working without the site:

1. Open the app on the station while online at the start of the day. It saves today's check-in list (encrypted) and says "Ready for offline check-in".
2. If the site cannot be reached, the app opens its **Offline check-in** screen: type a household code to check people in, and (on a staff station) a pickup code to check children out. New families and guests have to wait for the connection.
3. When the connection is back, open the app: what was done offline is sent and then deleted from the tablet. A staff member who is signed in, or the station itself, has to send it; if the sign-in has lapsed, sign in again.

If the activity asks screening questions, the offline screen asks them too. On a kiosk, an answer that needs attention sends the family to a staff member; on a staff station, staff tick that they spoke with them to let them in.

The list is deleted at the end of the day, when the device signs out, and after the number of days set in Settings. A member's phone never gets one.

## Keep the screen on and the tablet in the app

While a device is a station, the app asks the tablet to keep its screen on (the browser's screen wake lock), so it never goes dark or needs unlocking between families. This works in current versions of Chrome on Android and Safari on iPad, as long as the app is the screen showing. If the tablet is switched to another app, or its screen is turned off, the lock is asked for again when the app comes back.

A web page cannot stop people from leaving it, or change the tablet's own lock settings, so set the tablet up as well:

**iPad: Guided Access**

1. Go to **Settings → Accessibility → Guided Access** and turn it on. Set a passcode that only staff know.
2. In the same screen, set **Display Auto-Lock** to **Never**.
3. Open the CheckMate app and triple-click the top (or Home) button, then tap **Start**. The iPad now stays in the app.
4. To leave, triple-click again, type the Guided Access passcode and tap **End**.

**Android: app pinning**

1. Go to **Settings → Security** (on some tablets **Security & privacy → More security settings**) and turn on **App pinning** (also called screen pinning or Pin app). Turn on asking for the PIN before unpinning.
2. Under **Settings → Display → Screen timeout**, choose the longest time.
3. Open the CheckMate app, open the recent apps screen, tap the app's icon and choose **Pin**.
4. To leave, touch and hold **Back** and **Recent apps** together (or swipe up and hold, with gesture navigation), then unlock the tablet.

The app shows these steps for the tablet it is on: under **Make this device a station**, and again on the station's screen right after it starts.

**A tablet that starts in CheckMate even after a restart**

Guided Access and app pinning end when the tablet restarts. For a tablet that always opens in CheckMate, use a device management tool: **Single App Mode** on iPad (set up with Apple Configurator or a mobile device management service), or a kiosk app such as Fully Kiosk Browser, or a managed device's kiosk mode, on Android. Point it at the app's address.

**Both**

- Keep the tablet plugged in. A screen that stays on uses the battery quickly.
- Use a stand or a case that covers the power button, for a self check-in kiosk.
- The station's PIN and the Guided Access or pinning PIN are different: the first ends station mode in CheckMate, the second lets someone leave the app on the tablet.
