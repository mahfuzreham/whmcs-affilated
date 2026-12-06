# WHMCS Affiliate Portal — Installation

## Requirements
- PHP 8.2+
- MySQL 8+ (MariaDB 10.4+)
- PDO MySQL, cURL, OpenSSL, JSON, mbstring, fileinfo
- Apache with mod_rewrite or Nginx
- HTTPS recommended for all deployments

## Install
1. Upload and extract the package into the affiliate subdomain's account directory.
2. Prefer setting the web document root to the package's `public/` directory.
3. Create a MySQL database and user; grant privileges on that database.
4. Open `https://affiliate.example.com/install` and follow the installer wizard.
5. Create the first administrator using a unique strong password.
6. Configure WHMCS API credentials. Required read-only actions: GetClients, GetClientsProducts, GetClientsDomains, GetInvoices, GetProducts.
7. Add a five-minute cron entry invoking `/path/to/package/cron/run.php`.

## cPanel database
Use MySQL Database Wizard. The actual database and username will include your cPanel account prefix.

## Cron
```cron
*/5 * * * * /usr/local/bin/ea-php82 /home/ACCOUNT/affiliate/cron/run.php >/dev/null 2>&1
```
Use the actual PHP binary and absolute path from your hosting account.

## WHMCS API
Use HTTPS URL without `/admin` or `/includes/api.php`. API role actions:
`GetClients`, `GetClientsProducts`, `GetClientsDomains`, `GetInvoices`, `GetProducts`.
`GetAdminDetails` is not required. Allow the affiliate server's public IP in WHMCS API IP restrictions.

## Database migrations
The installer applies migrations from `database/migrations/`. Do not edit migrations already recorded in `schema_migrations`; add a new numbered migration instead.

## Important production status
The accounting service and migration foundations are included. This repository version is not yet a fully production-ready affiliate payout product. WHMCS referral attribution hooks, complete paid-invoice/refund reconciliation, verified service synchronization, full affiliate/admin CRUD pages, private proof upload management, and end-to-end WHMCS 9.0.1 tests remain required. Never mark an invoice refund check as complete without querying WHMCS for its actual payment/refund state.

No automatic bKash or Nagad payment is performed. Admin must send payments manually and record the transaction ID and proof.

## Affiliate authentication throttling
- Public affiliate registration is limited to 5 POST attempts per IP in 15 minutes.
- Affiliate sign-in is limited to 10 POST attempts per IP in 15 minutes.
- Counters are stored as JSON files under `storage/rate-limits/`; raw IP addresses are not stored.
- The PHP account must be able to create and write `storage/rate-limits/`. The limiter fails closed if private storage is unavailable.
- Limits are per source IP, so users behind a shared NAT may share the same limit. Do not trust arbitrary `X-Forwarded-For` headers; the limiter uses the web server's `REMOTE_ADDR`.

## Security
- Keep `config/config.php` outside public access; never commit it.
- Keep `storage/` private and writable only by the PHP account user.
- Do not store uploaded payment proofs under a directly public path.
- Use HTTPS, strong administrator credentials, least-privilege WHMCS API role, and routine encrypted backups.
