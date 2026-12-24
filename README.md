# PeakGear Rent

**Outdoor Equipment Rental & Inventory Management System**

PeakGear Rent connects outdoor equipment reservations, payments, collection, return inspections and inventory management in a unified web application for Hikers and Administrators.

![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4)
![CodeIgniter](https://img.shields.io/badge/CodeIgniter-4-EF4223)
![MySQL](https://img.shields.io/badge/MySQL-8-4479A1)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5-7952B3)

![PeakGear homepage](docs/home.webp)

## Features

| Hiker | Administrator |
| --- | --- |
| Registration and profile management | Operational dashboard and analytics |
| Equipment catalogue and date availability | Equipment and inventory management |
| Shopping cart and rental checkout | Collection and return inspections |
| Booking history and cancellation | Customer and rental management |
| Payment history and PDF receipts | Payment and refund management |
| Rental status tracking | Stock adjustments, reports, PDF and CSV exports |

## Local installation

This branch is the localhost source distribution. Git is optional when downloading the ZIP. Composer dependencies are not bundled.

### 1. Requirements

- PHP 8.3 or later compatible with the Composer lock file.
- MySQL 8 (InnoDB); the supplied schema was exported from MySQL 8.4.
- Composer 2.
- Laragon or XAMPP with a compatible PHP and MySQL installation, or standalone PHP and MySQL.
- PHP extensions: mysqli, intl, mbstring, DOM, XML, fileinfo, iconv, ctype and cURL for Stripe.
- A modern web browser.

Some XAMPP distributions include MariaDB rather than MySQL; use MySQL 8 for the documented setup. Confirm the terminal and Apache use compatible PHP versions.

### 2. Download and extract

[Download localhost ZIP](https://github.com/zafirhusaini/pgr/archive/refs/heads/release/localhost.zip).

Extract and rename the project folder to `peakgear`. Example locations:

- Laragon: `C:\laragon\www\peakgear` (adjust to your installation).
- XAMPP: `C:\xampp\htdocs\peakgear`.

Alternatively:

```bash
git clone --branch release/localhost --single-branch https://github.com/zafirhusaini/pgr.git peakgear
```

Use an empty destination. Back up existing installations before upgrading.

### 3. Install dependencies

Open a terminal in the extracted folder containing composer.json.

```bash
php --version
composer --version
composer install
composer check-platform-reqs
```

### 4. Create the database

Start MySQL. Open phpMyAdmin (or your preferred MySQL client), create an empty database named `peakgear` using utf8mb4, and select it.

Import these files in order:

| File | Purpose |
| --- | --- |
| database/peakgear.sql | Required database schema |
| database/catalogue.sql | Optional starter catalogue of 24 equipment items |

Do not import these files over existing populated tables. For Stripe test checkout, create a separate database named `peakgear_test` instead and import the same files there.

### 5. Configure the environment

Copy .env.example to .env. On Windows Command Prompt:

```bat
copy .env.example .env
```

On PowerShell use `Copy-Item .env.example .env`; on macOS/Linux use `cp .env.example .env`.

Edit the file to match your own database login and server address. Example for Spark:

```ini
CI_ENVIRONMENT = production
app.baseURL = 'http://localhost:8080/'
app.indexPage = ''

database.default.hostname = 127.0.0.1
database.default.database = peakgear
database.default.username = root
database.default.password = ''
database.default.DBDriver = MySQLi
database.default.port = 3306

PAYMENTS_MODE = off
```

The example root login and blank password are only suitable if they match your local MySQL configuration. Keep .env private and never commit credentials.

Run the migrations:

```bash
php spark migrate
php spark migrate:status
```

Ensure PHP can write to writable/ and public/uploads/equipment/. Preserve hidden files and directory protection files.

### 6. Start the application

**Recommended: CodeIgniter development server**

Keep MySQL running. From the project root:

```bash
php spark serve
```

Open http://localhost:8080/. Keep the terminal running; Ctrl+C stops the server. Stop Apache if it would otherwise expose the project directory.

**Alternative: Laragon or XAMPP Apache**

Configure an Apache virtual host with its DocumentRoot pointing to the project's public/ directory. Enable mod_rewrite and AllowOverride All for that directory. For example, use peakgear.test as the local hostname and configure the hosts file or Laragon virtual host accordingly. Set app.baseURL to the exact URL, including the trailing slash (for example, http://peakgear.test/).

For a localhost/peakgear/ subfolder installation, retain both .htaccess files, enable rewrite support and set app.baseURL to http://localhost/peakgear/. Verify that direct requests for .env, database/peakgear.sql, vendor/autoload.php and writable/logs/ return 403 or 404 before using this configuration. Never serve private project files.

### 7. Create accounts

- Hiker: register through the website's Sign up page.
- Administrator: run the following command from the project root and follow its prompts.

```bash
php spark peakgear:admin
```

Use an owner-approved administrator email ending in @adminpeakgear.com. Store the generated password securely and change it through Management → Change password. No shared default password is provided in this guide.

### 8. Configure payments (optional)

New checkout is disabled by default. To exercise payment-enabled booking, use Stripe test mode with a separate database ending in _test, your own Stripe test credentials and webhook signing secret. Follow [payment configuration](docs/PAYMENTS.md), including Stripe CLI webhook forwarding and the payment maintenance command. Never enter real payment credentials or use real financial records for local testing.

This source distribution does not include the automated QA fixtures referenced in the payment documentation. Do not enable live payments for localhost installation.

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

## Technology and database architecture

The application uses CodeIgniter 4 MVC, PHP, MySQL, Bootstrap 5, Chart.js and Dompdf. Composer manages PHP dependencies.

| Table | Responsibility |
| --- | --- |
| users | Hiker and administrator accounts |
| equipment_items | Catalogue and stock quantities |
| rentals | Booking and rental lifecycle |
| rental_items | Equipment line items and inspections |
| payments | Payment ledger |
| payment_refunds | Refund history |
| stock_adjustments | Inventory movement history |
| migrations | Schema version tracking |

## Screenshots

| Equipment catalogue | Administrator dashboard |
| --- | --- |
| ![Catalogue](docs/catalogue.webp) | ![Administrator](docs/admin.webp) |

## Troubleshooting

| Issue | Resolution |
| --- | --- |
| Missing vendor/autoload.php | Run composer install in the project root. |
| Missing PHP extension | Check php --ini and php -m; enable the extension and restart the relevant server. |
| Unknown database or access denied | Verify database name, host, port, username and password in .env. |
| Whoops / server error | Inspect the latest writable/logs/ log privately. |
| Missing styles or expired forms | Match app.baseURL to the browser URL and use a consistent origin. |
| Directory listing | Stop Apache and correct the document root or rewrite configuration. |
| Checkout unavailable | Configure Stripe test mode as described in the payment guide. |
| Image upload failure | Check fileinfo, PHP upload limits and directory permissions. |

## Documentation

- [Payment configuration](docs/PAYMENTS.md)
- [Danger Zone](docs/danger-zone.md)
- [Image credits](IMAGE_CREDITS.md)

## Security and installation verification

Keep secrets, customer data, logs and session files private. This branch packages the existing application for local installation; a fresh installation and payment workflow should be verified in your own environment. Earlier QA results do not certify this distribution.

Repository: [zafirhusaini/pgr](https://github.com/zafirhusaini/pgr).
