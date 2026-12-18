# PeakGear 2.0 verification

Baseline main was 21dfeb3. No project test suite was present. An isolated MySQL 8.4.13 instance reproduced error 3105 on an explicit rental_days insert against the supplied SQL. The corrected service omits the column. PHP 8.4.27, CI 4.7.7 and the committed Composer lock were used. No live data or external services were needed for the workflow tests.

## Reproduce

Use a fresh, disposable local installation named **pgr_test** on 127.0.0.1. Import database/peakgear.sql once. Set database.default.database = pgr_test literally in .env, configure MySQLi credentials, production mode and app.baseURL = 'http://127.0.0.1:8088/'. The CLI mysql client must access that same instance and database using local client configuration. The suites leave records, test administrators, stock changes and login rate counters behind. Never point them at a live service. Start with a fresh fixture and cache for each complete run.

Run from the project root, with Composer dependencies installed and Python Playwright plus Chromium available. The tested instance used port 3336 for MySQL and a local PHP router equivalent to the framework rewrite script. On Unix use four workers for overlapping HTTP requests. Windows requires a separate multi-worker web server for concurrency testing.

```sh
composer validate --no-check-publish
composer check-platform-reqs
composer audit --locked
php spark routes
find app tests public -name '*.php' -print0 | xargs -0 -n1 php -l
node --check public/assets/js/site.js
PGR_ISOLATED=yes php tests/rentals.php
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8088 -t public vendor/codeigniter4/framework/system/rewrite.php
```

In a second terminal with the local test DB user and port set appropriately, run

```sh
PGR_ISOLATED=yes CHROMIUM=/usr/bin/chromium PGR_DB_USER=your_test_user PGR_PORT=3336 python -u tests/browser.py
```

## Results

- Passed Composer validation and platform requirements, no known advisories returned by Composer audit. PHP lint passed on 100 files. Node syntax, route listing and Git whitespace checks passed.
- Passed tests/rentals.php for same-day and multi-day totals, disjoint peak demand, inclusive overlap rejection, reversed dates, rollback, collection window, cancellation eligibility, holds, overdue stock, invalid damage, inspection and repair.
- Passed tests/browser.py in headless Chromium with Playwright 1.62.0. Registration, login, logout, profile edit, password change, Hiker role denial, cross-account detail, confirmation and PDF denial, cancellation, collection, inspection, filters, estimates, cart removal, CSRF rejection, stale rate rejection, equipment CRUD, valid WebP, rejected non-image and login throttling were exercised.
- Both simultaneous last-unit checkouts and simultaneous submissions of one cart produced one saved rental line per race. This is a two-request regression check, not a sustained load test.
- Rental slip, rental, inventory, adjustment and utilisation exports returned PDF signatures. PDF print layout, glyph coverage and very large exports need manual review.
- Checked document overflow on 28 page states at widths 360, 390, 768, 1024 and 1440. No page overflow or unexpected browser errors were reported in the final run. Tables can scroll inside their containers. Opened mobile navigation by keyboard and followed Equipment. Visually reviewed selected desktop and mobile screenshots of the homepage, catalogue, detail, authentication, dashboard, cart and administration.
- The security review covered explicit routes, role and ownership boundaries, CSRF, session invalidation, upload handling, escaping and bound queries. It is not an ASVS certification or a penetration test. No real-device, Safari, Firefox, screen-reader, full WCAG, hosting, mail delivery, live database, production load or disaster recovery tests were performed.
