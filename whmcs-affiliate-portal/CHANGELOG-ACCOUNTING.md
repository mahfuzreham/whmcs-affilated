# Accounting and database foundation — v1.2.0

- Added migration 005: wallet ledger with idempotency key, WHMCS event log, affiliate notes,
  withdrawal `processing` status, and business-rule settings.
- Added accounting primitives for commission creation, independent hold snapshots,
  refund-check-gated eligibility, withdrawal reservation, admin approval/rejection, and manual paid
  confirmation requiring a transaction ID.
- Cron releases commissions only when `eligible_at <= NOW()` AND `refund_checked_at IS NOT NULL`.
- No automatic bKash/Nagad payment API or transfer is implemented.

## Important integration boundary

This build is not yet a complete production affiliate system. WHMCS hook ingestion,
invoice/refund reconciliation, actual service synchronization, affiliate-facing registration/login
and dashboards, admin CRUD screens, secure proof upload UI, and live WHMCS tests remain integration
tasks. Commission creation must be called by a trusted WHMCS invoice event adapter after verifying
paid invoice line items. Do not stamp `refund_checked_at` without checking refund/chargeback state.
