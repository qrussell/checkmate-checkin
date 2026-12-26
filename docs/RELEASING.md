# Releasing CheckMate

GitLab (`gitlab.cielocloud.dev/lab/checkmate-checkin`) is the main repository. A push mirror copies `main` and `v*` tags to GitHub (`qrussell/checkmate-checkin`). Never push to GitHub directly. Each site builds its own release from the same tag:

| Where  | What runs                         | Result                                                                 |
|--------|-----------------------------------|------------------------------------------------------------------------|
| GitLab | `.gitlab-ci.yml`                  | GitLab release, zip in the project's package registry                  |
| GitHub | `.github/workflows/release.yml`   | GitHub release with `checkmate-checkin.zip` (used by the auto-updater) |

Both run `bin/build-zip.sh`, so the zips have the same contents, and both publish `bin/release-notes.sh`, so the notes match.

On merge requests and `main`, GitLab also runs the checks: PHP syntax on 7.4 and 8.3, the PHPUnit tests, the blocking PHPCS rules in `phpcs.xml.dist`, and a full WordPress Coding Standards report that is allowed to fail. The GitHub workflow runs the same checks on the tag before it releases.

Updates go through Cielo Cloud's license server, by the license SDK in `cielo-license/` with the store's settings in `cielo-license.json` (both must be in the zip; `bin/build-zip.sh` copies them). The server's product `checkmate-checkin` (cielocloud.org → Licenses → Settings → Products) points sites at this repo's GitHub releases: the plugin downloads the first asset of the newest release, `checkmate-checkin.zip`, and checks it against GitHub's SHA-256 digest. Sites running a beta also get newer pre-releases; sites without a license get updates too (*Sites without a license: Can update*). So the release must not be a draft, its first asset must be the zip, and the zip's top folder must be `checkmate-checkin/`.

