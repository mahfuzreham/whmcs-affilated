# RN WHMCS Affiliate Portal

**Version:** 0.0.1 — Advanced Affiliate Growth (pre-release)  
**PHP:** 8.2+ · **Database:** MySQL 8+ / MariaDB 10.4+ · **Billing:** WHMCS 9.x (staging validation required)

A standalone PHP affiliate portal integrated with WHMCS. This release adds multi-level referrals, 90-day hybrid attribution, coupon attribution, short links, campaign targets and task rewards while keeping WHMCS as the billing source of truth.

## v0.0.1 features

- Unlimited parent/sub-affiliate tree with cycle protection and configurable upline commissions.
- 90-day first-touch / last-touch attribution with optional affiliate-coupon priority.
- Default direct commission policy: 50% first qualifying purchase and 10% renewal; product/level overrides supported.
- Affiliate coupon attribution and optional commission-rate override.
- Branded short referral links: `/go/{slug}`.
- Target campaigns: qualified clicks, paid sales, new paid customers, revenue and active services.
- Task publishing, proof submission, admin review and BDT wallet rewards.
- WHMCS hooks for referral attribution, paid invoices, full invoice refunds and Hosting service lifecycle events.
- Daily CLI cleanup for visitor-level attribution records.

## Installation guide

### 1. Prepare hosting

1. Create an affiliate subdomain, for example `partners.example.com`.
2. Upload and extract the repository's `whmcs-affiliate-portal/` directory into a private application directory.
3. Set the subdomain document root to the application's `public/` directory. Do not expose `app/`, `config/`, `database/`, `integrations/`, `storage/` or `install/` as public web directories.
4. Use PHP 8.2 or newer and enable PDO MySQL, cURL, OpenSSL, JSON, mbstring and fileinfo. Enable HTTPS.
5. Create a MySQL database and database user in cPanel; grant that user privileges on the new database.

### 2. Run the installer

1. Open `https://partners.example.com/install`.
2. Complete the requirements check.
3. Enter the database host, port, database name, database username/password and a table prefix (for example `aff_`).
4. Continue through the installer. It runs numbered SQL migrations in order (001–008), creates the first administrator and writes the private application configuration.
5. Sign in to the admin portal and complete the WHMCS connection/settings.
6. Remove or disable public installer access after successful installation. Keep the private config outside the document root and never commit it to Git.

> For an existing installation, take a database backup and deploy the new code first, then run the installer migration step so migrations 007–008 are applied. Never edit a migration that has already been applied; checksums are verified.

### 3. Configure WHMCS hooks

1. Open `whmcs-affiliate-portal/integrations/whmcs/includes/hooks/` in the package.
2. Copy the supplied hook PHP files into your WHMCS installation's `includes/hooks/` directory:
   - `affiliate_referral.php`
   - `affiliate_invoice_paid.php`
   - `affiliate_invoice_refunded.php`
   - `affiliate_service_lifecycle.php`
3. In **each** copied hook, edit `AFFILIATE_PORTAL_CONFIG` to the absolute path of the portal's private `config/config.php`.
4. Ensure the WHMCS PHP process can read that config and connect to the portal database with the configured DB credentials.
5. Test on a WHMCS staging installation first. Verify referral capture, paid invoice commissions, full refunds and Hosting lifecycle status changes before production.

### 4. Configure cron jobs

Use the PHP CLI binary available on your host. Example cPanel cron entries (replace paths and account name):

```cron
*/5 * * * * /usr/local/bin/ea-php82 /home/ACCOUNT/affiliate/cron/run.php >/dev/null 2>&1
15 3 * * * /usr/local/bin/ea-php82 /home/ACCOUNT/affiliate/cron/cleanup-attribution.php >/dev/null 2>&1
```

The cleanup script is CLI-only. Do not expose or run it through a browser. The first job is the portal's regular scheduled sync; the second removes visitor-level attribution history older than the configured retention period while retaining financial idempotency and aggregate target progress.

### 5. Initial configuration checklist

- Confirm portal URL, HTTPS, database prefix and private config path.
- Confirm WHMCS URL and API credentials/permissions where required by the existing portal setup.
- Confirm the tracking cookie domain is appropriate for your WHMCS and portal subdomains (default: blank (host-only cookie); set `.example.com` only if all relevant services share that parent domain).
- Review attribution window (default 90 days), first-touch/last-touch policy and coupon priority.
- Configure affiliate levels and upline rates before inviting affiliates.
- Create a test affiliate, parent/child tree, coupon, short link, target and task.
- Verify wallet ledger entries and manual withdrawal review.

## WHMCS integration documentation

See [WHMCS hook setup](whmcs-affiliate-portal/integrations/whmcs/README.md) and [Advanced Affiliate guide](whmcs-affiliate-portal/docs/ADVANCED-AFFILIATE-GROWTH.md).

## Important limitations and release status

- **Pre-release:** v0.0.1 is for staging evaluation. It has not been deployed to RN production and no live database was migrated.
- Validate the exact WHMCS version and event payloads in staging before enabling hooks.
- Full/partial refund and chargeback reconciliation is not complete for all payment states. Do not release commissions for manual payout until finance review and refund-hold rules are validated.
- Affiliate coupon records capture attribution and may override commission rates; they do **not** automatically apply a customer discount at WHMCS checkout. Configure a matching WHMCS promotion separately if needed.
- Later service activation without a qualifying paid-invoice event needs lifecycle reconciliation.
- External bKash/Nagad withdrawals remain manual; target/task rewards are credited to the BDT portal wallet after admin approval.
- Do not enable real payouts until migration, hierarchy, duplicate-event, FX, refund and UI test cases pass.

## Release notes

See [v0.0.1 release notes](whmcs-affiliate-portal/ADVANCED-AFFILIATE-README.md) and [PR #18](https://github.com/mahfuzreham/whmcs-affilated/pull/18).
