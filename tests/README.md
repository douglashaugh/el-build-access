# Tests

PHPUnit tests run inside [wp-env](https://www.npmjs.com/package/@wordpress/env), a throwaway
WordPress in Docker. Nothing here ships with the plugin (see `.gitattributes`).

## First time

1. Start Docker Desktop.
2. In the plugin folder:
   ```bash
   npm install
   npm run env:start        # first run downloads the images; a few minutes
   npm run test:php:setup   # composer install inside the container
   ```

## Every time

```bash
npm run test:php
```

`npm run env:stop` stops the containers when you're done.

## What's covered

| File | Covers |
| --- | --- |
| `test-gate.php` | Guests get the teaser, never the kit; open modules stay open; members get the full kit; the gate fails closed when no kit is found. |
| `test-rest.php` | Progress routes reject logged-out users; only known fields are saved; unknown modules are refused; completing needs the answers and commits without awarding the badge. |
| `test-badges.php` | new → progress → committed → badge; the badge lands as soon as the last check-in is ticked, never without all of them or without committing; an unconfirmed email holds the badge; badges from before 0.4.0 are kept; due badges are awarded between visits; thresholds come from `elb_requirements`. |
| `test-verify.php` | Older accounts count as confirmed; grace period; token stored only as a hash; a valid link confirms once; wrong and expired links don't; email caps per address. |
| `test-reminders.php` | Off by default; first email a week after opting in, then one a week; only modules committed but not earned; nothing for unconfirmed emails or when nothing is waiting; the stop link works and a forged one doesn't. |
| `test-tests.php` | Tests need 10 approved questions (drafts don't count) and are hidden from members until switched on; logged-out and not-yet-earned members can't start; 10 questions sent without answers; 8 right gives the third star; a fail shows missed questions only and waits a day; one submission per attempt; undo clears it; import is admin-only and skips duplicates; stars on the badge. |

The browser-side privacy behaviour (`includes/privacy.php`, `assets/elba-progress.js`) is checked
by hand on the Local site; see the manual checks in the 0.4.0 notes.

## If wp-env says "offline"

wp-env checks the network with a DNS lookup of WordPress.org. Behind some VPNs that lookup fails even
though downloads work, and wp-env then skips fetching WordPress's test library, so PHPUnit stops with
"WordPress test library not found". The fix used on this machine: download
`wordpress-develop-<version>.tar.gz` from GitHub, copy its `tests/phpunit/includes` and
`tests/phpunit/data` into both `~/.wp-env/<hash>/tests-WordPress-PHPUnit/tests/phpunit` and
`~/.wp-env/<hash>/WordPress-PHPUnit/tests/phpunit`, and add a `wp-tests-config.php` there that reads
the `WORDPRESS_DB_*` environment variables (table prefix `wptests_`).
