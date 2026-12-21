# InfinityFree deployment — engineering and QA report

**Date:** 21 December 2026
**Base:** `feature/peakgear-v2` at `62c5390bc0a81552e0948635909d2be70ea0b5a0`
**Target:** `deploy/infinityfree`

## Assessment and decisions

CodeIgniter 4 MVC, locked Composer dependencies, routes, access filters, account/cart/booking controllers, rental/financial services, report queries, equipment upload storage, ledger migrations, SQL constraints, packaging, documentation and tracked artifacts were reviewed. All application PHP files were syntax checked. The most important issues were production simulation disabled by a localhost-only gate, public callback/cron incompatibility, payment/report filters rejecting valid requests, broad cleanup privileges coupled to simulated mode, stale simulated pending payments after cancellation/expiry, non-atomic simulated refund initiation and completion, and unbounded export results. The existing codebase is otherwise structurally suitable for a browser-based small deployment. No proprietary design, image files, CSS, JavaScript, architecture or business entities were replaced.

- Public payment mode is simulated only, with explicit no-real-funds labels, no live credentials, no public gateway route, and HTTPS/cookie prerequisites. Local Stripe fixture code remains for prior regression coverage and historical ledger compatibility. No external payment was performed.
- Rental and payment references, exact decimals, generated columns, all seven business tables, foreign keys, unique active payment/refund invariants and historical records are preserved; the schema has no unsupported triggers, events, stored routines or privileged views. Added an index for pending simulated payment recovery and read-only import verification SQL. Data migration is a separate operator-controlled procedure on a clone of the existing DB.
- Application production configuration is fail-closed when incomplete. The package keeps sensitive files under htdocs/private and denies web access at root and private directory levels. Original .env, uploads, database exports, session/log/cache artifacts and vendor are not committed. No customer information was used.
- Login throttling, role filters, password hashing, session regeneration, CSRF, server-side validation and bound SQL queries were retained; registration throttling added; upload allowlist, protected dirs, production error output, simulated maintenance explicit opt-in and reauthenticated/audited deletion controls strengthened. Audit output rotates by day and fails closed before a single file reaches the host limit.
- Catalogue text search by name/code is added inside the existing expandable filter, using the existing layout and bounded/escaped query. Report filters/CSV now accept their actual routes and statuses. PDF output uses private temp/font cache. Max 500 report PDF rows; CSV max 10,000 rows / 9 MB; oversized results return a message instead of truncated documents. Danger Zone selection max 500 IDs, linked records max 5,000; reduce redundant eligibility reads and reject oversize operations. Date filters avoid wrapping timestamp columns in DATE(). Storefront pages continue pagination; no caching of private responses.
- Request-driven expiry is not a real scheduler: records reconcile on a succeeding application request. Provider-specific browser security, HTTPS domain certificate, account permissions/quota and database engine must be validated after actual upload.

## Executed tests

Environment was isolated, with no access to the user's localhost database and no real payment calls. A local temporary PHP 8.4.28 runtime, Apache 2.4.72, MariaDB 11.8.9, Composer 2.8.8 (local Debian tool) and the eight production packages from composer.lock were used. The provider advertises PHP 8.4 and MySQL 8.0/MariaDB 11.4; the tested MariaDB **11.8.9 is not the exact host version**.

