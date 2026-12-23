# EL Build Access

Free member access for the Build curriculum on engineering-leadership.com.

- Module pages are the children of `/build/`. Optimism is open; the rest show a preview
  (placement note + key takeaways) and a sign-up / log-in card to logged-out visitors.
- Sign-up creates a Subscriber account on the spot, logs the person in and emails a welcome note.
  WordPress's own `wp-login.php` registration stays off.
- Workbooks download through `/build-workbook/<module>/`, which asks for an account on locked modules.
  Build → Settings can move the locked PDFs out of their public upload URLs.
- `[el_build_account]` on the landing page: sign-up card for guests, welcome + log out for members.
- Editors can add `?elb_preview=guest` to any Build page to see the logged-out view.

Ship: see [RELEASING.md](RELEASING.md). Sites update only from tagged GitHub releases (since 0.4.0), never from a plain push to `main`.

## Progress and badges (0.2.0)

- Members' module answers (the kit's `q1`–`q5`, `ex1`–`ex7`, `wk1`–`wk4` fields) are saved to user meta `elb_progress` through `POST /wp-json/elb/v1/progress/<slug>`; answers typed before signing up are carried over from the browser.
- Two tiers (0.4.0). **Committed**: all reflection questions answered, at least two actions picked, and the member marks it complete (`.../<slug>/complete`; `{"undo":1}` starts the module over). **Badge**: all four weekly check-ins (`wk1`–`wk4`) ticked, at the member's own pace (0.5.0 dropped the 28-day wait), with a confirmed email. Awarded on the save that ticks the last one, or on the next page load once the email is confirmed. Badges earned before 0.4.0 are kept. Thresholds (`need_q`, `need_ex`, `need_wk`): filter `elb_requirements`.
- Members see their dashboard (`#elba-dash`) at the top of the Build page: badges by gear, totals, and where to pick up. Each module shows a journey strip and a finish card.
- Users screen gets a "Build badges" column; Tools → Export/Erase Personal Data cover the answers.

## What's New (0.3.0)

Release notes for the site's features, a What's New page, and a "New" badge.

- **Release notes** are their own post type: *What's New* in the admin menu. A new note opens with a template (summary, What's new / Improved / Fixed, How to use it). The *Release details* box sets the type tags, an optional version, a help guide (a page, or any link) and *Announce on the home page*.
- **`[el_whats_new]`** lists published notes, newest first, as a timeline with anchors (`/whats-new/#note-<slug>`), and a *Help guides* box listing every guide the notes link to. Opening it marks everything as seen for that visitor.
- **`[el_whats_new_badge]`** (`days="45" label="New"`) shows the latest announced note's excerpt as a pill linking to it, until the visitor has opened What's New or the note is older than `days`. Menu links to the What's New page get an orange dot on the same rule.
- "Seen" is kept in the visitor's browser (`localStorage` key `elw:seen`), so it works on cached pages. Purge the page cache after publishing a note so the badge picks it up.
- On first admin load after the update, the plugin drafts the What's New page (`/whats-new/`), a help guide (`/build-progress-guide/`) and the first three notes. Nothing is published until you publish it.

## Privacy, email confirmation, releases (0.4.0)

- Answers kept in the browser (`elt:*` in localStorage) are cleared after logging out and when a different member (or a guest after a member) uses the browser. Answers typed as a guest are only added to an account after a Keep / Discard prompt. See `includes/privacy.php`.
- New members confirm their email from the welcome message (`includes/verify.php`). Unconfirmed members keep reading and saving; after 7 days locked workbook downloads wait for confirmation, and badges always do. Accounts from before 0.4.0 count as confirmed.
- Sites update only from tagged releases: see [RELEASING.md](RELEASING.md).

## Help me stay on track (0.5.0)

- Opt-in weekly reminder emails, off by default. Members turn them on or off in the **Help me stay on track** panel on their dashboard; a committed module's card links there.
- Once a week (counted from when they opted in), a member with modules committed to but not yet earned gets one email listing each module, how many of its weekly check-ins are ticked, and a link to them (`<module>/#elba-wk`). Nothing is sent when no module is waiting, or until the email is confirmed.
- Every email has a one-click stop link (`?elb_remind_stop=<id>&k=<hmac>`, no login needed) and a `List-Unsubscribe` header.
- WP-cron runs `elb_reminders_tick` hourly and handles up to 50 members a run. User meta: `elb_remind`, `elb_remind_last`. The setting is included in the personal-data export and cleared by the eraser.
- Build → Settings → **Weekly reminders** shows how many members opted in and has **Send me a reminder now** for testing (commit to a module on your own account first).

## Badge levels and module tests (0.6.0)

