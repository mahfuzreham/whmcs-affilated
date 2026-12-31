# RN Advanced Affiliate Growth — v0.0.1

**Release channel:** Pre-release / staging only  
**Portal:** Existing standalone PHP affiliate portal  
**WHMCS:** WHMCS 9.x integration (validate the exact installed version before production)

## Included

- Unlimited parent/sub-affiliate hierarchy with cycle protection.
- Hybrid 90-day attribution: first touch, last touch and coupon evidence; first touch is the default commission owner and valid coupon priority can be enabled.
- Direct commission defaults: 50% first qualifying purchase / 10% renewal, with product and affiliate-level overrides.
- Configurable upline commission based on the parent's affiliate level.
- Affiliate coupons with attribution and optional commission-rate override.
- Branded short referral links at `/go/{slug}`.
- Campaign targets for qualified clicks, paid sales, new paid customers, revenue and newly active services.
- Task publishing, evidence submission and admin approval of BDT wallet rewards.
- WHMCS referral, paid-invoice, full-invoice-refund and Hosting service lifecycle hooks.
- CLI-only retention cleanup.

## Setup — new installation

1. **Hosting:** Create an affiliate subdomain and a private application directory. Use PHP 8.2+, MySQL 8+ (or MariaDB 10.4+), PDO MySQL, cURL, OpenSSL, JSON, mbstring and fileinfo. Enable HTTPS.
2. **Upload:** Upload/extract the complete `whmcs-affiliate-portal/` folder. Point the subdomain document root to `whmcs-affiliate-portal/public/`. Keep application, config, database, integrations and storage directories outside public web access.
3. **Database:** In cPanel → MySQL Database Wizard, create a database and user, then grant the user all required privileges on that database.
4. **Installer:** Visit `https://YOUR-AFFILIATE-DOMAIN/install`. Pass the requirements check, enter DB host/port/name/user/password and a table prefix such as `aff_`, then follow the wizard. The migration runner applies migrations 001–008 in filename order. Create the first admin account and finish the installer.
5. **Secure:** Confirm `config/config.php` is private and readable by the PHP account. Remove/disable installer access after setup. Never upload config secrets to GitHub.
6. **WHMCS:** Follow the hook instructions below and configure the WHMCS integration from the portal admin settings.

## Upgrade an existing portal to v0.0.1

1. Put the portal into maintenance/read-only mode and take a full database + files backup.
2. Confirm the current database has migrations 001–006 recorded in `schema_migrations`.
3. Deploy the v0.0.1 application files without overwriting the private `config/config.php`, uploads, logs or other customer data.
4. Run the installer migration step at `/install` (or the installer's migration route if already authenticated). It should apply migrations 007 and 008 and skip migrations already applied with matching checksums.
5. Verify that the `schema_migrations` table records 001–008. If a checksum mismatch appears, stop and investigate; do not edit an already-applied migration.
6. Update the WHMCS hooks as described below, then perform the complete staging checklist before enabling production traffic.

## WHMCS hook installation

Copy these files from `integrations/whmcs/includes/hooks/` into your WHMCS `includes/hooks/` directory:

- `affiliate_referral.php` — referral and coupon attribution.
- `affiliate_invoice_paid.php` — paid invoice commission and target progress.
- `affiliate_invoice_refunded.php` — full invoice refund handling.
- `affiliate_service_lifecycle.php` — Hosting service status/metadata synchronization.

For every copied file, replace the `AFFILIATE_PORTAL_CONFIG` placeholder with the same absolute filesystem path to the portal's private `config/config.php`. Confirm the WHMCS PHP process can read the file and connect to the portal DB. Do not copy these hooks into production until tested against a staging WHMCS clone.

## Cron

Set two cPanel cron jobs using your actual PHP CLI path and absolute application path:

```cron
*/5 * * * * /usr/local/bin/ea-php82 /home/ACCOUNT/affiliate/cron/run.php >/dev/null 2>&1
15 3 * * * /usr/local/bin/ea-php82 /home/ACCOUNT/affiliate/cron/cleanup-attribution.php >/dev/null 2>&1
```

The cleanup command must run only from CLI; do not make it web-accessible. It deletes visitor-level referral visits and attribution touch history older than the configured retention period. Aggregate campaign progress and finance idempotency records are retained.

## First admin configuration

- Verify portal URL, HTTPS, DB prefix and WHMCS connection.
- Confirm `tracking_cookie_domain` matches your shared subdomains (default blank (host-only cookie); configure `.example.com` only when appropriate).
- Review `attribution_window_days` (default 90), `hybrid_commission_owner` and `coupon_attribution_priority`.
- Set up affiliate levels and parent/upline rates.
- Create a test coupon, short link, target campaign and task.
- Test parent → child → grandchild attribution and ensure the expected direct/upline split.
- Confirm reward approval creates only one wallet-ledger entry.

## Staging acceptance checklist

1. Apply migrations 001–008 and confirm checksums.
2. Test first click, repeat click from another affiliate, 90-day cookie retention, coupon priority and expired coupon.
3. Test a multi-level parent tree and cycle protection.
4. Pay a test invoice with multiple invoice lines; confirm commission idempotency and correct USD→BDT snapshots.
5. Replay WHMCS events and verify no duplicate commissions or target progress.
6. Test Hosting create/suspend/unsuspend/terminate/package-change lifecycle events.
7. Test full refund before release and after payout request; confirm manual finance review where required.
8. Test target and task reward approval, and verify exactly one BDT wallet credit.
9. Review manual withdrawal approval and reconcile balances.

## Known limitations — do not skip

- This is a **pre-release**. It has not been deployed to RN production and no live database has been migrated.
- Coupon records support referral attribution and commission-rate overrides only. They do not automatically apply discounts in WHMCS checkout; configure a separate WHMCS promotion if a customer discount is intended.
- Partial refunds, chargebacks and every possible transaction reversal are not fully reconciled automatically. Keep payouts disabled until finance workflows are validated.
- Services activated later without a paid-invoice event need lifecycle reconciliation; domain lifecycle coverage is limited.
- bKash/Nagad external withdrawals remain manual. Task and target rewards are wallet credits after admin approval.
- Verify WHMCS hook compatibility, currency handling, migration behaviour, permissions and every admin/member screen on staging.

## Further documentation

- `docs/ADVANCED-AFFILIATE-GROWTH.md` — programme rules, migrations and production gates.
- `integrations/whmcs/README.md` — detailed WHMCS hook notes.
- `docs/INSTALL.md` — base installer requirements.
- [Pull request #18](https://github.com/mahfuzreham/whmcs-affilated/pull/18).
