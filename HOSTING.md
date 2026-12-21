# PeakGear Rent — InfinityFree deployment

Target: `deploy/infinityfree`. Source: `feature/peakgear-v2`. Only simulated payments are enabled on the hosted installation. This is a prepared release, not an assertion that an InfinityFree account has been deployed or certified.

## 1. Platform assessment (checked 21 December 2026)

| Limit / feature | Deployment approach |
| --- | --- |
| PHP 8.4; MySQL 8.0 / MariaDB 11.4 advertised | CI4 4.7.7 and Dompdf 3.1.6 from the existing lock; PHP 8.3+ source, build/test preferably on PHP 8.4. Use InnoDB and utf8mb4_unicode_ci. |
| PHP extensions | Verify intl, mbstring, mysqli, DOM/XML, ctype, iconv, fileinfo, session, openssl and zlib. GD recommended for image/PDF processing. PHP/extension checks are account-specific; a missing required extension is a launch blocker. |
| Apache support; only htdocs accessible | Flatten public assets/index into htdocs. Put application, vendor, writable and .env in htdocs/private with two independent deny rules. Confirm Apache actually enforces the rules before uploading secrets. |
| 5 GB storage; 80,000 inodes | Build locally; upload individual runtime files, not archives, tests, DB backups or Git metadata. Monitor disk and inodes. |
| Per-file limits | PHP, HTML and JS: 1 MB; .htaccess: 10 kB; other files: 10 MB. Provider also advertises 20 MB HTTP upload limit. PeakGear permits JPEG/PNG/WebP up to 4 MiB; no user-executable uploads. |
| CPU, RAM, concurrent entry processes, I/O and hits | Limits apply even with advertised unlimited bandwidth. Provider staff reports 512 MB PHP memory and 60 s execution/request ceiling; account-wide memory/CPU limits are separate and exact CPU allocation is not published. The panel is authoritative for hits and quotas; do not run load tests on free hosting. |
| SSH / Composer | Not offered; Composer and all packaging run locally. |
| Cron, webhooks and remote SQL | Automated periodic requests and cron are prohibited; provider browser challenge interferes with callbacks and API clients. SQL access via hosted PHP or phpMyAdmin only. No Stripe callback route and no public live payments; expired simulated reservations reconcile on the next application request. |
| Sessions | CI4 file sessions in private/writable/session; verify persistence, regeneration and secure cookies. Provider controls server cleanup; monitor storage. |
| Triggers, routines and events | Unsupported on the free plan. The SQL schema uses none. Business logic is in application services and InnoDB transactions; do not disable foreign keys or checks. |

