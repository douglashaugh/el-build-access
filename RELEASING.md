# Releasing EL Build Access

Sites update through Plugin Update Checker, which reads this GitHub repo. Since 0.4.0 it
only offers **tagged releases**. A push to `main` on its own changes nothing on any site.

## Every release

1. **Work on a branch**, not `main`.
2. **Bump the version in both places, to the same number**, in `el-build-access.php`:
   - the `Version:` line in the header comment (this is what WordPress compares);
   - `define( 'ELB_VERSION', '…' );`
   ```bash
   grep -n "Version:\|ELB_VERSION'" el-build-access.php
   ```
   Patch (`0.4.0 → 0.4.1`) for fixes, minor (`0.4.0 → 0.5.0`) for features.
3. **Run the tests**: `npm run test:php` (needs Docker Desktop running; see `tests/README.md`).
4. **Test on the Local site**: run `deploy.bat`, then on `www.engineering-leadership.local`
   exercise what changed, logged out and logged in, on a phone width too.
5. **Merge to `main` and push** (`git push origin main`). Still nothing ships.
6. **Tag and release.** The tag must be the version number with a `v`:
   ```bash
   git tag -a v0.4.1 -m "v0.4.1: short description"
   git push origin v0.4.1
   gh release create v0.4.1 --title "v0.4.1" --notes "What changed"
   ```
   A tag alone is enough for Plugin Update Checker; the GitHub release is for the notes.
7. **Update the live site**: WP Admin → Plugins → EL Build Access → *Check for updates*, then
   *Update now*. Confirm the Plugins screen shows the new version.
8. **Write a release note** under *What's New* in the admin if members will notice the change.

## Rolling back

Tag the previous good commit with a **higher** version (bump the version, commit, tag).
Sites only move forward, so re-tagging an old version won't be offered.

## Things that bite

- If the header `Version:` isn't higher than the installed one, no update is offered, silently.
- The tag's version must match the header `Version:` in that commit.
- Never commit secrets: the repo is public so sites can download it.
- Data the plugin writes lives in the database and `wp-content/uploads/`, never in the plugin
  folder, which an update replaces.
