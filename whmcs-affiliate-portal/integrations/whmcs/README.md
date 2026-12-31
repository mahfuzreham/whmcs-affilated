# WHMCS Referral Hook Integration

1. Copy `includes/hooks/affiliate_referral.php` from this folder into your WHMCS `includes/hooks/` directory.
2. Edit `AFFILIATE_PORTAL_CONFIG` in the hook to the absolute path of the portal's private `config/config.php` file.
3. Ensure the WHMCS PHP user can read that file and the configured DB user can SELECT/INSERT the portal's affiliate tables.
4. Test an active affiliate referral URL on a WHMCS client-area/cart page, then register a test client. Verify `referral_visits` and `referred_clients`.

The advanced hook validates active affiliate codes, retains first-touch and last-touch evidence for the configured attribution window (default 90 days), stores an HMAC visitor/IP identifier rather than a raw IP, and never overwrites existing client attribution. Coupon codes supplied as coupon or promocode URL parameters are retained for attribution. Referral touch history is recorded for audit. Errors are logged in WHMCS Activity Log.

Scope: ClientAreaPage and ClientAreaPageCart capture, plus ClientAdd client attribution. It does not calculate commissions, reconcile invoices/refunds, or synchronize services. Test on staging first; do not enable payouts based on this hook alone.


## Paid invoice commission and service sync (additional hook)

The optional `includes/hooks/affiliate_invoice_paid.php` hook listens to WHMCS
`InvoicePaid`. It reads the paid invoice, its Hosting/Domain invoice lines,
the related WHMCS service/domain records, and the referred-client attribution.
It then upserts the portal's service snapshot and creates an idempotent
commission for each qualifying positive invoice line. The first qualifying
paid invoice is classified as `first_purchase`; later paid invoices are
classified as `renewal`. Product-specific rules and hold-day snapshots are
applied by the portal accounting layer.

Before installing this hook:

1. Back up the staging portal database and apply migrations 001–005 to staging.
   Migration 005 creates the WHMCS event log and wallet ledger used by accounting.
2. Keep the same private portal config path in both hook files, and confirm the
   WHMCS PHP process can read it.
3. Copy this file into WHMCS `includes/hooks/` alongside `affiliate_referral.php`.
4. Pay a staging invoice for an already-attributed test client. Confirm one
   `whmcs_event_log` row, expected `client_services` rows, and commission rows.
5. Replay the hook/test event and confirm the unique event key prevents duplicate
   processing. Failed events can be retried when the hook runs again.

Important limitations:

- Only positive Hosting and Domain invoice lines are handled. Addons, upgrades,
  credit notes, refunds, chargebacks, taxes and partial refund allocation are
  not automatically reconciled.
- Refund/chargeback handling remains a release blocker. Do not enable real
  withdrawals until a separate reconciliation workflow has been tested.
- Currency is read from the WHMCS client's configured currency. Confirm that
  portal payout rules and affiliate wallet currency handling match your setup.
- This hook uses WHMCS local Capsule tables and standard table names. Validate
  against the exact WHMCS version and custom schema on staging first.
- This is not a production deployment instruction; do not install on live WHMCS
  before staging sign-off.


## Full invoice refund reversal (additional hook)

The optional `includes/hooks/affiliate_invoice_refunded.php` listens to WHMCS
`InvoiceRefunded`, which is triggered when an invoice status changes to
Refunded. It cancels commissions still on hold and reverses eligible commissions
with a matching negative wallet-ledger entry. The operation is transactional
and idempotent per invoice event.

If any commission for that invoice is already in a withdrawal request or marked
paid, the automatic reversal stops and logs a finance-review error rather than
silently changing payout records. Failed or abandoned events can be retried.

Install this hook beside the referral and paid-invoice hooks after migration 005.
Test on staging with both a full refund before commission release and a full
refund after commission release. Confirm that replaying the same refund event
does not create a second ledger reversal.

