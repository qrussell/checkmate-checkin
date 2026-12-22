# Security policy

CheckMate holds children's names, medical alerts, photos and pickup rules, so a security problem in it can put a child at risk. Thank you for reporting one privately.

## Reporting a problem

Please do **not** open a public issue for anything that could expose people's data or let someone check a child in or out without permission.

- **GitHub:** use **Security → Report a vulnerability** on [qrussell/checkmate-checkin](https://github.com/qrussell/checkmate-checkin/security) (or [qrussell/checkmate-payments](https://github.com/qrussell/checkmate-payments/security) for the Payments add-on).
- **GitLab:** open a new issue and tick **This issue is confidential**. Only the maintainers can see it.

Include the CheckMate version, the steps to reproduce and what someone could do with it. Leave real check-in links, family codes, pickup codes, keys and anyone's personal details out of the report.

## What happens next

- You get a reply within 3 working days.
- A fix is released as a new version (a preview while CheckMate is in preview) before any details are made public.
- The release notes say a security problem was fixed, and credit you if you want to be credited.

## Supported versions

Only the newest release gets security fixes. While CheckMate is in preview (0.1.0-beta.N), that is the newest preview. Sites update from **Plugins** in wp-admin, or with **Check for updates** on CheckMate's row.

## Out of scope

- Problems that need someone who is already a WordPress Administrator on the site.
- Reports from automated scanners without a way to reproduce them.
