# PeakGear Rent

**Outdoor Equipment Rental & Inventory Management System**

PeakGear Rent is a database-driven web application that digitalises outdoor equipment reservations, payments, collection, return inspections and inventory management through a unified customer and administration platform.

![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4)
![CodeIgniter](https://img.shields.io/badge/CodeIgniter-4-EF4223)
![MySQL](https://img.shields.io/badge/MySQL-8-4479A1)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5-7952B3)

![PeakGear homepage](docs/home.webp)

## InfinityFree deployment branch

This branch targets InfinityFree PHP 8.4 / MySQL 8.0 or MariaDB 11.4 hosting with **simulated payments only**. No real funds are transferred. The original development and main branches remain independent. Follow [HOSTING.md](HOSTING.md) for local dependency installation, secure htdocs layout, phpMyAdmin import, safe data transfer, administrative provisioning, verification, updates and rollback. The [deployment QA report](docs/qa/INFINITYFREE.md) records actual tests and outstanding target-host checks.

## Overview

PeakGear replaces manual rental records with a centralised workflow that connects customers, equipment availability, financial transactions and stock history. It supports two distinct authenticated roles: Hiker and Administrator.

## Features

| Hiker | Administrator |
| --- | --- |
| Account registration and profile management | Operational dashboard and business analytics |
| Equipment catalogue, search and date availability | Equipment catalogue and inventory CRUD |
| Shopping cart and rental checkout | Rental calendar, collection and return inspection |
| Booking details and cancellation | Customer and payment management |
| Payment history and PDF receipts | Refunds, stock adjustments and equipment condition |
| Rental status tracking | Filtered reports, PDF and CSV export |

## Rental workflow

```mermaid
flowchart LR
 A[Browse equipment] --> B[Select rental dates]
 B --> C[Checkout]
 C --> D[Payment verification]
 D --> E[Collection]
 E --> F[Return inspection]
 F --> G[Inventory update]
 G --> H[Reports and analytics]
```

## Technology stack

| Layer | Technology |
| --- | --- |
| Backend | PHP 8.3+, CodeIgniter 4 |
| Frontend | Bootstrap 5, HTML, CSS, JavaScript |
| Database | MySQL 8, InnoDB |
| Analytics | Chart.js |
| Documents | Dompdf, CSV |
| Dependencies | Composer |

## Database architecture

The application uses MVC with service libraries for rental, payment and reporting logic. Foreign keys, unique references, generated columns and transaction handling support data integrity.

| Table | Responsibility |
| --- | --- |
| users | Customer and administrator accounts |
| equipment_items | Catalogue and inventory quantities |
| rentals | Rental transactions and lifecycle |
| rental_items | Equipment line items and inspection quantities |
| payments | Payment transaction ledger |
| payment_refunds | Refund history |
| stock_adjustments | Inventory movement history |
| migrations | Schema version tracking |

```mermaid
erDiagram
 USERS ||--o{ RENTALS : books
 RENTALS ||--o{ RENTAL_ITEMS : contains
 EQUIPMENT_ITEMS ||--o{ RENTAL_ITEMS : references
 RENTALS ||--o{ PAYMENTS : records
 PAYMENTS ||--o{ PAYMENT_REFUNDS : has
 EQUIPMENT_ITEMS ||--o{ STOCK_ADJUSTMENTS : tracks
 USERS ||--o{ STOCK_ADJUSTMENTS : records
 USERS ||--o{ PAYMENT_REFUNDS : authorises
```

This conceptual diagram omits additional staff relationships and framework metadata; consult the SQL schema and migrations for the complete definitions.

## Reports and analytics

The management dashboard supports all-time, yearly and monthly performance filters, equipment category and rental status. Current operational metrics remain independent of historical filters. Rental, inventory, payment and stock adjustment reports support PDF and CSV downloads.

## Security and payment configuration

Role-based access, password hashing, CSRF protection, server-side validation and restricted financial relationships are implemented. Hosted checkout is simulated only. In production, HTTPS and secure cookies are required. Gateway callbacks and live payment initiation are disabled on this branch; public simulated record cleanup must be explicitly enabled. See [hosting guide](HOSTING.md).

## Documentation

- [Hosting deployment and simulated payments](HOSTING.md)
- [Hosting guide](HOSTING.md)
- [Recorded pilot test results](docs/qa/PILOT_TEST_REPORT.md)
- [Release and coursework checklist](docs/qa/RELEASE_READINESS.md)
- [Image credits](IMAGE_CREDITS.md)

## IMS566 coursework

The submission branch is `feature/peakgear-v2`. The project demonstrates relational database design, authentication, CRUD, search, PDF export, responsive navigation and framework-based development. Formal ERD, original approved form, illustrated user manual and team contributions are supplied separately in the coursework documentation when completed.

Earlier pilot results do not certify later changes. Final regression testing on the submission installation is required before sign-off.

## Local setup on Windows with Laragon

Use PHP 8.3 or later, MySQL 8 with InnoDB, Composer 2, and a current browser. Enable mysqli, intl, mbstring, DOM, XML, fileinfo, iconv and ctype. Use the same PHP version in Apache and the terminal. For local simulated checkout, set CI_ENVIRONMENT=development and PAYMENTS_MODE=simulated in an isolated test installation. Follow [HOSTING.md](HOSTING.md) for public production deployment.

1. Start MySQL and Apache in Laragon. For a fresh installation open Laragon Terminal (cmd) in your www directory. Use an empty destination. If peakgear already contains your application, back up the project, .env, uploads and database and use a separate folder or an existing clean Git checkout.

   ```bat
   cd /d D:\app\laragon\www
   git clone --branch deploy/infinityfree --single-branch https://github.com/zafirhusaini/pgr.git peakgear
   cd peakgear
   php --version
   composer --version
   composer install
   composer check-platform-reqs
   if not exist .env copy .env.example .env
   notepad .env
   ```

2. In phpMyAdmin create an empty local database called peakgear (utf8mb4). Select it and use Import, first **database/peakgear.sql** for the application tables and constraints, then optionally **database/catalogue.sql** for 24 sample items. For zero business records import only the schema. Skip both imports if using an existing populated installation. Verify that rentals.rental_days is generated and the schema matches the release. Run `php spark migrate` after configuring the database. The new PeakGear session cookie requires signing in again after this update.
3. In .env set database.default.database to the actual database name. Set database.default.username and database.default.password to your MySQL login. Some fresh Laragon installations use root with an empty password. Use that only if it matches your local settings. The database name and login are separate values. Match the port to MySQL (normally 3306). Use a dedicated restricted account for hosting. Keep .env private.
4. Choose **one** URL below. Save the matching app.baseURL with a trailing slash. Give PHP write access to writable/ and public/uploads/equipment/. Preserve hidden files.

| Method | app.baseURL | How to open |
| --- | --- | --- |
| Laragon Apache | 'http://localhost/peakgear/' | Enable mod_rewrite and AllowOverride All for the local folder. Keep both .htaccess files. Open http://localhost/peakgear/ |
| Spark | 'http://localhost:8080/' | Run `php spark serve` in the project root. Open http://localhost:8080/ |
| Spark on an alternate port | 'http://127.0.0.1:8088/' | Run `php spark serve --host 127.0.0.1 --port 8088`. Open http://127.0.0.1:8088/ |

For Spark, keep MySQL and the terminal running. Stop the server with Ctrl+C. To avoid exposing files through a second server, stop Apache when using Spark if Apache lists the project directory. A dedicated virtual host can instead use public/ as its document root. Change the example base URL to match the virtual host or folder you actually use.

### Troubleshooting

- **Index of /peakgear** means Apache is listing private application files. Stop Apache, restore the root and public rewrite files and enable the settings above. Confirm requests for .env, vendor/autoload.php, database/peakgear.sql and writable/logs/ return 403 or 404 before using this setup.
- **Whoops** means the production error page hid an exception. Check the latest ERROR or CRITICAL in writable/logs/log-YYYY-MM-DD.log. Access denied from MySQL normally means wrong login, password or grants. Unknown database means the name differs. Check .env is saved without .txt. Never post passwords or full logs.
- **Missing vendor/autoload.php** means Composer dependencies need installing from the folder containing composer.json. For missing extensions check `php --ini` and `php -m`.
- **Missing styling or expired forms** can occur when the browser origin or folder differs from app.baseURL. Restart the server, refresh and use one consistent address. Check My bookings before repeating confirmation.
- **Image upload failed** requires fileinfo, a writable upload directory and PHP limits that allow the chosen file. The app accepts JPEG, PNG or WebP through 4 MiB and 6000 × 6000 pixels.

### Accounts and walkthrough

Register a Hiker through Sign up. Provision staff with `php spark peakgear:admin` in a private terminal using an owner-approved identity ending in `@adminpeakgear.com`. Store the generated secret securely and rotate it in Management → Change password.

1. Select today for both dates, filter for tents and add two units. Review the cart, complete checkout using the simulated payment action and download the receipt.
2. Open a separate administrator browser profile. Follow Today's Pickups to the reference and record collection. Check the active rental on the Hiker dashboard.
3. Return the complete booking and record one damaged unit. Compare condition, stock history, date availability and the utilisation PDF. Record a repair only when appropriate.
4. Demonstrate cancellation on a second confirmed booking and check that its reservation is released.

### Routes and operating rules

- Guests use /equipment, /equipment/{id}, /how-it-works, /gear-guide, /about, /contact, /faq, /rental-policy, /privacy and /terms.
- Hikers use /dashboard, /profile, /password, /cart, /bookings and booking detail, receipt, confirmation and PDF routes. Checkout reserves the entire booking for one hour. Hikers track payments and download verified receipts at /payments.
- Staff use /management and its equipment, rentals, calendar, customers, condition, password, utilisation and reports routes. Staff can cancel confirmed rentals with a private reason and review missed collections after the due date. Manage payments and refunds at /management/payments. Run `php spark routes` for exact methods and filters.
- Dates use Asia/Kuala_Lumpur. Both dates reserve stock. Billing uses the difference between dates, minimum one day. Returns are complete inspections. Overdue collected units remain unavailable. The user, role, dates, price and availability are checked server-side. A new checkout review supersedes an earlier one. The same server review always maps to the same unique rental reference. Separate reviews are independent requests. Check My bookings after an interrupted confirmation.
- Rental reports separate booking value from verified net revenue. Utilisation measures the share of reserved units collected for the scheduled pickup period. Narrow searches to 500 matching rows or fewer for report PDFs; CSV exports allow up to 10,000 rows and 9 MB. The calendar shows up to 31 days per view.
- Configure contact.email locally with an approved address for the email link. Collection arrangements, fees, privacy and terms need owner/legal review. Password recovery, email notifications and asset-level maintenance are separate from the payment workflow.
