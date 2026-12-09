# WordPress Playground demo

**Try it:** https://playground.wordpress.net/?blueprint-url=https://checkmate.cielocloud.org/playground/blueprint.json

WordPress Playground runs a whole WordPress site inside the visitor's browser, so anyone can try CheckMate without installing anything. Nothing is sent to a server, and the site is gone when the tab closes.

The demo opens the app signed in as the site admin, with:

- a **Sunday kids** workspace (from the setup wizard's ready-made program) with its five rooms;
- the activity **Kids church**, open every day so the demo always works;
- six sample families (allergies, a blocked pickup person, authorized pickups), two of them checked in, so Who's here has people on it;
- a parent account: sign out and sign in as **ana**, password **demo**, to see the family side.

Files:

- `playground/seed.php`: the sample data (runs once, after the plugin is active). Locally: `CHKM_WP_LOAD=/path/to/wp-load.php php playground/seed.php`.
- `bin/build-playground.py`: writes `docs/playground/blueprint.json` (served by the website) for the version in `checkmate-checkin.php`, and prints a link with the blueprint inside it, for trying changes before they reach the website. Run it after each release, in the website merge request (see docs/RELEASING.md).

The blueprint installs the release zip from GitHub; Playground fetches it through its own CORS proxy. Emails, texts and app notifications are not sent from Playground.
