# Staging Validation Runbook

This runbook validates the affiliate portal on an isolated staging copy. It is not production deployment approval.

## 1. Isolation and backups
- Create a separate staging subdomain and database.
- Take full file and database backups before testing.
- Do not reuse production config/config.php, credentials, sessions, storage, or API secrets.
- Keep backups and secrets outside the public document root.
- Use a WHMCS staging installation or dedicated test instance, never live customer data.
- Record the portal commit SHA and WHMCS version.

## 2. Environment checks
- Confirm PHP 8.3 CLI and web SAPI versions; production previously reported PHP 8.3.30.
- Confirm PDO MySQL, cURL, OpenSSL, JSON, mbstring, and fileinfo.
- Confirm HTTPS, private config access, and writable private storage.
- Confirm storage/rate-limits/ is writable by the PHP account. The limiter fails closed if unavailable.
- Confirm the database prefix is aff_ when using the existing ResellNom schema.
- Never run migration 005 against production. Inspect and test it only on a backed-up staging database.

## 3. Database checks
- Verify migrations 001–004 are recorded and expected tables exist.
- Confirm migration 005 is not recorded as applied before the staging test.
- Apply migration 005 only to staging after a fresh snapshot.
- Verify aff_wallet_ledger, aff_whmcs_event_log, and aff_affiliate_notes exist and the withdrawal status enum changed.
- Test clean installation and upgrade paths separately; record SQL errors and final schema state.

## 4. Affiliate portal checks
- Register a test affiliate; verify it is pending and cannot access protected pages before approval.
- Approve the test affiliate; verify login and logout.
- Verify missing/invalid CSRF tokens are rejected on state-changing forms.
- Verify referral code/link and dashboard on desktop and mobile.
- Verify registration throttling: first five POST attempts pass the counter; further attempts within 15 minutes are blocked.
- Verify login throttling: up to ten POST attempts pass the counter; further attempts within 15 minutes are blocked.
- Verify rate-limit files contain timestamps only, are not publicly downloadable, and have restrictive permissions.
- Verify commissions and withdrawals remain read-only until accounting and payout workflows are fully implemented and tested.

## 5. WHMCS referral hook checks
- Install the hook only in the WHMCS staging instance.
- Set AFFILIATE_PORTAL_CONFIG to the absolute path of the staging portal's private config file.
- Use an active test referral code on a WHMCS client-area/cart page.
- Verify first-touch attribution persists for 30 days and repeat visits are throttled for 30 minutes.
- Register a new test WHMCS client and verify exactly one attribution is recorded.
- Verify an existing client attribution is never overwritten.
- Verify inactive/unknown codes are ignored and failures appear in WHMCS Activity Log.
- Verify visitor IP is stored only as an HMAC hash, not raw IP.
- Confirm the hook does not calculate commissions or reconcile invoices, refunds, chargebacks, or services.

## 6. Compatibility matrix
Run the complete suite against the exact target WHMCS version. Repository docs currently name WHMCS 9.0.1, while previous production notes identify WHMCS 8.9; compatibility must not be assumed.

Record WHMCS build, PHP web/CLI versions, MySQL/MariaDB version, migration state, CI URL and commit SHA, test results, and relevant logs/screenshots.

## 7. Release blockers
Do not deploy or enable real payouts until:
- Staging passes on the target WHMCS/PHP/database versions.
- Invoice-paid, refund, chargeback, cancellation, and renewal reconciliation is implemented and idempotently tested.
- Commission rules, hold period, currency handling, and reversals are verified.
- Withdrawal approval, payout recording, and audit trail pass end-to-end tests.
- Migration 005 is reviewed and passes against a staging copy of the production schema.
- Rollback and backup restoration are demonstrated.

## 8. Production deployment gate
This runbook makes no production file, database, or WHMCS-hook changes. After staging sign-off, prepare a separate release PR and deployment window. Preserve production config, storage, .htaccess, PHP overrides, SSL material, and database. Never overwrite production secrets with staging values.
