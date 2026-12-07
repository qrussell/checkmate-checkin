# Translations

CheckMate's text domain is `checkmate-checkin`. Every screen goes through WordPress
translation: wp-admin, the app and its offline page, check-in and sign-up pages,
stations, emails and text messages. Text used by the JavaScript files comes from PHP
(`chkm_offline_strings()`, `window.chkmApp`, `data-confirm` attributes), so the
`.mo` files below cover it too; there are no JSON translation files.

| File | What it is |
| --- | --- |
| `checkmate-checkin.pot` | Template with every string. Regenerate it after changing text. |
| `checkmate-checkin-es_ES.po` / `.mo` | Spanish (Spain). |
| `checkmate-checkin-es_MX.po` / `.mo` | Spanish (Mexico and Latin America): same text with Latin American words (agregar, celular, grado, kínder). |

The plugin loads these on `init` (`chkm_load_textdomain()`). A translation in
`wp-content/languages/plugins/` (for example from Loco Translate or WordPress.org)
wins over the bundled one.

Pages follow the site language (Settings → General). wp-admin follows each
user's own language from their profile.

## After changing text

Needs WP-CLI (with its i18n command) and gettext:

    bin/update-translations.sh

It regenerates the `.pot`, merges new strings into each `.po` (new strings are
left empty or marked fuzzy) and compiles the `.mo` files. Translate the new strings
in each `.po` (Poedit works well), then run it again to compile.
`tests/TranslationsTest.php` fails while a `.po` is missing a string from the
`.pot`, or a translation drops a placeholder such as `%s` or `%1$d`.

## Adding a language

Copy `checkmate-checkin.pot` to `checkmate-checkin-<locale>.po` (for example
`checkmate-checkin-fr_FR.po`), translate it, and run `bin/update-translations.sh`.
