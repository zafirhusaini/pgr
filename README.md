# PeakGear Rent

Outdoor equipment rental built with CodeIgniter 4, PHP, MySQL, Bootstrap, local fonts, Chart.js and Dompdf. [Desktop screenshot](docs/home-desktop.webp) · [Mobile screenshot](docs/home-mobile.webp) · [QA report](docs/QA.md) · [Image credits](IMAGE_CREDITS.md)

## Run locally

1. Install PHP 8.3+ with MySQLi, intl, mbstring, DOM/XML, fileinfo, ctype and iconv, Composer 2 and MySQL 8.4 with InnoDB. Use the same PHP build in your shell and web server. Run `composer install` and `composer check-platform-reqs`.
2. For a **new local installation only**, create an empty database named `peakgear` and import `database/peakgear.sql` using phpMyAdmin or `mysql -u YOUR_USER -p peakgear < database/peakgear.sql`. The dump already includes equipment. Existing installations must first verify that rental_days is generated and that their schema matches the dump. No migration is included.
3. Copy `.env.example` to `.env`. Set the MySQL connection, a dedicated database user and the exact base URL including its trailing slash. Give the PHP process write access to writable/ and public/uploads/equipment/ (create if necessary). Block script execution under uploads. Keep credentials and runtime state out of Git.
4. Run `php spark serve --host 127.0.0.1 --port 8088` and use `http://127.0.0.1:8088/` with that same base URL. Alternatively point a Laragon virtual host at public/ with mod_rewrite and .htaccess enabled. Never serve the project root.
5. Register a Hiker in the UI. For a local administrator run `php spark peakgear:admin` privately, supply an address under the reserved adminpeakgear.com domain and securely store the generated credential. Password recovery and persistent notifications are deferred.

## Route and feature map

| Area | Routes and tasks |
| --- | --- |
| Public | /, /equipment, /equipment/{id}, /how-it-works, /about, /contact, /faq, /rental-policy, /privacy, /terms |
| Account | /login, /register, POST /logout, /dashboard, /profile and /password |
| Rental | /cart, POST /cart/{id}, POST /checkout, /bookings, /bookings/{id}, /confirmed and /pdf suffixes, POST /cancel suffix |
| Management | /management, /management/equipment, /management/rentals and detail actions, /management/reports plus /pdf |
| Operations | /management/calendar, /management/customers, /management/rentals?overdue=1, /management/condition, /management/reports?type=adjustments, /management/utilisation and its /pdf |

Run `php spark routes` for all methods, parameters and filters. The guide pages share a template. Contact uses an owner-configured contact.email address and opens the visitor's mail client. Confirm the collection location and arrangements separately.

## Architecture and IMS566 demonstration

| Criterion | Implementation and evidence |
| --- | --- |
| Database design | users own rentals. rental_items links rentals to equipment_items and retains historical rates. stock_adjustments records equipment and administrator. All five tables are unchanged. |
| Authentication | UserModel, Account, Hiker and Role handle credentials, profile fields, session rotation and role checks. Bookings checks ownership for details, confirmation and slips. |
| CRUD | Gear manages equipment and images. Removal deactivates items with history. RentalService locks stock rows in primary key order before inventory and booking transitions. |
| Search and exports | Shop filters active gear, Bookings filters reservations, Office and Operations supply reports, including PDF downloads. Booking totals include cancellations and cannot be treated as money received. |
| UI and navigation | Shared layout, accessible native details controls, Bootstrap menus and responsive grids. Local Manrope headings, DM Sans body, forest #173d2e, cream #faf9f4, gold #ffc359, 16px panel radius and responsive gaps are defined in public/assets/css/style.css. |
| Framework and testing | Explicit routes, role and CSRF filters, bound queries, shared views, server-side quotes and the [test suite](docs/QA.md). |
| Documentation and presentation | Use the walkthrough below with separate Hiker and admin browser profiles and an isolated demo dataset. |

### Three-minute walkthrough

Choose today for pickup and return. Filter for a tent and compare a two-unit estimate with the cart total. Sign in, confirm and download the rental slip. Open the same reference in the admin calendar, record collection and show the Hiker dashboard's due date. Return both units, marking one damaged with an inspection note. Compare condition, stock history, the new availability and the utilisation PDF. Record a repair only after an actual repair or in isolated demo data.

### Operating rules and limits

- Malaysia time applies. Reservations cover both endpoints. Billing is the difference in calendar days with a minimum of one. Prices are integer cents in calculations and DECIMAL in MySQL. An overdue collected unit blocks future availability until return. Holds and damage reduce usable stock. A shortage can arise after late returns or inspection.
- Single-use quotes and session locking protect against duplicate submission within one session. A newer cart view supersedes an earlier quote. There is no durable idempotency key across sessions, crashes or devices. The broad inventory lock prioritises consistency. Benchmark contention and report sizes before scaling. Calendar projections cover today forward for up to 31 days.
- No payment processing, asset-level repair tickets or automatic penalties. Confirm policies, contact details, data retention, privacy and terms with the owner and legal reviewer. Supply verified product photos where the dump has null image fields.
- For hosting, use production mode, HTTPS, cookie.secure and app.forceGlobalSecureRequests, private writable storage, restricted DB grants, backups and monitored logs. Verify proxy IP handling and shared session/cache locking before multi-server use. The local file throttler is per host. Audit TLS, upload restrictions, resource limits, privacy and recovery on the actual host. Free hosting has not been assessed for customer data.
- Older Git revisions contain runtime files. Invalidate pre-upgrade sessions and review historical debug/log files privately for sensitive values. Rotate any affected credentials. Removing files from tracking does not purge history.
