# Check-in stations and kiosks

A station is a shared tablet (or phone) at the door that runs check-in without anyone's account staying signed in on it. Anyone whose role lets them run check-in can set one up in a couple of minutes. For the background (labels, passes, offline use) see [Check-in stations](../STATIONS.md).

**On this page:** [Two kinds of station](#two-kinds-of-station) · [Set up a station](#set-up-a-station) · [Lock the tablet in the app](#lock-the-tablet-in-the-app) · [Using a station](#using-a-station) · [Print name labels](#print-name-labels) · [Leave station mode](#leave-station-mode) · [If a tablet is lost](#if-a-tablet-is-lost)

## Two kinds of station

| Kind | What it does | Use it for |
|---|---|---|
| **Staff station** | Checks people in and out, shows Who's here, and alerts and notes for staff | A volunteer at the welcome desk or a classroom door |
| **Self check-in kiosk** | Families check themselves in with their family code, their pass or the guest form. It never checks anyone out | A tablet on a stand that families use on their own |

A station can serve one activity, or every open activity of its workspace (it then asks which one).

## Set up a station

You need: the tablet, its charger, and your own CheckMate sign-in.

1. On the tablet, open the app (`your-site/checkmate/app/`) and sign in.
2. Add the app to the home screen so it opens full screen. The **Install the app** card shows how: on Android tap **Install**; on iPad, in Safari, tap **Share**, then **Add to Home Screen**. Once the tablet is a station the card no longer shows. Open it from the new icon.
3. Tap **Station** (or **Today** in Serving mode) in the menu at the bottom, then **Make this device a station**.
4. Fill in the form:

   ![Make this device a station: workspace, activity, kind of station, name and PIN](images/station-setup-form.png)

   - **Workspace** and **Activity** (or **Any open activity of the workspace**).
   - **Kind of station**: staff station or self check-in kiosk.
   - **Where is this kiosk?**: **In the lobby**, or **At the door of** a room. At a room's door, children checked in there for that room count as received (In class) straight away; in the lobby they wait for the door scan when the activity requires it.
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

A self check-in kiosk also shows **Check in on your own phone** with a QR code. Families who don't want to wait scan it with their phone's camera and check in on their own phone, with no account. When the activity's door scan is required, their phone then shows a door code to show at the classroom door: staff scan it (or type the code under it) and tap **Verify and let in**. The door code works once, for that check-in only, and is not the kiosk's QR code or the pickup code, so a photo of either can't be used at the door. Families keep their pickup code for pick-up.

![A staff station's check-in screen: Have a code?, Scan a pass, and the guest form](images/station-checkin.png)

The station's name shows at the top right. Families:

- type their **family code** (or a registration **confirmation code**) and tap **Continue**, then tick who is checking in and type their name;
- tap **Scan a pass** and hold up the QR code from their app's **My pass** (works on Android, iPhone, iPad and Firefox; the tablet asks once for permission to use its camera);
- or hold the pass under a **barcode scanner**: any USB or Bluetooth scanner that reads QR codes (about $25) and types what it reads, plugged into or paired with the tablet. Nothing to set up: on a screen with **Scan**, a scan goes straight in and opens the family, faster than the camera and without camera permission;
- or, if they are new, fill in **New here? Check in as a guest** with the children's names, their own name and mobile phone.

A kids' check-in gives the family a **pickup code**. On a staff station, typing that pickup code in the same box starts the check-out (see [Checking children out](staff.md#checking-children-out)). A staff station also has a **Who's here** link at the bottom.

A self check-in kiosk shows the same check-in screen but never checks anyone out.

![A self check-in kiosk named Lobby kiosk, just after it was set up](images/station-kiosk.png)

If the workspace's labels module is on, a station shows **Print labels** after each check-in: a name label for each child with their room, alerts and pickup code, and a parent stub with the pickup code. Labels are optional: with the module off, check-in stays paperless. To set up a label printer, see [Print name labels](#print-name-labels) below.

## Print name labels

Turn on the **Labels** module on the workspace's **Settings** tab (the Kids check-in type has it on already). After each check-in, a staff station, a self check-in kiosk or anyone who runs check-in sees **Print labels**. It opens a preview of the labels, drawn exactly as they will print: a label for each child with their name, room, activity, date, alerts (in a black bar) and pickup code, and a pickup stub for the parent with the code only. Private notes never print.

![Print labels: a preview of each child's label and the parent's pickup stub, with Print and Back](images/station-labels-preview.png)

Tap **Print** to print them. Under **Printer setup for this device**, each station keeps its own choices in its browser:

- **Label size**: 2.25 × 1.25 in (DYMO 30334 and most name badge rolls, the default), 3.5 × 1.125 in (DYMO 30252), 4 × 2 in (Zebra, Rollo), and Brother 62 × 29 mm, 62 × 40 mm (62 mm continuous roll), 90 × 29 mm and 62 × 100 mm. The preview changes to match.
- **How this device prints**: the print dialog, or QZ Tray (see below).
- **Print labels right after each check-in on this device**: the labels print as soon as a family checks in, then the screen goes back to the check-in result.
- **Print a test label** prints a sample with the settings above.

![Printer setup for this device: label size, how it prints, the QZ Tray printer and certificate](images/station-label-printer.png)

### Set up the printer

The label printer is installed on the station computer like any printer, with the maker's driver: a **Brother QL** (QL-800, QL-820NWB, QL-1110NWB) or a **DYMO LabelWriter** (450, 550) is the usual choice. In the printer's own settings, set its paper size to your labels (for example 62 mm on a Brother QL, 30334 on a DYMO), and print a page from the driver to check it.

CheckMate then prints one of two ways.

### Way 1: Chrome kiosk printing (free, nothing to install)

Chrome can skip the print dialog and print straight to the computer's default printer.

1. Make the label printer the computer's **default printer**.
2. Start Chrome with kiosk printing turned on. On Windows, make a shortcut whose target is:

   ```
   "C:\Program Files\Google\Chrome\Application\chrome.exe" --kiosk --kiosk-printing https://your-site/checkmate/app/
   ```

   On a Mac, run `open -a "Google Chrome" --args --kiosk --kiosk-printing https://your-site/checkmate/app/` with Chrome closed first. `--kiosk` opens it full screen with no address bar; leave it out if staff need the rest of the computer. Close every other Chrome window first, or Chrome ignores the switches.
3. Make the computer a station (see [Set up a station](#set-up-a-station)), check someone in, and tap **Print labels**, then **Print**. The labels come out with no dialog.
4. Tick **Print labels right after each check-in on this device** so nobody has to tap Print.

One computer prints to one printer this way. Without kiosk printing, the print dialog opens: choose the label printer, set **Margins** to **None**, untick **Headers and footers**, and keep **Scale** at 100%. Chrome remembers these for the next time.

### Way 2: QZ Tray (free; choose the printer in CheckMate)

[QZ Tray](https://qz.io/download/) is a small free app for Windows, Mac and Linux that lets a web page print straight to a printer it names. Use it when the station computer has more than one printer, or the label printer must not be the default.

1. Download QZ Tray from qz.io, install it on the station computer and start it (it sits by the clock).
2. In CheckMate, open **Print labels**, then **Printer setup for this device**, and choose **QZ Tray**.
3. Tap **Download certificate**. Save the file as `override.crt` in QZ Tray's install folder (on Windows usually `C:\Program Files\QZ Tray`) and restart QZ Tray. This tells QZ Tray it can trust your site, so it stops asking before every print. Without it, QZ Tray asks each time and labels still print once someone clicks **Allow**.
4. Tap **Find printers**. The first time, QZ Tray asks whether your site may use it: tick **Remember this decision** and click **Allow**.
5. Choose the label printer (CheckMate picks a Brother, DYMO, Zebra or Rollo printer if it finds one) and the label size, then tap **Print a test label**.

Each station remembers its own printer, so two stations on one computer, or several computers, can print to different printers. Only stations and people who run check-in can download the site's certificate or have CheckMate sign QZ Tray's requests.

### Phones and tablets

The print dialog works on tablets too: on an iPad, **Print** opens AirPrint, and on Android the system print screen. Most small label printers need a computer, though, so for labels use a computer at the welcome desk, or a tablet with a printer its system supports.

### If labels come out wrong

- **Blank labels between the printed ones, or the label is printed small in a corner:** the printer's paper size doesn't match the label size chosen in CheckMate. Set both to the same size.
- **Text cut off at an edge:** in the print dialog set margins to None; in the printer driver turn off any extra margin or "print area" adjustment.
- **QZ Tray says it can't connect:** check QZ Tray is running (its icon by the clock), then tap **Find printers** again.

## Leave station mode

Tap the station's name at the top right, type the PIN and tap **Leave station mode**. Five wrong PINs lock it for 15 minutes.

![Leave station mode: type the PIN](images/station-exit.png)

If Guided Access or app pinning is on, end that first (see above).

## If a tablet is lost

A workspace admin can end any station at once from the workspace's **Settings** tab in wp-admin, under **Check-in stations**: click **Revoke**. A site admin can do the same from the **Oversight** tab. The tablet then stops working as a station. Setting up, ending and revoking stations are all kept in the workspace's Log.

---

Next: [Running check-in](staff.md) · [For families and members](families.md) · [Back to the guide](README.md)
