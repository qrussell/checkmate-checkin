# Reporting issues and contributing

Thanks for helping improve CheckMate. This page explains how to report a problem, ask for a feature, report a security issue, and propose a change.

## Where to report

GitLab (`gitlab.cielocloud.dev/lab/checkmate-checkin`) is the main repository and the preferred place for issues. GitHub (`github.com/qrussell/checkmate-checkin`) is a mirror; issues opened there are read and copied to GitLab when needed.

Both sites offer templates for bugs and feature requests: pick one when you open a new issue.

Before opening an issue, search the existing ones, including closed issues, in case it is known or fixed.

## Reporting a bug

A good bug report lets someone else see the problem happen. Please include:

1. **What you did**, step by step, starting from a page anyone can reach (for example: "Scanned the Sunday school QR code on an iPhone, typed family code, tapped Check in").
2. **What you expected** to happen.
3. **What happened instead**, with the exact text of any error, and a screenshot if it helps. Blur names, faces, phone numbers and codes.
4. **Who you were:** site admin, organization admin, workspace admin, coordinator, staff, volunteer, member, or a guest with no account. Many problems depend on the role.
5. **Versions:** CheckMate (Plugins screen), WordPress, PHP (Tools, Site Health, Info, Server), and the browser and phone.
6. **Workspace and activity type** (for example Kids check-in, Event registration) and whether organizations are turned on.
7. **Anything unusual about the site:** caching or security plugins, a login plugin, a multisite network, no pretty permalinks.

Helpful extras:

- PHP errors: turn on `WP_DEBUG_LOG` in `wp-config.php` and copy the lines about `checkmate-checkin` from `wp-content/debug.log`.
- Browser errors: open the browser's developer tools, Console tab, and copy any red lines.

**Never paste** secret check-in URLs, family codes, pickup codes, Twilio or Google keys, or anyone's personal details into an issue. Replace them with `<redacted>`.

## Asking for a feature

Describe the problem before the solution: who needs it (coordinator, parent, guest...), what they are trying to do, and how they do it today. Mention the workspace type it is for. Check the [roadmap](ROADMAP.md) first; if it is already planned, add a comment or a thumbs-up to the existing issue instead of a new one.

## Reporting a security problem

Do **not** open a public issue for anything that could expose people's data or let someone check a child out without permission.

See the [security policy](../SECURITY.md) for how reports are handled.

- On GitLab, open a new issue and tick **This issue is confidential** before submitting. Only the maintainers can see it.
- On GitHub, use **Security, Report a vulnerability** on the repository, if it is offered.

Include the steps to reproduce and the impact. You will get a reply as soon as possible, and a fix is released before details are made public.

## How issues are handled

```mermaid
flowchart LR
    N["New issue"] --> T{"Triage"}
    T -- "needs details" --> I["Asked for more info"] --> T
    T -- "duplicate or not a bug" --> C["Closed with a note"]
    T -- "confirmed" --> L["Labelled: bug, feature,<br/>security, docs; and a phase"]
    L --> B["Fixed on a branch,<br/>merge request"]
    B --> M["Merged to main"]
    M --> R["Shipped in the next release,<br/>listed in CHANGELOG.md"]
```

Suggested labels: `bug`, `feature`, `security`, `docs`, `question`, `needs-info`, and one per area: `area::checkin`, `area::registration`, `area::workspaces`, `area::sign-in`, `area::app`, `area::admin`.

## Proposing a change

1. Open or pick an issue so the change is agreed before work starts.
2. Clone from GitLab, and create a branch: `fix/<short-name>`, `feature/<short-name>` or `docs/<short-name>`.
3. Follow the existing code style: WordPress PHP, the `chkm_` prefix for functions, options and hooks, `CHKM_` for constants, the `checkmate-checkin` text domain, escaping on output and nonces plus a permission check (`chkm_can()`) on every action.
4. Run the checks:

   ```bash
   composer install
   composer test               # PHPUnit: fast unit tests, no WordPress needed
   composer lint               # blocking PHPCS rules
   composer test:integration   # PHPUnit inside a real WordPress (needs a MySQL/MariaDB database)
   ```

   The integration tests and the browser end-to-end tests also run in CI on every merge request; to run them yourself, see [tests/integration/README.md](../tests/integration/README.md) and [tests/e2e/README.md](../tests/e2e/README.md). A change to how people check in, sign in or use a screen should come with a test at the right level: a unit test for a pure function, an integration test for anything that reads or writes the database, an end-to-end test for a whole flow on a phone.

5. If the change affects people using the plugin, add a line to the unreleased section of `CHANGELOG.md` written for site owners.
6. Open a merge request into `main` on GitLab, describe what changed and why, and link the issue. CI runs the PHP syntax check (7.4 and 8.3), the unit, integration and end-to-end tests, and the coding standards.

Only maintainers merge, and releases are tagged separately; see [RELEASING.md](RELEASING.md).

## The website and the help guide

The project website is `docs/index.html`, and its help guide page is `docs/guide/index.html`, both published with GitHub Pages from `main` (`/docs`). The guide page is generated from the Markdown files in `docs/guide/`: after changing one of them, run `pip install markdown` once, then `python3 bin/build-guide-page.py`, and commit the regenerated page with your change. Everything under `docs/` is public once Pages is on.
