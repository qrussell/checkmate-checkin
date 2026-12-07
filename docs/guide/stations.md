# Check-in stations and kiosks

A station is a shared tablet (or phone) at the door that runs check-in without anyone's account staying signed in on it. Anyone whose role lets them run check-in can set one up in a couple of minutes. For the background (labels, passes, offline use) see [Check-in stations](../STATIONS.md).

**On this page:** [Two kinds of station](#two-kinds-of-station) · [Set up a station](#set-up-a-station) · [Lock the tablet in the app](#lock-the-tablet-in-the-app) · [Using a station](#using-a-station) · [Leave station mode](#leave-station-mode) · [If a tablet is lost](#if-a-tablet-is-lost)

## Two kinds of station

| Kind | What it does | Use it for |
|---|---|---|
| **Staff station** | Checks people in and out, shows Who's here, and alerts and notes for staff | A volunteer at the welcome desk or a classroom door |
| **Self check-in kiosk** | Families check themselves in with their household code, their pass or the guest form. It never checks anyone out | A tablet on a stand that families use on their own |

A station can serve one activity, or every open activity of its workspace (it then asks which one).

## Set up a station

You need: the tablet, its charger, and your own CheckMate sign-in.

1. On the tablet, open the app (`your-site/checkmate/app/`) and sign in.
2. Add the app to the home screen so it opens full screen. The **Install the app** card shows how: on Android tap **Install**; on iPad, in Safari, tap **Share**, then **Add to Home Screen**. Once the tablet is a station the card no longer shows. Open it from the new icon.
3. Tap **Station** in the menu at the bottom, then **Make this device a station**.
4. Fill in the form:

   ![Make this device a station: workspace, activity, kind of station, name and PIN](images/station-setup-form.png)

   - **Workspace** and **Activity** (or **Any open activity of the workspace**).
   - **Kind of station**: staff station or self check-in kiosk.
   - **Name of this station**, such as "Front door tablet". It shows at the top of the screen and in the workspace's list of stations.
   - **PIN to leave station mode**: 4 to 8 digits that only staff know. Type it twice.

5. Tap **Make this device a station**. You are signed out on the tablet, and it shows the station's check-in screen with "This device is a station now. Nobody is signed in on it."

## Lock the tablet in the app

While it is a station, the app keeps the tablet's screen on. A web page can't stop people from switching apps, though, so lock the tablet in the app as well. The app shows these steps for the tablet it is on, under **Lock this tablet in the app (kiosk mode)**, both on the setup form and right after the station starts.

![The lock-down steps shown in the app on an iPad](images/station-lockdown-steps.png)

### iPad or iPhone: Guided Access

1. Open **Settings → Accessibility → Guided Access** and turn it on.
2. Tap **Passcode Settings** and set a passcode that only staff know.
3. In the same Guided Access screen, set **Display Auto-Lock** to **Never**.
4. Come back to the CheckMate app, triple-click the top button (or the Home button) and tap **Start**.
5. To leave: triple-click again, type the Guided Access passcode and tap **End**.

### Android: app pinning

1. Open **Settings → Security** (on some tablets **Security and privacy → More security settings**) and turn on **App pinning** (also called Screen pinning or Pin app).
2. Turn on asking for the PIN, pattern or password before unpinning.
3. In **Settings → Display**, set **Screen timeout** to the longest time.
4. Come back to the CheckMate app, open the recent apps screen, tap the app's icon at the top of its card and tap **Pin**.
5. To leave: touch and hold **Back** and **Recent apps** together (or swipe up and hold, with gesture navigation), then unlock the tablet.

### Good to know

- Keep the tablet plugged in. A screen that stays on uses the battery quickly.
- For a self check-in kiosk, use a stand or case that covers the power button.
- The **station PIN** ends station mode in CheckMate. The **Guided Access passcode or unpinning PIN** lets someone leave the app on the tablet. They are different; you can use different numbers.
- Guided Access and app pinning end when the tablet restarts. For a tablet that always starts in CheckMate, use **Single App Mode** on iPad (with Apple Configurator or a device management service), or a kiosk app such as Fully Kiosk Browser on Android, pointed at the app's address.

## Using a station

![A staff station's check-in screen: Have a code?, Scan a pass, and the guest form](images/station-checkin.png)

The station's name shows at the top right. Families:

- type their **household code** (or a registration **confirmation code**) and tap **Continue**, then tick who is checking in and type their name;
- tap **Scan a pass** and hold up the QR code from their app's **My pass** (on tablets whose browser can read QR codes, such as Chrome on Android; on iPad they type the code under the QR code instead);
- or, if they are new, fill in **New here? Check in as a guest** with the children's names, their own name and mobile phone.

A kids' check-in gives the family a **pickup code**. On a staff station, typing that pickup code in the same box starts the check-out (see [Checking children out](staff.md#checking-children-out)). A staff station also has a **Who's here** link at the bottom.

A self check-in kiosk shows the same check-in screen but never checks anyone out.

![A self check-in kiosk named Lobby kiosk, just after it was set up](images/station-kiosk.png)

If the workspace's labels module is on, a station shows **Print labels** after each check-in: a name label for each child with their room, alerts and pickup code, and a parent stub with the pickup code. Use 2.25 x 1.25 inch labels.

## Leave station mode

Tap the station's name at the top right, type the PIN and tap **Leave station mode**. Five wrong PINs lock it for 15 minutes.

![Leave station mode: type the PIN](images/station-exit.png)

If Guided Access or app pinning is on, end that first (see above).

## If a tablet is lost

A workspace admin can end any station at once from the workspace's **Settings** tab in wp-admin, under **Check-in stations**: click **Revoke**. A site admin can do the same from the **Oversight** tab. The tablet then stops working as a station. Setting up, ending and revoking stations are all kept in the workspace's Log.

---

Next: [Running check-in](staff.md) · [For families and members](families.md) · [Back to the guide](README.md)