- Every badge shows three stars: **1 Committed** (reflections, actions, marked complete), **2 Earned** (all weekly check-ins ticked, email confirmed), **3 Tested** (passed the module's test). Tested badges also get a dark ring inside the gear.
- Questions live in **Build → Test questions** in WP admin (CPT `elb_question`, admins only, not in the REST API). Each has a module, four options, the correct one, a source and a reviewer note. Drafts read as *Needs proofing*; **Approve** (Publish) puts a question into use. The list filters by module and shows how many are approved per module.
- A test draws 10 approved questions at random; 8 right passes (filter `elb_test_rules`: `ask`, `pass`, `cooldown`, `expires`). Since 0.7.0 it is open at any time (see below). A failed attempt shows which questions were missed, never the answers, and can be retried after 24 hours with a fresh draw.
- Members see tests only when **Show tests to members** is on (Build → Settings) and the module has at least 10 approved questions. Admins can always try a test once it has enough questions.
- Routes: `POST elb/v1/test/<slug>/start`, `POST elb/v1/test/<slug>/submit` (`{answers:{id:index}}`), and `POST elb/v1/questions/import` (admins; creates drafts, skips duplicates).
- Progress record keys: `tested`, `testFail`, `test` (attempts, best, last, lastScore). Exported with the member's data.


## Stars in any order and Step 5 (0.7.0)

- The three stars are separate achievements, earned in any order: **Committed**, **Earned** (all weekly check-ins, email confirmed) and **Tested**. The badge shows how many the member has; a passed test always draws the dark ring, even before the badge is earned. `elb_module_status()` returns `level` (0–3 stars); `state` describes the gear (`tested` only when earned and tested).
- Any signed-in member can take a module's test, before committing or earning. Undo on the completion card no longer clears a passed test.
- Module pages add **Step 5: Test yourself** after the completion card (and a "5 Test yourself" link in the step list), when the test is open to the member. `#elba-test` jumps to it.
- The dashboard tags started modules whose test is open and not yet passed with **Test ready**, and counts them in the summary line. Weekly reminder emails list the same tests (`elb_remind_tests()`), so a member with tests ready but no check-ins left still gets a reminder.

## Printable reports (0.8.0)

- **Progress Tracker** at `/build-print/<module>/`: the module's workbook filled in from the member's saved answers, with the takeaways, all five reflections (ruled lines where unanswered), the punchlist and weekly check-ins ticked, and a three-star record including test attempts and scores.
- **Badge Report**, same URL, once the module is complete (badge earned, and its test passed when the module has one): a certificate page with the badge, dates and the four behaviors, then the full record of the work.
- **Curriculum Report** at `/build-print/curriculum/`: every badge by gear, a module-by-module table of stars, dates and tests, then each started module's answers, chosen actions and check-ins (`?summary=1` for the summary alone). Printable at any time; it becomes the *Built, not born* certificate once all 17 badges are earned.
- Signed-in members only (guests go to the sign-up card), never cached, noindex. The module text is read from each module page's code block (`elb_module_kit()`, cached per page revision). Links: the commit/badge box on each module (which saves the latest answers before opening) and the dashboard.
- Module pages now order the steps Step 4, Step 5 (test), then the commit/badge box.

## Share your badges, Build dashboard (0.9.0)

- **Share your badge** sits beside the print links on an earned module, and **Share your badges** on the dashboard once a badge is earned. The first share asks before it makes anything public. It then creates a random key and a public badge page, `/build-badge/<key>/<module>/` or `/build-badge/<key>/curriculum/`. The page shows the member's name, the badge, its stars, its dates and the four behaviors, never their answers, and is marked noindex.
- The 1200×630 preview image is drawn in the member's browser (canvas) and stored in `uploads/elb-share/`. Only PNGs of exactly that size are accepted.
- Share targets:
  - LinkedIn: share, or **Add it to your LinkedIn profile** as a certification;
  - Facebook and X: share with a link;
  - Instagram: the phone's share sheet where available, otherwise the image is downloaded to post from the app;
  - email, and copy link.
- **Stop sharing** deletes the key and images, so every old link 404s. Deleting the account does the same.
- WP admin has one **Build** menu:
  - **Dashboard**: KPIs, funnel, engagement and saved results; a per-Constant table (started, working on it, committed, earned, tested, attempts, pass rate, average best score, questions, workbook); content, files and route health; the member list, with CSV export.
  - **Test questions**.
  - **Settings**: the old Settings → Build Access address redirects here.
- Rewrite rules now heal themselves. If a plugin route is missing from the saved rules, they are flushed again, at most once a minute. After 0.8.0's update, /build-print/ needed a manual Settings → Permalinks visit on live.

## 0.9.1

- Module pages:
  - the five step buttons fit on one line once Step 5 is added;
  - the badge card's print, curriculum report, share, "see all your badges" and undo links are now buttons in the page's own uppercase style.
- Dashboard: Print and Share are compact outline buttons.

## 0.9.2

- Badge card (committed or earned): every action on one row of buttons, stacked on phones: Next, Share badge, Print, Curriculum report, All badges, Undo.
- Fix: "Share badge" never appeared on module pages. The share settings now load before the progress script.
- The share graphic is redesigned: dark, with the badge as the hero. It comes in two shapes:
  - wide, 1200×630, the link preview for LinkedIn, Facebook and X;
  - square, 1080×1080, for Instagram, used by the Instagram button and the download.
- The share panel shows a preview of the square graphic, and downloads either shape.
- In the curriculum graphic, badges not yet earned are dimmed.

## 0.9.4

- Public badge pages said "live it for four weeks". They now say "live it at your own pace", matching how badges have worked since 0.5.0.

## 0.9.3

- Dashboard: "Share your badges" opens its panel under the stats on the right, so it doesn't compete with the title and progress bar. On narrow screens it stacks below.
- Fix: the dashboard's text styles no longer leak into the share panel. The panel's heading was white on white and its links were oversized.
