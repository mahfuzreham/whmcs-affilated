# Affiliate module build — v1.1.0

- Added standalone affiliate registration and login.
- Added admin activation/status controls for affiliate accounts.
- Added responsive affiliate overview and referral code display.
- Added referred-client service tracking table scoped to the signed-in affiliate.
- Added bKash/Nagad withdrawal requests with configurable minimum/maximum settings.
- Added transactional reservation of eligible commission rows to prevent double requests.
- Added admin approval, rejection, and manual paid confirmation with required transaction ID.
- Added optional proof upload validation (JPG, PNG, PDF; 5 MB maximum).
- Added affiliate portal stylesheet and navigation links.

## Not yet production complete

WHMCS referral attribution hooks, WHMCS service synchronization worker, paid-invoice/refund reconciliation, automatic first-sale/renewal commission generation, and admin commission-rule/hold-period management remain to be implemented and tested. The current release is a functional UI/workflow foundation, not a production-ready commission payout engine.


## Security update — v1.6
- Added per-IP throttling for affiliate registration and sign-in.
- Added PHP 8.3 syntax validation workflow in the integration branch.