Official references: [Free hosting features](https://www.infinityfree.com/), [PHP 8.4 rollout](https://forum.infinityfree.com/t/free-hosting-is-now-upgraded-to-php-8-4/120906), [file limits](https://forum.infinityfree.com/t/file-size-and-upload-limits/49308), [storage/inodes](https://forum.infinityfree.com/t/ftp-error-disk-quota-exceeded/49302), [CPU limits](https://forum.infinityfree.com/t/what-does-the-cpu-limit-mean/49328/1), [PHP resource ceilings](https://forum.infinityfree.com/t/502-bad-gateway-error-during-wordpress-demo-content-import/116579), [protected folders](https://forum.infinityfree.com/t/temporary-file-folder/116186), [Composer/SSH](https://forum.infinityfree.com/t/ssh/51141), [cron removal](https://forum.infinityfree.com/t/cron-job-feature-is-now-disabled/80495), [browser challenge](https://forum.infinityfree.com/t/why-isnt-api-access-working-on-my-website/115198), [database connection](https://forum.infinityfree.com/t/how-to-connect-with-mysql/49340), [database import](https://forum.infinityfree.com/t/how-to-import-a-mysql-database-backup/49341), [triggers](https://forum.infinityfree.com/t/how-to-allow-my-database-with-trigger/108931), [stored procedures](https://forum.infinityfree.com/t/can-i-create-stored-procedures-and-functions/117696).

## 2. Build locally (Windows / Laragon terminal)

Install PHP 8.4, current Composer 2, Python 3 and Git. Use a **new folder**, not the existing local project folder:
```bat
git clone --single-branch --branch deploy/infinityfree https://github.com/zafirhusaini/pgr.git peakgear-hosting
cd peakgear-hosting
git rev-parse HEAD
php -v
php -m
composer validate --no-check-publish
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
composer audit --no-dev
python tools/package.py ../peakgear-local.zip
python tools/hosting_package.py ../peakgear-local.zip ../peakgear-infinityfree.zip
```
Do not use `--ignore-platform-reqs`, upload all of the Git checkout, commit vendor, or modify the original Laragon database. Inspect the package output; the script rejects files beyond the host limits and unexpected archive paths, rewrites the front controller, requires private config, and produces a SHA-256 file manifest. Extract the ZIP locally. Never upload the ZIP itself, the offline folder, test fixtures or real database exports.

## 3. Create hosting account and protected structure

1. Register/sign in at [InfinityFree](https://www.infinityfree.com/) and verify your email. Create a free hosting account and choose a free subdomain or connect your own domain. Wait until the account and DNS are ready.
2. Open the account control panel, find the domain's htdocs, FTP hostname/user and account password. Use File Manager or a trusted FTP client (prefer encrypted transport if offered; never share credentials). Enable display of hidden files. Remove provider placeholder index.html only if it is the default and backed up. Do not upload the entire htdocs folder inside htdocs.
3. Install/activate the free SSL certificate from the client area. Confirm a valid certificate in the browser; the application refuses unsafe hosted configuration. If HTTPS fails, stop and resolve SSL rather than disabling secure cookies.
4. Upload the prepared root .htaccess and private/.htaccess **first**. Create the private directory, place a harmless file named `probe.txt` in it (no secrets). From a fresh browser visit `https://YOUR-DOMAIN/private/probe.txt`, `/private/.env`, `/.git/config`. Confirm 403 or 404 (no probe content). Also test `/private/vendor/autoload.php` after files upload. A generic InfinityFree browser challenge is not proof of access control; allow the challenge to finish and retry. If any file can be fetched, stop, remove test files and repair rules.
5. Upload individual files from the extracted htdocs directory including its two .htaccess files and upload-folder .htaccess. Check FTP failed transfers and package manifest. Do not overwrite private/.env on subsequent uploads. Remove the probe after verification.

```text
hosting account / domain / htdocs/
  .htaccess
  index.php
  assets/
  uploads/equipment/
    .htaccess
  private/
    .htaccess
    app/
    vendor/
    composer.json
    composer.lock
    writable/
      cache/ debugbar/ logs/ session/ uploads/ pdf/
    .env                (create yourself; never in Git or public package)
offline/                 (keep on your computer only)
  .env.hosting.example
  database/
  MANIFEST.sha256
```

Do not place PHP code or writable directories outside htdocs on InfinityFree: the platform can delete or forbid access to them. Do not remove directory-denial rules to resolve errors. Grant PHP write access to private/writable and uploads/equipment using account-supported permissions (start with 755 directories, 644 ordinary files; private .env as restrictive as supported). Do not use blanket 777 or change file ownership indiscriminately. If the server cannot protect private files or persist sessions and audit logs, it is not safe to launch.

## 4. Database creation / clean install

1. In control panel **MySQL Databases**, create a new empty database. Record the assigned database name including identifier prefix, assigned username, actual SQL hostname (not localhost), and password. In phpMyAdmin select that database; confirm it has no application tables.
2. Import **offline/database/peakgear.sql** once. It creates all seven domain tables, indexes, foreign keys, generated columns and payment/refund integrity checks. Do not use the application migration command on hosting. The schema requires no CREATE DATABASE, USE, privileged triggers, stored routines, events or DEFINER views; report queries live in PHP.
3. For a new deployment only, optionally import **offline/database/catalogue.sql** (24 supplied equipment items). Do not import sample catalogue data when migrating existing equipment.
4. Execute **offline/database/verify_infinityfree.sql** in the SQL tab to check table counts, storage engine, generated columns, ledger totals and zero integrity violations. Inspect `SELECT VERSION()`; validate the actual target engine and privileges. MariaDB 11.8 was tested locally; the advertised MariaDB 11.4/MySQL 8.0 account still needs its own import test.

### Existing localhost database — safe migration

- Take a complete backup using local phpMyAdmin Export > Custom > SQL (structure and data; retain separately and encrypt/restrict access). Copy the original upload files and .env outside the repository. Do not operate on the source DB. Restore the backup to a separate local disposable clone; if the source schema predates the payment ledger, run the source branch's migration only on **that clone**, then check the seven tables and generated columns. Never run schema.sql on an existing populated DB.
- Freeze writes for the final snapshot. From the clone, export **data only** (no CREATE/DROP/ALTER, no database names/USE, events, routines, triggers, views, GTID or privilege statements). Select tables in this order: users, equipment_items, rentals, rental_items, stock_adjustments, payments, payment_refunds. In phpMyAdmin choose complete INSERT statements with column names and split very large exports into table/row batches. Alternatively from a local MySQL 8 terminal:
```bat
mysqldump --host=127.0.0.1 --user=YOUR_LOCAL_USER --password --single-transaction --no-create-info --complete-insert --skip-triggers --skip-add-locks --skip-disable-keys --no-tablespaces --set-gtid-purged=OFF YOUR_CLONE_DATABASE users equipment_items rentals rental_items stock_adjustments payments payment_refunds > D:\private-backup\peakgear-data.sql
```
  This prompts for the password and exports from the *clone*; use a read-only local account if available. Inspect INSERT column lists. Do not explicitly insert values into generated `rentals.rental_days`, `payments.active_rental` or `payment_refunds.active_payment`; omit columns or use DEFAULT. If a tool exports them incorrectly, generate an explicit-column data export with the correct tool, do not drop generated constraints. Import a copy into another empty local validation database first. Existing IDs, password hashes, booking codes, rates, statuses, stock, refunds, timestamps and photo paths must be preserved; do not rehash existing password hashes.
- Use the **new deployment schema**, then upload data-only batches through phpMyAdmin in dependency order. Do not disable foreign-key checks as a workaround for invalid data; if the exporter wraps statements with FOREIGN_KEY_CHECKS=0, remove that wrapper only after verifying order and integrity in a local clone. Keep the original local DB untouched. A failure may leave committed partial rows; do not retry the same batch blindly. Restore only the separate target or create a fresh target database.
- Run the verification SQL on both databases. Compare row counts and payment totals grouped by provider/environment/status, rental inventory balances and representative historic bookings. Fix discrepancies on a copy and reimport, never silently discard payments/refunds. Existing non-simulated financial history is retained and read-only in this deployment; pending live gateway payments/refunds require reconciliation on the original system before cutover. Do not republish customer records or password hashes unless you have a legitimate reason, consent/authority, and a privacy and retention plan. Use synthetic data for a public evaluation site.
- Copy your existing valid uploaded equipment image files from local public/uploads/equipment/ into hosted uploads/equipment/ without changing their names or indexed image paths. The allowed filename pattern is 32 lowercase hex characters plus .jpg/.png/.webp. Check every migrated image and keep the upload directory deny file. Stock assets ship with the package.

## 5. Configure production and Administrator

Copy extracted offline/.env.hosting.example to htdocs/private/.env via File Manager **after** access checks. Set the exact HTTPS domain with trailing slash, database hostname/name/username/password, and leave the remaining security flags enabled. No credentials in Git, chats, screenshots or shared logs. Keep `PAYMENTS_MODE = simulated` and `ALLOW_SIMULATED_CLEANUP = false`. The hosted entry point enforces production, and the app returns a generic 503 for incomplete or insecure configuration. Do not enable Stripe keys or live/test gateway settings: hosted provider callbacks are disabled.

For migrated accounts, verify the existing Administrator login and change the password if necessary. For a clean database, generate an Administrator locally:
```bat
php tools/admin_sql.php yourname@adminpeakgear.com
```
Run only the generated INSERT in phpMyAdmin on the target. The temporary random password is printed separately; never paste it into Git or save it to SQL exports. Sign in and change it immediately. No public setup endpoint or default password exists. Registration can never issue administrator rights.

## 6. Launch checks (real InfinityFree account required)

- HTTPS homepage, CSS, logo, equipment list, detail, uploaded image; no /public/ or /private/ route in generated links.
- Verify denied private paths: /private/.env, /private/app/Config/Database.php, /private/vendor/autoload.php, /private/writable/logs/, /.git/config, /database/peakgear.sql, /uploads/equipment/anything.php. Confirm any content and tokens are not exposed. Test a correctly named valid image. Do not upload executable probes.
- Hiker registration, login, role denial, profile, password change, catalogue search/filter, valid and invalid dates/stock, cart, checkout, simulated confirmation, history, PDF receipt, cancel and logout. Test an interrupted pending payment's expiry on next request.
- Administrator login, dashboard, equipment add/edit/image/stock, customer records, calendar, collection only with paid booking, return inspection and stock damage/repair, refund only on cancelled paid booking, no duplicate refund, payment history, all reports/PDF/CSV, protected Danger Zone preview/password confirmation. Use disposable records, not real customers.
- Check session persists over several requests, cookies are Secure/HttpOnly/SameSite=Lax, no secrets in browser/debug output, CSRF failure is non-destructive, wrong roles/record owners rejected. Ensure private logs and PDF temp directory writable.
- Confirm target engine version, no data violations, actual quotas, no deleted files and reasonable response time. Test small report exports and then representative volumes without stressing the free plan. PDF reports are capped at 500 matching rows; narrow filters or use CSV. CSV exports allow up to 10,000 rows and 9 MB, with an explicit request to narrow filters rather than silently truncating. Danger Zone selected batches cap at 500 IDs and linked operations at 5,000 rows; explicit simulated maintenance is disabled by default on public sites. Daily audit file size is capped below host limit.
- Back up, then disable/enable simulated maintenance only intentionally and temporarily if cleanup is needed. No real financial or historical non-simulated records may be deleted. Retain audit logs privately.

## 7. Troubleshooting and maintenance

| Symptom | Action |
| --- | --- |
| 404/500 | Check exact document root, case-sensitive paths, hidden .htaccess and missing files; verify root index requires private/app/Config/Paths.php. Confirm mod_rewrite and denied private paths. Do not bypass deny rules. |
| 503 incomplete configuration | Confirm private/.env exists, production HTTPS/base URL, database values, extensions and required writable directories. Do not expose phpinfo or enable development. |
| DB 1045/1044 | Copy exact hostname/user/password/database from panel; select correct database; no remote SQL or trigger privileges. |
| Login loops or CSRF errors | Confirm HTTPS/cookies, session directory exists and is writable, correct base URL, browser challenge completed; clear only own test browser cookies. |
| Missing upload/PDF | Check file size, filename pattern, upload limit, PHP extensions, FTP failures, writable/pdf and image dir; use smaller filters. |
| Unexpected 403/HTML on automated requests | InfinityFree browser challenge; use supported interactive browser workflows, not cron, webhooks or API polling. |
| Quota/502 | Check resource statistics, reduce report range/traffic, review image and log growth. Free hosting can suspend resource-heavy accounts; consider a paid host for scale or real payments. |

Regularly export SQL privately from phpMyAdmin, save configuration and uploaded images securely outside htdocs, and archive audit logs. Remove obsolete session/cache files only when the application is offline and users are signed out. Keep a versioned backup of the prior package and manifest. For updates, clone/pull the deployment branch, review changelog and schema changes, rebuild from lock, validate in a separate staging DB, temporarily pause writes, back up, upload replacement files and recheck protection and all indispensable workflows. If a later schema change is needed, apply a reviewed forward SQL migration; no destructive reset. For rollback, restore prior package and compatible configuration/DB schema; only restore an older DB after reconciling all bookings/transactions occurring since backup. Never overwrite the source branch, main, or your local original database.

**Release gate:** Local checks are not a public hosting certification. Do not launch if private access, HTTPS, DB import, cookie/session persistence, uploads, PDF/CSV, ownership/role checks or payment/refund consistency fail. No genuine payment processing is supported in this hosting release.
