> **InfinityFree deployment branch:** Public checkout is simulated only. Do not follow the historical Stripe/live deployment steps below on InfinityFree. Use [HOSTING.md](../HOSTING.md) instead. The provider code remains for isolated local fixture regression and historical transaction readability.

# PeakGear payments

## Installation

Use PHP 8.3+ with cURL and trusted CA certificates, Composer and MySQL 8. Back up the database before upgrading. Pause booking writes, run `composer install`, then `php spark migrate` from the project root. Confirm with `php spark migrate:status`. A new installation starts with `database/peakgear.sql` before migration. Never import that file over existing tables. The migration adds a nullable reservation deadline, payments and full-refund attempts. Rollback is intentionally blocked to preserve financial history. Do not run older collection code against this ledger.

Existing rentals keep their dates, rates and status. There is no inferred payment. Review any earlier offline payments before inviting existing customers to checkout to avoid charging them twice. Earlier outstanding bookings acquire a deadline on the first payment attempt. Previously collected equipment can still be returned.

## Stripe Checkout

Keep both secrets outside version control and separate for each deployment. Only the server uses them. Configure the same environment for the PHP web process and scheduler.

- `PAYMENTS_MODE=off` disables new checkout. Use `test` on localhost with a separate database ending in `_test`, a Stripe test secret and the corresponding signing secret. Never import real financial records there. Test transactions are labelled and excluded from revenue.
- `PAYMENTS_METHODS=card,fpx,grabpay` selects card, FPX and GrabPay. List only methods enabled for MYR Checkout on your Stripe account. Use the standard Stripe-hosted domain. Check the provider's current amount, account and refund limits for each method.
- Set `STRIPE_SECRET_KEY` and `STRIPE_WEBHOOK_SECRET` using the environment's actual values. Configure a Stripe snapshot endpoint at the exact base URL plus `stripe/webhook`. Subscribe to `checkout.session.completed`, `checkout.session.expired`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `refund.created`, `refund.updated` and `refund.failed`. Preserve the raw body and Stripe-Signature header. Keep the server clock synchronized. Use Stripe CLI forwarding for local testing.
- Run `php spark peakgear:payments` every minute with a non-overlapping scheduler and monitor failures. It releases expired holds, closes cancelled sessions and checks up to 100 unresolved records per run. Web requests also release expired holds. Monitor queue age and increase worker capacity if needed. Investigate repeated errors using the transaction reference and provider dashboard. Avoid resubmitting uncertain refunds manually.
- Before accepting real payments, complete a merchant sandbox checkout and full refund for every method. Verify callback delivery, client redirects, receipt data, expired reservations and net revenue. For live operation set `CI_ENVIRONMENT=production`, a public HTTPS `app.baseURL` ending in a slash, `app.forceGlobalSecureRequests=true`, `cookie.secure=true`, live secrets and `PAYMENTS_MODE=live`. Require a separate live database. Confirm HTTPS, database backups, admin access, refund policy and retention rules with the operator. A valid API response is required to settle a payment.

## Operations

New reservations hold stock for one hour including retries. Continue an open checkout or close it to change method. A bank decline can be retried inside hosted Checkout. Only terminal failures allow another transaction. A signed event triggers server retrieval. Browser redirects alone never mark a payment paid. A late settlement leaves the cancelled booking closed and appears under **Payments → Refund due**.

Process full refunds from the cancelled booking's payment details. The provider returns funds to the original method. Pending refunds stay in revenue until success. The dashboard shows all-time live payments less completed refunds. Rental reports attribute net revenue to bookings filtered by scheduled pickup date. Provider fees, disputes, partial refunds and adjustments made outside PeakGear require separate provider reconciliation. Keep the ledger and its linked rental, user and refund records. Restrict database deletion privileges. No payment deletion route exists.

## Isolated QA

Use a disposable local `pgr_v3_test` database and `PGR_ISOLATED=yes`. For automated browser tests only, set PHP's `auto_prepend_file` to the absolute path of `tests/stripe_fixture.php` on that isolated loopback server, without configured Stripe secrets. Never load the fixture on a deployed server. It replaces the gateway transport while retaining request validation, signatures, DB writes and role checks. Run tests sequentially, with `PGR_BASE`, `PGR_PORT`, `PGR_DB_USER`, a local MySQL client login and `CHROMIUM` configured. Use the empty schema for `python tests/journey.py`, a separately seeded disposable database for `php tests/rentals.php`, `python tests/collection_workflow.py`, `python tests/browser.py` and `python tests/storefront.py`. Browser scripts require Playwright. PDF content checks use pdftotext. These tests do not exercise Stripe's network or banking interfaces.
