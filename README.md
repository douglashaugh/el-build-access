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
