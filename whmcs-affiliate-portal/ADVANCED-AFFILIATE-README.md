# ResellNom Advanced Affiliate System

Upgrade the existing WHMCS Affiliate Portal in place.

## Features in this branch
- Unlimited parent/sub-affiliate hierarchy with cycle protection.
- Hybrid 90-day first-touch + last-touch + coupon attribution.
- Direct and upline commissions with configurable level rates.
- Affiliate coupon attribution and optional commission overrides.
- Branded short referral links.
- Target campaigns for qualified clicks, paid sales, new paid customers, revenue and newly active services.
- Task publishing, evidence submissions and admin reward review.
- WHMCS InvoicePaid integration with event idempotency and BDT wallet credits.
- Admin and affiliate portal pages.

## Commission defaults
- First qualifying purchase: 50%.
- Renewal: 10%.
- Product and affiliate-level overrides supported.
- Upline override is defined by each parent's affiliate level; global fallback is `multi_level_parent_rate`.
- Existing refund-check/hold requirements and manual withdrawal review remain in force.

## Install / upgrade
Apply database migrations 001–008 in order on a staging copy using the portal migration runner. Install the updated WHMCS hooks from `integrations/whmcs/includes/hooks/` using the same private config path. See `docs/ADVANCED-AFFILIATE-GROWTH.md` and the WHMCS integration guide.

This is a draft development branch, not a production deployment. No live database was migrated. Affiliate coupon records currently track attribution and commission override; they do not create WHMCS checkout discounts automatically. Validate all migration, WHMCS event, refund, currency, target and payout paths on staging before merging or deploying.