Every release must keep the **Check for updates** link on CheckMate's Plugins row (drawn by the license SDK's client, `cielo-license/class-cielo-license-client.php`). Three checks stop a release without it: `bin/build-zip.sh` refuses to build the zip (it checks the staged main file registers with the SDK and the SDK has the link, and where PHP is installed it also starts the SDK's client with `tests/release/check-for-updates-link.php` and checks that the link appears), `tests/ReleaseLinksTest.php` (part of `composer test`, which the GitHub workflow runs on the tag), and `tests/e2e/test_license.py::test_check_for_updates_link` (the GitLab release waits for e2e).

`cielo-license.json` at the repo root describes the product for the store (license server 1.5.0+: Licenses → Settings → Set up a product from GitHub → Fill in from GitHub): free licenses from 2026-12-19 with lifetime updates, one site each, sites without a license can update, betas for sites on a beta. It is left out of the zip (`.gitattributes`, `bin/build-zip.sh` copies only plugin files). Change it when the product's settings change.

To update the license SDK, copy the `cielo-license/` folder unchanged from a tagged release of GitLab `lab/cielo-license-server` (its `bin/copy-sdk.sh`), never edit it here, and run the license tests (`tests/e2e/test_license.py` and `tests/e2e/test_same_site.py`).

## Cutting a release

All code changes for the release must already be merged. Do the bump in a `release/X.Y.Z` branch with one commit, "Release X.Y.Z: <headline>", through a merge request.

1. Bump the version in two places:
   - `Version:` and `CHKM_VERSION` in `checkmate-checkin.php`
   - `Stable tag:` in `readme.txt`

   Also check `Tested up to:` in `readme.txt` against the latest WordPress release and raise it after trying the plugin on that version. WordPress reads it from the release's tag, so sites show "not tested with your current version of WordPress" until a release carries the new value.
2. Write the release notes in two places, with the same changes in each:
   - a `## X.Y.Z (YYYY-MM-DD)` section at the top of `CHANGELOG.md`: a one-line summary, then `### New`, `### Security`, `### Fixes`, `### Under the hood`, `### Upgrading` as needed. This section becomes the release notes on **both** GitLab and GitHub, word for word, so write for site owners and use full links (not `docs/...` paths).
   - a short `= X.Y.Z =` entry under `== Changelog ==` in `readme.txt`, for WordPress.

   `bin/release-notes.sh X.Y.Z` prints exactly what the release pages will show. If you later edit an old CHANGELOG section, run the **Sync release notes** workflow on GitHub (Actions tab) to update the GitHub release pages, and update the GitLab release description to match.
3. Check, then merge the release merge request on GitLab:

   ```bash
   bin/release-notes.sh X.Y.Z
   RELEASE_TAG=vX.Y.Z bin/build-zip.sh && unzip -l dist/checkmate-checkin.zip
   ```

4. Tag the merge commit on `main` with an annotated tag and push it to GitLab:

   ```bash
   git fetch origin main && git checkout origin/main
   git tag -a vX.Y.Z -m "CheckMate X.Y.Z"
   git push origin vX.Y.Z
   ```

The build fails if the tag doesn't match the `Version:` header, `CHKM_VERSION` or the `Stable tag`.

5. Once both release pages show the zip, point the project website at it in a `docs/website-X.Y.Z` merge request: in `docs/index.html`, set `data-version` and the two `js-version` labels to `X.Y.Z`, and the **Download the plugin** link to `https://github.com/qrussell/checkmate-checkin/releases/download/vX.Y.Z/checkmate-checkin.zip`. This comes after the tag, not in the release commit, because the download link only works once the GitHub release exists. In the same merge request bring the words up to date with the release: `docs/ROADMAP.md` (move **Coming in the next preview** into **Done**, update the count, diagram and statuses), the note under **Coming in the next preview** in `docs/guide/README.md` and at the top of `README.md` (then run `bin/build-guide-page.py`), and on the website the pickup code's length in the facts, the features and the demo, how check-out works, and the update row under **What leaves your site** (from the release's `readme.txt`). Also run `python3 bin/build-playground.py`, which points the WordPress Playground demo (`docs/playground/blueprint.json`, the website's **Try it in your browser** button) at the new release zip.

To build a zip locally, run `bin/build-zip.sh` on Linux, macOS or Git Bash, or `build-zip.ps1` on Windows. To run the checks: `composer install`, then `composer test`, `composer lint` and `composer lint:wpcs`.

## Preview releases

A preview uses a version with a `-beta.N` (or `-rc.N`) suffix, such as `0.1.0-beta.1`, in all three places, its own `## 0.1.0-beta.1 (date)` CHANGELOG section and the tag `v0.1.0-beta.1`. Use `beta` or `rc`, not `preview`: PHP's `version_compare()` reads a `p…` suffix as a patch level, so `0.1.0-preview.1` would count as newer than `0.1.0` and sites would never be offered the real release.

The GitHub workflow publishes any tag with a `-` as a **pre-release**. The update checker reads `releases/latest`, which skips pre-releases, so sites on a stable version are never offered a preview; a site running a preview is offered the next stable release. (While a repository has no stable release at all, the checker falls back to the highest tag, so a later preview reaches sites on an earlier one as GitHub's source zip.) GitLab has no pre-release flag; its release name carries the `-beta.N` tag.

## Verifying

- GitLab: the tag pipeline's `build` job uploads the zip to the package registry and `release` creates the release.
- GitHub: the mirror pushes the tag within about a minute and the **Release** workflow runs. `releases/latest` must show the new tag with exactly one asset, `checkmate-checkin.zip`.
- The GitLab release description and the GitHub release body should both equal `bin/release-notes.sh X.Y.Z`.

## One-time setup

### GitLab

- **Runner:** the jobs use the instance's shared Docker runner with the `php`, `composer:2`, `debian:bookworm-slim` and `registry.gitlab.com/gitlab-org/release-cli` images. It needs outbound HTTPS to Docker Hub, `registry.gitlab.com`, Packagist and GitHub (Composer downloads).
- **Protected branch:** `main`, allowed to push: No one, allowed to merge: Maintainers.
- **Protected tags:** `v*`, allowed to create: Maintainers.

### Push mirror to GitHub

Under **Settings → Repository → Mirroring repositories**:

- URL: `https://github.com/qrussell/checkmate-checkin.git`
- Direction: Push, "Mirror only protected branches" on
- Password: a GitHub fine-grained token for that repo with **Contents: Read and write** and **Workflows: Read and write**. Without the Workflows permission, GitHub rejects pushes that change `.github/workflows/`.

On GitHub, make sure Actions are enabled for the repository (**Settings → Actions → General**). The workflows use the built-in `GITHUB_TOKEN`, so they need no secrets.
