# Advanced Affiliate Growth Engine

This release adds the database foundation for the ResellNom Advanced Affiliate System while preserving the existing standalone PHP portal and WHMCS hooks.

## Selected programme settings
- Unlimited affiliate hierarchy depth; admin can set a safety cap.
- Hybrid 90-day attribution retains first-touch, last-touch and coupon evidence.
- Default commission owner is first-touch; coupon priority is configurable.
- Existing default commission rates (50% first qualifying purchase / 10% renewal) remain available, with product and level overrides.
- WHMCS remains the billing source of truth. Invoice-paid hooks must remain idempotent; refunds and chargebacks must be reconciled before payout.

## Migration
Migration 007 is additive. It creates affiliate levels and hierarchy fields, attribution touch history, affiliate coupons, short links, target campaigns/progress, and task definitions/submissions.

Use the existing migration runner after reviewing the staging database. Do not manually re-run a migration after it is recorded in schema_migrations.

## Rollout status
This commit is schema groundwork, not a claim that every dashboard workflow is already enabled. Next steps: update referral capture to 90-day first/last touch and coupon capture; add deterministic attribution and multi-level commission splitting; add admin and affiliate pages; connect invoice/refund hooks to campaign progress; and validate on staging.

No automatic payout is introduced. Existing manual finance review remains in force.
