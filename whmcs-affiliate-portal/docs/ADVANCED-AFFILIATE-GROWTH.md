# Advanced Affiliate Growth Engine

The existing standalone PHP affiliate portal is being extended in place. This branch keeps WHMCS as the billing source of truth and preserves manual payout review.

## Configured programme

- Unlimited parent/sub-affiliate hierarchy, with a hard traversal safety ceiling to prevent cycles.
- Hybrid 90-day attribution: first touch, last touch and coupon evidence are retained. Default commission ownership is first touch; a valid affiliate coupon can take priority.
- Default direct commission policy remains 50% on the first qualifying purchase and 10% on renewals. Product rules and affiliate-level rates can override these defaults.
- Upline override commission is configurable per affiliate level; global fallback is controlled by `multi_level_parent_rate`.
- BDT wallet rewards only. No automatic external bKash/Nagad payout.

## Implemented in this branch

- Admin pages: partner overview/level assignment, level management, coupon creation, short-link creation, target campaigns, task publishing and task/target reward review.
- Affiliate pages: short links, coupons, direct sub-affiliate list/invitation link, active targets and task submission.
- Short-link redirect at `/go/{slug}`, forwarding the affiliate referral code to the WHMCS landing URL.
- Configurable first-party cookie scope; leave blank for host-only cookies or set a shared parent domain such as `.example.com` when all services use its subdomains.
- CLI-only 90-day retention cleanup for visitor-level referral visits and attribution touch history; aggregate target progress and finance idempotency records are retained.
- WHMCS referral hook: first/last touch cookies and history, 90-day visitor identifier, coupon attribution and qualified-click target progress.
- WHMCS InvoicePaid hook: idempotent direct and upline commissions, coupon commission override, service snapshot, paid-sales/new-customer/revenue/active-service target progress.
- Target events use unique event keys to avoid double-counting on WHMCS event retries.
- Task and target rewards require administrator approval and are credited to the portal wallet ledger; external payout remains manual.

## Migrations

- 007: affiliate hierarchy fields, attribution history, coupons, short links, target campaigns/progress and tasks/submissions.
- 008: per-affiliate invoice-line commission uniqueness for upline splits, task-reward ledger type, default Basic level and idempotent target event ledger.

Use the existing migration runner in a staging copy first. Do not edit a migration after it has been applied; the runner verifies checksums. Apply migrations 001–008 in order. Schedule `php /path/to/whmcs-affiliate-portal/cron/cleanup-attribution.php` as a daily CLI cron job; do not expose the script through the web server.

## Important limitations / production gates

- Affiliate coupons currently provide attribution and optional commission overrides. They do not automatically create or apply a WHMCS promotional discount; configure a matching WHMCS promotion separately if a customer discount is required.
- The hybrid resolver stores first/last/coupon evidence; the default commission owner is first-touch unless the coupon-priority or last-touch settings are changed.
- Target progress is event-driven for qualified clicks, paid sales, first paid customers, revenue and newly active services. A service activated later without a paid invoice event must be reconciled by a lifecycle sync before counting.
- Refund/chargeback and partial-refund reconciliation remains a separate finance gate. Do not pay out commissions that have not passed the existing refund check and hold period.
- Validate WHMCS hook variables, PHP version, custom tables, migration SQL, duplicate events, parent cycles, coupon expiry, invoice retries, refunds and all admin/member flows on staging before production.
- No live database migration, live WHMCS hook deployment or automatic payout has been performed by this branch.

## Suggested staging checklist

1. Apply migrations 001–008 to a staging portal database.
2. Install the referral, paid-invoice and refund hooks using the same private portal config path.
3. Test a 90-day referral, repeat click from a second partner, coupon-priority attribution and expired coupon.
4. Test a parent → child → grandchild tree and verify direct/upline commission rates and invoice-line idempotency.
5. Test one paid invoice with multiple USD invoice lines and verify each line's FX snapshot and BDT amount.
6. Test click, sales, revenue, new-customer, active-service targets and approve rewards once.
7. Submit a task, approve/reject it and verify only one wallet-ledger credit.
8. Test full refund before and after commission release; manually review partial refunds and chargebacks.
9. Verify manual withdrawal approval and reconciliation before enabling real payouts.