| Check | Observed result |
| --- | --- |
| PHP syntax | 125 PHP files in app, public, tests and tools; all linted with no syntax errors. |
| Python compile | package.py, hosting_package.py, infinityfree_http.py compiled. |
| Composer install, validate and platform check | Installed all 8 locked prod packages; manifest valid; required platform dependencies passed. Composer audit reported no known advisories at check time. Local Composer version was flagged outdated; use latest Composer 2 for release rebuild. |
| SQL import / seed | Fresh schema imported on MariaDB 11.8.9; 7 InnoDB tables, utf8mb4_unicode_ci, 3 stored generated columns and 24 catalogue items confirmed. No triggers/routines required. |
| Original service regression tests/rentals.php | 36 explicit PASS assertions and 42 expected rejections printed; completed successfully after removing conflicting test .env mode. Used local fake Stripe transport (no external request), included booking/availability/duplicate payment/late settlement/refund/stock/inspection/report/FK checks. |
| New tests/infinityfree.php | 24 PASS assertions on public-style HTTPS configuration and simulated service workflow: insecure/live mode denied, cleanup protected, PDF render, ownership, duplicate/failed payment, paid collection, damage/repair, atomic full refund and report SQL. |
| Local HTTP simulation | 38 PASS checks on PHP built-in server, including registration, login, role access, checkout, receipt, cancellation, refund, collection, return, administration pages, PDF/CSV and CSRF/logout. |
| Final packaged Apache HTTPS production | 57 PASS checks (9 path/status checks + 48 workflow assertions), completed HTTP regression with locally trusted self-signed test certificate and restricted runtime DB user. Seven protected paths returned 403, asset and homepage returned 200, secure/HttpOnly/SameSite cookie verified. Includes update profile, catalogue search/filter, invalid upload rejection, valid JPEG upload/download/edit/removal, both payment/return and cancelled/refund journeys, protected ledger preview, all administration route smoke checks, reports/PDF/CSV and logout. An unconfigured earlier package returned 503 as expected. |
| Post-import verification on final synthetic host DB | 7 integrity queries returned zero violations; payment/refund/rental counts and generated columns checked. |
| Package verification | Release archive generated from tracked source + installed vendor; host ZIP CRC and each upload file size checked. Package includes separate offline DB schema/docs/config template and guarded public index; no real .env. Around 21 MB of uncompressed runtime files (under 5 GB quota). |
| Git diff and hygiene | git diff --check passed. Source .env and runtime files ignored; vendor never tracked. Existing CSS/JS/logo/images unchanged. |

The Apache test was local, not an InfinityFree account. The test process wrapper reported an interrupted status when deliberately stopping disposable server processes; the HTTP runner itself printed completion and the following SQL verification output. Earlier attempts to start a Unix socket were restricted by the execution environment; using supported TCP-only database configuration in the same isolated test process succeeded. These were test environment limitations, not application failures. Actual external hosting account, remote browser challenge, certificate issuance, quotas, load and responsive visual regression have not been verified.

## Remaining gates (mandatory before launch)

1. Create an InfinityFree account, subdomain, SSL and dedicated database. Confirm actual PHP extensions/engine/Apache overrides. Import schema into a new database, run verify SQL and compare totals before accepting migrated data.
2. Upload only the built htdocs files and verify private paths deny access after provider challenge. Configure production .env locally or in the private file manager. If any private file is retrievable, remove data and stop launch.
3. Confirm all dashboard, booking, refund, PDF/CSV, stock, upload, session, ownership and role workflows in a real browser including mobile sizes. Validate destructive operation only against backed-up synthetic data, and keep maintenance disabled ordinarily. Verify actual reporting limits and log/file persistence.
4. Check migrated photo filenames and data, privacy authorization, backup/restore, administrator password and monitor quota. If real payment history is imported, reconcile unresolved non-simulated transactions in the prior environment. Never enable real gateways here.
5. Perform separate production capacity/recovery planning. Free hosting can suspend resource-heavy sites and neither running this test nor this report certifies availability, full penetration testing or legal/privacy compliance. Exact MySQL 8.0/MariaDB 11.4 behavior, PHP limits, SSL and real account access remain launch gates.

## Reproduce

Follow [HOSTING.md](../../HOSTING.md) for packaging and safe actual deployment. For local QA, use isolated databases named pgr_v3_test and pgr_sim_test, import schema, configure local port and hostname, then set PGR_ISOLATED=yes. Run the original tests/rentals.php (without an overriding PAYMENTS_MODE in test .env; fixture sets mode), then tests/infinityfree.php on pgr_sim_test. Seed the catalogue for HTTP tests, have a disposable admin account, start a local test server, set PGR_BASE, PGR_ADMIN_EMAIL and PGR_ADMIN_PASSWORD securely in the process environment, and run python tests/infinityfree_http.py. The HTTP test requires no real customer data and is not meant for deployed hosting. Full target checks must use a human browser after actual publication.

See the commit diff for complete modified/new file list, and [database/verify_infinityfree.sql](../../database/verify_infinityfree.sql) for import checks.
