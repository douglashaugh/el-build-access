# EL Build Access

Free member access for the Build curriculum on engineering-leadership.com.

- Module pages are the children of `/build/`. Optimism is open; the rest show a preview
  (placement note + key takeaways) and a sign-up / log-in card to logged-out visitors.
- Sign-up creates a Subscriber account on the spot, logs the person in and emails a welcome note.
  WordPress's own `wp-login.php` registration stays off.
- Workbooks download through `/build-workbook/<module>/`, which asks for an account on locked modules.
  Settings → Build Access can move the locked PDFs out of their public upload URLs.
- `[el_build_account]` on the landing page: sign-up card for guests, welcome + log out for members.
- Editors can add `?elb_preview=guest` to any Build page to see the logged-out view.

Ship: bump `Version:` and `ELB_VERSION` together, push to `main`; sites update via Plugin Update Checker.

## Progress and badges (0.2.0)

- Members' module answers (the kit's `q1`–`q5`, `ex1`–`ex7`, `wk1`–`wk4` fields) are saved to user meta `elb_progress` through `POST /wp-json/elb/v1/progress/<slug>`; answers typed before signing up are carried over from the browser.
- A module's badge unlocks when all reflection questions are answered and at least two actions are picked, and the member marks it complete (`.../<slug>/complete`, `{"undo":1}` reverses). Thresholds: filter `elb_requirements`.
- Members see their dashboard (`#elba-dash`) at the top of the Build page: badges by gear, totals, and where to pick up. Each module shows a journey strip and a finish card.
- Users screen gets a "Build badges" column; Tools → Export/Erase Personal Data cover the answers.