Partial refunds and transaction reversals do not necessarily change the invoice
status to Refunded. They are intentionally not automatically prorated by this
release; review them manually and do not assume a partial refund is reconciled.
WHMCS documents `InvoiceRefunded` as the full invoice status-change event and
`AddTransaction` as the transaction hook used for payments and refunds.


## Service lifecycle synchronization and BDT payout guard

Install `includes/hooks/affiliate_service_lifecycle.php` into WHMCS
`includes/hooks/` beside the other integration hooks. Set the same absolute
private portal config path. The hook synchronizes existing attributed Hosting
service snapshots after `AfterModuleCreate`, `AfterModuleSuspend`,
`AfterModuleUnsuspend`, `AfterModuleTerminate`, and
`AfterModuleChangePackage`. It updates WHMCS/display status and service
metadata; it does not create commissions. Domain lifecycle events are not
covered by this hook and are refreshed when a paid domain invoice is processed.

The paid-invoice sync now increments `renewal_count` and records
`last_renewal_date` when the WHMCS next due date advances. It only creates
commissions for BDT-denominated client invoices because the portal withdrawal
methods (bKash/Nagad) and wallet request flow are BDT-only. Non-BDT invoice
lines still synchronize service snapshots but are explicitly skipped for
commission and included in the WHMCS activity log. No currency conversion is
performed. Configure referred WHMCS clients in BDT before expecting commission
credits; multi-currency wallets and FX conversion are not implemented.

After installing, test each lifecycle action on a staging Hosting service and
verify the corresponding `client_services` row. Also test a BDT invoice and a
non-BDT invoice; confirm only the BDT invoice creates commission records.


## USD invoice to BDT commission conversion (USDT rate)

USD-denominated paid Hosting/Domain invoice lines are converted into BDT before
commission calculation using the current Tether (USDT)/BDT price from CoinGecko's
aggregated market-price API. The rate provider caches for 60 seconds, validates
the provider's update timestamp (maximum age 10 minutes), and fails closed if
the live rate is unavailable or stale. It does not silently use an old/manual
rate. BDT invoices remain unchanged; other source currencies are skipped.

Apply migration 006 before enabling this code. Each commission stores its
original source amount/currency, applied FX rate, provider name and rate
timestamp alongside the BDT commission base/amount for audit. The USD-to-BDT
calculation is `USD invoice line amount × USDT/BDT rate`. This is an aggregated
market reference price, not a guaranteed Binance P2P buy/sell execution quote;
fees, spread and settlement rates may differ. CoinGecko's public API has rate
limits, so the 60-second cache is intentional.

On staging, verify a USD invoice produces a BDT commission and stores the
source USD amount and FX snapshot; verify a BDT invoice remains unchanged;
verify a non-BDT/non-USD invoice is skipped; and verify a stale/unavailable
rate causes the event to fail safely without creating a commission.


## Advanced hybrid attribution (migration 007)

The advanced referral hook in this branch requires migration 007 before deployment. It stores first-touch and last-touch affiliate IDs, the chosen attribution model and coupon reference on newly attributed WHMCS clients. The default commission owner is first-touch; valid coupon attribution takes priority when coupon_attribution_priority is enabled. The attribution window defaults to 90 days and can be changed through the settings table. The visitor identifier is a random first-party cookie transformed with the portal application key before database storage. The hook records referral touch history and keeps the legacy rn_aff_ref cookie for compatibility.

This referral hook only captures attribution and links a newly created WHMCS client; the separate paid-invoice hook creates direct/upline commissions and updates paid-sales, revenue, new-customer and active-service targets. Qualified-click targets are updated here using a unique visitor/campaign event key. Affiliate coupon codes provide attribution and optional commission-rate overrides only; they do not automatically create a WHMCS checkout discount. Apply migrations 007–008 on staging before installing these advanced hooks. Test first-click, repeat-click, coupon-priority, expired-coupon, duplicate-client, parent-tree and invoice-retry scenarios.
