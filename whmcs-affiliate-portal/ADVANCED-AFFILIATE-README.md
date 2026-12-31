# ResellNom Advanced Affiliate System

Existing WHMCS affiliate portal upgraded in place.

- Unlimited multi-level affiliate tree (admin-configurable maximum depth).
- Hybrid 90-day attribution: first touch + last touch + coupon evidence.
- Default hybrid commission policy: 50% first qualifying purchase and 10% renewal, with product/level overrides.
- Affiliate coupon codes, short links, target campaigns, task rewards and evidence review.
- WHMCS remains the billing source of truth.

Migration 007 introduces the database foundation. It preserves existing affiliate, commission, wallet and withdrawal records. Read docs/ADVANCED-AFFILIATE-GROWTH.md for rollout notes. The new schema is not yet a finished production UI; referral-hook changes, attribution resolution, commission splitting, admin/affiliate screens and staging tests remain follow-up work.

Do not enable automatic payouts. Keep manual finance approval until refund, chargeback, multi-level split and idempotency tests pass.
